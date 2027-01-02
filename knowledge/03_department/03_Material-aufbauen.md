# 03 Material aufbauen

Artikel, Chargen, Vorlagen, Import, Lagerorte, QR-Etiketten und Lieferungen im normalen Department. Das gemeinsame Bestandsmodell steht in [02_core/07](../02_core/07_Material-Bestand-und-Chargen.md), QR in [02_core/02](../02_core/02_Public-Codes-und-QR.md); der Grossanlass übernimmt vom Department, was hier steht.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Department und Grossanlass haben **ein** Bestandsmodell ([02_core/07](../02_core/07_Material-Bestand-und-Chargen.md)). Das Department ist die Vorlage.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Eigentümer und Herkunft** (Kauf, Spende, Leihe, Eigenbestand) sind Felder im gemeinsamen Modell, werden im Department aber **nicht angezeigt**. Jede Charge im Department gilt automatisch als eigener Bestand im Eigentum des Departments. Sichtbar sind die Angaben nur im Grossanlass.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Denkweise:** Das Department besitzt eigenes Material und gibt es an Aktivitäten **intern** aus und nimmt es wieder zurück. Der Grossanlass ist eine ganz andere Denkweise, weil vieles mit externen Partnern erreicht wird. Beide teilen das Modell, **werden aber nicht zu stark vermischt**: Was nur der GA braucht (Leihe von aussen, Rückgabe an Eigentümer, Verkauf), bleibt im Department unsichtbar.

## Fachlicher Ablauf

1. **Artikel anlegen:** per Assistent, aus einer Vorlage oder per Import. Typen: Einzelartikel, physische Kombo (z. B. Kochkiste), virtuelle Kombo (z. B. Zelt 8 Personen) mit Optionen.
2. **Chargen erfassen:** Menge oder Serie, Lieferant, Erwerbsdatum, Stückpreis, Rechnungsnummer, Ablaufdatum, Lagerort.
3. **Einlagern:** Lagerort wählen (Adresse → Regal → Fach, bei Kisten der Inhalt), Etikett mit QR drucken.
4. **Laufender Betrieb:** Verschieben, Aufteilen in Einzelstücke, Inventur, Verlauf im Bestandsbuch.
5. **Nachschub:** Bestellung über den Lieferanten-Shop, Lieferung importieren und einbuchen.

## Fachliche Regeln

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Siehe Zielbild: Eigentümer und Herkunft sind im Department nicht sichtbar.
- `IMPLEMENTIERT` Kombo-Modell mit drei Typen (Einzelartikel, physische und virtuelle Kombo); Seriennummer bei physischer Kombo fix gebunden, bei virtueller erst beim Packen (`docs/material/combos/README.md` §0, Konzept).
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-31) `IMPLEMENTIERT` **Kein Material ohne Gestell und Fach:** Neues Material (Assistent, Kombo, Vorlage, Import, Lieferanten-Shop und -Lieferung, Ersatzteil in der Werkstatt) gibt es erst, wenn das Department einen Lagerstandort mit aktivem Gestell und Fach hat. Sonst antwortet das Backend mit 409 `storage_setup_required` und `missing` (`address`, `rack`, `slot`), die Oberfläche zeigt den Hinweis mit Link zur Einstellung (`StorageSetupGuard`, `StorageSetupNotice.vue`, `GET /api/storage-setup`). Der Material-Import verlangt zuerst die Wahl eines solchen Lagerstandorts. Ausgenommen: Grossanlass, J&S-Leihmaterial, Seeds; bestehendes Material bleibt bearbeitbar.
- `IMPLEMENTIERT` Vorlagen-Import und -Export darf nur `dep-mw` ([02](./02_Mitglieder-und-Rollen.md)); Material-Import, Fotos, Inventar, Lagerorte `dep-mw` und `dep-dc`.

## Ist

- `IMPLEMENTIERT` Artikel `MaterialItem` mit Verfolgung (Serie, Menge), Mietfeldern (Umfang `department`, `organisation`, `public`), Mindestbestand und Kennzeichen für Verbrauch und Lebensmittel; Chargen `MaterialBatch` mit Lieferant, Erwerbsdatum, Stückpreis, Rechnung, Seriennummer, Ablaufdatum, Lagerort, Herkunftscharge, Umwandlungsgruppe; Verlauf `LogDepMaterial` (`MaterialController`, rund 40 Routen).
- `IMPLEMENTIERT` Kombos: Stückliste, Optionen, Options-Gruppen, Zubehör, Fertigstellen. Inhaltsliste als A4-Blatt (`ComboContentListPdf`, Knopf «Inhaltsliste drucken»).
- `IMPLEMENTIERT` Bestand auf der Materialseite: «Im Lager» zählt Teile in Kombos mit, «Verfügbar» ohne Teile physischer Kombos; die Buchung in Aktivitäten rechnet gleich. Virtuelle Kombos binden keinen Bestand (`MaterialAvailabilityReservationQuery::boundInPhysicalCombosSql`). Die Datenseite zeigt nur die Zahlen inkl. «In Kombis»; der Reiter «Bestand» nennt die Lagerplätze und bei Teilen physischer Kombos Anzahl und Kombo (`materialStockPlaces.ts`), «Gelagert in» auch den Platz der Kombo.
- `IMPLEMENTIERT` Lagerorte: Regale, Fächer, Kisten (Container-Chargen), Lagerübersicht (`StorageLocationController`); Etiketten (`StorageQrController`).
- `IMPLEMENTIERT` Vorlagen (`TemplateController`, `MaterialTemplate*`), Material-Import (`MaterialImportController`), PDF-Einkaufsimport (`docs/material/pdf-purchase-import.md`).
- `IMPLEMENTIERT` Lieferungen von Lieferanten (Status Entwurf, eingereicht, importiert, storniert) mit Lieferanten-Shop (`DepartmentSupplierDeliveryController`, `DepartmentSupplierShopController`); der Import bucht die Chargen ein, ohne Prüfung von Menge und Zustand beim Eingang.
- `IMPLEMENTIERT` Inventur nach Lagerorten (`InventoryTaskController`, `InventoryCountService`) und letzte Kontrolle von Kisten und Kombos (`MaterialCheckController`); Regeln in [02_core/07](../02_core/07_Material-Bestand-und-Chargen.md).
- Abweichung zum Core-Entscheid: Felder für Eigentümer, Herkunft und Wert bei Spende oder Leihe fehlen am `MaterialBatch`.

## Tests

Nicht in diesem Durchgang ausgeführt.

## Offen

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der **Eingang von Lieferungen** darf Zustand, Menge und ein freiwilliges Foto prüfen (freiwillig, nicht Pflicht). Ist: nicht vorhanden.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Lagerstruktur** (Adresse → Regal → Fach → Kiste): gemeinsame Vorlage für Department und Grossanlass.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Die Markierung **«Weiterverkauf»** gibt es im Department **nicht**.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Kombos und Vorlagen** bleiben unverändert.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Bewegungsbuch:** gemeinsame Struktur und Tabelle; das Department nutzt nur die Arten für eigenes Material (Eingang, Einlagern, Ausgabe an Aktivität, Rücknahme, Werkstatt, Verbrauch, Verlust, Entsorgung); Leihe, Rückgabe an den Eigentümer und Verkauf bleiben dem Grossanlass.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-28) Den **Verkauf** gibt es auch im Department (Buchungsdialog, #507); der Punkt oben gilt dafür nicht mehr.
