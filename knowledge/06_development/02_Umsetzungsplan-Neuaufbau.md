# 02 Umsetzungsplan Neuaufbau (Rollen, Berechtigungen, IDs, QR, Ausgangsschema)

Status: **Umgesetzt** – auf `develop` seit 2026-12-06 (PR #378); freigegeben durch Entscheid PO, 2026-10-26. Das Dokument bleibt als Begründung der Entscheide; der Ist-Stand steht in [02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md). Ersetzt den früheren Entwurf «Umsetzungsplan Berechtigungsarchitektur». Keine Umsetzung ohne Freigabe; Commits nur nach Freigabe und ohne KI-Hinweise (`AGENTS.md`).

**Ziel:** Rollen, Berechtigungen, ID-Format, QR-System und Datenbankschema werden in **einem** Neuaufbau auf die bestätigten Zielbilder umgestellt; die Daten aller Umgebungen werden gelöscht und über die Seeds neu erzeugt.

**Fachliche Grundlage (verbindlich, dort nachlesen statt hier wiederholen):**

| Thema | Dokument |
| --- | --- |
| Rollenarchitektur, Rollenkatalog `dep-`/`ga-`, Admin `org`/`sub`, Superadmin/Webadmin als Zusatzrechte, vier Schichten | [02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md) |
| GA-Mitgliederverwaltung (wer vergibt welche Rolle, mehrere `ga-mw`, Aussperrschutz) | [04_grossanlass/01](../04_grossanlass/01_Grundstruktur-und-Berechtigungen.md#festgelegte-rechte-mitgliederverwaltung-zielbild) |
| ID-Format, Präfix-Register (142 Präfixe, 18 Ausnahmen), Jahresregel, Ausgangsschema, Seeds | [02_core/03](../02_core/03_ID-Generator.md) |
| QR-Code-Format, zentrale Auflösung, Prüfzeichen, Lebenszyklus, externe Ansicht, Ratenbegrenzung | [02_core/02](../02_core/02_Public-Codes-und-QR.md) |
| Einordnung zentral / GA | [01/05/04](../01_architecture/05_Modularchitektur/04_Zentral-und-Bereichserweiterungen.md) |

**Technik:** Symfony 6.4, Doctrine ORM 2, PostgreSQL 16, PHPUnit 11, Vue 3 / TypeScript / Vitest, Playwright (E2E). Lokal über `docker compose` (Dienste `backend`, `frontend`, `db`).

## Rahmenbedingungen

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Keine produktiven Daten, keine echten Etiketten im Einsatz; alle Datenbanken dürfen gelöscht werden. Seeds für GA und Department bleiben und werden umgestellt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Keine zweite, parallele Berechtigungslogik; neue Klassen ersetzen bestehende Prüfungen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Kein Laufzeitschalter, der Berechtigungen im Entwicklungsmodus aufhebt. Heutige GA-Rechte sind vorläufiger Entwicklungsstand; sie werden auf die neuen Kürzel abgebildet und bleiben erhalten, bis sie je Funktion festgelegt sind (Ausnahme: bereits festgelegte Mitgliederverwaltung).
- **Zeitkritisch:** Der Grossanlass soll ab 2026-11-08 mit echten Daten genutzt werden. Nach Beginn der echten Datenerfassung ist ein Neuaufbau nur noch mit Datenmigration möglich. Entweder der Neuaufbau ist vor dem Start der echten Erfassung abgeschlossen, oder der Start wird verschoben – Entscheid PO vor Beginn der Umsetzung.
- Vorsicht `mvdb`: Ein Neustart des Backend-Containers führt `doctrine:migrations:migrate` auf `mvdb` aus. Das Löschen und Neuaufbauen von `mvdb` erst in Task 10 und nur nach ausdrücklicher Freigabe.

## Prüfschwerpunkte

1. Globale Admins im Scope verlieren oder gewinnen beim Umstellen einer Stelle Rechte, weil Stellen Admins heute unterschiedlich behandeln → je Bereich ein Test mit «Admin im Scope ohne Mitgliedschaft».
2. Ein Schreibweg (MiData-Synchronisierung, Beitritt, Seed, Befehl) erzeugt eine Rolle des falschen Department-Typs → Doctrine-Prüfung beim Schreiben (Task 5) plus Prüfbefehl nach dem Neuaufbau (Task 10).
3. Eine Entity fehlt im Präfix-Register oder hat eine falsche Jahresregel → Reflection-Test über alle Klassen in `backend/src/Entity` (Task 1).
4. Ein QR-Code mit Tipp- oder Lesefehler trifft ein falsches Objekt → Prüfzeichen-Test über alle Einzelfehler und Nachbarvertauschungen (Task 2); Korrekturvorschlag nur innerhalb eigener Departments.
5. Ein Scanner mit falschem Tastaturlayout verfälscht `:` und `/` → Parser erkennt den 18-stelligen Code am Ende der Eingabe (Task 7).

---

> **Reihenfolge (Entscheid PO, 2026-10-26):** ID und QR werden vorgezogen: 4 → 5 (Teil «automatische Vergabe») → 7 → 8 (nur `entityId.ts`), danach 3, 5 (Rollen-Wächter), 6, Rest von 8, 9, 10. Stand: Task 4 und 5 «Vergabe» committet, Task 7 umgesetzt (ungeprüft durch PO), `entityId.ts` angepasst; die Entwicklungsdatenbank `mvdb_neu` ist mit dem neuen Schema und den Demo-Szenarien aufgebaut.

## Phase A – Bausteine ohne Schemaänderung

### Task 1: ID-Format und Präfix-Register

**Dateien:** neu `backend/src/Util/Id/IdRegistry.php`, `backend/src/Util/Id/IdYearResolver.php`; ändern `backend/src/Util/IdGenerator.php`, `backend/src/Util/GrossanlassIdGenerator.php` (wird überflüssig, Aufrufer auf Registry umstellen); Tests `backend/tests/Util/Id/IdRegistryTest.php`, `IdGeneratorV2Test.php`.

**Schnittstellen:**
- `IdRegistry::prefixFor(string $entityClass): string`; `::yearRuleFor(string $entityClass): string` (`none`, `created`, `booking`, `event`, `activity`); `::all(): array`. Inhalt = Register aus [02_core/03](../02_core/03_ID-Generator.md#präfix-register-entscheid-po-2026-10-26).
- `IdGenerator::forEntity(object $entity, ?int $year = null): string` – 20 Zeichen: Präfix (3) + Zufall (17), bzw. Präfix (3) + Jahr (4) + Zufall (13); Alphabet Crockford-Base32 klein.
- `IdYearResolver::yearFor(object $entity): int` – `created`: `BusinessClock::now($department)`; `booking`: Buchungsdatum; `event`: Jahr von `department_grossanlass_config.planned_event_start`; `activity`: Jahr der Aktivität.
- `IdGenerator::isValid(string $id): bool` prüft das Muster, nicht eine feste Länge.

- [ ] Tests: jede Klasse in `backend/src/Entity` ist im Register oder in der Ausnahmeliste (18 Einträge); Präfixe eindeutig, 3 Kleinbuchstaben, erstes Zeichen ∈ `o m a w f g p s x`; Länge 20; Jahresformat enthält das aufgelöste Jahr; 1 Mio. generierte IDs ohne Duplikat.
- [ ] Implementieren. Commit nach Freigabe.

### Task 2: QR-Code-Format mit Prüfzeichen

**Dateien:** neu `backend/src/Service/Public/PublicCodeFormat.php`, `frontend/src/utils/publicCodeFormat.ts` (gleiche Logik); Tests beidseitig.

**Schnittstellen:**
- Alphabet `0123456789ABCDEFGHJKMNPQRSTVWX`; Code 18 Zeichen = 2 × (8 Zufall + 1 Prüfzeichen).
- `PublicCodeFormat::generate(): string`; `::normalize(string $input): ?string` (Gross-/Kleinschreibung egal, Bindestrich und Leerzeichen entfernen, letztes 18er-Vorkommen in einer URL erkennen); `::isValid(string $code): bool`; `::faultyBlock(string $code): ?int`; `::formatForPrint(string $code): string` (`XXXXXXXXX-XXXXXXXXX`); `::singleErrorCandidates(string $code): list<string>`.
- Prüfverfahren je Block: gewichtete Summe modulo einer Primzahl ≥ 31 über die Zeichenwerte, so dass jeder Einzelfehler und jede Vertauschung benachbarter Zeichen erkannt wird.

- [ ] Tests: für eine Stichprobe von Codes werden **alle** Einzelfehler und **alle** Nachbarvertauschungen erkannt; `normalize('https://qr.ematchef.ch/7k2q9x4d3-8m3p6r1t5')` und eine durch US-Layout verfälschte URL liefern denselben Code; Backend und Frontend liefern für dieselben Testvektoren dasselbe Ergebnis.
- [ ] Implementieren. Commit nach Freigabe.

### Task 3: Rollenkatalog und Berechtigungsmatrix

**Dateien:** ändern `backend/src/Service/MembershipRoleCatalog.php`, `backend/src/Enum/DepartmentRole.php` (Admin-Kürzel `sa`/`org`/`sub` entfernen, neue Werte); neu `backend/src/Security/Permission/DepartmentPermission.php`, `DepartmentPermissionMatrix.php`, `backend/src/Service/Security/DepartmentPermissionChecker.php`; ändern `backend/src/Service/Grossanlass/GrossanlassAccessRoles.php` (neue Kürzel); Tests `MembershipRoleCatalogTest`, `DepartmentPermissionMatrixTest` (Schnappschuss), `DepartmentPermissionCheckerTest`.

**Schnittstellen:**
- `MembershipRoleCatalog::rolesFor(bool $grossanlass): list<string>` – Department `dep-mw`, `dep-dc`, `dep-l1`, `dep-l2`, `dep-l3`, `dep-u`; GA `ga-mw`, `ga-cmw`, `ga-dc`, `ga-komm`, `ga-spon`, `ga-lw`, `ga-clw`, `ga-bl`, `ga-hv`, `ga-subhv`, `ga-u`, `ga-b`, `ga-h`.
- `::assertAllowed(Department $d, string $role): void` (wirft `InvalidMembershipRoleException`); `::canAssign(string $actorRole, string $targetRole, bool $grossanlass): bool` – GA gemäss festgelegter Mitgliederverwaltung, Department gemäss heutiger Rangregel mit neuen Kürzeln.
- `DepartmentPermissionMatrix::rolesFor(string $permission, bool $grossanlass): list<string>`, `::adminScopeGrants(string $permission): bool`, `::all()`.
- `DepartmentPermissionChecker::can(?User $user, ?string $departmentId, string $permission): bool`, `::deny(…): ?JsonResponse`, `::membershipRole(User, string): ?string`. Leere Department-ID → `false`. Superadmin → `true`. Admin im Scope gemäss `adminScopeGrants`.
- Anfangsmatrix: heutige Rechte, abgebildet `mw`→`dep-mw`/`ga-mw`, `dc`→`dep-dc`/`ga-dc` usw. Rechte und Quellen: `department.manage` (heute `DepartmentAccessGuard::canManage`, im GA nach Grundsatz 1 nur noch `ga-mw`, `ga-cmw`, `ga-dc` – Entscheid PO je Funktion offen, bis dahin diese drei), `members.manage`, `groups.manage_all`, `join_requests.manage`, `inventory.manage`, `repair_templates.manage`, `calendar.manage`, `department_inbox.manage`, `found_items.manage`, `accounting.manage`, `accounting.view`, `addresses.manage`, `supplier_shop.use`, `supplier_deliveries.view`, `material.photos.manage`, `material.import`, `templates.import_export`, `workshop.manage`, `workshop.photos.upload`, `issue.photos.manage`, `print_catalog.manage`, `displays.manage`; Aktivitätsrechte (`activities.*`) werden in Task 6 aus `ActivityAccessService` abgeleitet.

- [ ] Tests: Schnappschuss der Matrix; Checker für jede Rolle beider Typen, Nicht-Mitglied, Admin im/ausser Scope, Superadmin; GA-Vergaberegeln gemäss Tabelle in [04_grossanlass/01](../04_grossanlass/01_Grundstruktur-und-Berechtigungen.md#festgelegte-rechte-mitgliederverwaltung-zielbild) inkl. Aussperrschutz (letzter `ga-mw`/`ga-dc`).
- [x] Implementiert (Stand 2026-10-27, ungeprüft durch PO): `MembershipRoleCatalog` (`rolesFor`, `assertAllowed`, `canAssign` mit neuen Kürzeln, `canRemoveHolder` für den Aussperrschutz), `InvalidMembershipRoleException`, `DepartmentPermission`, `DepartmentPermissionMatrix`, `DepartmentPermissionChecker`; Tests grün. Bewusst noch nicht umgestellt (gehört zu Task 6, sonst bricht die laufende Anwendung mit den gespeicherten Kürzeln): alte Konstanten `PFADI`/`GROSSANLASS`/`ALL`, `canAssignLegacy` (alte `canAssign`, wird in 6a entfernt), `Enum/DepartmentRole.php`, `GrossanlassAccessRoles`. Matrix-Zeilen sind aus den heutigen lokalen Rollenlisten abgeleitet; Admin im Scope nur dort, wo der Code heute `canAdministerDepartment` prüft. Commit nach Freigabe.

## Phase B – Schema und Schreibwege

### Task 4: Entities und neues Ausgangsschema

**Dateien:** alle `backend/src/Entity/*.php` (ID- und Fremdschlüsselspalten `type: 'string', length: 25`, kein `columnDefinition: 'CHARACTER(n)'`); `backend/src/Entity/PublicCode.php` (Typen inkl. `ga_place`, `ga_pack`, `ga_user_card`; Status aktiv/widerrufen/inaktiv; `redirect_to_code`; Scan-Zählung); GA-Entities ohne eigene `public_code`-Spalte; `backend/migrations/` → alte Migrationen nach `backend/migrations-archive/` (nicht in `migrations_paths`), neue Basismigration aus den Entities; bekannten Mapping-Fehler beheben (doppelter Index `activity_grossanlass_round_form`, `docs/grossanlass/OFFENE-PUNKTE.md`).

- [ ] Leere Test-DB: `doctrine:migrations:migrate` mit nur der Basismigration läuft; `doctrine:schema:validate` grün.
- [ ] Commit nach Freigabe.

> **Stand 2026-10-27 (Task 5b und Task 6, Backend, ungeprüft durch PO):** `MembershipRoleGuardSubscriber` und `ProfileAdminRoleGuardSubscriber` sind aktiv; `AdminCapabilityRegistry::withGlobalRole` ersetzt `profileRolesForGlobalRole` (Superadmin ersetzt `org`/`sub`, Entscheid PO 2026-10-27). Alle Rollenlisten im Backend nutzen `DepartmentPermissionMatrix::allows()`; `DepartmentRole` und `RoleHierarchyService` sind entfernt, `MembershipRoleCatalog` kennt nur noch `dep-*`/`ga-*`. Seeds (`organisationen.json`) und Backend-Tests sind umgestellt. **Frontend (Stand 2026-10-27):** `normalizeDeptRole` und `authStore.currentDepartmentRole` liefern die Kurzform ohne Präfix (die UI-Regeln bleiben unverändert); die API nimmt nur qualifizierte Rollen an (Entscheid PO, 2026-10-27; das Frontend sendet über `toRoleCode`), gespeichert und zurückgegeben wird immer `dep-*`/`ga-*`. Die Rollenlisten und GA-Regeln im Frontend (`utils/grossanlassAccess.ts` u. a.) bleiben vorerst als Spiegel in Kurzform. `mvdb_neu` ist umgesäet und im Browser mit `ga-mw`, `matwart` und `leader1` geprüft.

### Task 5: Automatische Vergabe und Schreibprüfungen

**Dateien:** ändern `backend/src/EventListener/IdGeneratorSubscriber.php` (Registry + Jahresauflösung); alle expliziten `IdGenerator::generate13*`/`generate12*`/`GrossanlassIdGenerator::unique`-Aufrufe in Services und Controllern entfernen bzw. auf `forEntity` umstellen; neu `backend/src/EventListener/MembershipRoleGuardSubscriber.php`, `ProfileAdminRoleGuardSubscriber.php`; `AdminCapabilityRegistry::withGlobalRole(array $roles, string $globalRole): list<string>` (behält `ROLE_USER`, `ROLE_WEBADMIN`, `ROLE_SUPERADMIN` als Zusatzrecht; genau eine Adminrolle `org`/`sub`).

- [ ] Tests: Mitgliedschaft mit Rolle des falschen Typs → Ausnahme; Profil mit `org` und `sub` → Ausnahme; Superadmin + Webadmin + `org` zulässig, falls fachlich gewünscht (Entscheid offen: darf ein Superadmin zusätzlich `org`/`sub` haben?).
- [ ] Voller Backend-Testlauf; Ausnahmen aus Seeds/Befehlen/MiData/Beitritt/GA-Anlage beheben.
- [ ] Commit nach Freigabe.

## Phase C – Verwendung umstellen

### Task 6: Rollenlisten durch Prüfstelle ersetzen

Je Bereich ein Teilschritt mit Test vor und nach der Umstellung: (a) Mitglieder, Beitritte (`DepartmentController`, `JoinRequestController`, `JoinRequestManagerNotificationService`, `AdminJoinRequestManagerScope`); (b) Gruppen (`GroupAccessService`); (c) Inventur, Reparaturvorlagen, Kalender, Department-Inbox, Fundsachen; (d) Buchhaltung (`AccountingMwOrDcTrait`, `MediaFileAccessService`); (e) Material, Vorlagen, Druckkatalog, Lieferanten, Adressen; (f) Werkstatt, Fotos, Displays; (g) Aktivitäten (`ActivityAccessService`, `ActivityController`); (h) `DepartmentAccessGuard` als Fassade; (i) GA: `GrossanlassAccessRoles`/`GrossanlassAccessService` auf neue Kürzel, Mitgliederverwaltung gemäss Festlegung; (j) MiData-Zuordnung (`MiDataSupportedRoleCatalog`, `MiDataGroupImportService`) auf `dep-mw`/`dep-dc`.

- [ ] Nach (j): Suche nach Rollenliteralen ohne Präfix in `backend/src` (ausser Katalog) liefert keine Treffer. Commit je Teilschritt nach Freigabe.

### Task 7: Zentrales QR-System

**Dateien:** neu `backend/src/Controller/QrResolveController.php` (`GET /api/qr/{code}`, Ratenbegrenzung je IP über Symfony RateLimiter), Ausbau `backend/src/Service/Public/PublicCodeService.php` (alle Typen inkl. GA, Lebenszyklus, Korrekturvorschlag nur in Departments des Benutzers); bestehende `PublicLookupController`, `StorageQrController::lookup*` und GA-Resolver entfallen; Druck (`Service/Print/MaterialQrPdfService.php`, `StorageQrService`, GA-Druck): Stufe H, ein Code pro Etikett, Klartext mit Typ, Druckbild `XXXXXXXXX-XXXXXXXXX`; Frontend: Route `/:code` auf dem QR-Host mit externer/interner Ansicht je Typ, Entfernen der `/i/…`-Routen, `utils/scanParser.ts` neu (nur Code erkennen, dann zentral auflösen), `devices.`-Hub und App-Scanner nutzen die zentrale Auflösung.

- [ ] Tests: Auflösung je Typ extern/intern gemäss Tabelle in [02_core/02](../02_core/02_Public-Codes-und-QR.md#entscheidungen-und-geplantes); widerrufen → «nicht mehr gültig»; gelöscht → «nicht mehr aktiv»; überführte Charge → Weiterleitung; Ratenbegrenzung greift; Korrekturvorschlag nie für fremde Departments.
- [ ] Commit nach Freigabe.

### Task 8: Frontend-Grundlagen

`frontend/src/utils/entityId.ts` (Muster statt 12 Hex), Rollenkürzel und Labels (`locales/*.json`, `utils/departmentMemberRoles.ts`, `utils/grossanlassAccess.ts`) auf `dep-`/`ga-`; Typecheck und Vitest grün. Die vollständige Ablösung der 43 Frontend-Rollenlisten durch Rechte aus dem Backend bleibt ein eigener späterer Plan.

### Task 9: Seeds und Demodaten

`Service/Demo/Organisation/DemoOrganisationCatalog.php` (Rollen je Typ), `DemoOrganisationSeeder.php`, Szenarien (`Service/Demo/Scenario/*`), `Service/Bootstrap/Demo*`, `Service/Demo/DemoStableCodes.php` (reproduzierbare 18-stellige Codes mit Prüfzeichen aus Szenario + Seed-Schlüssel), `Command/CreateRoleUsersCommand.php`, `CreateTestUserCommand.php`, `EnsureE2eUserCommand.php`, `SuperadminBootstrapService.php`. Test: `app:demo:verify` (bzw. Szenario-Tests) grün auf leerer DB.

**Ergänzung Seeds und Zeitreise (Entscheid PO, 2026-10-29), Zuständigkeit Chat A:** Die Seeds werden für **alle vier Szenarien** (Grossanlass Event, Grossanlass Camp, Grossanlass Einrichtung, normales Department) fertiggestellt bzw. so erweitert, dass sie mit dem neuen Schema, den Rollen `dep-`/`ga-`, den IDs und den QR-Codes funktionieren (feste Daten, reproduzierbare Codes). Die **Fachzeit (BusinessClock) lässt sich nur an Seed-Departments verschieben** (`demo_mode`, in Entwicklung zusätzlich Zeitreise; in `prod` wirkt ein Versatz an einem Nicht-Demo-Department nicht, so bereits im Code). Beim Verschieben soll man **nur das sehen, was zu diesem Zeitpunkt wirklich geschieht**: Der Seed ist eine **Zeitleiste von Schritten** (Zeitpunkt, Aktion über die echten Dienste). Auf Zeitpunkt T stehen alle Schritte bis T angewendet; wird die Uhr zurückgestellt, wird zurückgesetzt und bis zum neuen Zeitpunkt neu abgespielt (Empfehlung des Masters; Alternative wäre das Filtern aller Abfragen nach Gültigkeit, was jede Abfrage ändert). Der Entwurf wird dem Master vorgelegt, bevor er umgesetzt wird. Ergänzungen des PO (2026-10-29, siehe [08](./08_Entwurf-Seeds-und-Zeitleiste.md)): Die Uhr läuft ab dem eingestellten Zeitpunkt weiter, die Schnellwahl («6 Monate vor dem Anlass» bis «Rückbau») zeigt jeweils nur den dazu passenden Stand; Zurücksetzen auf den Seed nur per Knopf im gelben Demo-Banner (nur Seed-Daten, eigene Anlässe und Departments bleiben bis zum Hard-Reset durch einen Admin); die Organisationsebene und die Logins von docs.ematchef.ch gehören zu den Seeds.

## Phase D – Neuaufbau und Abnahme

### Task 10: Datenbanken neu aufbauen und prüfen

- [x] Freigabe PO (2026-10-27): nur `mvdb_neu` wird gelöscht und neu aufgebaut; die alte `mvdb` bleibt als Backup unverändert, Test-DBs werden nicht gelöscht.
- [x] (2026-10-29, Freigabe des PO im Chat A: «Ja, du darfst mvdb_neu neu aufbauen (nur mvdb_neu, die alte mvdb bleibt unberührt)») `mvdb_neu` gelöscht und mit der Basismigration neu angelegt (1059 Abfragen), `doctrine:schema:validate` bis auf die zwei bekannten `lower(name)`-Indizes sauber, `app:demo:sync --all` und `app:demo:verify --all` grün, `app:integrity:check` «Integrität OK». Vorher Sicherung `/tmp/claude-1000/backup/mvdb_neu-pre-rebuild-20261029-1956.dump` mit geprüfter Wiederherstellung. Gefunden und behoben: ALTER-Anweisungen für die Shop-Spalten standen in der Basismigration vor dem CREATE der Konfigurationstabelle (Chat B), nach hinten verschoben. Anmeldung mit 12 Demo-Konten ohne MFA geprüft (inkl. der neuen Rollen-Konten); `superadmin`, `orgchef`, `suborgchef` verlangen wie vorgesehen MFA.
- [x] (umgesetzt: `IntegrityChecker`, `IntegrityCheckCommand`, Integrationstest; `mvdb_neu` meldet «Integrität OK») Prüfbefehl `app:integrity:check` (neu, nur lesend): Rollen passen zum Department-Typ; höchstens eine Adminrolle je Profil; alle IDs passen zum Register; alle QR-Codes gültig (Prüfzeichen); keine GA-Codes ausserhalb der zentralen Tabelle.
- [x] (2026-10-29, ohne E2E) Voller Backend-Testlauf 1579 Tests grün, Frontend-Typecheck sauber, Vitest 781 Tests grün. E2E: die Specs `ga-event-demo` und `ga-build-demo` wurden übersprungen (4 skipped, Voraussetzung nicht gesetzt), ein E2E-Lauf steht aus (Frage in `06`).
- [ ] `knowledge/` nachführen: Ist-Abschnitte in 02_core/01–03, 04_grossanlass/01, 01_architecture/03 und 08.

## Arbeitsumgebung für die Umsetzung

- Regeln: `AGENTS.md` (u. a. keine KI-Hinweise in Commits/Code/Doku), `CLAUDE.md` (Reihenfolge knowledge → `.arch-index` / Graphify → LSP → Code).
- Abhängigkeiten nachschlagen: `knowledge/06_development/01_Codeanalyse-Indizes.md` (`.arch-index/*.tsv`, `graphify path|explain`); nach Schemaänderungen Indizes gezielt aktualisieren.
- Backend-Tests: `docker compose exec -T -e EMATCHEF_TEST_DB_URL=<DATABASE_URL mit DB val_proc_test> backend php -d memory_limit=2G vendor/bin/phpunit`; Test-DB vorher migrieren; nie zwei Läufe gleichzeitig; Integrationstests über `tests/Wiring/FreshKernel.php`.
- Frontend: `docker compose exec -T frontend npx vitest run <Dateien>`; Typecheck dauert > 2 Min.

## Aufwand (vorsichtig) und Reihenfolge

| Phase | Aufwand |
| --- | --- |
| A (Tasks 1–3) | 2–3 Tage |
| B (Tasks 4–5) | 2–3 Tage |
| C (Tasks 6–9) | 6–9 Tage |
| D (Task 10) | 1 Tag |

Gesamt etwa 11–16 Arbeitstage. Abhängigkeiten: 1 → 4 → 5; 2 → 7; 3 → 5 → 6; 4–8 → 9 → 10.

## Entscheidungen vor Beginn (Entscheid PO, 2026-10-26)

1. `ENTSCHIEDEN` Der Start der echten GA-Datenerfassung wird verschoben, bis Task 10 abgenommen ist.
2. `ENTSCHIEDEN` Ein Superadmin darf zusätzlich eine Adminrolle `org`/`sub` haben.
3. `ENTSCHIEDEN` `department.manage` im GA: `ga-mw`, `ga-cmw`, `ga-dc`; die übrigen GA-Rollen verlieren diese Schreibrechte bewusst (Grundsatz 1).
4. `ENTSCHIEDEN` Tasks nacheinander in einer Sitzung; nach Task 3, 5, 6a–j und 7 ist eine unabhängige Prüfung durch einen einzelnen Agenten zulässig, nacheinander, nie parallel.
5. `ENTSCHIEDEN` Präfix-Register und Jahresregeln gelten wie in [02_core/03](../02_core/03_ID-Generator.md#präfix-register-entscheid-po-2026-10-26).
6. `ENTSCHIEDEN` Superadmin darf alles, auch alle GA-Endpunkte ohne Mitgliedschaft. Admin im Scope (`org`/`sub`) auf GA-Endpunkten vorerst nur Mitgliederverwaltung; alle anderen GA-Endpunkte nur für Mitglieder.
7. `ENTSCHIEDEN` `ga-b` und `ga-u` erhalten in der Anfangsmatrix dieselben Rechte wie heute `u`. Festgelegt für `ga-b`: sieht das zugeordnete Ressort bzw. Bauprojekt und meldet dort Materialbedarf. Wo heutige `u`-Rechte darüber hinausgehen: als `UNKLAR` festhalten, nicht eigenmächtig ändern.
8. `ENTSCHIEDEN` `ga-komm`, `ga-spon`, `ga-lw`, `ga-clw`: keine Mitgliederverwaltung.
9. `ENTSCHIEDEN` `ga-bl` ändert oder entfernt nur `ga-u`/`ga-b`, die ausschliesslich in Gruppen seines Ressort-Zweigs sind; beim Aufnehmen muss gleichzeitig eine Gruppe in seinem Zweig zugewiesen werden.

## Phase E – Grossanlass-Umsetzung (eigener Chat, nach Phase D)

Fachliche Grundlage: [04_grossanlass](../04_grossanlass/README.md); Liste der Abweichungen mit Terminen: [12](../04_grossanlass/12_Umsetzungsstand-und-Plan.md) (Gruppe A bis 2026-11-08). Grundsatz: Jede Datei wird in **einem** Durchgang geändert; vor jedem Task die betroffenen Dateien mit `.arch-index/` messen. Pro Task zusammen: Backend, Frontend, Hilfethema der geänderten Seiten, Tests, Nachführen von Moduldokument, Nummer in 12 und diesem Plan.

### Task E0: Hilfe-Gerüst

Vor E1 und unabhängig vom Neuaufbau möglich ([02_core/09](../02_core/09_Hilfesystem-eMatHelp.md), Arbeitsvorrat Task 16): Verzeichnis der Seiten (Seite → Schnellhilfe, Docs-Seite, Screenshot) für Department und Grossanlass, Prüftest «jede Seite hat einen Eintrag», Struktur `/de/hilfe/department|grossanlass/…` im Repository `documentation`, Playwright-Lauf für die Screenshots. Danach gehört in **jeden** Task von E1 bis E4 für jede geänderte Seite: Schnellhilfe und Docs-Seite im selben Schritt. Die **Screenshots entstehen erst ganz am Schluss**, wenn alle Seiten und die Seeds (Arbeitsvorrat Task 13) stehen (Entscheid PO, 2026-10-28); bis dahin zeigen die Docs-Seiten Platzhalter, und der Prüftest meldet fehlende Bilder nur als Hinweis, nicht als Fehler.

### Task E1: Schema-Ergänzung im Ausgangsschema

> **Stand 2026-10-27 (ungeprüft durch PO):** Umgesetzt in Entities und Basismigration (Block «Ergänzungen Task E1»): Konfiguration (`material_logistics_separate`, `procurement_approval_limit`, `procurement_approver_user_id`, `workshop_place_id`), Wunschzeile (`organizer_group_id`, `organizer_user_id`, beide leer erlaubt: die Pflicht gilt im Wunsch-Ablauf, Task E3 b), Mitgliedschaft (`is_role_chief`, Teil-Unique je Department und Rolle, Aussperrschutz in `MembershipRoleCatalog::canRemoveHolder`), Rolle `ga-archiveviewer` (Katalog, Vergaberegeln, Matrix ohne Rechte, Labels, Frontend), Department (`archived_at`, `archived_by_user_id`, `archive_reason`). **Offen:** `last_stage` bleibt bis zum Durchgang, der die Fein-Runde entfernt (A9); A12 (Firmenkategorien, Kontaktprotokoll) und A15 (Einmalzugang) brauchen noch Entscheide.

Solange nichts produktiv ist, in das Ausgangsschema (Entities und Basismigration) aufnehmen, nicht als Folgemigration:

- Konfiguration des Anlasses (`department_grossanlass_config`): Material und Logistik getrennt oder gemeinsam; Freigrenze (Betrag); Freigabeperson; Werkstatt-Ort (A8).
- Wunschzeile: Organisator (Ressort oder Bereich zwingend, Person optional); `last_stage` entfällt (A7, A9).
- Mitgliedschaft: Funktion Rollenchef, einmalig je GA-Rolle, gegen Aussperrung geschützt (A3).
- Rollenkatalog und Registerprüfung: `ga-archiveviewer` (A4).
- Anfrage und Firma: Firmenkategorien, Kontaktprotokoll (Mail/Anruf) (A12).
- Helfer: Einmalzugang (A15).
- Department: Archivierungs- und Abschlussfelder (B4).

Shop (B3) und die Daten ab Herbst 2027 (C) kommen später als Migration.

### Task E2: GA-Rechtematrix

Task 5 des [Architektur-Arbeitsvorrats](./03_Architektur-Arbeitsvorrat.md): Feindefinition der GA-Rechte, **vor** jedem Rechte-Code (A1–A6, A14, A16, A19).

> **Stand 2026-10-27 (ungeprüft durch PO, nicht committet):** umgesetzt: `dc` in der Planung, Fahrt freigeben (`lw`/`clw`, `mw`/`cmw` nur bei einem Ressort), Fahrausweis prüfen inkl. Schicht Materialbüro (`desk_shift` am Personalbedarf, Spalte in der Basismigration), Einrichtung mit `mw` **oder** `dc`, Aufträge/Aufgaben anlegen nach Rolle. Ergänzt 2026-10-28: Einsatz-Freigabe je Art mit Stammdaten-Schalter `material_logistics_separate` (03 Z19 = C4), `lw`/`clw` im Helferpool und im Material-Überblick. Offen: `ga-archiveviewer`-Leserechte (B4), Einrichtungssperre für allgemeine Department-Endpunkte.

### Task E3: Durchgänge pro Modul

Reihenfolge: a) Einrichtung und Stammdaten (A1, A2, A5, A6, A8); b) Planung, Wünsche, Aufträge (A7, A9, A14); c) Beschaffung (A10–A13, A20); d) Helferpool und Disposition (A15, A16). Hilfe (A17) und Seeds (A18) laufen in jedem Durchgang mit; Prüfaufträge (A19) im Anschluss an E2.

> **Stand 2026-10-28 (ungeprüft durch PO):** Durchgang a umgesetzt (A1 Ende und erste Person Pflicht, A2 Freigabe mit Ende und Bereich mit Leitung, A5/A6 über E2, A8 Freigrenze, Freigabeperson und Werkstatt-Ort in den Stammdaten; Wirkung der Freigrenze folgt in A11, des Werkstatt-Orts in C6). Hilfe: Stammdaten-FAQ und Docs-Seite.
>
> **Stand 2026-10-28 (ungeprüft durch PO):** Durchgang b: A9 umgesetzt (Grob/Fein samt `last_stage`, `material_stage`, Fein-Runde und Spalten entfernt), A14 Annehmen durch den Helfer umgesetzt, A7 nur im Backend (Organisator am Wunsch). Offen in A7: Eingabefeld im Wunschformular, Anzeige in der Beschaffung.

### Task E4: Gruppe B und C

Nach Abschluss von A, in der Reihenfolge der Termine in [12](../04_grossanlass/12_Umsetzungsstand-und-Plan.md) (B bis Februar 2027, C ab Herbst 2027).
