# 07 Packen, Ausgabe, Rücknahme

Material einem Auftrag zuteilen, packen, ausgeben und zurücknehmen. Davor: Wareneingang ([06](./06_Wareneingang-und-Lager.md)); danach: Rückbau und Abschluss (10, 13, folgen). Fahrten und Disposition: [08](./08_Transporte-und-Disposition.md). Physische Bewegungen sind real erst ab Herbst 2027 im Einsatz ([README](./README.md#phasen)); das Datenmodell muss trotzdem jetzt stimmen.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Ablauf: Ein Auftrag bekommt Material zugeteilt (**Einsatz**), der Einsatz wartet auf Freigabe (`pending_approval`), wird bei Ausgabe `issued` und bei Rücknahme `returned`.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Packen** kommt später, die **Grundfunktion** (Packstücke mit Zeilen, Freigabe, Scan) ist aber schon vorhanden und bleibt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Ausgabe** meint kleinere Sachen für kurze Einsätze (Werkzeuge u. Ä.). Sie können auch als Packstück laufen. Das Material soll in der Regel **zurückkommen**, weil der Preis hoch ist; Rückgabefrist und «überfällig» gehören dazu.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Rücknahme** prüft wie die Annahme den Zustand (in Ordnung, beschädigt, defekt, siehe [06](./06_Wareneingang-und-Lager.md#fachliche-regeln)). Fehlmenge und Verlust werden wie Reparaturen behandelt: der Verursacher trägt die Kosten (`GEPLANT`, Details offen).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Zur **Durchführung** am Anlass gehören Live-Übersicht, Fahraufträge, Infoscreens und die Einsatzansicht der Helfer, dazu **spontane Aufträge und Fahrten**.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Den Einsatz geben `mw`, `lw`, `cmw` oder `clw` frei. Ist: Freigabe nur für `mw`/`cmw` (`lw`/`clw` haben im Code keine GA-Rechte).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Ausgabe erfolgt **an eine Person per Scan des Benutzer-QR** oder an ein Ressort. Aus der Ausgabe ist immer bekannt, wer das Material hat.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Fehlmenge und Verlust gehen auf die Person oder das Ressort, an die ausgegeben wurde (Verursacher aus der Ausgabe). Ist: Die Verlustbuchung hält fest, an wen ausgegeben war (#510); die Verrechnung fehlt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Spontane Aufträge und Fahrten dürfen `mw`, `lw`, `bl` und `dc` anlegen. Sie enthalten dieselben Angaben und durchlaufen dieselben Prüfungen wie normale Fahrten und Aufträge (Entscheid PO, 2026-10-27); «spontan» ist nur der Zeitpunkt, keine eigene Art. Ist: nicht geprüft.

## Fachlicher Ablauf

1. **Zuteilen:** Material einer Charge wird einem Auftrag oder Ort in einem Zeitfenster zugeteilt; die Menge ist reserviert. Überbuchung wird geprüft (höchste gleichzeitige Menge).
2. **Freigeben:** Der Einsatz wartet auf Freigabe. Wer sie erteilt, ist offen.
3. **Packen** (später): Packstücke mit Zeilen, Etikett, Freigabe, Scan beim Start und bei der Ankunft.
4. **Ausgeben:** Das Material geht an Personen oder Aufträge. Es wird höchstens die physisch vorhandene Menge ausgegeben.
5. **Zurücknehmen:** Zustand und Menge werden geprüft. Abweichungen werden wie in [06](./06_Wareneingang-und-Lager.md) behandelt.

## Fachliche Regeln

- `IMPLEMENTIERT` Reservierung: Einsätze mit Status `planned`, `pending_approval`, `issued` belegen ihre Menge im Fenster `[von, bis)`. Unikate (Menge ≤ 1) und Fahrzeuge werden nie gleichzeitig mehrfach vergeben (`materialfluss.md` §14).
- `IMPLEMENTIERT` Ausgegeben wird höchstens die physisch vorhandene Menge; Eigenbestand gilt als vorhanden, alles andere erst nach Wareneingang.

## Ist

- `IMPLEMENTIERT` Einsatz mit Status `planned`, `pending_approval`, `issued`, `returned` (`Entity/DepartmentGrossanlassEinsatz.php`).
- `IMPLEMENTIERT` Packstücke: anlegen, Zeilen ändern, freigeben, Scan beim Start, Scan bei der Ankunft, manuelle Ankunft (`GrossanlassLogisticsController`, `GrossanlassPackService`).
- `IMPLEMENTIERT` (UI-Prototyp, ohne API) Ausgabe (`GrossanlassMaterialAusgabeView.vue`, `ausgabe/gaAusgabeMock.ts`): Schalter, offene Ausleihen, Verlauf.
- `IMPLEMENTIERT` (2026-12-31, #510) Rücknahme in Teilmengen auf mehrere Wege, Seite «Rückbau», siehe [10](./10_Rueckbau-und-Weiterverkauf.md#ist). Defektes geht in die Werkstatt; ein eigenes Zustandsfeld gibt es nicht.
- Nicht geprüft: spontane Aufträge und Fahrten.

## Tests

Nicht in diesem Durchgang ausgeführt.

## Offen

