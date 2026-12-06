# 06 Wareneingang und Lager

Physische Annahme der Ware, Lagerorte und Bestand im Grossanlass. Vorher: Beschaffung ([05](./05_Materialbedarf-und-Beschaffung.md)); danach: Packen und Ausgabe (07, folgt). Gemeinsames Bestandsmodell: [02_core/07](../02_core/07_Material-Bestand-und-Chargen.md). Physische Bewegungen werden real erst ab Herbst 2027 genutzt ([README](./README.md#phasen)); das Datenmodell muss trotzdem jetzt stimmen.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Jedes Department und der Grossanlass haben **eigene Lagerplätze**. Die Struktur ist dieselbe: Regal, Fach, Platz, Kisten mit Material darin.
- `IMPLEMENTIERT` (Konzept `docs/grossanlass/materialfluss.md` §6) Der Wareneingang ist die physische Annahme, nicht Bestellung oder Zusage. Wahrheit ist die Charge-Bewegung `received`.
- `GEPLANT` (Entscheid PO, 2026-10-27; nicht Teil der Organisationsphase) Lieferschein per Foto importieren, daraus Positionen und Firma suchen und interne QR-Codes vorschlagen.

## Fachlicher Ablauf

1. **Auslöser:** Ware kommt an (Lieferung, Abholung durch einen Fahrer, Abgabe vor Ort) für eine Charge aus der Beschaffung.
2. **Prüfen:** Die Menge wird **am Lager** geprüft; ein Fahrer, der abholt, kann sie schon bei der Abholung prüfen. Der Scan hilft zu prüfen, ob der Artikel so erfasst ist, wie er sein soll.
3. **Buchen:** Der Annehmende bucht eine Teil- oder Restmenge der Charge mit Annahmeort (Lagerplatz) und Notiz; Person und Zeitpunkt werden gespeichert.
4. **Abweichung:** Kommt weniger an, ist weniger da; es entsteht ein **Engpass**, der geklärt werden muss. Ein Foto ist freiwillig, bei zu wenig oder Defekt **wünschenswert** zur Dokumentation. Ist die Ware stark defekt, geht sie in die **Werkstatt** (Ticket).
5. **Übergabe:** Die Ware ist ab Eingang vorhanden und kann geplant, gepackt und ausgegeben werden (07).

## Fachliche Regeln

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Die Rolle `bl` darf Orte anlegen (folgt aus dem Recht, Einsätze einzureichen).

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Annehmen darf, wer im Zeitfenster **zugeteilt** ist: `mw` oder `cmw` legen einen Personalbedarf «Wareneingang» mit Zeitfenster an, die Zuteilung im Helferpool ist die Freigabe ([04](./04_Helferpool-und-Einsatzplanung.md)). `mw` und `lw` sowie deren Co-Rollen (`cmw`, `clw`) dürfen immer. Als Notlösung für Spontanes kann `mw`/`cmw` zusätzlich eine Person für kurze Zeit freigeben (Freigabeknopf, läuft am Tagesende ab). Ist: weder Personalbedarf «Wareneingang» noch Freigabe vorhanden.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Ein abholender Fahrer darf die Menge **prüfen und melden**, aber nicht buchen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Annehmen und Buchen setzt ein **Konto** (angemeldet) voraus; Helfer mit Einmalzugang nur ausnahmsweise (nicht bevorzugt, Einzelheiten offen).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Keine nachträglichen Buchungen** ausserhalb des Zeitfensters; Korrekturen laufen über Gegenbuchung durch Berechtigte.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Die Ankunft per Fahrt bucht den Wareneingang **nicht von selbst**; die Menge wird am Lager (oder vom abholenden Fahrer) geprüft. Ist: so (die Ankunft im Lager bucht heute nichts).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Die Annahme kennt drei **Zustände**: *in Ordnung* (wird eingelagert); *beschädigt, nutzbar* (wird eingelagert, Vermerk, optional Foto, kein Ticket); *defekt, nicht nutzbar* (Werkstatt-Ticket, die Menge zählt nicht als verfügbar, bis die Werkstatt freigibt).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Den Zustand bestimmt der **Annehmende** allein. Bei Firmenmaterial genügt das Ticket, keine Meldung an die Firma. Von mehreren Stücken geht nur die **defekte Menge einzeln** in die Werkstatt, der Rest bleibt verfügbar.
Ist: kein Zustand bei der Annahme, keine Anbindung an die Werkstatt aus dem Wareneingang.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Weniger gelieferte Menge wird nicht aufgefüllt. Bei jeder Teilmenge fragt das System: **«Kommt der Rest noch?»** *Ja:* Die Charge bleibt offen, der Rest bekommt einen neuen Termin; bleibt er ohne Eingang, erscheint er rot in der Engpassliste. *Nein:* Die Charge wird abgeschlossen, die zugesagte Menge sinkt auf die gelieferte, die Lücke erscheint im Offenen Bedarf ([05](./05_Materialbedarf-und-Beschaffung.md)).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Ein **Engpass** hat eine zuständige Person (wer klärt) und einen Status: offen, in Klärung, erledigt. Information nur über die **Engpassliste** (und den Offenen Bedarf), keine Mail oder Meldung.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Eine Mindermenge wird an der **Firma** festgehalten, damit bei künftigen Anfragen die Zuverlässigkeit sichtbar ist.
Ist: Unterscheidung «Rest kommt noch / kommt nicht», Engpassliste, Status und Lieferanten-Vermerk fehlen; die Charge wird von Hand geändert.
- `IMPLEMENTIERT` Eingänge werden nicht gelöscht, sondern per Gegenbuchung (`receipt_reversed`) korrigiert ([05](./05_Materialbedarf-und-Beschaffung.md#fachliche-regeln)).
- `IMPLEMENTIERT` Ausgegeben wird höchstens die physisch vorhandene Menge. Eigenbestand gilt als vorhanden, alles andere erst nach dem Eingang (`materialfluss.md` §14).

## Ist

- `IMPLEMENTIERT` Wareneingang pro Charge: `POST …/beschaffung/zusagen/{commitmentId}/movements` (`kind=received`), Teil- oder Restmenge, optional Annahmeort (Lagerplatz/Unterlager) und Notiz; Entity `DepartmentGrossanlassChargeMovement`; Service `GrossanlassChargeMovementService`.
- `IMPLEMENTIERT` Mengen (bestellt, zugesagt, erwartet, eingegangen, offen, Überdeckung) werden aus Charge und Bewegungen berechnet (`GrossanlassProcurementQuantities`).
- `IMPLEMENTIERT` Frontend: `GrossanlassMaterialWareneingangView.vue` (Route `GrossanlassMaterialWareneingang`), `GrossanlassBeschaffungErhaltenView.vue`.
- `IMPLEMENTIERT` Abhol- oder Liefer-Einsatz aus der Charge anlegbar (`item_details.pickup_einsatz_id` bzw. `delivery_einsatz_id`); die Ankunft bucht keinen Wareneingang.
- `IMPLEMENTIERT` GA-Orte `DepartmentGrossanlassPlace` (Lagerplatz, Unterlager, GA-Ort); das Department hat Regale und Fächer (`StorageRack`, `StorageSlot`). Die beiden Strukturen sind getrennt; ein gemeinsames Modell steht aus (siehe Zielbild).
- Nicht vorhanden: Zustand und Foto bei der Annahme, Engpass-Anzeige nach Teillieferung, Schicht-Freigabe, Lieferschein-Import.

## Tests

Nicht in diesem Durchgang ausgeführt. Bekannt: `tests/Integration/GrossanlassProcurementOrdersIntegrationTest.php` deckt Eingang, Gegenbuchung und Löschschutz ab ([05](./05_Materialbedarf-und-Beschaffung.md#tests)).

## Offen

- `UNKLAR` Vereinheitlichung der Lagerstruktur (Regal, Fach, Platz, Kiste) zwischen Department und GA im Neuaufbau.
