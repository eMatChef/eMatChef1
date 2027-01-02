# 11 Protokoll und Verlauf

Ein gemeinsames Protokoll für alle Bereiche: wer hat wann was gemacht, angezeigt als Verlauf am Objekt, als Protokoll im Department und als «Meine Aktivitäten» im Profil.

## Verantwortung und Grenzen

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) **Historie und Log sind dasselbe.** Jede «History»-, «Event»- oder «Log»-Tabelle, die nur festhält, wer wann was gemacht hat, wird Teil des gemeinsamen Protokolls.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) **Keine Logs** sind Fachdaten, mit denen die App rechnet oder die sie wiederherstellt. Sie bleiben eigene Tabellen und schreiben höchstens zusätzlich einen Protokolleintrag:
  - Bewegungsbuch (`department_grossanlass_charge_movement`, künftig gemeinsam für Department und GA, [07](./07_Material-Bestand-und-Chargen.md))
  - Infoscreen-Versionen (`department_display_layout_revision`)
  - Angriffserkennung (`security_alert_event`, Zähler für das Monitoring)
  - Import-Abgleich (`department_grossanlass_ext_change`)
  - Kistencheck-Stand (`activity_history`, nur noch Aktion `pack_crate_check`): die Packliste rechnet daraus, der Stand wird mit der Position entfernt; zusätzlich ein Eintrag `activity.pack_crate_check`
  - Anfragen an den Support (`admin_join_request_event`): die Warteschlange erkennt daran vom System erstellte Anfragen, der MiData-Abgleich liest die Nutzdaten; zusätzlich ein Eintrag `admin_join_request.*`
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
| `log_dep_activity` | Aktivität, Status, Positionen, Packen/Ausgabe/Rücknahme (Pack-Moves, `docs/activities/newUI/SPEC.md` §20.2), Schadensmeldung, Fahrzeug | `activity_history` (ohne Kistencheck-Stand); geplantes `activity_pack_event` | 1, `IMPLEMENTIERT` |
| `log_dep_workshop` | Werkstatt-Ticket: Triage, Phasen, Kosten, Abschluss | `workshop_ticket_history` | 1, `IMPLEMENTIERT` |
| `log_dep_member` | Mitglieder (Eintritt, Austritt, Rolle), Beitrittsanfragen, Gruppen, Lagerorte, Department-Einstellungen, Kalender, Adressen | fachliche Teile von `audit_event`; zusätzlich zu `admin_join_request_event` | 1, `IMPLEMENTIERT` |
| `log_dep_scan` | Scans (viele Zeilen, Statistik) | geplantes `scan_history` | später |
| `log_ga_task`, `log_ga_tour`, `log_ga_dispatch`, `log_ga_staffing`, `log_ga_order` | GA-Aufgaben, Touren, Disposition, Einsatzplanung, Bauauftrags-Archiv | `…_task_event`, `…_tour_event`, `…_dispatch_event`, `…_staffing_log`, `…_order_archive_log` | 2 |
| `log_system_security` | Login, 2FA, Passkeys, Sitzungen, Konto | Sicherheitsteil von `audit_event` | 1, `IMPLEMENTIERT` |
| `log_system_mail` | Mailversand ohne Inhalt | `var/app/mail_send_log.json` | eigenes Issue (Sicherheits-Mails) |

Gemeinsame Spalten (`IMPLEMENTIERT`, `MappedSuperclass` `backend/src/Entity/Log/AbstractLogEntry.php`, ohne Fremdschlüssel, damit der Verlauf das Löschen von Objekt und Benutzer übersteht):

| Spalte | Inhalt |
| --- | --- |
| `id` | ID-Generator, eigenes Präfix je Tabelle, Jahr nach Entstehung ([03](./03_ID-Generator.md)) |
| `occurred_at` | reale Systemzeit in UTC, nie BusinessClock (`docs/grossanlass/business-clock.md`) |
| `actor_user_id`, `actor_kind` | wer; `user`, `system`, `cron`, `import`, `guest`, `label_service` |
| `action` | fester Schlüssel, z. B. `material.created`, `batch.moved`, `member.role_changed` |
| `subject_type`, `subject_id` | Hauptobjekt |
| `related` | JSON `[{type, id}]`: weitere Objekte, bei denen der Eintrag ebenfalls erscheint (z. B. Werkstatt-Ticket → Material und Charge) |
| `organisation_id`, `department_id`, `target_user_id` | Bezug für Sichtbarkeit und Filter (auch in `log_system_mail`) |
| `changes` | `{feld: {old, new}}`, Schwärzung wie `AuditLogger::redact` |
| `note` | Begründung, Kommentar |
| `request_id` | gleiche ID für alle Einträge einer Anfrage |
| `ip_address`, `user_agent` | nur `log_system_security` |

`IMPLEMENTIERT` Bereichsübergreifende Ansichten lesen über die Datenbank-View `log_all` (`UNION ALL`, `Version20270102200000`, Spalte `area`; `LogService::overview`). `log_dep_scan` gehört nicht hinein. Ändert eine Migration den Typ einer Spalte der `log_*`-Tabellen, muss sie die View vorher löschen und neu anlegen. `IMPLEMENTIERT` Der Verlauf eines Objekts verbindet nur die Tabellen, die es betreffen können (`LogService::SUBJECT_TABLES`).

## Services, API, Frontend

- `IMPLEMENTIERT` Ein `LogService` (`backend/src/Service/Log/LogService.php`) für alle `log_*`-Tabellen; er setzt Actor, Department, Organisation, Zeit und Request-ID selbst und schwärzt wie `AuditLogger::redact`. Er persistiert nur, der Aufrufer flusht. `IMPLEMENTIERT` Der `AuditLogger` schreibt über ihn: Mitgliedschaft und Department-Lebenszyklus nach `log_dep_member` (`member.*`, `department.*`), alles andere nach `log_system_security`.
- `IMPLEMENTIERT` API `GET /api/log?subject=<typ>:<id>` (`LogController`, Typen `material`, `batch`, `activity`, `workshop_ticket`, `group`, `rack`, `address` und `member:<user>:<department>`, neueste zuerst, 50 je Seite, weiter mit `cursor`, `action` filtert nach Anfang der Aktion); ersetzt die `…/history`-Endpunkte von Material und Werkstatt-Ticket. `GET /api/activities/{id}/history` liefert nur noch Kistenchecks für die Packliste. Zugriff wie auf das Objekt selbst: Material, Charge und Ticket für Mitglieder des Departments, Aktivität nach `ActivityAccessService::canUserViewActivity`; Mitglied für die Person selbst und mit `members.manage`; Gruppe mit `groups.view_all`/`groups.manage_all` und für ihre Mitglieder; Regal für Mitglieder des Departments; Adresse mit `addresses.manage`, Lagerort auch mit `material.manage`.
- `IMPLEMENTIERT` Verlauf einer Charge: Hauptobjekt der Einträge ist das Material, die Charge steht in `related`.
- `IMPLEMENTIERT` Einträge aus Aktivität und Werkstatt erscheinen über `related` auch bei Material und Charge. `LogService` liest die IDs aus den Änderungen; bei einer Kisten-Buchung kommen Kiste und Inhalt dazu. Am Material sieht Einträge einer Aktivität nur, wer die Aktivität sehen darf.
- `IMPLEMENTIERT` Kombos: Die Reparatur eines Teils erscheint auch bei der Kombo, die Reparatur der Kombo auch bei ihren Teilen. Massgebend ist die Stückliste beim Eintrag; ist eine bestimmte Charge verbaut, zählt nur diese. Teile aus Optionen und selbst mitgebrachte Teile zählen nicht.
- `IMPLEMENTIERT` Ein Werkstatt-Abschluss schreibt genau einen Eintrag (`workshop.completed`) statt zusätzlicher Einträge am Hauptmaterial und an den Ersatzteilen.
- `IMPLEMENTIERT` Pack-Buchungen derselben Person im selben Schritt innert 2 Minuten zeigt die Oberfläche als eine Zeile; gespeichert bleibt jede Buchung.
- `IMPLEMENTIERT` Inventur (`material.inventory`, Soll → Gezählt): ein Eintrag je gezählter Position beim Abschluss der Inventur (`InventoryCountService::book`). Zurückgelegtes schreibt `material.misplaced`, Umgelagertes `batch.moved` mit Bezug zur Inventur.
- `IMPLEMENTIERT` Kontrolle von Kisten und Kombos: `material.checked` mit Anlass und Ergebnis, `material.unchecked` bei Rückkehr ohne Kontrolle (`MaterialCheckService`).
- `IMPLEMENTIERT` QR-Code: `material.`/`batch.qr_created` beim Erzeugen (`PublicCodeService`), `material.`/`batch.qr_printed`, wenn ein Eintrag im Druckkorb als gedruckt markiert wird (`PrintTaskController`), `batch.qr_assigned`, wenn ein vorgedrucktes Etikett zugeordnet wird (`PublicCodeBlockService`). Der PDF-Export aller QR-Codes gilt nicht als Druck und schreibt keinen Eintrag.
- `IMPLEMENTIERT` Etiketten (`LabelLog`): `batch.label_ordered`, `batch.label_delivered`, `batch.label_cancelled` mit Bestellnummer, Vorlage und Anzahl, `batch.label_origin` bei Änderung von Hand (vorher → nachher). Ein Eintrag je Vorgang und Material mit allen Chargen in `labels` und `related`; trägt die Kiste einer Kombo das Etikett, erscheint er auch bei der Kombo. Warenkorb, Anschauen und Scannen schreiben nichts. Storniert der Etikettenservice, steht `actor_kind` `label_service` ohne Person. Die API liefert Seriennummer oder Bezeichnung der Chargen unter `names['batch:<id>']`.
- `IMPLEMENTIERT` Gruppen, Lagerorte (Regal, Fach), Adressen, Kalender, Einstellungen, Department-Stammdaten und Beitrittsanfragen protokolliert ein Doctrine-Listener (`EventListener/DepartmentLogListener`, `onFlush`), egal welcher Weg sie ändert; direktes SQL sieht er nicht. Er schreibt nur in einer HTTP-Anfrage, nicht bei Seeds und Befehlen, und nie für die Onboarding-Sandbox. Eine reine Umsortierung ist kein Eintrag.
- `IMPLEMENTIERT` Kontaktdaten einer Adresse (Kontaktperson, E-Mail, Telefon, Zusatzinformationen) und alle Felder einer Benutzeradresse stehen nur als «geändert» im Eintrag, nie mit Wert; ebenso Einstellungen ausserhalb der freigegebenen Präfixe, z. B. der Beitrittscode.
- `IMPLEMENTIERT` Der Verlauf eines Mitglieds zeigt nur Einträge des angefragten Departments, auch den Wechsel in Gruppen; der Verlauf eines Regals auch seine Fächer, der eines Lagerorts auch Regale und Fächer. Gelöschte Regale und Fächer bleiben dort sichtbar.
- `IMPLEMENTIERT` Das Sicherheitsprotokoll im Profil (`SecurityActivityService`) liest `log_system_security` und die Mitgliedschaften aus `log_dep_member`; Mitgliedschaften tragen keine IP und keinen Browser mehr.
- `IMPLEMENTIERT` Lagerort, Person, Gruppe, Adresse und Firma stehen als ID im Eintrag; die API liefert dazu die heutigen Namen (`names`), bei Gelöschtem bleibt die ID sichtbar.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Die Anzeige folgt dem Tab «History Log» im Material: Liste mit Zeit und Person, Details mit «Erstellt» und Änderungen alt → neu. `IMPLEMENTIERT` als gemeinsame Komponente `frontend/src/components/log/LogHistoryPanel.vue` (Daten über `frontend/src/api/log.ts`), genutzt im Material-Tab, im Dialog «Charge bearbeiten» in den Tabs «Verlauf» von Aktivität und Werkstatt-Ticket, als Abschnitt «Verlauf» in den Dialogen von Mitglied und Gruppe sowie über die Uhr-Schaltfläche bei Lagerort und Regal.
- `IMPLEMENTIERT` Seite «Protokoll» in den Einstellungen des Departments und des Grossanlasses (`GET /api/log/department/{id}`): Filter nach Bereich, Aktion, Person und Zeitraum (Tage in Schweizer Zeit), CSV-Export der gefilterten Einträge im Browser (höchstens die neuesten 5000). Zugriff über `DepartmentAccessGuard::denyManage`: Leitung (`department.manage`) und Verwaltungszuständige im Scope. Eine Seite über mehrere Departments gibt es nicht.
- `IMPLEMENTIERT` Im Protokoll des Departments fehlen: Sicherheitsereignisse, persönliche Mails (`security.*`, `auth.*`) und die Arbeitsschritte des Etikettenservice mit Namen seiner Mitarbeitenden (Bestellung und Lieferung stehen als `batch.label_*` am Material).
- `IMPLEMENTIERT` Profil «Meine Aktivitäten» (`GET /api/log/me`): eigene Aktionen in allen Departments, Ereignisse zum eigenen Konto und eigene Mails. Sicherheitsereignisse erscheinen dort ohne Rohdaten; Gerät und IP zeigt nur das Sicherheitsprotokoll.

## Invarianten und Sicherheit

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) **Sichtbarkeit nach Rollenhierarchie.** Jeder sieht Einträge nur so weit, wie seine Rolle das Objekt bzw. Department sehen darf: Superadmin alles; Organisation (`org`/`sub`) ihre Departments; Department-Leitung (`dep-mw`/`dep-dc`, im GA `ga-mw`/`ga-cmw`/`ga-dc`) ihr Department; übrige Rollen nur den Verlauf der Objekte, die sie sehen dürfen; jeder User seine eigenen Einträge. Prüfung nur im Backend über die bestehende Berechtigungsmatrix ([01](./01_Benutzer-Rollen-und-Zugriffspruefung.md)), keine eigene Logik.
- Einträge werden nur angehängt, nie geändert.
- Keine Passwörter, Tokens oder Mailinhalte.
- `IMPLEMENTIERT` IP und User-Agent werden nach 90 Tagen geleert (`app:security-activity:purge-context`); auch in den alten Zeilen von `audit_event`.

## Umsetzung

- `GEPLANT` **Phase 1 Department**, in dieser Reihenfolge:
  1. Grundlage (Schema, `LogService`, API, Komponente) mit `log_dep_material`: `IMPLEMENTIERT` (Issue #516)
  2. Aktivität und Werkstatt: `IMPLEMENTIERT` (Issue #517)
  3. Mitglieder, Department und Sicherheit: `IMPLEMENTIERT` (Issue #518)
  4. Department-Protokoll und «Meine Aktivitäten»: `IMPLEMENTIERT` (Issue #519)
  5. Doku
- `GEPLANT` **Phase 2 Grossanlass**: `log_ga_*`.
- `GEPLANT` Bestehende Daten werden per Migration übernommen; die alten Tabellen werden danach nicht mehr beschrieben und erst in einem späteren Schritt gelöscht. `IMPLEMENTIERT` für `material_history` (`Version20261226170000`), `activity_history` und `workshop_ticket_history` (`Version20261226180000`), `audit_event` und `admin_join_request_event` (`Version20270101100000`); die IDs der alten Einträge bleiben. Passt ihr Kürzel nicht zum Präfix-Register der neuen Tabelle, tauscht die Migration nur das Kürzel (`sae`/`oae` → `olg` bzw. `slg`), sonst meldet `app:integrity:check` sie.

## Offen

- `UNKLAR` Aufbewahrung der Fachprotokolle (heute keine zeitbasierte Löschung, `docs/ARCHITECTURE.md`); `log_system_mail` ist mit 180 Tagen vorgeschlagen.
- `UNKLAR` Bauauftrags-Zustand aus `order_event` (siehe oben), Phase 2.
