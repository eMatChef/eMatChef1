<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Auth\CurrentAuthSession;
use App\Service\Auth\PasskeyService;
use App\Service\Auth\TotpException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Passkeys des eigenen Kontos. Hinzufügen (options) und Entfernen sind über AdminMfaPolicy step-up-pflichtig.
 */
#[Route('/api/profiles/{id}/security/passkeys', name: 'api_profile_passkeys_')]
#[IsGranted('ROLE_USER')]
final class ProfilePasskeyController extends AbstractController
{
    public function __construct(
        private readonly PasskeyService $passkeys,
        private readonly CurrentAuthSession $currentSession,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(string $id): JsonResponse
    {
        $user = $this->requireOwnUser($id);

        return $user instanceof JsonResponse ? $user : $this->noStore(new JsonResponse(['passkeys' => $this->passkeys->list($user)]));
    }

    /** Startet das Hinzufügen: WebAuthn-Optionen für navigator.credentials.create(). */
    #[Route('/options', name: 'options', methods: ['POST'])]
    public function options(string $id): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $session = $this->currentSession->getAuthenticated();
        if ($session === null) {
            return $this->noStore(new JsonResponse(['error' => 'Bitte melde dich erneut an.', 'code' => 'session_required'], 409));
        }

        try {
            return $this->noStore(new JsonResponse(['options' => $this->passkeys->startRegistration($user, $session)]));
        } catch (TotpException $e) {
            return $this->error($e);
        }
    }

    /** Body: {"credential": {...}, "name": "..."} */
    #[Route('', name: 'create', methods: ['POST'])]
    public function create(string $id, Request $request): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $session = $this->currentSession->getAuthenticated();
        if ($session === null) {
            return $this->noStore(new JsonResponse(['error' => 'Bitte melde dich erneut an.', 'code' => 'session_required'], 409));
        }
        $data = json_decode($request->getContent(), true);
        $data = \is_array($data) ? $data : [];

        try {
            $this->passkeys->finishRegistration(
                $user,
                $session,
                \is_array($data['credential'] ?? null) ? $data['credential'] : [],
                \is_string($data['name'] ?? null) ? $data['name'] : '',
            );
        } catch (TotpException $e) {
            return $this->error($e);
        }

        return $this->noStore(new JsonResponse(['passkeys' => $this->passkeys->list($user)], 201));
    }

    /** Body: {"name": "..."} */
    #[Route('/{passkeyId}', name: 'rename', methods: ['PATCH'])]
    public function rename(string $id, string $passkeyId, Request $request): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $data = json_decode($request->getContent(), true);
        $name = \is_array($data) && \is_string($data['name'] ?? null) ? $data['name'] : '';
        if ($this->passkeys->rename($user, $passkeyId, $name) === null) {
            return new JsonResponse(['error' => 'Passkey nicht gefunden'], 404);
        }

        return $this->noStore(new JsonResponse(['passkeys' => $this->passkeys->list($user)]));
    }

    #[Route('/{passkeyId}', name: 'remove', methods: ['DELETE'])]
    public function remove(string $id, string $passkeyId): JsonResponse
    {
        $user = $this->requireOwnUser($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        if (!$this->passkeys->remove($user, $passkeyId)) {
            return new JsonResponse(['error' => 'Passkey nicht gefunden'], 404);
        }

        return $this->noStore(new JsonResponse(['passkeys' => $this->passkeys->list($user)]));
    }

    private function error(TotpException $e): JsonResponse
    {
        return $this->noStore(new JsonResponse(
            ['error' => $e->getMessage(), 'code' => $e->reason],
            $e->reason === TotpException::NOT_ACTIVE ? 409 : 400,
        ));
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
}
