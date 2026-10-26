# 05 Materialbedarf und Beschaffung

Vom Materialwunsch zur gedeckten Bedarfsposition: Bündelung, Anfragen bei Partnern, Offerten, Zusagen (Chargen), Bestellungen, Kosten und Budget. Wünsche entstehen in [02](./02_Planung-und-Fragerunden.md#wünsche) und an Aufträgen ([03](./03_Aufgaben-Auftraege-Bauprojekt.md)); Eingang der Ware: 06 (folgt); Fahrzeugwünsche und Abholfahrten: [08](./08_Transporte-und-Disposition.md).

## Zielbild

- `IMPLEMENTIERT` (Konzept `docs/grossanlass/materialfluss.md` §1) Herkunft, Eigentum und Standort werden getrennt geführt; Mengen werden mengenbasiert mit Teilmengen dokumentiert; bestehende Strukturen (Charge, Einsatz, Pack, Gast-Freigabe) werden erweitert, keine zweite Bestands- oder Beschaffungswelt.
- `IMPLEMENTIERT` (Konzept `docs/grossanlass/20260823_New_concept.md` §3, §10) Beschaffung ist eine Partneranfrage, keine klassische Ausschreibung: mehrere Partner anfragen, Zusagen zuteilen («fünf anfragen, zwei nehmen»), auch Teilmengen von verschiedenen Quellen.
- `IMPLEMENTIERT` (Konzept `materialfluss.md` §2) Es gibt keinen eigenen GA-Artikelstamm: Der GA-Bestand besteht aus Chargen (`department_grossanlass_commitment`); ein «Artikel» ist nur eine Gruppierung von Chargen im Frontend (`commitmentStemKey`).
- `UNKLAR` (frühere Festlegung `docs/grossanlass/UI-MOCKUP-ABGLEICH.md` §7 «Department-Materialverwaltung als Grundlage … wiederverwenden») widerspricht dem Ist ohne Artikelstamm; siehe [Offen](#offen).
- `GEPLANT` (Konzept `materialfluss.md` §4.1, §4.4, nicht bestätigt) Priorität am Wunsch, GA-Ort statt Freitext-Ort, Eigenbestand als Teilmenge statt Ja/Nein, angebotene Menge an der Offerte, Rückgabepflicht an der Charge statt nur an der Offerte.
- `GEPLANT` (Konzept `materialfluss.md` §5, nicht bestätigt) Abholung bei der Firma als vollständiger Inbound-Fahrauftrag (externer Ursprung, Richtung, Ankunft = Wareneingang) im bestehenden Einsatz-/Pack-/Fahrt-Mechanismus.
- `GEPLANT` (Konzept `20260823_New_concept.md` §16, nicht bestätigt) Erinnerung «Nachfassen» nach n Tagen ohne Antwort, Sperre «nicht kontaktieren», Erkennung doppelter Firmen beim Import, Abschlussmail «anderweitig gedeckt», Übergabeprotokoll, Löschen von Prospects nach dem Anlass, FR/IT-Vorlagen.

## Fachlicher Ablauf

### Beteiligte

| Beteiligte | Rolle im Ablauf | Beleg |
| --- | --- | --- |
| Ressorts / Bauprojekte | melden Bedarf (Wunsch), beschaffen selbst bei `self_organized` / Zuständigkeit `department` | [02](./02_Planung-und-Fragerunden.md), `procurement_responsibility` |
| Gruppenmitglieder mit `can_procure`, Leitung eines Zweigs | beschaffen innerhalb ihres Ressort-Zweigs | `GrossanlassAccessService::resolveProcurementGroupScope`, `canProcureInGroup` |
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
- `IMPLEMENTIERT` Bestellungen je Position: anlegen, ändern, stornieren mit Grund; Grundlage Offerte oder telefonische Absprache (`agreement_kind`), bestellte Menge, Kauf-Charge je Bestellung (`GrossanlassCommitmentService::ensureBuyChargeFromOrder`).

### Kosten und Budget

- `IMPLEMENTIERT` Kosten-Ledger (`…/beschaffung/costs`), Budgets je Zahler (`…/beschaffung/budgets`), Budgetbereiche Material/Logistik mit Stufen (`…/beschaffung/budget-bereiche`, `GrossanlassBudgetAreaService`), Gesamtrahmen (`…/overview/rahmen`), Kostenrechnung (`GrossanlassCostCalculator`).

### Frontend

- `IMPLEMENTIERT` Reiter Bedarf, Anfragen, Offerten, Zusagen, Bestellungen, Erhalten, Budget, Finanzen (`views/grossanlass/GrossanlassBeschaffung*View.vue`) sowie Einstellungen Anfrage-E-Mail und Kategorien — alle an die echte API angebunden (geprüft: Importe aus `@/api/…`, keine Mock-Daten). Dateien `grossanlassZusagePreviewData.ts`/`…PreviewStore.ts` enthalten trotz Namen Typen und Formatierungshelfer.

## Tests

Am 2026-10-25 ausgeführt, grün:

- Backend: `tests/Integration/GrossanlassProcurementOrdersIntegrationTest.php` (Wunsch nicht doppelt bündelbar; zwei Lieferanten, Teilbestellungen, Telefonabsprache, Überdeckung; Leihe + Kauf bestellt den Rest; Eingang, Gegenbuchung, Storno, Löschschutz; geänderter Wunsch verlangt Entscheid), `GrossanlassProcurementQuantitiesTest`, `…LineMatcherTest`, `…BundleSuggesterTest`, `…CategorizeTest`, `…CategoryBootstrapServiceTest`, `…TakeoverGuardTest`, `GrossanlassCommitmentFromInquiryTest`, `GrossanlassChargeMovementServiceTest`, `GrossanlassCostCalculatorTest`, `GrossanlassBudgetAreaServiceTest`, `GrossanlassInquiryCsvTest`, `GrossanlassInquiryWebLookupTest`, `GrossanlassMailAttachmentServiceTest`, `GrossanlassMailMerge*Test`, `GrossanlassMailboxRegistryTest`, `GrossanlassGmailInboundTest`, `GrossanlassGmailRoutingTest`, `GmailOAuthClientTest`, `GmailOAuthStateTest`, `GrossanlassCollectorDecisionTest`, `tests/Entity/ActivityGrossanlassProcurementCategoryTest.php`.
- Frontend: `GrossanlassProcurementOrdersPanel.spec.ts`, `grossanlassProcurementCoverage.spec.ts`, `…Match.spec.ts`, `…Takeover.spec.ts`, `…CategoryTree.spec.ts`, `grossanlassOrderForm.spec.ts`, `grossanlassCostPayer.spec.ts`, `grossanlassInquiryMailPositions.spec.ts`, `grossanlassMailZeitraum.spec.ts`, `grossanlassCommitmentMap.spec.ts`, `gaCharge.spec.ts`.
- Lücke: kein Integrationstest für die Rechte der Beschaffung (Delegierte mit `can_procure`, `komm`/`spon` im Postfach) und kein Test gegen echtes Gmail/Outlook (nur Unit-Tests der Clients); E2E-Specs `frontend/e2e/ga-procurement-{orders,categorize,takeover,readonly}.spec.ts` existieren, laufen aber nicht im Standardlauf (z. B. `E2E_GA_PROCUREMENT=1`) und wurden hier nicht ausgeführt.

## Offen

- `UNKLAR` Artikelstamm: Soll der Grossanlass bei Chargen ohne eigenen Artikelstamm bleiben (Ist, `README.md` §10) oder die Department-Materialverwaltung (Artikel, Einheiten, Bestände) wiederverwenden (`UI-MOCKUP-ABGLEICH.md` §7)?
- `UNKLAR` Begriff «Zusage» vs. «Absprache» (`UI-MOCKUP-ABGLEICH.md` §7: «Begriffsfrage offen»).
- `UNKLAR` Produktivbetrieb Gmail: Welches Google-Konto ist das Anlass-Postfach, wer erneuert abgelaufene Tokens, sind OAuth-Client und Scopes für die Produktion eingerichtet (nicht im Repository prüfbar)?
- `UNKLAR` Wird Outlook 365 für den Anlass gebraucht oder genügt Gmail?
- `GEPLANT` Konzeptpunkte aus [Zielbild](#zielbild) (Priorität, GA-Ort am Wunsch, Teilmengen Eigenbestand, angebotene Menge, Rückgabepflicht an der Charge, Inbound-Abholfahrt, Nachfass-Erinnerung, Kontaktsperre, Dublettenerkennung, Abschlussmail, Übergabeprotokoll, Prospect-Löschung, FR/IT-Vorlagen) — je Punkt Bestätigung durch den PO offen.
