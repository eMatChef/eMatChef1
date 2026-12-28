# 05 Materialbedarf und Beschaffung

Vom Materialwunsch zur gedeckten Bedarfsposition: Bündelung, Anfragen bei Partnern, Offerten, Zusagen (Chargen), Bestellungen, Kosten und Budget. Wünsche entstehen in [02](./02_Planung-und-Fragerunden.md#wünsche) und an Aufträgen ([03](./03_Aufgaben-Auftraege-Bauprojekt.md)); Eingang der Ware: 06 (folgt); Fahrzeugwünsche und Abholfahrten: [08](./08_Transporte-und-Disposition.md).

## Zielbild

- `IMPLEMENTIERT` (Konzept `docs/grossanlass/materialfluss.md` §1) Herkunft, Eigentum und Standort werden getrennt geführt; Mengen werden mengenbasiert mit Teilmengen dokumentiert; bestehende Strukturen (Charge, Einsatz, Pack, Gast-Freigabe) werden erweitert, keine zweite Bestands- oder Beschaffungswelt.
- `IMPLEMENTIERT` (Konzept `docs/grossanlass/20260823_New_concept.md` §3, §10) Beschaffung ist eine Partneranfrage, keine klassische Ausschreibung: mehrere Partner anfragen, Zusagen zuteilen («fünf anfragen, zwei nehmen»), auch Teilmengen von verschiedenen Quellen.
- `IMPLEMENTIERT` (Konzept `materialfluss.md` §2) Es gibt keinen eigenen GA-Artikelstamm: Der GA-Bestand besteht aus Chargen (`department_grossanlass_commitment`); ein «Artikel» ist nur eine Gruppierung von Chargen im Frontend (`commitmentStemKey`). Zielbild: ein Bestandsmodell für Department und GA (`ENTSCHIEDEN`, Entscheid PO 2026-10-26, [02_core/07](../02_core/07_Material-Bestand-und-Chargen.md)); die Chargen gehen darin auf.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Die Material-Stammdaten des Departments werden im Grossanlass wiederverwendet (Widerspruch zwischen `README.md` §10 und `UI-MOCKUP-ABGLEICH.md` §7 damit zugunsten der Wiederverwendung gelöst); Umsetzung offen.
- `GEPLANT` (Konzept `materialfluss.md` §4.1, §4.4, nicht bestätigt) Priorität am Wunsch, GA-Ort statt Freitext-Ort, Eigenbestand als Teilmenge statt Ja/Nein, angebotene Menge an der Offerte, Rückgabepflicht an der Charge statt nur an der Offerte.
- `GEPLANT` (Konzept `materialfluss.md` §5, nicht bestätigt) Abholung bei der Firma als vollständiger Inbound-Fahrauftrag (externer Ursprung, Richtung, Ankunft = Wareneingang) im bestehenden Einsatz-/Pack-/Fahrt-Mechanismus.
- `GEPLANT` (Konzept `20260823_New_concept.md` §16, nicht bestätigt) Erinnerung «Nachfassen» nach n Tagen ohne Antwort, Sperre «nicht kontaktieren», Erkennung doppelter Firmen beim Import, Abschlussmail «anderweitig gedeckt», Übergabeprotokoll, Löschen von Prospects nach dem Anlass, FR/IT-Vorlagen.

## Fachlicher Ablauf

### Beteiligte

| Beteiligte | Rolle im Ablauf | Beleg |
| --- | --- | --- |
| Ressorts / Bauprojekte | melden Bedarf (Wunsch), beschaffen selbst bei `self_organized` / Zuständigkeit `department` | [02](./02_Planung-und-Fragerunden.md), `procurement_responsibility` |
| Gruppenmitglieder mit `can_procure`, Leitung eines Zweigs | beschaffen innerhalb ihres Ressort-Zweigs | `GrossanlassAccessService::resolveProcurementGroupScope`, `canProcureInGroup` |
| Wer in einer Gruppe beschaffen darf (`canProcureInGroup`) | setzt und entfernt dort `can_procure` bei anderen Mitgliedern, nichts anderes (Entscheid PO, 2026-12-21); Rolle, Primär-Flag, Hinzufügen und Entfernen bleiben bei `canManageGroupMembers`. Oberfläche: «Mein Ressort» → «Beschaffungsrecht weitergeben» (ohne sich selbst); `mw`/`cmw`/`dc` im Ressort-Tab | `GrossanlassGroupService::updateMember`, `GrossanlassProcurementRightPanel.vue` |
| Materialchef, Co-Materialchef (`mw`, `cmw`) | zentrale Beschaffung: bündeln, anfragen, Offerten wählen, Zusagen nehmen, bestellen, Budget | `canManageProcurement`, `canTakeInquiry` |
| Nur Materialchef (`mw`) | Anfrage-Entwürfe (Welle) erzeugen, senden, Gmail verbinden | `canCreateMailDrafts`, `canSendMail`, `canConnectGmail` |
| Kommunikation, Sponsoring (`komm`, `spon`) | arbeiten im Postfach (Antworten lesen, präzisieren, nachfassen), nehmen keine Zusagen | `canWorkMailbox` |
| OK-Leitung (`dc`), Bereichsleitung (`bl`) | sehen Anlass- bzw. Materialübersicht | `canSeeAnlassOverview`, `canSeeMaterialUebersicht` |

### Ablauf

1. **Auslöser:** Ein Materialwunsch ist eingereicht und als zentrale Beschaffung markiert (`procurement_responsibility = central`); Firmenvorschläge und freie Ideen kommen über die Sammelstelle.
2. **Bündeln:** Wünsche werden zu einer Bedarfsposition (`activity_grossanlass_procurement_line`) zusammengefasst oder einer bestehenden hinzugefügt; das System schlägt ähnliche Positionen vor (`GrossanlassProcurementLineMatcher`, deterministisch).
3. **Anfragen:** Partner werden angefragt (Einzelanfrage, CSV-Import, aus Firmenvorschlägen, Web-Suche); Entwürfe gehen als Welle über Gmail, Antworten werden Threads/Anfragen zugeordnet oder landen als «nicht zugeordnet».
4. **Offerten und Zusagen:** Offerten werden erfasst (auch aus PDF), eine Offerte wird gewählt; Leihen/Spenden/Eigenbestand werden als Zusage (Charge) mit Herkunft erfasst.
5. **Bestellen:** Kauf über eine oder mehrere Bestellungen je Position (Offerte oder telefonische Absprache); jede Bestellung erzeugt genau eine Kauf-Charge.
6. **Kosten und Budget:** Kosten entstehen im Ledger (`department_grossanlass_cost`) aus Zusagen, Bestellungen und manuellen Einträgen; Rahmen je Zahler und Budgetbereich.
7. **Übergabe an den Wareneingang:** Chargen tragen erwartete Menge, Liefer-/Abholart und Termine; der Eingang wird in 06 mengenbasiert gebucht.

**Ergebnisse:** Bedarfspositionen mit Deckung und offener Menge, Anfragen mit Verlauf, Chargen je Quelle, Bestellungen, Kostenzeilen.

**Übergaben:** aus 02/03 (Wünsche, Material am Auftrag) → zu 06 (erwartete Chargen), zu 08 (Fahrzeugwünsche über Beschaffungslinie, Abhol-/Liefer-Einsätze), zu 09/11 (Übersichten).

### Statusübergänge

| Objekt | Status | Übergang (Code) |
| --- | --- | --- |
| Bedarfsposition | `bedarf` → `offerte_eingeholt` → `budgetiert` → `bestellt` → `teilweise_erhalten` → `erhalten` | Offerte erfasst bzw. gewählt (`GrossanlassProcurementService`); ab `bestellt` abgeleitet aus Bestellungen und Eingängen (`GrossanlassChargeMovementService`, um Zeile 517–540); ohne Bestellung fällt der Status auf `budgetiert`/`offerte_eingeholt`/`bedarf` zurück |
| Anfrage | `entwurf`, `gesendet`, `antwort`, `zusage`, `absage`, `vorschlag` | `DepartmentGrossanlassInquiry` |
| Bestellung | `confirmed`, `cancelled` (Storno mit Grund) | `ActivityGrossanlassProcurementOrder` |
| Kostenzeile | `planned`, `committed`, `paid`, `for_sale`, `sold`, `returned`, `cancelled` | `DepartmentGrossanlassCost` |
| Budgetstufen (Auswertung) | `bedarf`, `offerte`, `zusage`, `bestellt`, `effektiv` | `GrossanlassBudgetAreaService::STAGES` |

## Fachliche Regeln

- `ENTSCHIEDEN` (Entscheid PO, Oktober 2026, Beschaffungsüberarbeitung) Mehrere Bestellungen je Bedarfsposition, jede mit eigener Kauf-Charge (`commitment.order_id`).
- `ENTSCHIEDEN` (Entscheid PO, Oktober 2026) Deckung wird aus den Backend-Mengen gerechnet (`GrossanlassProcurementQuantities`), nicht im Frontend.
- `ENTSCHIEDEN` (Entscheid PO, Oktober 2026) Eingegangene Ware wird nicht automatisch auf Wünsche verteilt; Zuordnung nur über Einsatz/Allokation.
- `ENTSCHIEDEN` (Entscheid PO, Oktober 2026) Eingänge werden nicht gelöscht, sondern per Gegenbuchung (`receipt_reversed`) korrigiert; Bestellungen werden mit Grund storniert.
- `ENTSCHIEDEN` (frühere Festlegung, `docs/grossanlass/kosten.md` §2 «nicht wieder öffnen») D1 Zahler ≠ Organisator; D2 ein Zahler pro Kostenzeile; D3 Anlass-Topf = Logistik-Ressort; D4 Gesamtrahmen und Rahmen pro Zahler; D5 Sachleistung (`loan`) zählt 0 CHF; D6 eigene Tabellen, kein `accounting_*`; D7 Kauf als `expense` oder `inventory`; D8 Ledger ist Quelle der Kosten; D9 eine Haupt-Art pro Position.
- `ENTSCHIEDEN` (frühere Festlegung, `UI-MOCKUP-ABGLEICH.md` §7) Budget Material und Logistik getrennt; fünf Kostenstufen, nie als Gesamtkosten addiert; Wareneingang ≠ Rechnung/Zahlung.
- `ENTSCHIEDEN` (frühere Festlegung, `docs/grossanlass/README.md` §10.2) Kein separates `material_usage_grant`; Gast-Freigabe und Charge ersetzen es.
- `IMPLEMENTIERT` Doppelbeschaffungsschutz: ein Wunsch gehört höchstens zu einer Bedarfsposition (DB-Unique `uq_grossanlass_procurement_wish`); Übernahme nur von Wünschen mit Zuständigkeit `central`, nie bereits zugeordnete, in einer Transaktion.
- `IMPLEMENTIERT` Keine stille Doppeldeckung: eine Bestellung ohne Mengenangabe bestellt den noch offenen Rest (Bedarf minus alle anderen Quellen); Überdeckung verlangt eine ausdrückliche Bestätigung (`GrossanlassOvercoverageConfirmationRequiredException`).
- `IMPLEMENTIERT` Geänderte Wünsche ändern nie Menge, Bestellung oder Zusagen einer Position; die Abweichung erscheint als `source_change` und muss entschieden werden (`POST …/lines/{id}/source-change`); nach Anfrage eingefrorene Mengen werden nicht übernommen (`GrossanlassProcurementQuantityFreeze`).
- `IMPLEMENTIERT` Löschschutz: Zusage mit Eingang, Einsatz, Pack oder Bestellung nicht löschbar; Position mit Zusage oder Bestellung nicht löschbar.
- `IMPLEMENTIERT` Herkunft einer Charge: `loan` (Leihe), `buy`, `buy_resale`, `own` (GA-Bestand), `donation` (Spende/Sponsoring/Sachleistung); Eigentum getrennt (`owner_kind`: `grossanlass`, `external`, `department`).
- `IMPLEMENTIERT` Auto-Antworten, Abwesenheitsnotizen und Unzustellbarkeitsmeldungen gelten nicht als Antwort (`GrossanlassGmailRouting`).
- `ENTSCHIEDEN` (frühere Festlegung, `20260823_New_concept.md` §13 «Bewusst nicht hier») Kein Massenversand über SES/`ematchef.ch`; Prospects nicht als `SupplierCompany` (B2B-Portal); Antworten nicht vollautomatisch als Zusage parsen; Grob- und Feinmengen nicht still addieren; Tabellenblatt nicht als Dauer-Master, sobald Anfragen in eMatChef leben.

## Entscheide (Phase 3: Mail und Firmenkontakte)

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Jeder Benutzer bindet **sein eigenes Postfach** ein. Ist: Gmail verbinden darf nur `mw` (`canConnectMailbox`); anzupassen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) `komm`, `spon` und `dc` haben Zugriff auf alle erfassten und bearbeiteten Texte und Firmen sowie auf alle Mails und Anrufe, die an Firmen gingen (Überblick über Firmenkontakte).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Vor einer Anfrage wird geprüft, ob die Firma schon über einen anderen Artikel oder ein anderes Ressort/Bereich in Kontakt steht; doppelte Anfragen werden vermieden, der Kontakt läuft dann über **eine** Person. Ist: Sperre «nicht doppelt anfragen» nur als Konzept (`20260823_New_concept.md` §16, nicht bestätigt).

## Entscheide (Phase 4: Beschaffung)

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Kosten und Budget (Zahler, Rahmen, Stufen) gehören zur Organisationsphase bis 2026-11-08.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Bestellen und Kaufen: Bis zu welchem Betrag jemand ohne weitere Freigabe bestellen darf (**finanzielle Freigrenze**), ist in den Stammdaten des Anlasses einstellbar. Wer darüber freigibt, ist eine in den Stammdaten wählbare **Person** (Entscheid PO, 2026-10-27). `IMPLEMENTIERT` (2026-10-28): Freigrenze (brutto, CHF) und Freigabeperson (Mitglied des Anlasses) sind in den Stammdaten einstellbar (`procurement_approval_limit`, `procurement_approver_user_id`); die Wirkung auf die Bestellung folgt mit A11.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Das eigene Postfach zu verbinden ist **freiwillig**; **jede Person verbindet ihr eigenes Postfach eigenständig** (Entscheid PO, 2026-10-29). `IMPLEMENTIERT` (2026-10-29): `department_grossanlass_gmail_account` ist je Anlass und Person (Schlüssel `department_id`, `user_id`); die Anfrage merkt sich, wessen Postfach den Entwurf hält (`mailbox_user_id`), Verlauf und Antwort-Entwürfe laufen darüber; Postfach synchronisieren und Etiketten gelten für das eigene Konto. `canConnectGmail` gilt für jede Rolle. Entwürfe und Senden bleiben beim `mw`. Das Verbinden/Trennen steht im Profil (Abschnitt «Mein Postfach», `ProfileGaMailboxes`) für jede Rolle; «Freigeben» einer Bestellung über der Freigrenze sieht nur die Freigabeperson. `dc` sieht die Seite Anfragen lesend (`gaCanSeeCompanyContacts`). Vieles läuft über die Knöpfe «Mail» und «Anruf», die den Kontakt festhalten. Wichtig: Wer das Material organisiert, wird schon in Planung und Aufträgen sauber festgelegt, nicht erst in der Beschaffung: das **Ressort oder der Bereich ist zwingend**, eine **Person kann** zusätzlich bestimmt werden.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Department als Beschaffungsquelle («im eMatChef suchen», Offenstellen) ist ein eigener Punkt in der Beschaffung, aber eine **Erweiterung** und bis 2026-11-08 nicht nötig (`GEPLANT`).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Kein automatisches «Nachfassen». Stattdessen zeigt der Bedarf eine sortier- und filterbare Übersicht nach Material, Fahrzeug, Firma, frei und anders.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Die Stufen Grob/Fein am Wunsch **entfallen**, ebenso die Aufteilung in zwei Phasen: Das Datum der Erfassung und der Änderung genügt. `IMPLEMENTIERT` (2026-10-28): `last_stage`, `material_stage` an der Runde, `refine-candidates` und die Fein-Runde sind entfernt; Schema-Spalten gestrichen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) «Offene Wünsche» heisst künftig **«Offener Bedarf»** und ist schlau: (a) Bündelvorschläge für gleiche **oder ähnliche** Artikel, in der Vorschau nach «gleich» und «ähnlich» getrennt; (b) Lückenanzeige (Bedarf höher als Zusagen) **erst, wenn für den Artikel schon Bestellungen raus sind**; (c) Hinweis bei der Anfrage, wenn die Firma schon in Kontakt steht. `IMPLEMENTIERT` (2026-10-29): Bündelvorschläge tragen `match` (`equal`/`similar`) und erscheinen getrennt; die Lücke (offene Menge) wird im Bestell-Panel erst hervorgehoben, wenn schon bestellt wurde; die Anfrageliste meldet `already_in_contact`, wenn dieselbe E-Mail schon angeschrieben wurde. Filter «anders» umgesetzt (2026-10-29): Art-Filter mit «Anders» = alles, was weder Material noch Fahrzeug ist; die Firmenkontakt-Liste sehen `komm`, `spon`, `mw`, `cmw` und lesend `dc` (`canSeeCompanyContacts`).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Offene Bedarf hat Sortier- bzw. Filterknöpfe **Material / Fahrzeug / Firma / frei / anders**. Der `lw` organisiert seine Fahrzeuge **ebenfalls über die Beschaffung**, in derselben Seite `ga/procurement/demand` (Route `GrossanlassBeschaffungBedarf`): Der Filterknopf «Material» bekommt einen Nachbarn «Fahrzeug» (Entscheid PO, 2026-10-27). Keine eigene Fahrzeugliste; ob Material und Fahrzeuge dort gemeinsam oder getrennt erscheinen, bestimmt die Einstellung in den Stammdaten.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Der Filter **«anders»** im Offenen Bedarf ist die Auffangkategorie für alles, was nicht Material, Fahrzeug, Firma oder frei ist.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Budget (Zahler, Rahmen, Stufen, Kostenliste) gehört **nicht** in die Beschaffung, sondern in den Bereich Finanzen/Kosten (Route `GrossanlassKosten`); die Reiter «Budget» und «Finanzen» der Beschaffung werden dorthin verschoben. Die Beschaffung zeigt nur den Betrag je Position.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Eine Anfrage ist eine **Zusammenfassung der Artikel und Fahrzeuge**. Firmen sind Kategorien zugeordnet, und weil das Material ebenfalls in Kategorien liegt, entsteht ein **Vorschlag, welche Firmen anzufragen sind**. `IMPLEMENTIERT` (2026-10-29): Ist-Stand geprüft: Die Firma ist die Anfrage (`DepartmentGrossanlassInquiry`) mit `category_ids` aus denselben Beschaffungskategorien wie das Material, `line_ids`/`asked_lines` (Zusammenfassung der angefragten Artikel und Fahrzeuge), `asked_via` (Telefon, Mail, Postfach), `asked_at`, Verlauf (`thread`) und Kanalnotiz für Anruf/Besuch (`POST …/anfragen/{id}/channel-note`) als Kontaktprotokoll; das geht ohne Gmail. Neu: `GET …/anfragen/suggest?line_id=` schlägt Firmen vor, deren Kategorie zur Kategorie der Position (oder einer übergeordneten) passt; schon für diese Position Angefragte stehen am Ende. Bedienung: Block «Passende Firmen (nach Kategorie)» an jeder Position ohne Offerte in der Offerten-Ansicht (`GrossanlassCompanySuggestions`).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Eine Offerte ist **grundsätzlich Pflicht**, damit etwas Schriftliches vorliegt. Ausnahme: Bestellung ohne Offerte (z. B. Webshop, wo die Kosten ohnehin ersichtlich sind) ist möglich. **Beträge über der Freigrenze** (Stammdaten) brauchen die Freigabe der dort gewählten Person. `IMPLEMENTIERT` (2026-10-28): Ohne Offerte (`basis_kind` `no_quote`) braucht die Bestellung Lieferant und Begründung (`no_quote_reason`). Liegt der Betrag über der Freigrenze, bleibt die Bestellung `approval_status` `pending` (keine Kosten, keine Verbindlichkeit) und wird durch `POST …/lines/{id}/orders/{orderId}/approve` von der Freigabeperson der Stammdaten freigegeben; bestellt die Freigabeperson selbst, ist sie sofort freigegeben. Ohne gewählte Freigabeperson ist ein Betrag über der Freigrenze nicht bestellbar.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Firmen haben Kategorien, die zu den Bedarfskategorien passen (Grundlage für den Anfragevorschlag). Ist: Zuordnung nicht geprüft.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Begriffe: **Zusage** = Abmachung mit der Firma bzw. der Artikel wurde zugesagt. **Absprache** = genauere Planung, wann der Artikel bei uns ankommt und wieder geht (kleiner Kalender). `IMPLEMENTIERT` (2026-10-28): Die Bestellgrundlage heisst jetzt `basis_kind` («Offerte» oder «Ohne Offerte»); «Absprache» ist im Code nicht mehr belegt.

## Ist

### Bedarf und Bündelung

- `IMPLEMENTIERT` Bedarf-Pool und Positionen: `GET …/beschaffung/bedarf`, `…/beschaffung/lines` (CRUD), `…/lines/{id}/wishes` (zuordnen/entfernen), `…/wishes/similar-lines`, `…/wishes/categorize`, `PUT …/wishes/{id}` (Grundeingabe inkl. Kategorie) — `GrossanlassProcurementController`, `GrossanlassProcurementService`.
- `IMPLEMENTIERT` Beschaffungskategorien je Anlass (CRUD, Nutzung, Bootstrap `GrossanlassProcurementCategoryBootstrapService`), Bündelungsvorschläge (`GrossanlassProcurementBundleSuggester`).
- `IMPLEMENTIERT` Sammelstelle: Firmenvorschläge → Anfrage, freie Ideen → Materialbedarf, verwerfen (`…/beschaffung/collector/{wishId}/…`, `GrossanlassAnswerCollectorService`).
- `IMPLEMENTIERT` Selbst beschaffte Wünsche bleiben nachvollziehbar (`listDepartmentProcuredWishes`).

### Anfragen und Postfach

- `IMPLEMENTIERT` Anfragen: anlegen, ändern, löschen (einzeln/mehrfach), CSV-Import, aus Firmenvorschlägen, Web-Suche, Geocoding, Entwürfe erzeugen, als gesendet markieren, Antwort/Antwortentwurf, Kanalnotiz (Telefon/Besuch), Verlauf, Material-PDF (`GrossanlassInquiryController`, `GrossanlassInquiryService`).
- `IMPLEMENTIERT` Gmail: verbinden/trennen (OAuth), Labels importieren/synchronisieren, Vorlagen inkl. «Nachfassen», Anhänge, Vorschau, Anlass-Zeitraum für Serienfelder, nicht zugeordnete Mails zuordnen/verwerfen/zu Anfrage (`GrossanlassGmailController`, `GrossanlassGmailAccountService`, `GrossanlassMailMergeService`).
- `IMPLEMENTIERT` (teilweise) Outlook 365: Verbindungsaufbau vorhanden (`GrossanlassOutlookController`, `Service/Grossanlass/Mailbox/Outlook*`), antwortet ohne Konfiguration «nicht eingerichtet».
- `GEPLANT` (Konzept `docs/grossanlass/README.md` §0.8, nicht bestätigt) Outlook als produktives Postfach.

### Offerten, Zusagen, Bestellungen

- `IMPLEMENTIERT` Offerten je Position (CRUD, PDF-Upload, Kontakt aus PDF extrahieren, wählen) mit Betrag, Liefertermin, Lieferart `pickup`/`delivery`, Rückgabe.
- `IMPLEMENTIERT` Zusagen (Chargen) anlegen/ändern/löschen, aus Anfrage, Bewegungen; Schreiben nur `mw`/`cmw` (`GrossanlassCommitmentService::assertManage`), Lesen mit Material-/Anlassübersicht.
- `IMPLEMENTIERT` Bestellungen je Position: anlegen, ändern, stornieren mit Grund; Grundlage Offerte oder ohne Offerte mit Begründung (`basis_kind`), Freigabe über der Freigrenze (`approval_status`), bestellte Menge, Kauf-Charge je Bestellung (`GrossanlassCommitmentService::ensureBuyChargeFromOrder`).

### Kosten und Budget

- `IMPLEMENTIERT` Kosten-Ledger (`…/beschaffung/costs`), Budgets je Zahler (`…/beschaffung/budgets`), Budgetbereiche Material/Logistik mit Stufen (`…/beschaffung/budget-bereiche`, `GrossanlassBudgetAreaService`), Gesamtrahmen (`…/overview/rahmen`), Kostenrechnung (`GrossanlassCostCalculator`).

### Frontend

- `IMPLEMENTIERT` Reiter Bedarf, Anfragen, Offerten, Zusagen, Bestellungen, Erhalten (`views/grossanlass/GrossanlassBeschaffung*View.vue`); Budget und Finanzen liegen seit 2026-10-28 auf der Seite Kosten (`GrossanlassKosten`), `procurement/budget` leitet dorthin um sowie Einstellungen Anfrage-E-Mail und Kategorien — alle an die echte API angebunden (geprüft: Importe aus `@/api/…`, keine Mock-Daten). Dateien `grossanlassZusagePreviewData.ts`/`…PreviewStore.ts` enthalten trotz Namen Typen und Formatierungshelfer.

## Tests

Am 2026-10-25 ausgeführt, grün:

- Backend: `tests/Integration/GrossanlassProcurementOrdersIntegrationTest.php` (Wunsch nicht doppelt bündelbar; zwei Lieferanten, Teilbestellungen, Telefonabsprache, Überdeckung; Leihe + Kauf bestellt den Rest; Eingang, Gegenbuchung, Storno, Löschschutz; geänderter Wunsch verlangt Entscheid), `GrossanlassProcurementQuantitiesTest`, `…LineMatcherTest`, `…BundleSuggesterTest`, `…CategorizeTest`, `…CategoryBootstrapServiceTest`, `…TakeoverGuardTest`, `GrossanlassCommitmentFromInquiryTest`, `GrossanlassChargeMovementServiceTest`, `GrossanlassCostCalculatorTest`, `GrossanlassBudgetAreaServiceTest`, `GrossanlassInquiryCsvTest`, `GrossanlassInquiryWebLookupTest`, `GrossanlassMailAttachmentServiceTest`, `GrossanlassMailMerge*Test`, `GrossanlassMailboxRegistryTest`, `GrossanlassGmailInboundTest`, `GrossanlassGmailRoutingTest`, `GmailOAuthClientTest`, `GmailOAuthStateTest`, `GrossanlassCollectorDecisionTest`, `tests/Entity/ActivityGrossanlassProcurementCategoryTest.php`.
- Frontend: `GrossanlassProcurementOrdersPanel.spec.ts`, `grossanlassProcurementCoverage.spec.ts`, `…Match.spec.ts`, `…Takeover.spec.ts`, `…CategoryTree.spec.ts`, `grossanlassOrderForm.spec.ts`, `grossanlassCostPayer.spec.ts`, `grossanlassInquiryMailPositions.spec.ts`, `grossanlassMailZeitraum.spec.ts`, `grossanlassCommitmentMap.spec.ts`, `gaCharge.spec.ts`.
- Lücke: kein Integrationstest für die Rechte der Beschaffung (Delegierte mit `can_procure`, `komm`/`spon` im Postfach) und kein Test gegen echtes Gmail/Outlook (nur Unit-Tests der Clients); E2E-Specs `frontend/e2e/ga-procurement-{orders,categorize,takeover,readonly}.spec.ts` existieren, laufen aber nicht im Standardlauf (z. B. `E2E_GA_PROCUREMENT=1`) und wurden hier nicht ausgeführt.

## Offen

- Artikelstamm: entschieden, siehe [Zielbild](#zielbild) und [02_core/07](../02_core/07_Material-Bestand-und-Chargen.md); offen bleibt die Umstellung von Beschaffung und Wareneingang auf das gemeinsame Modell.
- `UNKLAR` Begriff «Zusage» vs. «Absprache» (`UI-MOCKUP-ABGLEICH.md` §7: «Begriffsfrage offen»).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Es gibt **kein gemeinsames Anlass-Postfach**: Das Google-Konto gehört **jedem Benutzer selbst** (freiwillig). `komm` und `spon` sehen die Mails der verschiedenen Benutzer, soweit sie Firmenkontakte betreffen, **in einer gemeinsamen Liste**.
- `UNKLAR` Produktivbetrieb Gmail: Der OAuth-Client der App und seine Scopes sind für die Produktion einzurichten und von Google freizugeben (für Mail-Zugriff verlangt Google in der Regel eine Prüfung der App; bis dahin gilt eine Begrenzung auf Testbenutzer). Nicht im Repository prüfbar. Wer die Freigabe beantragt und das Konto der App verwaltet, ist offen. Stand 2026-10-30 (PO): Es gibt ein Konto `it@ematchef.ch`, das auf Google zugreifen kann; der PO findet die Zugangsdaten/Zuordnung gerade nicht mehr und klärt es später. Outlook 365 wird zunächst weggelassen (Empfehlung, noch nicht bestätigt).
- `UNKLAR` Wird Outlook 365 für den Anlass gebraucht oder genügt Gmail?
- `GEPLANT` Konzeptpunkte aus [Zielbild](#zielbild) (Priorität, GA-Ort am Wunsch, Teilmengen Eigenbestand, angebotene Menge, Rückgabepflicht an der Charge, Inbound-Abholfahrt, Nachfass-Erinnerung, Kontaktsperre, Dublettenerkennung, Abschlussmail, Übergabeprotokoll, Prospect-Löschung, FR/IT-Vorlagen) — je Punkt Bestätigung durch den PO offen.

- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) A12-Reste: B beschreibt den Ist-Stand der Anfragen (Kanalnotiz `asked_via`, Kategorien) im Abschnitt «Ist» und ergänzt gezielt auf dieser Basis, ohne neue Parallelstrukturen.
- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) Der **Verbinden-Knopf** für das eigene Postfach steht an einem persönlichen Einstieg (Profil) für alle Rollen; der **Freigabe-Knopf** bei Bestellungen über der Freigrenze erscheint nur für die Freigabeperson.
- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) Die Seite «Anfragen» ist für `dc` **nur lesend** erreichbar (Route und Menü).
