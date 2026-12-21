<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Entity\UserSession;
use App\Entity\WarehouseDevice;
use App\Repository\UserSessionRepository;
use App\Service\Auth\CurrentAuthSession;
use App\Service\Auth\ExternalIdentityException;
use App\Service\Auth\ExternalIdentityService;
use App\Service\Auth\GoogleOAuthClient;
use App\Service\Auth\HitobitoOAuthClient;
use App\Service\Auth\LinkResultStore;
use App\Service\Auth\PasswordResetCodeService;
use App\Service\Auth\SecurityActivityService;
use App\Service\Auth\TrustedDeviceService;
use App\Service\Auth\UserSessionManager;
use App\Service\AuditLogger;
use App\Util\UserAgentSummary;
use Doctrine\ORM\EntityManagerInterface;
use Gesdinet\JWTRefreshTokenBundle\Request\Extractor\ExtractorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Profil → Sicherheit: eigene Sitzungen, Trusted Devices und Sicherheitsaktivität. Nur das eigene Konto.
 * «Alle anderen Sitzungen beenden» ist über AdminMfaPolicy (LEVEL_SELF_STEP_UP) zentral step-up-pflichtig.
 */
#[Route('/api/profiles/{id}/security', name: 'api_profile_security_')]
#[IsGranted('ROLE_USER')]
final class ProfileSecurityController extends AbstractController
{
    public function __construct(
        private readonly UserSessionManager $sessionManager,
        private readonly UserSessionRepository $sessionRepository,
        private readonly CurrentAuthSession $currentSession,
        private readonly TrustedDeviceService $trustedDevices,
        private readonly SecurityActivityService $activity,
        private readonly ExternalIdentityService $externalIdentities,
        private readonly GoogleOAuthClient $googleClient,
        private readonly HitobitoOAuthClient $midataClient,
        private readonly LinkResultStore $linkResults,
        private readonly PasswordResetCodeService $passwordResetCodes,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
        private readonly ExtractorInterface $refreshTokenExtractor,
    ) {
    }

    #[Route('/sessions', name: 'sessions', methods: ['GET'])]
    public function sessions(string $id): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        return $this->noStore(new JsonResponse(['sessions' => $this->serializeSessions($user)]));
    }

    /** Beendet eine ANDERE eigene Sitzung. Die aktuelle Sitzung wird serverseitig abgelehnt (dafür gibt es Logout). */
    #[Route('/sessions/revoke-others', name: 'sessions_revoke_others', methods: ['POST'])]
    public function revokeOthers(string $id): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $current = $this->currentSession->getAuthenticated();
        if ($current === null) {
            return $this->sessionRequired();
        }

        $count = $this->sessionManager->revokeOtherSessionsByUser($user, $current);

        return $this->noStore(new JsonResponse(['revoked' => $count, 'sessions' => $this->serializeSessions($user)]));
    }

    #[Route('/sessions/{sessionId}', name: 'session_revoke', methods: ['DELETE'])]
    public function revokeSession(string $id, string $sessionId): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $current = $this->currentSession->getAuthenticated();
        if ($current === null) {
            return $this->sessionRequired();
        }

        $target = $this->sessionRepository->findOneById($sessionId);
        // Fremde, unbekannte und bereits beendete Sitzungen sind nicht unterscheidbar (404).
        if (!$target instanceof UserSession || $target->getUser()->getId() !== $user->getId() || $target->isRevoked()) {
            return new JsonResponse(['error' => 'Sitzung nicht gefunden'], 404);
        }
        if ($target->getId() === $current->getId()) {
            return new JsonResponse(['error' => 'current_session', 'message' => 'Die aktuelle Sitzung beendest du mit «Abmelden».'], 409);
        }

        $this->sessionManager->revokeOtherSessionByUser($user, $target, $current);

        return $this->noStore(new JsonResponse(['sessions' => $this->serializeSessions($user)]));
    }

    /**
     * Tatsächlich verknüpfte externe Login-Identitäten (je Verbindung einzeln) und die zum Verbinden unterstützten
     * Anbieter. Keine Tokens, keine vollständige externe Konto-ID.
     */
    #[Route('/external-identities', name: 'external_identities', methods: ['GET'])]
    public function externalIdentities(string $id): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        return $this->noStore(new JsonResponse($this->externalIdentitiesPayload($user)));
    }

    /**
     * Ergebnis des zuletzt von dieser Sitzung gestarteten Verknüpfens (Erfolg oder Fehlergrund), genau einmal abrufbar.
     * Die Rückkehr-URL trägt nur «profile_security=1»; ohne Ergebnis (z. B. präparierte URL) liefert das null.
     */
    #[Route('/external-identities/link-result', name: 'external_identity_link_result', methods: ['GET'])]
    public function linkResult(string $id): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $session = $this->currentSession->getAuthenticated();

        return $this->noStore(new JsonResponse(['result' => $session === null ? null : $this->linkResults->take($session->getId())]));
    }

    /**
     * Trennt genau eine Identität (per ID). Step-up/Reauthentifizierung erzwingt zentral die AdminMfaPolicy.
     * Memberships, Departments, Gruppen und Struktur-Mappings bleiben unberührt; die letzte nutzbare Anmeldemethode ist geschützt.
     */
    #[Route('/external-identities/{identityId}', name: 'external_identity_disconnect', methods: ['DELETE'])]
    public function disconnectExternalIdentity(string $id, string $identityId): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        try {
            $this->externalIdentities->unlink($user, $identityId);
        } catch (ExternalIdentityException $e) {
            return match ($e->reason) {
                ExternalIdentityException::LAST_LOGIN_METHOD => new JsonResponse([
                    'error' => 'last_login_method',
                ], 409),
                default => new JsonResponse(['error' => 'not_found'], 404),
            };
        }

        return $this->noStore(new JsonResponse($this->externalIdentitiesPayload($user)));
    }

    /** «Passwort festlegen» (Konto ohne Passwort): Code an die Hauptadresse. Gleiche Limits wie «Passwort vergessen». */
    #[Route('/password/code', name: 'password_code', methods: ['POST'])]
    public function requestPasswordCode(string $id): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        if ($user->hasPassword()) {
            return new JsonResponse(['error' => 'password_exists'], 409);
        }
        $email = (string) $user->getProfile()?->getEmail();
        if (!$this->passwordResetCodes->issue($user, $email)) {
            return new JsonResponse(['error' => 'rate_limited'], 429);
        }

        return $this->noStore(new JsonResponse(['sent_to' => $email]));
    }

    /** Legt das erste eMatChef-Passwort fest (mit Code statt altem Passwort). Andere Sitzungen enden, diese bleibt. */
    #[Route('/password', name: 'password_set', methods: ['PUT'])]
    public function setPassword(string $id, Request $request): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        if ($user->hasPassword()) {
            return new JsonResponse(['error' => 'password_exists'], 409);
        }
        $data = json_decode($request->getContent(), true) ?? [];
        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        $newPassword = (string) ($data['new_password'] ?? '');
        if ($newPassword !== (string) ($data['confirm_new_password'] ?? '')) {
            return new JsonResponse(['error' => 'password_mismatch'], 400);
        }
        if (strlen($newPassword) < 8) {
            return new JsonResponse(['error' => 'password_too_short'], 400);
        }

        $result = $this->passwordResetCodes->verify($user, $code);
        if ($result !== PasswordResetCodeService::RESULT_OK) {
            return new JsonResponse(['error' => $result === PasswordResetCodeService::RESULT_LOCKED ? 'code_locked' : 'code_invalid'], $result === PasswordResetCodeService::RESULT_LOCKED ? 429 : 400);
        }

        $user->setPassword($this->passwordHasher->hashPassword($user, $newPassword));
        $this->auditLogger->log('user', $user->getId(), 'user_password_changed', $user, $user, null, [
            'source' => ['old' => null, 'new' => 'profile_set_with_code'],
        ]);
        $keepSession = $this->currentSession->getAuthenticated();
        $keepToken = $this->refreshTokenExtractor->getRefreshToken($request, 'refresh_token');
        $this->entityManager->wrapInTransaction(function () use ($user, $keepSession, $keepToken): void {
            $this->entityManager->flush();
            $this->sessionManager->revokeAllForUser($user, UserSessionManager::REASON_PASSWORD_CHANGE, $keepSession, $keepToken);
        });

        return $this->noStore(new JsonResponse($this->externalIdentitiesPayload($user)));
    }

    /**
     * Entfernt das eMatChef-Passwort. Nur mit aktuellem Passwort und solange eine verknüpfte Anmeldung bleibt;
     * «Passwort vergessen» an eine bestätigte Adresse legt später wieder eines fest.
     */
    #[Route('/password', name: 'password_remove', methods: ['DELETE'])]
    public function removePassword(string $id, Request $request): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        if (!$user->hasPassword()) {
            return new JsonResponse(['error' => 'no_password'], 409);
        }
        // Passkeys sind nur zweiter Faktor, kein eigener Login-Weg: es zählen nur verknüpfte Konten.
        if ($user->getExternalIdentities()->isEmpty()) {
            return new JsonResponse(['error' => 'last_login_method'], 409);
        }
        $data = json_decode($request->getContent(), true) ?? [];
        if (!$this->passwordHasher->isPasswordValid($user, (string) ($data['current_password'] ?? ''))) {
            return new JsonResponse(['error' => 'current_password_invalid'], 400);
        }

        $user->setPassword(null);
        $this->auditLogger->log('user', $user->getId(), 'user_password_changed', $user, $user, null, [
            'source' => ['old' => null, 'new' => 'profile_removed'],
        ]);
        $this->entityManager->flush();

        return $this->noStore(new JsonResponse($this->externalIdentitiesPayload($user)));
    }

    #[Route('/trusted-devices', name: 'trusted_devices', methods: ['GET'])]
    public function trustedDevices(string $id, Request $request): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        return $this->noStore(new JsonResponse(['trusted_devices' => $this->serializeDevices($user, $request)]));
    }

    /** Vertrauen widerrufen beendet keine Sitzung; der nächste Login verlangt wieder MFA. */
    #[Route('/trusted-devices/{deviceId}', name: 'trusted_device_revoke', methods: ['DELETE'])]
    public function revokeTrustedDevice(string $id, string $deviceId, Request $request): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        if (!$this->trustedDevices->revoke($user, $deviceId)) {
            return new JsonResponse(['error' => 'Gerät nicht gefunden'], 404);
        }

        return $this->noStore(new JsonResponse(['trusted_devices' => $this->serializeDevices($user, $request)]));
    }

    /** Abschaltbare Sicherheitsmails; nur die Mail bei Anmeldung auf neuem Gerät (die übrigen sind Pflicht). */
    #[Route('/notifications', name: 'notifications', methods: ['GET', 'PUT'])]
    public function notifications(string $id, Request $request): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        if ($request->isMethod('PUT')) {
            $data = json_decode($request->getContent(), true);
            if (!\is_array($data) || !\is_bool($data['new_device_login'] ?? null)) {
                return new JsonResponse(['error' => 'new_device_login (true/false) fehlt'], 400);
            }
            $user->setNotifyNewDeviceLogin($data['new_device_login']);
            $this->entityManager->flush();
        }

        return $this->noStore(new JsonResponse(['new_device_login' => $user->isNotifyNewDeviceLogin()]));
    }

    #[Route('/activity', name: 'activity', methods: ['GET'])]
    public function activity(string $id, Request $request): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $limit = $request->query->getInt('limit', SecurityActivityService::DEFAULT_LIMIT);
        $cursor = $request->query->get('cursor');
        try {
            $page = $this->activity->page(
                $user,
                $limit,
                \is_string($cursor) && $cursor !== '' ? $cursor : null,
                $this->stringQuery($request, 'action'),
                $this->dateQuery($request, 'from'),
                $this->dateQuery($request, 'to'),
            );
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        return $this->noStore(new JsonResponse($page + ['actions' => SecurityActivityService::actions()]));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function serializeSessions(User $user): array
    {
        $currentId = $this->currentSession->getAuthenticated()?->getId();

        return array_map(function (UserSession $session) use ($user, $currentId): array {
            $ua = UserAgentSummary::describe($session->getUserAgent());
            $device = $session->getTrustedDevice();
            // Lager-Gerät: der Gerätename sagt mehr als der Browser («Lager · Scanner 1»).
            $warehouseDevice = $session->getWarehouseDeviceId() !== null
                ? $this->entityManager->getRepository(WarehouseDevice::class)->find($session->getWarehouseDeviceId())
                : null;

            return [
                'id' => $session->getId(),
                'current' => $session->getId() === $currentId,
                'auth_method' => $session->getAuthMethod()->value,
                'browser' => $ua['browser'],
                'os' => $ua['os'],
                'label' => $warehouseDevice instanceof WarehouseDevice ? 'Lager · ' . $warehouseDevice->getName() : $ua['label'],
                'created_at' => $session->getCreatedAt()->format(\DateTimeInterface::ATOM),
                'last_seen_at' => $session->getLastSeenAt()->format(\DateTimeInterface::ATOM),
                'mfa_verified' => $session->getMfaVerifiedAt() !== null,
                'mfa_source' => $session->getMfaSource(),
                'trusted' => $device !== null && $device->getUser()->getId() === $user->getId() && !$device->isRevoked(),
            ];
        }, $this->sessionManager->listActiveForUser($user));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function serializeDevices(User $user, Request $request): array
    {
        return array_map(fn ($device): array => [
            'id' => $device->getId(),
            'label' => $device->getLabel(),
            'trusted_at' => $device->getTrustedAt()->format(\DateTimeInterface::ATOM),
            'last_used_at' => $device->getLastUsedAt()?->format(\DateTimeInterface::ATOM),
            'valid_until' => $this->trustedDevices->effectiveExpiry($user, $device)->format(\DateTimeInterface::ATOM),
            'current' => $this->trustedDevices->isCurrent($user, $device, $request),
        ], $this->trustedDevices->listActive($user));
    }

    private function stringQuery(Request $request, string $key): ?string
    {
        $value = $request->query->get($key);

        return \is_string($value) && $value !== '' ? $value : null;
    }

    /** @throws \InvalidArgumentException bei ungültigem Datum (YYYY-MM-DD) */
    private function dateQuery(Request $request, string $key): ?\DateTimeImmutable
    {
        $value = $this->stringQuery($request, $key);
        if ($value === null) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('invalid_date');
        }

        return $date;
    }

    private function sessionRequired(): JsonResponse
    {
        return $this->noStore(new JsonResponse(['error' => 'session_required'], 409));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /** Nur das eigene Konto (keine Admin-Ausnahme). */
    private function requireOwnUser(string $profileId): User|JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Unauthorized'], 401);
        }
        if ($user->getProfileId() !== $profileId) {
            return new JsonResponse(['error' => 'Forbidden'], 403);
        }

        return $user;
    }

    /**
     * @return array{has_password: bool, identities: list<array<string, mixed>>, providers: list<array{provider: string, label: string, configured: bool}>}
     */
    private function externalIdentitiesPayload(User $user): array
    {
        $identities = [];
        foreach ($user->getExternalIdentities() as $identity) {
            $provider = $identity->getProvider();
            $externalId = $identity->getExternalUserId();
            $identities[] = [
                'id' => $identity->getId(),
                'provider' => $provider,
                'label' => ExternalIdentityService::PROVIDERS[$provider] ?? $provider,
                'display_name' => $identity->getDisplayName(),
                'email' => $identity->getEmail(),
                // Nur ein kurzer Hinweis zur Unterscheidung mehrerer Konten, nie die vollständige Kennung.
                'external_id_hint' => '…' . mb_substr($externalId, -4),
                'linked_at' => $identity->getCreatedAt()->format(\DateTimeInterface::ATOM),
                'can_disconnect' => $this->externalIdentities->canUnlink($user, $identity),
            ];
        }
        usort($identities, static fn (array $a, array $b): int => [$a['provider'], $a['linked_at']] <=> [$b['provider'], $b['linked_at']]);

        $configured = ['google' => $this->googleClient->isConfigured(), 'midata' => $this->midataClient->isConfigured()];
        $providers = [];
        foreach (ExternalIdentityService::PROVIDERS as $provider => $label) {
            $providers[] = ['provider' => $provider, 'label' => $label, 'configured' => $configured[$provider] ?? false];
        }

        return ['has_password' => $user->hasPassword(), 'identities' => $identities, 'providers' => $providers];
    }
}
