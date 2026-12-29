<?php

declare(strict_types=1);

namespace App\Service\Auth;

use Symfony\Component\HttpFoundation\Request;

/**
 * Einzige Stelle, die festlegt, welche Endpoints geschützte Adminfunktionen sind.
 *
 * - LEVEL_ADMIN: für globale Security-Admins (superadmin/orgchef/suborgchef) nur mit aktivem TOTP
 *   und MFA-verifizierter Sitzung.
 * - LEVEL_STEP_UP: zusätzlich frische MFA-Bestätigung (StepUpService::FRESHNESS_SECONDS).
 * - LEVEL_SELF_STEP_UP: Step-up am eigenen Konto für jeden User mit aktivem TOTP.
 *
 * Die Regeln gelten nur für globale Admins; alle anderen Benutzer bleiben unberührt. Für globale Admins gilt jede
 * übrige /api/-Route als LEVEL_SETUP («Sicherheit geht vor»): ohne eingerichtetes TOTP ist ausser SETUP_ALLOWED
 * nichts erreichbar. Den Code selbst fragen nur Admin- und Step-up-Regeln ab, nicht schon das Laden normaler Seiten. Rollen- und Scope-Prüfungen bleiben in den Controllern/AdminCapabilityChecker.
 * Die erste passende Regel gilt, Step-up-Regeln stehen deshalb vor den Admin-Regeln.
 */
final class AdminMfaPolicy
{
    public const LEVEL_ADMIN = 'admin';
    public const LEVEL_STEP_UP = 'step_up';

    /** Globale Admins brauchen eingerichtetes TOTP; ein Code für diese Sitzung wird nicht verlangt. */
    public const LEVEL_SETUP = 'setup';

    /**
     * Sicherheitskritische Aktion am eigenen Konto: frisches Step-up für jeden User mit aktivem TOTP
     * (ohne TOTP gibt es nichts zu bestätigen); für globale Admins gilt wie LEVEL_STEP_UP.
     */
    public const LEVEL_SELF_STEP_UP = 'self_step_up';

    /**
     * Identitäten verbinden/trennen: frisches Step-up für jeden User mit aktivem TOTP; ohne TOTP eine kürzlich
     * erfolgte Anmeldung dieser Sitzung (Reauthentifizierung, siehe AdminMfaGuard::RECENT_LOGIN_SECONDS).
     * Für globale Admins gilt wie LEVEL_STEP_UP.
     */
    public const LEVEL_SELF_SENSITIVE = 'self_sensitive';

    /**
     * @var list<array{methods: list<string>|null, pattern: string, level: string, bodyKeys?: list<string>}>
     */
    private const RULES = [
        // Step-up: Admin-Rollen/-Scope, Konto-/Identitätsänderungen durch Admin (nur wenn sicherheitsrelevante Felder gesetzt)
        ['methods' => ['PATCH'], 'pattern' => '#^/api/users/[^/]+/admin$#', 'level' => self::LEVEL_STEP_UP,
            'bodyKeys' => ['global_admin_role', 'admin_capabilities', 'label_service', 'email', 'state']],
        // Step-up: Security-Verwaltung (Absender-/Mail-Transport, Integrationen, reservierter Pfad für Admin-2FA-Reset)
        ['methods' => ['PATCH', 'PUT', 'POST'], 'pattern' => '#^/api/mail/settings$#', 'level' => self::LEVEL_STEP_UP],
        ['methods' => ['PUT', 'POST', 'PATCH', 'DELETE'], 'pattern' => '#^/api/admin/integrations/#', 'level' => self::LEVEL_STEP_UP],
        ['methods' => null, 'pattern' => '#^/api/admin/security/#', 'level' => self::LEVEL_STEP_UP],

        // Eigenes Konto: andere Sitzungen beenden (einzeln oder alle)
        ['methods' => ['POST'], 'pattern' => '#^/api/profiles/[^/]+/security/sessions/revoke-others$#', 'level' => self::LEVEL_SELF_STEP_UP],
        ['methods' => ['DELETE'], 'pattern' => '#^/api/profiles/[^/]+/security/sessions/[^/]+$#', 'level' => self::LEVEL_SELF_STEP_UP],

        // Eigenes Konto: Passkey hinzufügen (Start) und entfernen
        ['methods' => ['POST'], 'pattern' => '#^/api/profiles/[^/]+/security/passkeys/options$#', 'level' => self::LEVEL_SELF_STEP_UP],
        ['methods' => ['DELETE'], 'pattern' => '#^/api/profiles/[^/]+/security/passkeys/[^/]+$#', 'level' => self::LEVEL_SELF_STEP_UP],

        // Eigenes Konto: externe Login-Identitäten verbinden (Start des OAuth-Link-Flows) und trennen
        ['methods' => ['POST'], 'pattern' => '#^/api/auth/link/(google|midata)$#', 'level' => self::LEVEL_SELF_SENSITIVE],
        ['methods' => ['DELETE'], 'pattern' => '#^/api/profiles/[^/]+/security/external-identities/[^/]+$#', 'level' => self::LEVEL_SELF_SENSITIVE],
        // Eigenes Konto: eMatChef-Passwort festlegen oder entfernen
        ['methods' => ['PUT', 'DELETE'], 'pattern' => '#^/api/profiles/[^/]+/security/password$#', 'level' => self::LEVEL_SELF_SENSITIVE],
        // Lager-Gerät freigeben und eigenen Geräte-PIN setzen: Passkey/TOTP-Bestätigung oder frische Anmeldung (Entscheid PO, 2026-12-18)
        ['methods' => ['POST'], 'pattern' => '#^/api/warehouse-devices/pairing/[^/]+/approve$#', 'level' => self::LEVEL_SELF_SENSITIVE],
        ['methods' => ['PUT'], 'pattern' => '#^/api/warehouse-devices/departments/[^/]+/[^/]+/pin$#', 'level' => self::LEVEL_SELF_SENSITIVE],

        // Adminfunktionen
        ['methods' => null, 'pattern' => '#^/api/admin/#', 'level' => self::LEVEL_ADMIN],
        // Etikettenservice; die Zahl neuer Bestellungen lädt das Menü auf jeder Seite und fragt keinen Code ab.
        ['methods' => null, 'pattern' => '#^/api/label-service(?!/count$)#', 'level' => self::LEVEL_ADMIN],
        ['methods' => null, 'pattern' => '#^/api/users/admin/#', 'level' => self::LEVEL_ADMIN],
        ['methods' => null, 'pattern' => '#^/api/users/[^/]+/admin(-detail)?$#', 'level' => self::LEVEL_ADMIN],
        ['methods' => ['POST', 'PATCH', 'PUT', 'DELETE'], 'pattern' => '#^/api/organisations(/|$)#', 'level' => self::LEVEL_ADMIN],
        ['methods' => null, 'pattern' => '#^/api/mail/#', 'level' => self::LEVEL_ADMIN],
        ['methods' => ['PUT'], 'pattern' => '#^/api/mail-templates/messages$#', 'level' => self::LEVEL_ADMIN],
        ['methods' => ['POST', 'PATCH', 'PUT', 'DELETE'], 'pattern' => '#^/api/global-addresses(/|$)#', 'level' => self::LEVEL_ADMIN],
        ['methods' => ['GET'], 'pattern' => '#^/api/join-requests/admin-request/(pending|history)$#', 'level' => self::LEVEL_ADMIN],
        ['methods' => ['PATCH'], 'pattern' => '#^/api/join-requests/admin-request/[^/]+(/assign)?$#', 'level' => self::LEVEL_ADMIN],
    ];

    /**
     * Für Admins ohne eingerichtetes TOTP erreichbar: Anmeldung/Abmeldung/Step-up, TOTP-Einrichtung,
     * eigene Konto-/Profildaten (App-Start) und öffentliche Endpunkte.
     *
     * @var list<array{methods: list<string>|null, pattern: string}>
     */
    private const SETUP_ALLOWED = [
        ['methods' => null, 'pattern' => '#^/api/auth/#'],
        ['methods' => null, 'pattern' => '#^/api/profiles/[^/]+/security/totp(/|$)#'],
        ['methods' => ['GET'], 'pattern' => '#^/api/(users|profiles)/[^/]+$#'],
        ['methods' => null, 'pattern' => '#^/api/public(/|$)#'],
    ];

    /** @return self::LEVEL_*|null */
    public function levelFor(Request $request): ?string
    {
        $path = $request->getPathInfo();
        $method = strtoupper($request->getMethod());

        foreach (self::RULES as $rule) {
            if ($rule['methods'] !== null && !\in_array($method, $rule['methods'], true)) {
                continue;
            }
            if (preg_match($rule['pattern'], $path) !== 1) {
                continue;
            }
            if (isset($rule['bodyKeys']) && !$this->bodyHasAnyKey($request, $rule['bodyKeys'])) {
                // Regel nur für sicherheitsrelevante Änderungen; sonst gilt die nächste Regel (Admin-Level).
                continue;
            }

            return $rule['level'];
        }

        if (!str_starts_with($path, '/api/')) {
            return null;
        }
        foreach (self::SETUP_ALLOWED as $rule) {
            if (($rule['methods'] === null || \in_array($method, $rule['methods'], true)) && preg_match($rule['pattern'], $path) === 1) {
                return null;
            }
        }

        return self::LEVEL_SETUP;
    }

    /**
     * @param list<string> $keys
     */
    private function bodyHasAnyKey(Request $request, array $keys): bool
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return false;
        }
        foreach ($keys as $key) {
            if (\array_key_exists($key, $data)) {
                return true;
            }
        }

        return false;
    }
}
