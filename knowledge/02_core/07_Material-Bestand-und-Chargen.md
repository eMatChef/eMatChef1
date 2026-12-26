# 07 Material, Bestand und Chargen

Bestandsmodell für Department und Grossanlass: Artikel, Chargen, Eigentum, Herkunft, Ausleihe, Preise, Reparatur, Rückgabe, Verkauf. Einordnung: [01/05/04](../01_architecture/05_Modularchitektur/04_Zentral-und-Bereichserweiterungen.md). Beschaffung im GA: [04_grossanlass/05](../04_grossanlass/05_Materialbedarf-und-Beschaffung.md).

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Der Grossanlass ist ein Department mit eigenem Materialbestand. Eigentum, Herkunft, interne Ausleihe zwischen Departments, Preise, Reparaturhistorie, Rückgabe und Verkauf müssen nachvollziehbar sein.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) **Ein** Bestandsmodell für Department und Grossanlass: Der Grossanlass nutzt `MaterialItem` und `MaterialBatch` wie jedes Department; Beschaffung, Wareneingang, Packen und Ausgabe arbeiten darauf. Ergänzt werden Eigentum, Herkunft und Ausleihe (Eigentümer-Department, Rückgabepflicht, Zeitfenster) sowie ein gemeinsames Bewegungsbuch. Das GA-Chargenmodell `DepartmentGrossanlassCommitment` geht darin auf.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Jede Charge trägt zwei getrennte Angaben:

| Angabe | Frage | Werte |
| --- | --- | --- |
| Eigentümer | Wem gehört es? | dieses Department (Standard) · anderes Department · externe Firma oder Person |
| Herkunft | Wie ist es zu uns gekommen? | Kauf · Leihe · Spende/Sponsoring · Eigenbestand |

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Die Rückgabepflicht ergibt sich aus dem Eigentümer (Eigentümer ≠ dieses Department); sie ist kein eigenes Feld mehr. Eigenbestand = Charge im Besitz des Departments, die schon vor dem Anlass da war.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) «Weiterverkauf» ist eine Markierung an der Charge (geplanter Verkaufspreis), keine eigene Herkunft. Verkauft werden kann jede Charge im Eigentum des Departments, auch nach einer Schenkung/Spende; der Verkauf wird über das Bewegungsbuch gebucht.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-20) Geliehenes Material (Eigentümer ≠ Department) kann nicht verkauft werden; der Verkauf ist für solche Chargen gesperrt.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Preise: Jede Charge trägt ihren tatsächlichen Wert (Einkaufs-, Leih- bzw. Geschenkwert mit Stückpreis, Währung, Beleg) und bei Weiterverkauf den geplanten Verkaufspreis; gilt im Department und im Grossanlass gleich. Das Kostenregister des Grossanlasses (`department_grossanlass_cost`) bleibt das Buch der Zahlungen und Rahmen (Zahler, Budget, Status) und verweist auf die Charge.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Der Wert einer Spende oder Leihe wird für die Statistik erfasst (z. B. Marktwert). Er ist ein Bestandswert und keine Zahlung; das Kostenregister rechnet Sachleistungen weiterhin mit 0 CHF (frühere Festlegung `kosten.md` D5, bleibt bestehen).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Reparaturhistorie: Der Grossanlass nutzt das Werkstatt-Ticket des Departments (`WorkshopTicket`); jede Reparatur hängt an der Charge, auch bei geliehenem Material. Bei Leihmaterial entsteht das Ticket beim Halter an der Leih-Charge; der Verleiher sieht Schaden und Verlauf über den Leihvorgang.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Die Reparaturkosten trägt der Verursacher.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Bei Material einer externen Firma (Leihe von aussen) gibt es ein Ticket, aber keine Meldung an die Firma.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Department und Grossanlass bleiben getrennt: ein Modell, aber getrennter Bestand je Department ohne Vermischung; weder sieht der Grossanlass den Bestand eines Departments noch umgekehrt; Austausch nur über den Leihvorgang.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Verkauf und Verbrauch beziehen sich auf den Artikel und können weniger oder mehr als eine Charge umfassen: Beispiel zwei Chargen mit 12 und 16 Stück, verkauft werden 19; die Menge wird auf mehrere Chargen verteilt und je Charge im Bewegungsbuch gebucht.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Verkäufe und Entsorgungen bucht der Materialchef des Departments (`dep-mw`, im Grossanlass `ga-mw`). Eine zusätzliche Freigabe wurde nicht gefordert; das Bewegungsbuch protokolliert jede Buchung.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Umsetzung: Der Materialumbau wird nicht mit dem laufenden Neuaufbau vermischt; die offenen Basis-Tasks werden zuerst umgesetzt, die Umstellung des Materialmodells folgt als eigener Task mit eigenem Plan ([Arbeitsvorrat](../06_development/03_Architektur-Arbeitsvorrat.md)).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Verteilung einer Menge auf mehrere Chargen: Standard älteste Charge zuerst, bei Material mit Ablaufdatum zuerst die früher ablaufende; beim Buchen manuell änderbar (z. B. Charge mit Seriennummer). Bei Chargen mit unterschiedlichen Preisen wird der Wert je Charge einzeln gebucht; bei einem Verkauf ergeben sich Einkaufswert, Erlös und Differenz für die Statistik.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Bewegungsbuch für jede Charge (Department und Grossanlass): Eingang, Um-/Einlagerung, Ausleihe und Rücknahme, Werkstatt, Rückgabe an Eigentümer, Verkauf (nur Charge im Eigentum, mit Käufer, Menge, Preis; Erlös im Kostenregister), Entsorgung, Verbrauch (intern oder in Aktivität), Verlust, Gegenbuchung. Alle Vorgänge sind buchbar, auch Teilmengen; korrigiert wird nur per Gegenbuchung, nie durch Löschen; jede Buchung hält Zeitpunkt, Person, Ort, Grund und Bezug (Einsatz, Ticket, Leihvorgang, Verkauf) fest; die Bestandsmenge wird aus den Buchungen berechnet, nicht separat gespeichert.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-20) Die Menge an der Charge (`material_batch.qty`) bleibt als Zwischenspeicher bestehen. Sie wird nur vom Buchungs-Service geschrieben; ein Prüfbefehl gleicht sie mit der Summe der Buchungen ab. Fachliche Quelle bleibt das Bewegungsbuch.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-20) Eigentümer und Herkunft einer Charge ändert nachträglich der Materialchef (`dep-mw`, im Grossanlass `ga-mw`); jede Änderung erscheint im Verlauf.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Bei jedem Material, nicht nur bei Verbrauchsmaterial, ist ein Bewegungsjournal sichtbar: Die Menge wird abgezogen, aber es bleibt aufgelistet, wann etwas eingekauft, verkauft, intern gebraucht oder in Aktivitäten verwendet wurde.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Interne Ausleihe als Leihvorgang mit zwei Chargen: Der Verleiher behält seine Charge (als «ausgeliehen» sichtbar), beim Empfänger entsteht eine Leih-Charge (Eigentümer = Verleiher, Rückgabepflicht); der Leihvorgang verbindet beide (Menge, Zeitfenster, Status, tatsächliche Mengen) und liefert die Rückmeldung an den Verleiher.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-20) Leihen von externen Firmen oder Personen sind ebenfalls ein Leihvorgang, mit der Adresse als Verleiher (ohne Verleiher-Charge); Zeitfenster und Rückgabe stehen damit für interne und externe Leihen am selben Ort.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-20) Fahrzeug-Zusagen des Grossanlasses (`commitment.family = vehicle`) gehören nicht ins Materialmodell, sondern zu den Fahrzeugen (`DepartmentVehicle`, `DepartmentGrossanlassVehicleNeed`).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) **Department → Grossanlass:** Ein Department kann seine Artikel für andere «offen stellen», sodass sie suchbar sind. Das Grossanlass-Department kann das Department anfragen, ob es Material ausleihen darf. Sagt das Department zu, entsteht in ihm **automatisch eine externe Aktivität** (bestehender Typ `external`, Ausleihe an Externe) mit dem **Namen des Grossanlasses** als Empfänger, mit der das Material gebucht (reserviert) wird. Ein eigener Typ «an Grossanlass» ist nicht nötig.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Vermietungsstufen: Jedes Department kann beim Vermieten (über einen Schalter) wählen, ob es **organisationsweit**, **eMatChef-weit** (alle angemeldeten Departments, damit auch jeder Grossanlass) oder **öffentlich** vermietet. Eine eigene Stufe «Teilnehmer eines Grossanlasses» ist dafür nicht nötig.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Die Vermietungsstufe gilt **je Artikel** (wie `rental_scope` heute, ergänzt um eMatChef-weit); kein Standard je Department.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Über eine Ausleihanfrage entscheidet im verleihenden Department immer der Materialchef (`dep-mw`); es gibt keine automatische Zusage.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) **Teilnehmendes Department im Grossanlass:** Ist ein Department zum Grossanlass eingeladen und bestellt J+S-Material oder bezieht z. B. Holz vom Grossanlass, arbeitet es in einer **Aktivität vom Typ Camp oder Event**. Diese Aktivität führt Material **verschiedener Herkunft**: eigenes Material des Departments sowie vom Grossanlass geliehenes bzw. bestelltes Material. Das Department sieht darin auch sein bestelltes Material.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Der Grossanlass führt das Material des teilnehmenden Departments nicht aktiv als eigenen Bestand; es zählt nicht für Verfügbarkeit und Planung des Grossanlasses. Für Statistiken darf der Grossanlass es einbeziehen. Vom Grossanlass stammt nur das geliehene bzw. bestellte Material.

## Ist (Stand Code 2026-10-26)

| | Normales Department | Grossanlass |
| --- | --- | --- |
| Artikel | `MaterialItem` (Typ, Verfolgung, Miete mit Tages-/Wochen-/Monatspreis und Depot, Verkaufspreis, Einkaufsreferenz, Mindestbestand, Verbrauchs- und Lebensmittelkennzeichen) | keiner; das GA-Department hat keine `MaterialItem`; ein «Artikel» ist eine Gruppierung von Chargen im Frontend (`commitmentStemKey`) |
| Charge | `MaterialBatch` (Lieferant, Erwerbsdatum, Stückpreis, Rechnungsnummer, Seriennummer, Ablaufdatum, Lagerort, Herkunftscharge, Umwandlungsgruppe) | `DepartmentGrossanlassCommitment` (Herkunft `loan`, `buy`, `buy_resale`, `own`, `donation`; Eigentümer `grossanlass`, `external`, `department` + Department; Rückgabepflicht; Zeitfenster; Name, Menge und Details im JSON-Feld `item_details`); kein Preis an der Charge (Preise im Kostenregister `department_grossanlass_cost`) |
| Bewegungen | Verlauf `log_dep_material`, Bestandsbuch | `DepartmentGrossanlassChargeMovement` mit den Arten `received`, `receipt_reversed`, `returned_to_store`, `to_workshop`, `returned_to_owner`, `sold_handover`, `disposed`, `consumed`, `lost`; buchbar nur `received` und `receipt_reversed` (`BOOKABLE_KINDS`) |
| Reparatur | `WorkshopTicket` mit Artikel, Charge, Kosten, Verlauf | `DepartmentGrossanlassWorkshopCase` mit Freitext (Firmenname, Bezeichnung), ohne Bezug zu einer Charge |
| Ausleihe zwischen Departments | – | `DepartmentGrossanlassGuestShare`: ein Department bietet Material an, der Grossanlass übernimmt es als Leih-Charge (`origin = loan`, `owner_kind = department`); eine Richtung, keine Rückmeldung über Rückgabe oder Restmenge |

- `IMPLEMENTIERT` Entwicklungsdatenbank (2026-10-26): 19 GA-Chargen (9 Leihen von Externen, 8 Käufe, 1 Eigenbestand, 1 Spende), 0 Gast-Freigaben, 105 Artikel in normalen Departments, 0 im GA.
- `IMPLEMENTIERT` Offenstellen heute: `MaterialItem` hat die Felder `is_rentable`, `rental_external_allowed`, `rental_scope` (Werte `department`, `organisation`, `public`), `rental_requires_approval`, Mietpreise, Vorlauf- und Maximaldauer; gesetzt im Erfassungsassistenten (`MaterialCreateWizard.vue`, `MaterialController`). Eine departmentübergreifende Suche und ein Anfrageablauf sind im Code nicht vorhanden.
- `IMPLEMENTIERT` Aktivitätstypen: u. a. `camp` und `event` (Logistik-Ablauf `Activity::usesLogisticsWorkflow`) sowie `external` (Ausleihe an Externe, `Activity::isExternal()`); eine Angabe des Empfängers (Name des Grossanlasses) und die automatische Anlage aus einer Zusage gibt es nicht.
- `IMPLEMENTIERT` Abweichung zum Zielbild: zwei getrennte Bestandsmodelle; Preise, Reparaturhistorie, Rückgabe und Verkauf im GA nicht an die Charge gebunden bzw. nicht buchbar; Ausleihe nur in eine Richtung.

## Offen

- `UNKLAR` Ausleihe Department ↔ Department direkt (nicht besprochen); Umfang der Statistik mit Material teilnehmender Departments; Rechte pro Rolle in der Feindefinition.
- `UNKLAR` Externe Aktivität für den Grossanlass: Empfängerangabe (Name des Grossanlasses), automatische Anlage bei Zusage, Verknüpfung mit dem Leihvorgang.
- `UNKLAR` Wie der Verursacher einer Reparatur erfasst und die Kosten verrechnet werden; Ablösung des Freitext-`WorkshopCase` durch das Ticket.
- `UNKLAR` Schwund bei Inventur und Umwandlung (Teilen/Zusammenlegen von Chargen) im Bewegungsbuch.
- `GEPLANT` Umsetzungsplan (freigegeben 2026-12-20): [06_development/09](../06_development/09_Umsetzungsplan-Materialumbau.md). Beschaffung, Wareneingang, Packen, Ausgabe und Rückbau im GA hängen bis dahin an `Commitment` (siehe [04_grossanlass/05](../04_grossanlass/05_Materialbedarf-und-Beschaffung.md), [08](../04_grossanlass/08_Transporte-und-Disposition.md)).
