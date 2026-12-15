# eMatHelp erweitern

Wo die Hilfe in der App liegt und wie Entwickler Themen, Fragen und Hinweise ergänzen.

eMatHelp ist das integrierte Hilfesystem von eMatChef. Es gehört zum normalen Quellcode und braucht für die Texte keine eigene Datenbank.

## Wo liegt was


| Teil                           | Ort im Hauptprojekt                                                                               |
| ------------------------------ | ------------------------------------------------------------------------------------------------- |
| Hilfe-Button                   | `frontend/src/components/layout/AppLayout.vue`, `frontend/src/composables/useHelpShortcut.ts`     |
| Seite → Hilfethema             | `frontend/src/config/gaHelp.ts`                                                                   |
| Hilfe-Fenster (Grossanlass)    | `frontend/src/components/grossanlass/GrossanlassHelpModal.vue`                                    |
| Info-Symbol an Feldern         | `frontend/src/components/grossanlass/GrossanlassHelpHint.vue`                                     |
| Ausführliche Grossanlass-Hilfe | `frontend/src/views/grossanlass/GrossanlassHilfeView.vue`, Route `/:departmentId/help/ga/:topic?` |
| Department-Hilfe               | `frontend/src/views/HelpView.vue`, `frontend/src/views/help/HelpDokumentationView.vue`            |
| Texte                          | `frontend/src/locales/*.json`, unter `grossanlass.help.*`                                         |


## Neues Hilfethema für eine Grossanlass-Seite

1. In `config/gaHelp.ts` einen Eintrag in `GA_HELP_TOPICS` ergänzen: `id`, `group` (`start`, `setup`, `planning`, `procurement`, `material`, `guest`), `routeNames` (die Routennamen, für die das Thema gilt; die erste ist das Ziel von «Seite öffnen») und `faq` (Ids der häufigen Fragen).
2. Die Texte in den Übersetzungsdateien ergänzen: `grossanlass.help.topics.<id>.title`, `.summary` und je Frage `.faq.<faqId>.q` und `.a`.
3. Für eine Seite ohne eigenes Thema zeigt die App das Ersatzthema `overview`.

## Info-Symbol an einem Feld

`<GrossanlassHelpHint field="..." :label="..." />` neben das Feld setzen. Der Text liegt unter `grossanlass.help.fields.<field>`. Das Label dient Screenreadern.

## Texte und Übersetzungen

Alle Texte laufen über das bestehende i18n-System. Organisationsspezifische Varianten (Pfadi, Cevi, Jubla) fallen auf die allgemeine Fassung der Sprache zurück, danach auf die allgemeine Sprach-Fallback-Kette. Gepflegt werden die Übersetzungen der App über Weblate; diese Dokumentation wird nur auf Deutsch geschrieben.

## Tests

`frontend/src/config/gaHelp.spec.ts` und `frontend/src/components/grossanlass/GrossanlassHelpHint.spec.ts`.

## Regel

Die Hilfe wird bei jeder Änderung an einer Funktion oder Seite im selben Arbeitsschritt mitaktualisiert: Thema, Fragen, Hinweise und die Seiten auf docs.ematchef.ch.

Interaktive Touren und das Onboarding sind eigene Funktionen und nicht Teil von eMatHelp.
