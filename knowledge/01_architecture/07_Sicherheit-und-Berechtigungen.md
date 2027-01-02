# 07 Sicherheit und Berechtigungen

Übersicht auf Architekturebene, Stand Code 2026-12-18. Detailregeln zu TOTP, Passkeys, Recovery, Step-up, Trusted Devices, Sitzungen und OAuth/MiData: `docs/authentication-security.md`. Unten nur Punkte mit Code-Beleg als `IMPLEMENTIERT`.

## Grundsatz

`ENTSCHIEDEN` (`AGENTS.md`): Frontend-Guards und UI-Sichtbarkeit sind keine Autorisierungsgrenze. Sicherheitsrelevante Operationen autorisiert das Backend. Keine Token in `localStorage`/`sessionStorage`; Auth-Änderungen nur auf Basis der bestehenden Architektur.

## Authentifizierung

| Aspekt | Stand | Beleg |
| --- | --- | --- |
| Login | `POST /api/auth/login_check` (JSON `email`/`password`), Throttling 5 / 15 min | `backend/config/packages/security.yaml` (Firewall `login`) |
| Token | JWT (RS-Schlüsselpaar, TTL 3600 s) im HttpOnly-Cookie `BEARER`, SameSite Lax, Domain `AUTH_COOKIE_DOMAIN`, `secure` per Env | `lexik_jwt_authentication.yaml` |
| Refresh | Gesdinet-Refresh-Token, 30 Tage, `single_use`, HttpOnly-Cookie; `POST /api/token/refresh` | `gesdinet_jwt_refresh_token.yaml` |
| Sitzung | serverseitige `UserSession`; Claim `sid` im JWT; Prüfung bei jedem JWT-Request, Widerruf wirkt sofort | `EventSubscriber/JwtSessionSubscriber.php`, `Service/Auth/UserSessionManager.php`, `Entity/UserSession.php` |
| Kontostatus | nur `state = active` darf Login, Refresh, API | `Security/UserChecker.php` |
| Passwort | Symfony-Hasher `auto`. Konten ohne Passwort sind möglich (Anmeldung über Anbieter oder Passkey); «Passwort festlegen» und «Passwort vergessen» laufen über einen Mail-Code mit Ratenbegrenzung (PR #401) | `security.yaml`, `Controller/ProfileSecurityController.php` (`/password/code`, `/password`), `Service/Auth/PasswordResetCodeService.php` |
| MFA | TOTP (`spomky-labs/otphp`), drei Recovery Codes, Challenge beim Login, Trusted Device (Admin 30 Tage, sonst 90 Tage) | `Service/Auth/TotpService.php`, `MfaChallengeService.php`, `TrustedDeviceService.php`, `Controller/MfaController.php`, `ProfileTotpController.php`, `Entity/UserTotp.php`, `UserRecoveryCode.php`, `TrustedDevice.php` |
| Passkeys | WebAuthn (`web-auth/webauthn-lib`), mehrere je Benutzer. Als zweiter Faktor bei Login und Step-up (zählt nur, wenn TOTP aktiv ist) und als «Mit Passkey anmelden» ohne Passwort (User Verification Pflicht, Sitzung gilt als MFA-verifiziert). Hinzufügen/Entfernen verlangt Step-up. Relying Party = Host von `APP_FRONTEND_URL` (PR #404, Entscheid PO 2026-12-08) | `Service/Auth/PasskeyService.php`, `Controller/PasskeyLoginController.php` (`/api/auth/passkey/options`, `/login`), `ProfilePasskeyController.php`, `Entity/UserPasskey.php`, `PasskeyLoginChallenge.php` |
| Step-up | frische starke Authentifizierung (TOTP oder Passkey) für kritische Aktionen, Frische 600 s; Login-Anbieter ändern verlangt höchstens 120 s alten Step-up, der danach verbraucht ist | `Controller/StepUpController.php` (`/api/auth/step-up`, `/passkey-options`), `Service/Auth/StepUpService.php`, Frontend `stores/stepUp.ts` |
| Sitzungen und Geräte | Profil → Sicherheit: Sitzungen anzeigen, einzeln oder alle anderen beenden; verknüpfte Anbieter anzeigen und trennen | `Controller/ProfileSecurityController.php` (`/api/profiles/{id}/security/sessions`, `/external-identities`) |
| OAuth-Login | Google, MiData (Hitobito/OIDC); eigene Firewalls mit `security: false`, Zustand in signiertem State-Cookie, Replay-Schutz | `security.yaml`, `Controller/GoogleOAuthController.php`, `MiDataOAuthController.php`, `Service/Auth/OAuthCallbackSessionResolver.php`, `OAuthStateReplayGuard.php` |
| Login-Anbieter konfigurieren | Superadmin pflegt MiData und Google in der Verwaltung (Issuer, Client-ID, Secret verschlüsselt über `SecretBox`, Testaufruf); ohne Eintrag gelten die Env-Werte `MIDATA_OAUTH_*` bzw. `GOOGLE_OAUTH_*`. Secret wird nie zurückgegeben. `GEPLANT` CeviDB und JublaDB über dieselbe Seite | `Controller/LoginProviderAdminController.php` (`/api/admin/integrations/{midata\|google}`), `Service/Auth/OAuthProviderSettings.php`, `MiDataOAuthSettings.php`, `GoogleOAuthSettings.php`; Frontend `views/settings/IntegrationsSettingsView.vue` |
| Bot-Schutz | Cloudflare Turnstile bei Registrierung/Join (`TURNSTILE_SKIP_VERIFY` nur lokal) | `Service/TurnstileVerifier.php` |

`IMPLEMENTIERT` Die Firewall `/api/auth/microsoft` bedient nur den Outlook-Callback des Grossanlass-Postfachs (`Controller/GrossanlassOutlookOAuthCallbackController.php`, Route `/api/auth/microsoft/outlook/callback`); ein Microsoft-**Login** wurde im Code nicht gefunden (`docs/ARCHITECTURE.md` nennt ihn, Widerspruch: Code gilt). Analog dient Gmail dem GA-Postfach (`GrossanlassGmailOAuthCallbackController`).

Frontend-Seite: Sitzung über `authStore.loadUserSessionFromCookie()` (`GET /api/auth/session`), Router lädt sie bei `requiresAuth`. `frontend/src/utils/authStorage.ts` entfernt Altlasten (`auth_token`, `refresh_token` …) aus `localStorage`; erlaubt bleiben UI-Präferenzen (`active_department_id`, `active_context`, `session_last_activity_at`, `last_login_method` in `frontend/src/utils/lastLoginMethodPreference.ts` — nur maskierte E-Mail, Anmeldeart und Zeitpunkt, bleibt nach dem Logout in diesem Browser, nicht auf `devices.`).

## Rollenmodell

Drei getrennte Ebenen:

| Ebene | Speicher | Zweck |
| --- | --- | --- |
| Globale Rollen | `Profile.roles` → `User::getRoles()` (`ROLE_USER`, `ROLE_SUPERADMIN`, `ROLE_ORGANISATIONSCHEF`, `ROLE_SUBORGCHEF`, `ROLE_WEBADMIN`; `ROLE_SUPPLIER` bei aktiver Lieferanten-Mitgliedschaft) | Systemweite Verwaltung |
| Verwaltungs-Scope | `Profile.adminCapabilities` (Organisationen / Department-Wurzeln) | Wo ein Org-/Sub-Chef verwalten darf |
| Operative Department-Rolle | `Membership.role` (`dep-…`/`ga-…`, Katalog `MembershipRoleCatalog`) | Rechte **innerhalb** eines Departments |
| Gruppenrolle | `GroupMembership.role` (`leader`/`member`) | Gruppenchef |
| Lieferantenrolle | `SupplierMembership` | Lieferantenportal |

- `IMPLEMENTIERT` `User::getRoles()` enthält bewusst **keine** Rollen aus Department-Mitgliedschaften (Kommentar in `Entity/User.php`); operative Rechte gelten nur je Department über `Membership::getRole()`.
- `IMPLEMENTIERT` Rollenkatalog und Vergaberegeln: `Service/MembershipRoleCatalog.php` (getrennt für Department und Grossanlass); Rechte je Rolle: `Security/Permission/DepartmentPermissionMatrix.php` mit `Service/Security/DepartmentPermissionChecker.php`; GA-Fachrechte: `Service/Grossanlass/GrossanlassAccessRoles.php`, als Schlüssel `ga.*` in `Security/Permission/GrossanlassPermission.php`. Die Sitzung (`GET /api/auth/session`) liefert je Department die effektiven Rechte (`departments[].permissions`, `admin_contexts.scopes[].permissions`) für Anzeige und Menü. Details: [02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md).
- `IMPLEMENTIERT` Superadmin/Org-/Suborgchef erhalten durch ihre globale Rolle keine operative Department-Rolle; Verwaltung im Scope-Baum prüft `Service/Admin/AdminCapabilityChecker.php` (`canAdministerDepartment`, `canAdministerOrganisation`).

## Berechtigungsprüfung im Backend

Mehrere nebeneinander bestehende Mechanismen (kein einheitliches Policy-Framework):

1. **Firewall/`access_control`**: alles unter `/api` und `/media` erfordert `ROLE_USER`, ausser explizit öffentliche Pfade (`security.yaml`).
2. **`#[IsGranted]`** an Controller-Methoden: vorwiegend `ROLE_USER` (769), `ROLE_SUPERADMIN` (10), `SupplierCompanyVoter` (40), Stand 2026-12-18.
3. **Department-Zugriff**: `DepartmentAccessGuard` (Lesen = Mitglied oder Verwaltungszuständig; Schreiben = Recht `department.manage` aus `DepartmentPermissionMatrix`), feinere Rechte über `DepartmentPermissionChecker`, siehe [04](./04_Mandantenstruktur.md) und [02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md).
4. **Fachspezifische Services**: `ActivityAccessService`, `GroupAccessService`, `GrossanlassAccessService`, `MediaFileAccessService`.
5. **Zentrale Admin-Regeltabelle**: `Service/Auth/AdminMfaPolicy.php` mit Stufen `admin`, `step_up`, `self_step_up`, `self_sensitive` (z. B. `/api/organisations` Schreibzugriff, `/api/mail/*`, `/api/admin/*`, `/api/users/{id}/admin`, Sitzungsbeendigung, OAuth-Verknüpfung). Durchgesetzt für globale Admins in `EventSubscriber/AdminMfaGuardSubscriber.php` (kernel.request) mit Antworten `mfa_setup_required`, `mfa_required`, `step_up_required` (403). Step-up: `POST /api/auth/step-up`, `Service/Auth/StepUpService.php` (Frische 600 s).
6. **GA-Gates**: `EventSubscriber/GrossanlassSetupGateSubscriber.php`, `GrossanlassArchiveGateSubscriber.php` (archivierter Anlass nur lesbar), `GrossanlassAvailabilityConflictSubscriber.php`.

Weitere Schutzmassnahmen im Code: `SecurityHeadersSubscriber` (CSP etc.), `ApiAuthRateLimitSubscriber`, `AuditLogger` + `AuditEvent` (Sicherheitsprotokoll, für Benutzer sichtbar über `SecurityActivityService`).

## Sicherheits-Monitoring

- `IMPLEMENTIERT` `EventSubscriber/SecurityMetricsSubscriber.php` zählt Antworten je Pfad und Status (`Service/Security/SecurityMetricsStore.php`, Cache) und meldet fehlgeschlagene Logins an `SecurityAlertingStore`.
- `IMPLEMENTIERT` `SecurityAlertingStore` erkennt Brute-Force-Versuche auf `/api/auth/login_check` (5 Fehlversuche mit 401/429 in 15 Minuten je Kennung) und speichert sie als `Entity/SecurityAlertEvent.php`.
- `IMPLEMENTIERT` Anzeige: `GET /api/admin/security-monitoring` (`SecurityMonitoringAdminController`, Recht `security_monitoring.view`), Frontend `views/settings/SecurityMonitoringView.vue` in der Verwaltung.
- `IMPLEMENTIERT` Abgrenzung: Dieses Modul zeigt Angriffe, das [Systemmonitoring](../02_core/16_Systemmonitoring.md) den Betrieb (Server, API, Datenbank, Jobs, Backups).
- `GEPLANT` (Backlog «Server prüfen und Wartung automatisieren») Was der Server nicht selbst beheben kann, meldet das System dem Superadmin; heute gibt es keine aktive Benachrichtigung bei Alarmen.

## Frontend-Berechtigungen (nur UX)

- Router-Meta `requiresAuth`, `requiredRoles`, `requirePermission`, `denyDepartmentRoles`, `requiresGrossanlassDepartment`, `globalProfile`; Auswertung im globalen `router.beforeEach` (`frontend/src/router/index.ts`, ab Zeile ~2543).
- Verwaltungskontexte (Department, global, Organisation, Department-Verwaltung) im `authStore`; Auswahl in `localStorage` (`active_context`), **keine** Berechtigung.
- `IMPLEMENTIERT` Spiegel der Backend-Regeln im Frontend: `utils/departmentMemberRoles.ts`, `utils/grossanlassAccess.ts`, `composables/useDepartmentSettingsManagerAccess.ts`. Backend bleibt massgebend.

## Öffentliche und geräteseitige Flächen

- `IMPLEMENTIERT` Öffentliche API: `/api/public/*` ohne Login (`Controller/Public/`).
- `IMPLEMENTIERT` Infoscreens: separates Gerätemodell mit Pairing und eigenem Cookie (`Entity/DepartmentDisplayDevice.php`, `Service/Display/DepartmentDisplaySessionService.php`, `DisplayRateLimiter.php`, `Controller/PublicDisplay*Controller.php`); Details `docs/devices/infoscreen.md`.
- `IMPLEMENTIERT` Lager-Geräte (`devices.ematchef.ch`): normale Benutzersitzung, Router-Weiche `devicesMode` mit Rollenprüfung (`devicesWarehouseRoleOk`); keine eigene Geräte-Anmeldung. `GEPLANT` Geräte-Kopplung per QR mit Benutzer-PIN (`docs/devices/device-pairing-and-sessions.md`). Siehe [02_core/12](../02_core/12_Geraete-und-Scannen.md).
- `IMPLEMENTIERT` Firmenportal: Zugriff über `SupplierMembership` und `Security/Voter/SupplierCompanyVoter.php`; die Firma sieht nur, was ihr zugewiesen ist (z. B. `SupplierRepairTicketService`). Siehe [02_core/13](../02_core/13_Firmenportal.md).
- `IMPLEMENTIERT` QR-Auflösung über `PublicCode`; Routen `/i/…` im Frontend.

## Offen

- `UNKLAR` Lückenlosigkeit der Department-Prüfung pro Endpunkt (siehe [04](./04_Mandantenstruktur.md)).
- `UNKLAR` Produktive Werte (`TRUSTED_PROXIES`, `AUTH_COOKIE_SECURE`, CORS-Regex) liegen ausserhalb des Repos (`deploy/`, Server-`.env`) und wurden nicht geprüft.
