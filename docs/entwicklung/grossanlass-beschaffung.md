# Grossanlass: Beschaffung übernehmen und bündeln

Wie Materialwünsche kategorisiert, der Beschaffung zugeordnet und mit bestehenden Positionen gebündelt werden.

Im Bedarf-Pool (Beschaffung → Bedarf) ordnet die Materialverwaltung Materialwünsche einer Beschaffungsposition zu. Ein Wunsch bleibt dabei immer ein eigener Datensatz: Name, Beschreibung, Menge, Einheit, Ressort, Runde und Zeitraum werden nie überschrieben. Die Position hat einen eigenen Namen und führt alle zugeordneten Originalwünsche auf.

::: danger TESTUMGEBUNG
Die Beispiele gelten für Entwicklung und Staging mit Testdaten.
:::

## Beschaffungszuständigkeit

Jeder Wunsch hat eine Zuständigkeit:

- **Ressort beschafft selbst**: Der Wunsch kommt nicht in die zentrale Beschaffung. Er bleibt für das Ressort sichtbar und bearbeitbar und erscheint im Bedarf-Pool unter «Vom Ressort selbst beschafft».
- **Zentrale Beschaffung**: Der Wunsch kann einer Position zugeordnet werden.
- **Noch nicht festgelegt**: Zustand bestehender Wünsche. Eine zentrale Übernahme ist erst möglich, wenn die Zuständigkeit ausdrücklich gesetzt wurde.

Die Zuständigkeit ist in «Grundeingabe bearbeiten» und im Dialog «Kategorisieren» einstellbar (auch für mehrere Wünsche). Vorhandene abweichende Kategorien oder Zuständigkeiten werden nur nach Bestätigung überschrieben; schlägt ein Wunsch der Auswahl fehl, wird nichts gespeichert.

## Kategorisieren übernimmt nichts

«Kategorisieren» setzt nur Kategorie und Zuständigkeit. Bei «Zentrale Beschaffung» zeigt eMatChef anschliessend passende bestehende Positionen. Ein Wunsch verlässt den offenen Pool erst, wenn die Zuordnung gespeichert ist.

## Ähnliche Positionen

eMatChef vergleicht Name (auch normalisierte Schreibweise, z. B. «30x50» und «30 × 50 mm»), Originalwünsche der Position, Kategorie, Einheit und Beschreibung. Treffer erscheinen in Stufen:

- **Exakte Übereinstimmung**
- **Sehr ähnlich**
- **Möglicherweise passend**

Unterschiedliche Masse gelten nicht als derselbe Artikel. Kategorie und Einheit beeinflussen nur die Reihenfolge. Es ist ein Vorschlag, nichts wird ohne Bestätigung zusammengeführt. Pro Vorschlag stehen «Zu dieser Position hinzufügen», «Position ansehen» und «Neue Position erstellen» zur Verfügung. Positionen, die das Ressort selbst beschafft, werden nicht vorgeschlagen.

## Mengen

- Unterschiedliche Einheiten werden nicht summiert (es gibt keine Umrechnung).
- Wurde die Menge einer Position von Hand festgelegt, zeigt eMatChef beim Hinzufügen die bisherige Wunschsumme, die bisherige Beschaffungsmenge, den zusätzlichen Bedarf und eine vorgeschlagene neue Menge. Du bestätigst den Vorschlag oder legst bewusst eine andere Gesamtmenge fest.
- Eingefrorene Positionen (nach der ersten Anfrage) behalten ihre Menge; der zusätzliche Bedarf wird als Abweichung angezeigt.
- Bestellte, teilweise erhaltene oder erhaltene Positionen nehmen keine Wünsche mehr auf.

## Neue Position

Aus einem einzelnen Wunsch wird der Originalname als Positionsname vorgeschlagen. Bei mehreren Wünschen musst du den Positionsnamen bewusst bestätigen oder anpassen.
