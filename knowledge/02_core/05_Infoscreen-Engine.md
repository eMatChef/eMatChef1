# 05 Infoscreen-Engine

Bildschirme, die ohne Anmeldung den Stand eines Departments oder Grossanlasses zeigen: Bildschirm-Verwaltung, Geräte-Kopplung, Layout-Engine mit Editor und Live-Daten. Fachliche Sicht des Grossanlasses: [04_grossanlass/09](../04_grossanlass/09_Infoscreen-und-Displays.md). Aktuelle Seite der Anlagen und Hilfe: Docs-Seite «Infoscreen» (`docs/devices/infoscreen.md`, technisch).

Labels wie in [02_core/README](./README.md): `IMPLEMENTIERT` mit Code-Beleg, `ENTSCHIEDEN` mit Entscheid, `GEPLANT`, `UNKLAR`. Stand: 2026-10-30, nur Ist aus dem Code; Tests nicht in diesem Durchgang ausgeführt.

## Verantwortung und Grenzen

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) **Das Department ist die Basis**: Es gibt **eine** Engine für Bildschirme, Geräte, Layouts und Live-Daten. Der Grossanlass erweitert sie mit eigenen Bausteinen (Widgets, Vorlagen, Live-Daten), er bringt keine zweite Engine mit.
- `IMPLEMENTIERT` Die Engine gehört zu keinem Fachmodul: Sie liest Daten aus bestehenden Diensten und schreibt keine Fachdaten (`Service/Display/DisplayLiveDataService.php`, «keine eigene Geschäftslogik und keine Kopie der Daten»).
- `IMPLEMENTIERT` Die Department-ID kommt ausschliesslich vom Bildschirm (Gerät bzw. Verwalter-Vorschau), nie aus dem Request (`DisplayLiveDataService`, `DisplayMapDataService`).
- Nicht Teil der Engine: der **Leitstand** (interaktive Sicht für die Leitung, `ENTSCHIEDEN` PO 2026-10-27; Ist: nicht vorhanden, siehe 04/09) und der Public-Code-/QR-Mechanismus ([02](./02_Public-Codes-und-QR.md)).

## Ablauf

1. `IMPLEMENTIERT` Ein Verwalter legt einen **Bildschirm** an (`POST /api/departments/{id}/display-screens`). Der Bildschirm hat öffentliche ID, Zugangscode und Einstellungen.
2. `IMPLEMENTIERT` Ein **Gerät** (TV, Browser) wird **ohne Anmeldung** gekoppelt, auf zwei Wegen:
   - QR-Kopplung: Das Gerät auf `display.<host>` ruft `POST /api/public/display-pairing`, zeigt einen QR und einen 4-stelligen Prüfcode (gültig 5 Minuten, `DisplayPairingService`); ein berechtigter Benutzer scannt mit der App, vergleicht den Prüfcode und bestätigt (`/connect-display/:token`, `POST /api/display-pairing/requests/{token}/approve`, oder legt direkt einen neuen Bildschirm an: `POST /api/display-pairing/pairing`). Das Gerät holt die Sitzung per `poll` mit seinem Geheimnis.
   - Manuell: Bildschirm-ID und Zugangscode auf `/display` (`PublicDisplayController::authenticate`).
3. `IMPLEMENTIERT` Das Gerät zeigt den **veröffentlichten** Stand (Layout-Revision oder klassische Ansicht) und aktualisiert Live-Daten und Uhr selbst (`GET /api/public/display-device/session`, `…/data`, `…/live-data`, `…/map-data`). Die manuelle Anmeldung (`/api/public/display/{publicId}`) liefert keine Anzeigedaten: `session` tauscht die Anmelde-Sitzung gegen ein Gerät (`created_via` = migriert, Freigabe höchstens 90 Tage) und setzt dessen Cookie; die Daten holt die Anzeige danach über die Geräte-Endpunkte.
4. `IMPLEMENTIERT` Die **Freigabe** eines Geräts läuft 90 Tage; Verwalter verlängern oder widerrufen sie. 14 und 3 Tage vorher erinnert das System (Inbox und E-Mail, `app:display:expiry-reminders`, Cron; `DisplayDeviceExpiryReminderService`).
5. `IMPLEMENTIERT` Layouts werden im **Editor** (Studio) als Entwurf gestaltet, geprüft, als Vorschau gezeigt und **veröffentlicht**; jede Veröffentlichung ist eine unveränderliche Revision, frühere Revisionen lassen sich wiederherstellen.

## Datenmodell

| Tabelle (Entity) | Inhalt |
| --- | --- |
| `department_display_screen` (`DepartmentDisplayScreen`) | Bildschirm: `department_id`, `name`, `public_id`, Zugangscode als Hash mit Hinweis und `code_version`, `revoked_at`, `last_used_at`; **klassische** Einstellungen `subtitle_text`, `show_activities`, `show_workshop`, `show_statistics`, `activity_types`, `activity_statuses`, `workshop_statuses`; **Layout** `layout_draft` (JSON), `layout_draft_version`, `layout_draft_origin`, `layout_draft_updated_at`, `layout_published_number` |
| `department_display_device` (`DepartmentDisplayDevice`) | Gerät: `screen_id`, `name`, Zugangsdaten nur als Hash (`credential_hash`, `previous_credential_hash`, `credential_rotated_at`), `created_via`, `approval_expires_at`, `approved_at`, `last_contact_at`, `revoked_at`, Merker für die Erinnerungen (`reminder14_for`, `reminder3_for`), `display_profile` (JSON: Format, Auflösung, Abstand, Variante) |
| `department_display_layout_revision` (`DepartmentDisplayLayoutRevision`) | veröffentlichte Revision: `screen_id`, `number`, `layout` (JSON, eingefroren), `published_at`, `published_by_user_id`, `restored_from_number` |
| `department_display_block` (`DepartmentDisplayBlock`) | **eigener Baustein** eines Departments: `name`, `kind`, `content` (JSON, durch denselben Validator wie Layouts), Standardgrösse |
| `display_pairing_request` (`DisplayPairingRequest`) | Kopplungsanfrage: Token und Abfrage-Geheimnis nur als Hash, `user_code`, `status`, `screen_id`, Ablauf (5 Minuten) |

- `IMPLEMENTIERT` Layout-Dokument (Schema Version 1, `Service/Display/Layout/DisplayLayoutValidator.php`): `{ schema_version, default_variant_id, variants[], pages[] }`. Eine Variante hat `id`, `name`, `aspect_ratio` und einen Inhalt; eine Seite ist ein wiederverwendbarer Baustein auf einem **12-Spalten-Raster** mit Elementen (`x`, `y`, `w`, `h`, Inhalt). Inhalt ist ein **Widget**, eine **Gruppe** (Widgets in einer Zone), eine **Seite** (eingebettetes Layout) oder eine **Rotation** (Folge von Inhalten mit Intervall). Seiten werden nur im Dokument referenziert; zyklische Verweise werden abgelehnt.
- `IMPLEMENTIERT` Grenzen: höchstens 48 Zeilen und 48 Spalten (Standard 12 Zeilen), Verschachtelung 6, Varianten 6, Seiten 20, Elemente 40, Rotationsschritte 20, 2000 Knoten, 256 KB JSON, Rotationsintervall 3 bis 3600 Sekunden (Standard 20). Datenmodus je Widget `live` oder `demo` (Standard `live`).
- `IMPLEMENTIERT` Kein HTML und kein JavaScript: Jedes Widget hat ein festes Konfigurations-Schema (`DisplayWidgetRegistry`); unbekannte Felder werden verworfen.

## Dienste

| Dienst (`backend/src/Service/Display/`) | Aufgabe |
| --- | --- |
| `DepartmentDisplayScreenService` | Bildschirme anlegen, Einstellungen, Zugangscode drehen, widerrufen, reaktivieren, endgültig löschen; Rechteprüfung `canManageDepartment` |
| `DepartmentDisplaySessionService` | signierte HttpOnly-Cookie-Sitzung der manuellen Anmeldung mit ID und Code (je Bildschirm eigenes Cookie `EMC_DISPLAY_<id>`, 90 Tage, auf die Screen-API begrenzt); wird beim ersten `session`-Aufruf in ein Gerät überführt |
| `DepartmentDisplayDeviceService` | eigenständige Geräte: Cookie `EMC_DISPLAY_DEVICE` (`{deviceId}.{secret}`, Pfad `/api/public/display-device`), Hash in der Datenbank, Rotation nach 7 Tagen mit Übergangsfrist, Freigabe 90 Tage, online = Kontakt in den letzten 5 Minuten |
| `DisplayPairingService` | QR-Kopplung (Token im QR nur für den bestätigenden Benutzer, Abfrage-Geheimnis bleibt im Gerät) |
| `DisplayRateLimiter` | fester Zeitfenster-Zähler je Schlüssel für die öffentlichen Endpunkte |
| `DepartmentDisplayDataService` | Nutzlast eines Bildschirms: Layout, Uhr, klassische Listen (Aktivitäten, Werkstatt, Statistik) |
| `DisplayLiveDataService` | Live-Daten der GA-Widgets aus bestehenden Diensten und Tabellen |
| `DisplayMapDataService` | Kartendaten und Geländepläne für das Kartenwidget (nur Anzeige, keine Codes) |
| `DisplayClockPayload` | Fachzeit des Departments ([BusinessClock](../../docs/demo/BUSINESS-CLOCK.md)): nur Demo-Departments liefern ihre simulierte Zeit |
| `Layout/DisplayLayoutService` | Entwurf, Prüfen, Vorschau, Veröffentlichen, Revisionen, Wiederherstellen; Katalog für den Editor |
| `Layout/DisplayWidgetRegistry`, `DisplayLayoutTemplateCatalog`, `DisplayBlockCatalog`, `DisplayBlockService` | Widgets, offizielle Vorlagen und Bausteine (im Code) sowie eigene Bausteine (Datenbank) |
| `Layout/DisplayDeviceProfileService` | Bildschirmprofil: Variantenwahl nach Seitenverhältnis, Schriftskalierung nach Auflösung und Abstand |

## API

| Gruppe | Pfade | Zugriff |
| --- | --- | --- |
| Verwaltung | `/api/departments/{id}/display-screens` (Liste, anlegen, ändern, löschen, `rotate-code`, `revoke`, `reactivate`, `preview-data`, `live-data`, `map-data`), `/display-devices` (Liste, ändern, `extend`, `revoke`, löschen), `/display-blocks`, `/display-layout/catalog`, `/display-screens/{id}/layout` (`state`, `initialize`, `draft`, `validate`, `publish`, `revisions`, `restore`) | angemeldet; `DISPLAYS_MANAGE` |
| Kopplung (App) | `/api/display-pairing/requests/{token}` (lesen, `approve`), `/api/display-pairing/pairing`, `/screens` | angemeldet; `DISPLAYS_MANAGE` |
| Öffentlich | `/api/public/display/{publicId}` (`lookup`, `authenticate`, `session`, `logout`: manuelle Anmeldung), `/api/public/display-device` (`session`, `data`, `live-data`, `map-data`, `map-image/{mapId}`, `logout`: Anzeigedaten des gekoppelten Geräts), `/api/public/display-pairing` (anlegen, `{requestId}/poll`) | ohne Benutzer-Login; Cookie bzw. Geheimnis; Rate-Limit |

- `IMPLEMENTIERT` `DISPLAYS_MANAGE`: `dep-mw` und `dep-dc` im Department, `ga-mw` und `ga-dc` im Grossanlass, **nicht** der Admin-Zusatz (`DepartmentPermissionMatrix`); der Superadmin darf immer (`DepartmentDisplayScreenService::canManageDepartment`).
- `IMPLEMENTIERT` Rate-Limits (`DisplayRateLimiter`): Geräte-Fehlversuche 60 je 10 Minuten und IP, Kopplung anlegen 20 je 10 Minuten, Kopplungs-Abfrage mit falschem Geheimnis 20 je 15 Minuten, manuelle Anmeldung (PIN) 12 Versuche je 15 Minuten. Antworten mit `Cache-Control: no-store, private`.

## Frontend

- `IMPLEMENTIERT` Verwaltung: `views/settings/MyDepartmentDisplayScreensView.vue` (Route `…/settings/my-department/display-screens`, nicht für Basismitglieder; im Grossanlass zusätzlich `…/ga/displays`), Komponenten in `components/display/` (`DisplayDeviceList`, `DisplayPairDialog`, `DisplayScreenCreateDialog`, `DisplayDeviceProfileDialog`).
- `IMPLEMENTIERT` Editor/Studio: `views/settings/DisplayLayoutEditorView.vue` (Routen `…/ga/displays/:screenId/layout`, Entwicklungsansicht `/dev/display-template/:templateId`) mit `components/display/layout/` (`studio/` Bibliothek, Leinwand, Seitenleiste, Werkzeugleiste; `editor/` Inspektor, Start-Auswahl; Datenmodell `layoutModel.ts`, `studioModel.ts`, Verlauf `useStudioHistory.ts`).
- `IMPLEMENTIERT` Anzeige: `views/DepartmentDisplayView.vue` für `/display/:publicId`, `/display/device` und die Vorschau `/display-preview/:departmentId/:screenId`; Einstieg `views/DisplayEntryView.vue` (`/display`), TV-Startseite `DisplayHomeView.vue` (`/display/connect`, zeigt den Kopplungs-QR), Bestätigung `DisplayPairConfirmView.vue`. Renderer: `DisplayLayoutRenderer.vue` mit Raster, Rotation und den Widget-Komponenten (`widgets/`). Host-Erkennung `utils/displayHost.ts` (`display.`-Host).

## Verwendung im Department (Basis)

- `IMPLEMENTIERT` Ein Bildschirm im **normalen Department** zeigt die **klassische Ansicht** (`DepartmentDisplayDataService`): Untertitel, Aktivitäten (gefiltert nach Typ und Status), Werkstatt-Tickets (nach Status) und Statistik, je nach Schalter am Bildschirm. Gerätekopplung, Freigabe, Rate-Limits, Fachzeit und Erinnerungen gelten für alle Departments gleich.
- `IMPLEMENTIERT` (2026-10-30, ungeprüft durch PO) Die Layout-Engine ist auch für das **normale Department** freigeschaltet (`ENABLED_CONTEXTS` enthält `department`): derselbe Editor (Route `…/dep/settings/my-department/display-screens/:screenId/layout`), Kopplung und Gerätefreigabe wie im Grossanlass, im Katalog nur allgemeine und Department-Bausteine (`dep_activities`, `dep_workshop`, `dep_statistics`, Daten aus der Bildschirm-Payload). **Ohne veröffentlichte Revision bleibt die klassische Ansicht** (die Payload liefert dann `layout: null`); bestehende Bildschirme ändern sich nicht. Tests: `DisplayLayoutIntegrationTest::testNormalDepartmentHasLayoutsButKeepsTheClassicViewWithoutOne`, `DepartmentWidget.spec.ts`. Vorlagen im Department: `blank`, `dep_classic` (klassische Ansicht, aus den Schaltern des Bildschirms erzeugt: Statistik oben, Aktivitäten und Werkstatt nebeneinander; im Anlegen-Dialog vorgewählt), `dep_activities`, `dep_workshop`. Offen: Playwright angemeldet.
- Früherer Stand (überholt): Die Layout-Engine war nur für den Grossanlass freigeschaltet: `DisplayLayoutService::ENABLED_CONTEXTS` enthält nur `grossanlass`; für ein normales Department liefert der Katalog keine Widgets und die Layout-Endpunkte antworten 409 `layout_not_available` («Layouts sind für dieses Department noch nicht verfügbar»). Die Registry kennt den Kontext `department` bereits (allgemeine Widgets und die Vorlage `blank` gelten für beide Kontexte).
- `ENTSCHIEDEN` Entscheid PO 2026-10-30 (Department als Basis): Die Layout-Engine ist für das normale Department freigeschaltet (siehe oben), die klassischen Einstellungen (Aktivitäten, Werkstatt, Statistik) werden als Widgets des Kontexts `department` abgebildet. Umfang und Reihenfolge sind noch nicht geplant (`UNKLAR`).

## Erweiterung im Grossanlass

- `IMPLEMENTIERT` **Allgemeine Widgets** (beide Kontexte): `header`, `text`, `clock`, `image`, `notice`, `divider`, `kpi`, `list`, `progress`.
- `IMPLEMENTIERT` **GA-Widgets** (Kontext `grossanlass`, Datenquelle Live oder Demo je Widget): `ga_material_overview`, `ga_pack_progress`, `ga_missing_material`, `ga_goods_receipt`, `ga_transport_overview`, `ga_dispatch_tours`, `ga_overview`, `ga_projects`, `ga_tasks`, `ga_helpers`, `ga_site_map`, `ga_activity_feed`, `ga_warnings`. Alle GA-Widgets lassen sich nach Ressort, Bereich und Projekt filtern (Felder `filter_ressort`, `filter_bereich`, …).
- `IMPLEMENTIERT` **Offizielle Vorlagen** im Code (`DisplayLayoutTemplateCatalog`, Kopie in den Entwurf, nie ein Verweis): `blank` (beide Kontexte), `ga_materiallager`, `ga_baubuero`, `ga_projekt`, `ga_disposition`. **Offizielle Bausteine** (`DisplayBlockCatalog`): Gruppen (`group_material_status`, `group_material_gaps`, `group_logistics_status`, `group_project_site`, `group_activity_alerts`) und Bereiche (`region_materiallager`, `region_disposition`, `region_baubuero`, `region_holzbau`, `region_activity`). **Eigene Bausteine** je Department in `department_display_block`.
- `IMPLEMENTIERT` Live-Daten (`DisplayLiveDataService::forScreen`): nur für Grossanlass-Departments (sonst `state: unavailable`); liefert Gruppen, Material, Logistik, Aufgaben, Projekte und Ereignisse als Anzeigefelder, ohne Rechte-Flags, Codes oder E-Mail-Adressen; fehlende Daten sind leere Listen, Zeitbezüge («überfällig», «dringend» 24 Stunden) nutzen die BusinessClock.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Neue GA-Bausteine **Helferdesk** (Schichtplan mit offenen Plätzen) und **Tagesplan** (Aufträge und Fahrten des Tages) sind `IMPLEMENTIERT` (`ga_helperdesk`, `ga_day_plan`). Wetter bleibt offen (externe Quelle).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Schalter **öffentlich oder backstage** am Bildschirm; bei öffentlich werden Personennamen ausgeblendet. `IMPLEMENTIERT` (`audience` im Layout). Zugriffsschutz: `UNKLAR`, später.
- `IMPLEMENTIERT` (2026-12-26) Die Beispielseiten mit Mock-Daten (`/{departmentId}/ga/displays/demo`, `/display-demo/:screenId`) sind entfernt, weil die Demo-Seeds Infoscreens dieser Art enthalten (Entscheid PO 2026-10-30).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Der Editor bleibt und wird verbessert: «Demo live» darf das Layout nicht verändern, das Raster wird überarbeitet. `IMPLEMENTIERT`, Sichtprüfung durch den PO offen (Details: [04/09](../04_grossanlass/09_Infoscreen-und-Displays.md)).

## Datenflüsse und Abhängigkeiten

- Eingang (nur lesend): Aufträge und aufgabenbezogene Daten (04/03), Material und Pack (04/06, 04/07), Transporte und Touren (04/08), Helfer (Helferpool), Orte und Pläne ([02_core/04](./04_Karte-und-Adressen.md)), Aktivitäten und Werkstatt (Department).
- Fachzeit: `DisplayClockPayload` → [BusinessClock](../../docs/demo/BUSINESS-CLOCK.md); nur Demo-Departments liefern simulierte Zeit.
- Ausgang: nur Anzeige. Die Erinnerungen vor Ablauf der Freigabe gehen in die Inbox und per E-Mail an die Verwalter.

## Invarianten und Sicherheit

- `IMPLEMENTIERT` Geheimnisse (Zugangscode, Geräte-Credential, Kopplungs-Token, Abfrage-Geheimnis) liegen nur als SHA-256-Hash in der Datenbank; das Gerät hält sein Credential in einem hostgebundenen HttpOnly-Cookie, das **rotiert**. Ohne gültige Freigabe (90 Tage) werden keine Anzeigedaten ausgeliefert, die Identität bleibt für die Wiederfreigabe bestehen.
- `IMPLEMENTIERT` Der Entwurf eines Layouts wird **nie** an Geräte ausgeliefert; Geräte sehen nur die aktive Revision. Revisionen sind unveränderlich; Entwurf und Veröffentlichung prüfen `expectedVersion` gegen gleichzeitige Änderung.
- `IMPLEMENTIERT` Der Zugriff auf Bildschirm, Gerät und Baustein wird immer gegen das Department des Pfads und die Berechtigung `DISPLAYS_MANAGE` geprüft; öffentliche Endpunkte liefern nur Anzeigefelder.
- `UNKLAR` Namen auf Bildschirmen: heute stehen Personennamen in den Live-Daten (intern gehängte Bildschirme); die Regel «öffentlich blendet Namen aus» ist entschieden, aber nicht umgesetzt.

## Seeds (Plan)

- `GEPLANT` Der Seed-Katalog (`backend/data/seeds/dev-demo/organisations.json`) kennt noch keine Infoscreens. Geplant ist je Szenario ein fester Bildschirm in der Art der GA-Beispiele (Gesamt, Logistik, Material, Projekt, Feed) als Zeitleisten-Schritt: Bildschirm anlegen, Layout aus einer offiziellen Vorlage übernehmen, veröffentlichen, ein Demo-Gerät mit fester Freigabe. Danach ersetzen die Seed-Bildschirme die Mock-Seite. Reihenfolge und Zeitpunkte: [06_development/08](../06_development/08_Entwurf-Seeds-und-Zeitleiste.md).

## Tests

Nicht in diesem Durchgang ausgeführt. Vorhanden: `tests/Integration/DisplayLayoutIntegrationTest.php`, `DisplayStudioIntegrationTest.php`, `DisplayPairingIntegrationTest.php`, `DepartmentDisplayDeviceIntegrationTest.php`, `DisplayDeviceReminderAndMigrationIntegrationTest.php`, `DisplayMapDataIntegrationTest.php`; Playwright-Specs `frontend/e2e/display-*.spec.ts` (laufen nur mit gesetzter Umgebung).
