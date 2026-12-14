# MiData-Login

MiData-Login (OpenID Connect) für eMatChef einrichten, testen und auf Production übernehmen.

eMatChef meldet Pfadi-Mitglieder über **MiData** (hitobito der PBS) per OpenID Connect an. Der Code ist in allen Umgebungen gleich, nur die Konfiguration unterscheidet sich.


| Umgebung    | MiData-Instanz (Issuer)               | Redirect-URI in der MiData-Applikation                 |
| ----------- | ------------------------------------- | ------------------------------------------------------ |
| Lokal       | `https://pbs.puzzle.ch` (Testinstanz) | `https://app.ematchef.test/api/auth/midata/callback`   |
| Development | `https://pbs.puzzle.ch` (Testinstanz) | `https://dev.ematchef.ch/api/auth/midata/callback`     |
| Staging     | `https://pbs.puzzle.ch` (Testinstanz) | `https://staging.ematchef.ch/api/auth/midata/callback` |
| Production  | `https://db.scout.ch`                 | `https://app.ematchef.ch/api/auth/midata/callback`     |


## OAuth-Applikation in MiData

- **Testinstanz:** Unter [pbs.puzzle.ch/de/oauth/applications](https://pbs.puzzle.ch/de/oauth/applications) mit dem Admin-Testkonto aus der [MiData-FAQ](https://docu.scout.ch/de/faq) selbst anlegen.
- **Production:** Die Applikation legt ein PBS-Power-User auf db.scout.ch an (Anfrage an [midata@pbs.ch](mailto:midata@pbs.ch)).
- **Scopes:** `openid`, `email`, `name`, `with_roles`, `groups`, `people`. eMatChef fragt `openid email with_roles groups people` an; fehlt einer davon, schlägt der Login fehl.
- **Redirect-URI:** exakt wie in der Tabelle oben, mit `https`.

## Konfiguration in eMatChef

Superadmin → **Einstellungen → Integrationen → MiData-Login (PBS)**:

1. Issuer-URL, Client-ID (UID) und Client-Secret eintragen, «MiData-Login einschalten» aktivieren.
2. Speichern. Jede Änderung muss mit dem zweiten Faktor (Authenticator-App) bestätigt werden, auch wenn kurz vorher schon bestätigt wurde.
3. **Verbindung testen** prüft Erreichbarkeit, Issuer, Endpoints, Scopes, PKCE und Client-Authentifizierung sowie, ob MiData Client-ID und Secret kennt, und zeigt, was fehlt. Passen Issuer und Applikation nicht zusammen (z. B. Client der Testinstanz mit Issuer `db.scout.ch`), wird diese Zeile rot.

Das Secret wird verschlüsselt in der Datenbank gespeichert (Schlüssel aus `APP_SECRET`) und nie wieder angezeigt. Wird `APP_SECRET` geändert, muss das Secret neu eingetragen werden; die Seite weist darauf hin. Jede Änderung steht im Audit-Log (ohne Secret).

Solange dort nichts gespeichert ist, gelten die Umgebungsvariablen `MIDATA_OAUTH_ISSUER`, `MIDATA_OAUTH_CLIENT_ID`, `MIDATA_OAUTH_CLIENT_SECRET` und optional `MIDATA_OAUTH_REDIRECT_URI` (leer = `APP_FRONTEND_URL` + `/api/auth/midata/callback`). «Gespeicherte Konfiguration löschen» schaltet auf diese zurück.

Der MiData-Knopf auf der Login-Seite ist nur aktiv, wenn MiData konfiguriert und eingeschaltet ist.

## Google-Login

Im selben Bereich (Superadmin → Integrationen → **Google-Login**) lassen sich Client-ID, Secret und Redirect-URI des Google-OAuth-Clients pflegen, ebenfalls mit 2FA bei jeder Änderung. Der Client wird in der Google Cloud Console angelegt (APIs &amp; Dienste → Anmeldedaten → OAuth-Client-ID, Typ Webanwendung). Autorisierte Weiterleitungs-URI: `https://<app-domain>/api/auth/google/callback`.

Dieselbe Client-ID nutzt auch die Gmail-Anbindung der Grossanlässe; der Ein/Aus-Schalter betrifft nur den Login. Ohne gespeicherte Werte gelten `GOOGLE_OAUTH_CLIENT_ID`, `GOOGLE_OAUTH_CLIENT_SECRET` und `GOOGLE_OAUTH_REDIRECT_URI`. «Verbindung testen» prüft, ob Google Client-ID und Secret kennt.

## Fehlersuche

- Fehlgeschlagene Logins stehen mit Grund im Backend-Log (`MiData OAuth callback rejected`), ohne Tokens oder Secrets. Typische Gründe: `invalid_client` (Client-ID oder Secret falsch), `invalid_grant` (Redirect-URI stimmt nicht), fehlende Scopes.
- Lokal muss eMatChef über **https** laufen (`docker-compose.override.https.example.yml`), weil MiData nur https-Redirects akzeptiert.
- Hat ein eMatChef-Konto die 2FA aktiv, fragt eMatChef nach dem MiData-Login zusätzlich den eMatChef-Code ab.
