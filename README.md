<p align="center">
  <img src="frontend/public/logo.png" alt="eMatChef Logo" width="250">
</p>

<h1 align="center">eMatChef<sup><small>v4.01</small></sup></h1>

<p align="center">
  <a href="https://github.com/eMatChef/eMatChef1/actions/workflows/ci.yml?query=branch%3Adevelop"><img src="https://github.com/eMatChef/eMatChef1/actions/workflows/ci.yml/badge.svg?branch=develop" alt="CI"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-AGPL--3.0--or--later-blue" alt="License: AGPL-3.0-or-later"></a>
  <a href="https://discord.gg/cwfxNEDq"><img src="https://discord.com/api/guilds/1502291249372074024/widget.png?style=shield" alt="Discord"></a>
  <br/>
  <a href="https://translate.ematchef.ch/engage/ematchef/"><img src="https://translate.ematchef.ch/widget/ematchef/-/de_CH/svg-badge.svg" alt="Übersetzungsstatus Deutsch"></a>
  <a href="https://translate.ematchef.ch/engage/ematchef/"><img src="https://translate.ematchef.ch/widget/ematchef/-/en/svg-badge.svg" alt="Übersetzungsstatus English"></a>
  <a href="https://translate.ematchef.ch/engage/ematchef/"><img src="https://translate.ematchef.ch/widget/ematchef/-/fr/svg-badge.svg" alt="Übersetzungsstatus Français"></a>
  <a href="https://translate.ematchef.ch/engage/ematchef/"><img src="https://translate.ematchef.ch/widget/ematchef/-/it/svg-badge.svg" alt="Übersetzungsstatus Italiano"></a>
  <a href="https://translate.ematchef.ch/engage/ematchef/"><img src="https://translate.ematchef.ch/widget/ematchef/-/rm/svg-badge.svg" alt="Übersetzungsstatus Rumantsch"></a>
</p>

eMatChef verwaltet Material, Lager, Ausleihen und Aktivitäten von Vereinen und Organisationen, von der Abteilung bis zum Grossanlass.
Technisch: Vue-Frontend, Symfony-API, PostgreSQL.

## Die Idee

**eMatChef ist freie Software und ein gemeinschaftliches Projekt.** Der Quellcode steht unter der
[AGPL-3.0-or-later](LICENSE) und bleibt öffentlich. Ideen, Issues, Übersetzungen und Pull Requests sind ausdrücklich willkommen.

**Eine gemeinsame Plattform.** eMatChef wird bevorzugt zentral betrieben, vom Verein eMatChef. So können Organisationen Funktionen und Ressourcen
gemeinsam nutzen und voneinander profitieren. Daten, Benutzer, Rollen, Bestände und Projekte jeder Organisation bleiben dabei
getrennt und gehören der Organisation.

**Für gemeinnützige Vereine kostenlos.** Gemeinnützige Vereine nutzen die zentrale Plattform ohne Software-Lizenzgebühren
und grundsätzlich kostenlos.

**Andere Organisationen sind willkommen.** Wer als Firma oder andere Organisation die von uns betriebene Infrastruktur nutzt,
beteiligt sich fair an den Kosten für Hosting, Speicher, Backups, E-Mail, Domains und Monitoring. Das ist ein Beitrag an den
Betrieb, keine Lizenzgebühr für die Software.

**Self-Hosting ist möglich**, wie es die AGPL erlaubt. Wir empfehlen trotzdem die gemeinsame Plattform, weil dort die geteilten
Funktionen und der gepflegte Betrieb dazukommen.

Mehr dazu: [Betrieb und Kosten](https://docs.ematchef.ch/de/projekt/betrieb-und-kosten) · [Mitmachen](CONTRIBUTING.md) ·
[Name und Logo](TRADEMARK.md) · [Sicherheitslücke melden](SECURITY.md)

## Dokumentation: [docs.ematchef.ch](https://docs.ematchef.ch)

Die zentrale Dokumentation ist **[docs.ematchef.ch](https://docs.ematchef.ch)**:

- **Anleitung → Hilfe**: Benutzer-/Anwenderdokumentation
- **Anleitung → Entwicklung → [Testumgebung](https://docs.ematchef.ch/de/entwicklung/testumgebung)**: Umgebungen, Demo-Konten, Test-TOTP, Test-Mails
- **Technische Projektdokumentation** (Architektur, Domäne, Entwicklung, Deploy): [docs/](docs/README.md) in diesem Repository

Das GitHub-Wiki ist nur ein Einstieg und verweist auf docs.ematchef.ch; Inhalte werden dort nicht doppelt gepflegt.

### Wie kann ich helfen?

Vielen Dank für Ihre Unterstützung! Es gibt verschiedene Möglichkeiten, mitzumachen.

- Besuchen Sie unsere Testumgebung unter [https://dev.ematchef.ch](https://dev.ematchef.ch) (Testzugänge: [docs.ematchef.ch → Testumgebung](https://docs.ematchef.ch/de/entwicklung/testumgebung)). Sollten Sie einen Fehler entdecken, [eröffnen Sie bitte ein neues Issue](https://github.com/eMatChef/eMatChef1/issues/new).

- Um uns bei der Übersetzung von eMatChef in weitere Sprachen zu unterstützen, nutzen Sie bitte unser [Übersetzungstool](https://translate.ematchef.ch).

Um das Projekt lokal auf Ihrem Computer auszuführen, folgen Sie einer der Installationsanleitungen:

[Installation mit Docker unter Linux](https://github.com/eMatChef/eMatChef1/wiki/Development-install-on-linux)

[Installation mit Docker unter Windows + WSL2](https://github.com/eMatChef/eMatChef1/wiki/Development-installation-on-Windows)

[VS Code als Code-Editor einrichten](https://github.com/eMatChef/eMatChef1/wiki/Development-installation-on-Windows#setting-up-the-ide)

Sollten Sie bei der Einrichtung auf Probleme stoßen oder Fragen haben, keine Sorge, wir helfen Ihnen gerne weiter. Sie können auf unserem [Community-Discord-Server](https://discord.gg/cwfxNEDq) um Hilfe bitten. Wir unterstützen Sie bestmöglich bei der Einrichtung und dem Start.

Bevor Sie mit dem Programmieren beginnen, lesen Sie bitte unsere [Richtlinien für Mitwirkende](CONTRIBUTING.md).

Technischer Einstieg für Entwicklung (Architektur, Domäne, lokale Commands): [docs/README.md](docs/README.md).

- Machen Sie sich mit der [Dokumentation auf docs.ematchef.ch](https://docs.ematchef.ch) vertraut.
- Wählen Sie ein [Problem mit der Bezeichnung „gutes erstes Problem“](https://github.com/eMatChef/eMatChef1/issues) und versuchen Sie, es zu lösen.

## Lizenz

Copyright © Matthias Ruffieux und die eMatChef-Mitwirkenden.

eMatChef ist freie Software: Du kannst es unter den Bedingungen der GNU Affero General Public License, wie von der
Free Software Foundation veröffentlicht, weitergeben und verändern, entweder gemäss Version 3 der Lizenz oder (nach deiner Wahl)
jeder späteren Version (`AGPL-3.0-or-later`). eMatChef wird ohne jede Gewährleistung verbreitet. Wer eine veränderte Version
als Netzwerkdienst anbietet, muss den Nutzerinnen und Nutzern den Quellcode dieser Version anbieten (AGPL Abschnitt 13).
Volltext: [LICENSE](LICENSE).

Name und Logo «eMatChef» gehören dem Verein eMatChef und sind von der Code-Lizenz ausgenommen, siehe [TRADEMARK.md](TRADEMARK.md).
Die Dokumentation auf [docs.ematchef.ch](https://docs.ematchef.ch) steht unter
[CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/deed.de).
