# 09 Umsetzungsplan Materialumbau (ein Bestandsmodell)

Status: **Freigegeben** (Entscheid PO, 2026-12-20). Task 4 im [Arbeitsvorrat](./03_Architektur-Arbeitsvorrat.md). Fachliche Entscheide stehen in [02_core/07](../02_core/07_Material-Bestand-und-Chargen.md) und werden hier nicht wiederholt; das Protokoll in [02_core/11](../02_core/11_Protokoll-und-Verlauf.md).

**Ziel:** Department und Grossanlass führen Material in **einem** Modell (`MaterialItem`, `MaterialBatch`) mit Eigentümer, Herkunft und Wert an der Charge, einem gemeinsamen Bewegungsbuch und einem Leihvorgang zwischen Departments. `DepartmentGrossanlassCommitment`, `DepartmentGrossanlassChargeMovement`, `DepartmentGrossanlassGuestShare` und `DepartmentGrossanlassWorkshopCase` gehen darin auf.

## Ausgangslage im Code (develop, 2026-12-18)

| Thema | Department | Grossanlass | Lücke zum Zielbild |
| --- | --- | --- | --- |
| Charge | `MaterialBatch`: `unit_price`, `batch_type` (`purchase`, `loan`, `donation`, `writeoff`, `correction` …), Lieferant, Rechnungsnummer | `DepartmentGrossanlassCommitment`: `origin`, `owner_kind`, `owner_department_id`, `return_required`, Zeitfenster, Name/Menge im JSON `item_details`; kein Preis | Eigentümer und Herkunft fehlen im Department; `batch_type` mischt Herkunft und Buchungsart; im GA fehlt der Wert |
| Artikel | `MaterialItem` | keiner (Gruppierung `commitmentStemKey` im Frontend) | GA-Department braucht `MaterialItem` |
| Menge | `material_batch.qty`, direkt gesetzt an rund 17 Stellen (`MaterialController` allein 40 Aufrufe, Werkstatt, Import, Lieferung, Aktivität, Seeds) | aus Bewegungen berechnet, aber nur `received`/`receipt_reversed` buchbar | Bestand muss aus Buchungen kommen; ein einziger Schreibweg |
| Bewegungen | keine; Bestandsänderungen nur als `MaterialHistory`-Snapshot oder als Zusatz-Charge (`writeoff`) | `DepartmentGrossanlassChargeMovement` (10 Arten, Gegenbuchung über `reverses_id`) | ein Bewegungsbuch für beide |
| Zusage/Bedarf | – | dieselbe `Commitment`-Zeile ist zugleich Charge, Zusage aus Anfrage (`inquiry_id`), Kauf-Charge einer Bestellung (`order_id`, `procurement_line_id`), Wunsch (`wish_*`) und Fahrzeug (`family = vehicle`) | Charge und Zusage trennen |
| Bezüge auf `commitment_id` | – | `Cost`, `Offer` (Shop), `GuestShare`, `PackLine`, `Tour`, `Einsatz`, `ChargeMovement`; rund 20 Backend-Services, rund 60 Frontend-Dateien | auf `material_batch_id` umhängen |
| Reparatur | `WorkshopTicket` an Artikel/Charge | `DepartmentGrossanlassWorkshopCase` mit Freitext | Ticket an der Charge |
| Offenstellen | `rental_scope` (`department`, `organisation`, `public`), keine Suche, keine Anfrage | `GuestShare` in eine Richtung | Stufe eMatChef-weit, Suche, Anfrage, Leihvorgang |

## Leitlinien

1. **Zuerst Department, dann Grossanlass.** Das Department erhält Eigentümer, Herkunft, Wert und Bewegungsbuch, ohne dass der GA sich ändert. Danach zieht der GA auf dasselbe Modell um.
2. **Ein Schreibweg für Mengen.** Ein `MaterialStockService` bucht jede Mengenänderung als Bewegung; kein Code setzt `qty` mehr direkt. Ein Test (Reflection/grep) schützt das.
3. **Umhängen vor Löschen.** GA-Tabellen bekommen zuerst `material_batch_id` neben `commitment_id`, die Services lesen auf die Charge um, erst am Schluss fallen die alten Spalten und Tabellen (eigene Migration, Daten vorher übernommen).
4. **Bewegungsbuch ist Fachdatum, kein Log** ([11](../02_core/11_Protokoll-und-Verlauf.md#verantwortung-und-grenzen)). Jede Buchung schreibt zusätzlich einen Eintrag in `log_dep_material` über den `LogService`; das gilt auch im GA, weil der GA ein Department ist. In Phase 2 des Protokolls gibt es deshalb kein `log_ga_material`.
5. **Rechte über die bestehende Matrix.** Buchen von Verkauf/Entsorgung `dep-mw` bzw. `ga-mw` ([07](../02_core/07_Material-Bestand-und-Chargen.md)); keine eigene Prüflogik.
6. Jedes Issue: Entity → neue Migration (Daten übernehmen, Produktivdaten bedenken) → Tests → Seeds → `knowledge/` und Hilfe nachführen.

## Datenmodell

**`material_batch` ergänzt**

| Spalte | Inhalt |
| --- | --- |
| `owner_kind` | `self` (Standard), `department`, `external` |
| `owner_department_id`, `owner_address_id` | Eigentümer, wenn nicht `self` (Department bzw. Firma/Person aus dem Adressbuch) |
| `origin` | `purchase`, `loan`, `donation`, `own` |
| `unit_value`, `currency`, `value_kind`, `receipt_ref` | tatsächlicher Wert je Stück (Einkauf, Leihwert, Geschenkwert), Beleg; ersetzt `unit_price` |
| `resale_price` | Markierung Weiterverkauf (geplanter Verkaufspreis), leer = nicht zum Verkauf |
| `loan_id` | Leih-Charge: Verweis auf den Leihvorgang |

`batch_type` wird abgelöst: Herkunft nach `origin`, Buchungsarten (`writeoff`, `correction`, `adjustment`, `found`, `return`) werden Bewegungen. Rückgabepflicht = `owner_kind <> self` (kein Feld).

**`material_movement`** (Bewegungsbuch, ersetzt `department_grossanlass_charge_movement`)

`id`, `department_id`, `material_item_id`, `material_batch_id`, `kind`, `qty` (mit Vorzeichen), `occurred_at` (BusinessClock-Fachzeit, im Gegensatz zum Log), `place_id`/Lagerort, `reason`, `ref_type`/`ref_id` (Aktivität, Einsatz, Ticket, Leihvorgang, Verkauf, Bestellung), `unit_value`, `sale_price`, `buyer_address_id`, `reverses_id`, `created_by_user_id`, `created_at`. Arten: `received`, `opening`, `moved`, `loaned_out`, `loan_returned`, `to_workshop`, `from_workshop`, `returned_to_owner`, `sold`, `disposed`, `consumed`, `lost`, `found`, `inventory_diff`, `reversal`. Nur anhängen; Korrektur per Gegenbuchung.

**`material_loan`** (Leihvorgang, ersetzt `GuestShare` und die Zeitfenster der Commitments): Verleiher (Department oder Adresse), Verleiher-Charge, Empfänger-Department, Leih-Charge, Menge zugesagt/übergeben/zurück, Zeitfenster (Übergabe, Präsenz, Rückgabe), Status (`requested`, `accepted`, `declined`, `handed_over`, `returned`, `closed`), Bezug zur externen Aktivität beim Verleiher.

## Reihenfolge und Issue-Schnitt

Voraussetzung: «Log-Grundlage und Verlauf für Material» (`log_dep_material`, `LogService`) aus dem Protokollplan ist gemergt.

| Nr. | Issue | Inhalt | hängt ab von | Grösse |
| --- | --- | --- | --- | --- |
| M1 | Eigentümer, Herkunft und Wert an der Charge | Spalten an `material_batch`, Übernahme aus `batch_type`/`unit_price`, Chargenformular und -anzeige im Department. Umgesetzt mit #505, Stand in [07](../02_core/07_Material-Bestand-und-Chargen.md); im Erfassungsassistenten für neue Artikel fehlt die Auswahl noch | – | mittel |
| M2 | Bewegungsbuch und Bestand aus Buchungen | `material_movement`, `MaterialStockService` (buchen, gegenbuchen, Menge auf Chargen verteilen: älteste bzw. früher ablaufende zuerst, manuell änderbar), Eröffnungsbuchung je bestehender Charge, alle direkten `qty`-Schreibstellen umgestellt, Tab «Bewegungen» am Artikel mit Filter nach Charge, Log-Eintrag je Buchung. Umgesetzt mit #506, Stand in [07](../02_core/07_Material-Bestand-und-Chargen.md) | Log-Grundlage, M1 | gross |
| M3 | Verkauf, Entsorgung, Verbrauch und Verlust buchen | Buchungsdialog im Department (Teilmengen über mehrere Chargen), Käufer und Preis, Statistik Einkaufswert/Erlös/Differenz, Rechte `dep-mw`; Verbrauch und Verlust aus Aktivitäten beim Bestätigen der Rücknahme durch `dep-mw`, mit Bezug zur Aktivität. Umgesetzt mit #507, Stand in [07](../02_core/07_Material-Bestand-und-Chargen.md) | M2 | mittel |
| M4 | Grossanlass führt Artikel und Chargen | GA-Department erhält `MaterialItem`/`MaterialBatch`; Migration Commitment → Artikel (aus Stem-Gruppen) + Charge + Bewegungen (aus `charge_movement`); `material_batch_id` an `Cost`, `Offer`, `PackLine`, `Tour`, `Einsatz`; lesende GA-Services und Chargen-Panel auf die Charge. Teil 1 umgesetzt mit #508 (ohne Datenübernahme, F4), Stand und Offenes in [07](../02_core/07_Material-Bestand-und-Chargen.md) | M2 | gross |
| M5 | GA-Wareneingang und Beschaffung auf das Bewegungsbuch | Kauf-Charge je Bestellung als `MaterialBatch`, Eingang/Gegenbuchung über `MaterialStockService`, Kostenregister verweist auf die Charge, Wert an der Charge. Umgesetzt mit #508 und #509 (Verweis über die Zusage) | M4 | mittel |
| M6 | GA-Packen, Ausgabe, Rücknahme und Rückbau auf das Bewegungsbuch | alle Arten buchbar, Teilmengen; übernimmt die offenen Punkte aus #372 und #371; Shop-Übergabe bucht `sold`. Rücknahme und Rückbau umgesetzt mit #510, Stand in [10](../04_grossanlass/10_Rueckbau-und-Weiterverkauf.md); der Ausgabe-Schalter ist noch Prototyp (C3) | M4, M5 | gross |
| M7 | Leihvorgang zwischen Departments | `material_loan`, zwei Chargen, Rückmeldung an den Verleiher, Leih-Charge beim Empfänger; ersetzt `GuestShare`; externe Leihen im GA (Firmen) als Leihvorgang mit Adresse als Verleiher | M4 | gross |
| M8 | Material offenstellen und Ausleihe anfragen | `rental_scope` um `ematchef` ergänzen, departmentübergreifende Suche, Anfrage GA → Department, Entscheid `dep-mw`, Zusage legt externe Aktivität mit dem GA als Empfänger an und reserviert | M7, Klärung UNKLAR «Externe Aktivität» | mittel |
| M9 | Werkstatt-Ticket im Grossanlass | `WorkshopTicket` an der GA-Charge, auch an Leih-Chargen; Verleiher sieht Schaden über den Leihvorgang; ersetzt `WorkshopCase` | M4, M7, Klärung UNKLAR «Verursacher» | mittel |
| M10 | Teilnehmendes Department: Material verschiedener Herkunft in Camp/Event | Aktivität zeigt eigenes und vom GA geliehenes/bestelltes Material; GA zählt fremdes Material nur für Statistik | M7 | mittel |
| M11 | Alte GA-Bestandstabellen entfernen | `commitment` (Restfelder in Bedarf/Leihvorgang), `charge_movement`, `guest_share`, `workshop_case` löschen; `materialfluss.md`, `04_grossanlass/05–10`, `02_core/07` (Ist), Hilfe nachführen | M5–M9 | klein |

Parallel möglich: M3 neben M4; M9 und M10 nach M7 nebeneinander. #382 (öffentlicher QR für GA-Chargen) ist umgesetzt, direkt an `MaterialBatch` ([02_core/02](../02_core/02_Public-Codes-und-QR.md#ga-charge)), damit der Code den Wegfall von `commitment` in M11 übersteht; der Verweis `commitment_id` der Auflösung wechselt dann. Shop-Livegang #369 (Webserver, Datenschutz) ist unabhängig; nur der Bezug `offer.commitment_id` wechselt in M4.

## Abstimmung mit dem Protokoll ([11](../02_core/11_Protokoll-und-Verlauf.md))

- `material_history` geht mit der Log-Grundlage in `log_dep_material` auf. Bestandsänderungen, die heute als `writeoff`-Snapshot dort stehen, werden in M2 nicht in Bewegungen zurückgerechnet; die Eröffnungsbuchung übernimmt den heutigen Stand.
- `department_grossanlass_charge_movement` wird in M4 nach `material_movement` übernommen; die Zeile in 11 («künftig gemeinsam») meint diese Tabelle.
- `log_dep_material` erhält Aktionen `movement.booked`, `movement.reversed`, `loan.*`; `related` verweist auf Charge, Artikel und Bezug (Aktivität, Ticket, Leihvorgang).
- `occurred_at` im Log ist Systemzeit, im Bewegungsbuch die Fachzeit (BusinessClock); beides wird gespeichert.

## Entscheide

- **F1** `ENTSCHIEDEN` (Entscheid PO, 2026-12-20) `material_batch.qty` bleibt als Zwischenspeicher, geschrieben nur vom `MaterialStockService`; ein Prüfbefehl gleicht ihn mit der Summe der Buchungen ab. Fachlich bleibt das Buch die Quelle ([07](../02_core/07_Material-Bestand-und-Chargen.md)).
- **F2** `ENTSCHIEDEN` (Entscheid PO, 2026-12-20) Externe Leihen (Firmen, Personen) sind ebenfalls ein Leihvorgang mit der Adresse als Verleiher.
- **F3** `ENTSCHIEDEN` (Entscheid PO, 2026-12-20) Fahrzeug-Zusagen (`commitment.family = vehicle`) wandern zu `DepartmentGrossanlassVehicleNeed`/`DepartmentVehicle`, nicht ins Materialmodell.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-20) Eigentümer/Herkunft nachträglich ändern: `dep-mw` bzw. `ga-mw` (M1). Leihmaterial ist für den Verkauf gesperrt (M3, M6).
- **F4** `ENTSCHIEDEN` (Entscheid PO, 2026-12-28) Auf prod gibt es keine echten GA-Chargen und noch keinen aktiven Grossanlass: M4 braucht keine Datenübernahme, Demo-Daten entstehen neu.
- Weiter offen aus [07](../02_core/07_Material-Bestand-und-Chargen.md#offen): Zusammenlegen von Chargen, externe Aktivität für den GA (vor M8), Verursacher und Kosten (vor M9), Ausleihe Department ↔ Department direkt (M7 baut sie technisch mit, Freischaltung offen).
