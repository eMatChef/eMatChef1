# 11 Protokoll und Verlauf

Ein gemeinsames Protokoll für alle Bereiche: wer hat wann was gemacht, angezeigt als Verlauf am Objekt, als Protokoll im Department und als «Meine Aktivitäten» im Profil.

## Verantwortung und Grenzen

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) **Historie und Log sind dasselbe.** Jede «History»-, «Event»- oder «Log»-Tabelle, die nur festhält, wer wann was gemacht hat, wird Teil des gemeinsamen Protokolls.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) **Keine Logs** sind Fachdaten, mit denen die App rechnet oder die sie wiederherstellt. Sie bleiben eigene Tabellen und schreiben höchstens zusätzlich einen Protokolleintrag:
  - Bewegungsbuch (`department_grossanlass_charge_movement`, künftig gemeinsam für Department und GA, [07](./07_Material-Bestand-und-Chargen.md))
  - Infoscreen-Versionen (`department_display_layout_revision`)
  - Angriffserkennung (`security_alert_event`, Zähler für das Monitoring)
  - Import-Abgleich (`department_grossanlass_ext_change`)
- `GEPLANT` `department_grossanlass_order_event` trägt den Zustand eines Bauauftrags (letztes Ereignis je `seq`, `GrossanlassOrderAcceptanceService`). Es wird erst ins Protokoll übernommen, wenn der Zustand als Spalte am Bauauftrag steht; Entscheid in Phase 2.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Rückgängig machen aus dem Verlauf gibt es vorerst nicht (später).

## Datenmodell

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) **Namensschema `log_<ebene>_<bereich>`**, Ebenen wie die Rollenpräfixe:
  - `dep`: alles mit Department. Dazu gehören auch Material, Aktivität und Werkstatt im Grossanlass, weil der GA ein Department mit demselben Bestandsmodell ist.
  - `ga`: nur Fachbereiche, die es nur im Grossanlass gibt.
  - `system`: ohne Department (Sicherheit, Mail).
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Eine Tabelle **je Bereich**, nicht je Unterobjekt. Alle `log_*`-Tabellen haben **dieselben Spalten**; ein Service schreibt in alle, eine Komponente zeigt alle an.

| Tabelle | Inhalt | ersetzt | Phase |
| --- | --- | --- | --- |
| `log_dep_material` | Artikel, Charge, Lagerort verschieben, Bestandskorrektur, Inventur, Kontrolle von Kisten und Kombos, Aufteilen, QR-Code erzeugt/gedruckt | `material_history`; geplantes `qr_url_history` (`docs/qr/scan-and-url-history.md`) | 1, `IMPLEMENTIERT` |
| `log_dep_activity` | Aktivität, Status, Positionen, Packen/Ausgabe/Rücknahme (Pack-Moves, `docs/activities/newUI/SPEC.md` §20.2), Schadensmeldung, Fahrzeug | `activity_history`; geplantes `activity_pack_event` | 1 |
| `log_dep_workshop` | Werkstatt-Ticket: Triage, Phasen, Kosten, Abschluss | `workshop_ticket_history` | 1 |
| `log_dep_member` | Mitglieder (Eintritt, Austritt, Rolle), Beitrittsanfragen, Gruppen, Lagerorte, Department-Einstellungen, Kalender, Adressen | `admin_join_request_event`, fachliche Teile von `audit_event` | 1 |
| `log_dep_scan` | Scans (viele Zeilen, Statistik) | geplantes `scan_history` | später |
| `log_ga_task`, `log_ga_tour`, `log_ga_dispatch`, `log_ga_staffing`, `log_ga_order` | GA-Aufgaben, Touren, Disposition, Einsatzplanung, Bauauftrags-Archiv | `…_task_event`, `…_tour_event`, `…_dispatch_event`, `…_staffing_log`, `…_order_archive_log` | 2 |
| `log_system_security` | Login, 2FA, Passkeys, Sitzungen, Konto | Sicherheitsteil von `audit_event` | 1 |
| `log_system_mail` | Mailversand ohne Inhalt | `var/app/mail_send_log.json` | eigenes Issue (Sicherheits-Mails) |

Gemeinsame Spalten (`IMPLEMENTIERT`, `MappedSuperclass` `backend/src/Entity/Log/AbstractLogEntry.php`, ohne Fremdschlüssel, damit der Verlauf das Löschen von Objekt und Benutzer übersteht):

| Spalte | Inhalt |
| --- | --- |
| `id` | ID-Generator, eigenes Präfix je Tabelle, Jahr nach Entstehung ([03](./03_ID-Generator.md)) |
| `occurred_at` | reale Systemzeit in UTC, nie BusinessClock (`docs/grossanlass/business-clock.md`) |
| `actor_user_id`, `actor_kind` | wer; `user`, `system`, `cron`, `import`, `guest` |
| `action` | fester Schlüssel, z. B. `material.created`, `batch.moved`, `member.role_changed` |
| `subject_type`, `subject_id` | Hauptobjekt |
| `related` | JSON `[{type, id}]`: weitere Objekte, bei denen der Eintrag ebenfalls erscheint (z. B. Werkstatt-Ticket → Material und Charge) |
| `organisation_id`, `department_id`, `target_user_id` | Bezug für Sichtbarkeit und Filter (auch in `log_system_mail`) |
| `changes` | `{feld: {old, new}}`, Schwärzung wie `AuditLogger::redact` |
| `note` | Begründung, Kommentar |
| `request_id` | gleiche ID für alle Einträge einer Anfrage |
| `ip_address`, `user_agent` | nur `log_system_security` |

Bereichsübergreifende Ansichten lesen über eine Datenbank-View `log_all` (`UNION ALL`).

## Services, API, Frontend

- `IMPLEMENTIERT` Ein `LogService` (`backend/src/Service/Log/LogService.php`) für alle `log_*`-Tabellen; er setzt Actor, Department, Organisation, Zeit und Request-ID selbst und schwärzt wie `AuditLogger::redact`. Er persistiert nur, der Aufrufer flusht. `GEPLANT` `AuditLogger` schreibt danach über ihn.
- `IMPLEMENTIERT` API `GET /api/log?subject=<typ>:<id>` (`LogController`, Typen `material` und `batch`, neueste zuerst, 50 je Seite, weiter mit `cursor`); ersetzt `GET /api/materials/{id}/history`. Zugriff wie auf das Material selbst: Mitglieder des Departments. `GEPLANT` Abfrage nach Department und eigenen Einträgen, Filter Zeitraum, Aktion, Person.
- `IMPLEMENTIERT` Verlauf einer Charge: Hauptobjekt der Einträge ist das Material, die Charge steht in `related`.
- `IMPLEMENTIERT` Inventur (`material.inventory`, Soll → Gezählt): ein Eintrag je gezählter Position beim Abschluss der Inventur (`InventoryCountService::book`). Zurückgelegtes schreibt `material.misplaced`, Umgelagertes `batch.moved` mit Bezug zur Inventur.
- `IMPLEMENTIERT` Kontrolle von Kisten und Kombos: `material.checked` mit Anlass und Ergebnis, `material.unchecked` bei Rückkehr ohne Kontrolle (`MaterialCheckService`).
- `IMPLEMENTIERT` QR-Code: `material.`/`batch.qr_created` beim Erzeugen (`PublicCodeService`), `material.`/`batch.qr_printed`, wenn ein Eintrag im Druckkorb als gedruckt markiert wird (`PrintTaskController`). Der PDF-Export aller QR-Codes gilt nicht als Druck und schreibt keinen Eintrag.
- `IMPLEMENTIERT` Regal, Fach und Kiste stehen als ID im Eintrag; die API liefert dazu die heutigen Namen (`names`), bei gelöschten Lagerorten bleibt die ID sichtbar.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Die Anzeige folgt dem Tab «History Log» im Material: Liste mit Zeit und Person, Details mit «Erstellt» und Änderungen alt → neu. `IMPLEMENTIERT` als gemeinsame Komponente `frontend/src/components/log/LogHistoryPanel.vue` (Daten über `frontend/src/api/log.ts`), genutzt im Material-Tab und im Dialog «Charge bearbeiten».
- `GEPLANT` Anzeige-Orte: Tab «Verlauf» bei Material, Charge, Aktivität, Werkstatt-Ticket, Mitglied, Gruppe, Lagerort; Seite «Protokoll» im Department (Filter, CSV-Export); Profil «Meine Aktivitäten» (eigene Aktionen, Sicherheit, eigene Mails).

## Invarianten und Sicherheit

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) **Sichtbarkeit nach Rollenhierarchie.** Jeder sieht Einträge nur so weit, wie seine Rolle das Objekt bzw. Department sehen darf: Superadmin alles; Organisation (`org`/`sub`) ihre Departments; Department-Leitung (`dep-mw`/`dep-dc`, im GA `ga-mw`/`ga-cmw`/`ga-dc`) ihr Department; übrige Rollen nur den Verlauf der Objekte, die sie sehen dürfen; jeder User seine eigenen Einträge. Prüfung nur im Backend über die bestehende Berechtigungsmatrix ([01](./01_Benutzer-Rollen-und-Zugriffspruefung.md)), keine eigene Logik.
- Einträge werden nur angehängt, nie geändert.
- Keine Passwörter, Tokens oder Mailinhalte.
- `IMPLEMENTIERT` IP und User-Agent werden nach 90 Tagen geleert (`app:security-activity:purge-context`); das bleibt so für `log_system_security`.

## Umsetzung

- `GEPLANT` **Phase 1 Department**, in dieser Reihenfolge:
  1. Grundlage (Schema, `LogService`, API, Komponente) mit `log_dep_material`: `IMPLEMENTIERT` (Issue #516)
  2. Aktivität und Werkstatt
  3. Mitglieder, Department und Sicherheit
  4. Department-Protokoll und «Meine Aktivitäten»
  5. Doku
- `GEPLANT` **Phase 2 Grossanlass**: `log_ga_*`.
- `GEPLANT` Bestehende Daten werden per Migration übernommen; die alten Tabellen werden danach nicht mehr beschrieben und erst in einem späteren Schritt gelöscht. `IMPLEMENTIERT` für `material_history` (`Version20261226170000`, IDs mit Präfix `mhi` bleiben).

## Offen

- `UNKLAR` Aufbewahrung der Fachprotokolle (heute keine zeitbasierte Löschung, `docs/ARCHITECTURE.md`); `log_system_mail` ist mit 180 Tagen vorgeschlagen.
- `UNKLAR` Bauauftrags-Zustand aus `order_event` (siehe oben), Phase 2.
