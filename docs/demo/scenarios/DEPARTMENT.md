# Szenario: Materialverwaltung (normales Department)

**Stand:** 8. Oktober 2026. Demo-Szenario für die normale Materialverwaltung (Pfadi-Abteilung, Lager, Aktivitäten). Gemeinsame Regeln: [../README.md](../README.md), [../SEED-KONZEPT.md](../SEED-KONZEPT.md), [../BUSINESS-CLOCK.md](../BUSINESS-CLOCK.md). Marken **IST / TEILWEISE / SOLL / OFFEN** wie dort.

**Status des Szenarios: SOLL.** Schlüssel `materialverwaltung`. Es gibt heute **kein** Demo-Department für ein normales Department und keinen Seed dafür. Die Rollen-User (siehe `demo-accounts.json`) existieren zwar, hängen aber heute am «ersten sichtbaren Department» der Datenbank (Befund P4 in [../SEED-KONZEPT.md §3.1](../SEED-KONZEPT.md#31-ist-probleme)); sie gehören künftig in dieses Demo-Department. Die unten genannten Funktionen der Anwendung sind vorhanden (**IST**); es fehlen die Demo-Daten und der Seed. Der Ausbau folgt nach Grossanlass ([../README.md §6](../README.md#6-entwicklung-und-teststrategie)).

## 1. Zweck

Ein realistisches Demo-Department zeigt die normale Materialverwaltung von Anfang bis Ende: Lager, Ausgabe an Aktivitäten, Rückgabe, Inventur, Werkstatt, QR. Es nutzt dieselben Entities, Services, REST-APIs und Vue-Komponenten wie die echte Anwendung und ist fachlich vom Grossanlass getrennt ([GROSSANLASS.md](./GROSSANLASS.md)). Beide nutzen dieselben Domain-Strukturen.

## 2. Seed-Umfang (SOLL)

| Bereich | Inhalt | Funktion in der Anwendung |
| --- | --- | --- |
| Benutzer, Rollen, Gruppen | Materialwart, Leitung, Stufenleitende, Mitglieder; Gruppen/Stufen | **IST** (Rollen-User via `app:create-role-users`; Demo-Konten in `demo-accounts.json`) |
| Materiallager und Artikel | Lagerorte (Gestelle, Fächer), Artikel mit Chargen, Kombos, Vorlagen | **IST** (`StorageRack`, `StorageSlot`, `MaterialBatch`, [Kombos](../../material/combos/README.md), [Vorlagen](../../material/templates/README.md)) |
| Bestände, Lagerbewegungen | Anfangsbestand, Zu-/Abgänge, Einkäufe | **IST** (Funktion); Seed: Anfangsbestand **IST** (Katalog `department-inventory.json`: Lagerort, 5 Regale, 51 Artikel inkl. Verbrauchsmaterial, Esswaren, Seriennummern, 4 defekte Einheiten, 5 Kombos, davon «Spatz Violett 8er» mit fest zugeordneten Seriennummern; Kategorien nach der Kategorievorlage), Bewegungen **SOLL** |
| Ausgaben und Rückgaben | Ausgabe an Aktivitäten, Teil- und Vollrückgabe, Fehlmengen, Verbrauch | **IST** ([../../activities/](../../activities/README.md)) |
| Aktivitäten | Anlässe in allen Status (`draft` … Rückgabe), Packliste/Pack-Journey, J+S-Material | Seed: je Typ und Status eine Aktivität, Materialzeilen nur in Entwurf/Eingereicht/Genehmigt; dazu sieben Lager und Anlässe der Zeitleiste (§4), darunter «Pfingstlager mit Abteilung Süd» (Einladung an «Demo Abteilung Süd» angenommen, Material aus beiden Departments), Katalog `jointActivities`/`partner`; **IST** ([status.md](../../activities/status.md), [js-material](../../activities/js-material/README.md)) |
| Inventur | Inventuraufgaben, Abweichungen | Seed: drei Inventuren mit Positionen je Lagerort (offen, angefangen mit Abweichung, abgeschlossen), Druckkorb, zwei Fundmeldungen, sechs Kontakte inkl. Lieferanten; **IST/TEILWEISE** (`InventoryTask`; Geräte-Inventur laut [devices](../../devices/README.md) später) |
| Wartungen und Reparaturen | Werkstatt-Tickets mit Phasen, Lieferanten-Reparatur | Seed: sieben Fälle (offen, intern in Arbeit, extern mit Offerte, Kontrolle, erledigt, zwei Gruppenzelte in einem Reparaturauftrag an «Demo Lieferant», der wegen der Schätzung über dem Kostendach auf Freigabe wartet), Zelte mit Reparaturvorlage verknüpft, Abteilung und «Demo Lieferant» gegenseitig Favoriten; «Demo Lieferant» hat die eigene Reparaturvorlage «Gruppenzelt 8P» (Hersteller «Demo Zeltbau») mit Preisen, Pauschale und Diensten; **IST** ([workshop](../../workshop/README.md), [supplier-portal](../../supplier/supplier-portal.md), [reparaturen-firmen](../../supplier/reparaturen-firmen.md)) |
| Weitere Department-Funktionen | Buchhaltung, Nachrichten, Geräte, Medien, öffentliche Seiten | Seed Buchhaltung: Standard-Kostenstellen, Budget 2027, sieben Buchungen (eine offen); **IST** ([accounting.md](../../accounting.md), [nachrichtenzentrale.md](../../nachrichtenzentrale.md)); Umfang pro Funktion **OFFEN** |

**Mindestumfang (SOLL, beschlossen):** Lager, Gruppen, Benutzer, **mindestens eine Aktivität je vorhandenem Aktivitätstyp**, Materialbedarf, Packen, Ausgabe, Rückgabe, Inventur, Werkstatt. **OFFEN (E11):** `activity.type` ist ein String ohne zentrale Aufzählung; die Typen (und Packprofile über `profileForActivityType`) sind vor der Umsetzung zu inventarisieren, damit «je Typ» prüfbar ist.

Seed-Regeln (Isolation, Idempotenz, Mengenbilanz, Reset): [../SEED-KONZEPT.md](../SEED-KONZEPT.md). Das Szenario darf weder Grossanlass-Departments noch andere Departments verändern. Es ist von Event und Camp **unabhängig**: eigenes Department, eigene Uhr, eigener Reset, keine gemeinsamen Datensätze.

## 3. Realistische Demo-Abläufe (SOLL)

Jeder Ablauf soll in der Demo mit den echten Services durchspielbar sein.

1. **Anlass planen und packen:** Aktivität anlegen und einreichen → bestätigen → Packliste/Pack-Journey → Material scannen → gepackt.
2. **Ausgabe:** Material an Leitende ausgeben, Abholung, Status «am Anlass».
3. **Rückgabe:** Teilrückgabe, fehlendes oder defektes Material erfassen, Verbrauchsmaterial abgleichen, Rückgabe abschliessen.
4. **Defekt → Werkstatt:** defekt gemeldetes Material → Werkstatt-Ticket → Reparatur (intern/Lieferant) → zurück ins Lager.
5. **Inventur:** Inventuraufgabe, Zählung, Abweichungen, Bestandskorrektur als Lagerbewegung.
6. **Wartung:** wiederkehrende Prüfungen (z. B. Zelte, Sicherheitsmaterial) mit Fälligkeit.
7. **Einkauf/Nachbestellung:** Bestand unter Mindestmenge → Bestellung → Wareneingang → Charge mit QR-Etikett.
8. **J+S-Leihmaterial:** Bestellformular, Dotation, Check-Flow.

Rollen-Sichten (Materialwart, Leitung, Mitglied) werden mit den Demo-Konten gezeigt, nicht über Sonderrechte.

## 4. Zeitstrahl

**IST (Zeitleiste):** Katalog `organisations.json` → `materialverwaltung.timeline`, Aktivitäten aus `department-inventory.json` → `jointActivities`. Am Ausgangspunkt (01.03.2027) gibt es noch keines dieser Lager; die Zeitleiste legt sie an und führt sie bis zum Abschluss:

| Lager oder Anlass | Erstellt | Packen | Zeitraum | Abgeschlossen |
| --- | --- | --- | --- | --- |
| Pfingstlager mit Abteilung Süd | 06.03.2027 | 13.05.2027 | 14.–17.05.2027 | 20.05.2027 |
| Wölfe: Waldtag | 03.05.2027 | 21.05.2027 | 22.05.2027 | 22.05.2027 |
| Sommerlager 2027 | 17.04.2027 | 07.07.2027 | 10.–24.07.2027 | 28.07.2027 |
| Herbstlager Wölfe | 21.08.2027 | 30.09.2027 | 02.–09.10.2027 | 13.10.2027 |
| Waldweihnacht | 06.11.2027 | 17.12.2027 | 18.12.2027 | 21.12.2027 |
| Pfingstlager 2028 | 19.02.2028 | 01.06.2028 | 02.–05.06.2028 | 08.06.2028 |
| Sommerlager 2028 | 15.04.2028 | 05.07.2028 | 08.–22.07.2028 | 26.08.2028 |

- `dep.activity.plan`: `create` (Entwurf samt Material), `submit`, `approve`.
- `dep.activity.material` (nur lokal und Develop): `pack` (Packliste, erste Hälfte gepackt), `issue`, `report` (Verbrauch und Schäden, Schäden mit Werkstatt-Ticket), `return`, `store`. Der Lagerbestand ändert sich dabei nicht, der Seed bucht keine Bewegungen. Hat jemand die Aktivität von Hand weitergeführt, bleibt der Schritt ohne Wirkung.
- **Sprungziele:** `DemoClockEvents` leitet aus der Zeitleiste je Lager die Zeitpunkte ab (erstellt, genehmigt, eine Woche vorher, beim Packen, während, zurück, abgeschlossen) und liefert sie als `events` in `/api/departments/{id}/clock`. Der Header zeigt je Lager einen Knopf mit Auswahlfenster und «Nächstes Ereignis». Auf Staging und Production ist die Liste leer.
- **Esswaren:** Ablaufdaten von März 2027 bis Juli 2028, die Ablaufanzeige folgt der Demo-Uhr.

Rückwärts springen (auch «Zurücksetzen» der Uhr) fragt nach, entfernt diese Aktivitäten samt Meldungen und Werkstatt-Tickets und spielt bis zum Ziel neu ab; `app:demo:reset --scenario=materialverwaltung` tut dasselbe bis zum Ausgangspunkt. Auf Staging legen die Schritte die Lager an, bewegen aber kein Material (`DemoEnvironmentGuard::timeTravelDenial()`); in Production gibt es keine Demo-Departments. Bestehende Installationen mit den früher direkt «genehmigten» Aktivitäten übernimmt der Sync; der nächste Reset oder Rückwärtssprung baut sie neu auf.

**SOLL.** Anker E in der Nähe von «heute». Innerhalb des Demo-Departments gleichzeitig:

| Phase | Beispiele |
| --- | --- |
| Vergangen | abgeschlossene Aktivität mit vollständiger Rückgabe, geschlossene Werkstattfälle, erledigte Inventur |
| Laufend | Aktivität «am Anlass», offene Ausgabe, Ticket in Reparatur |
| Kommend | geplante Aktivität im Planungsfenster, Wartungsfälligkeit, Rückgabefrist, geplante Inventur |

Man reist mit der Header-Uhr durch diese Zeitpunkte, ohne neu zu seeden. Es gilt die Trennung gespeichert / berechnet / geplant ([../SEED-KONZEPT.md §5](../SEED-KONZEPT.md#5-zeitstrahl)): Ein Zeitsprung erfindet keine Ausgabe, Rückgabe oder Erledigung.

## 5. QR und öffentliche Funktionen

| Funktion | Marke |
| --- | --- |
| Chargen-QR (`/i/m/:mat/b/:batch`), Aktivitäts-QR (`/i/a/…`), Werkstatt-QR (`/i/w/…`), Lagerort-QR | **IST** ([../../qr/](../../qr/README.md)) |
| QR-Scanner (`/open-from-qr`), Lager-Geräte (`devices.`) | **IST/TEILWEISE** ([devices](../../devices/README.md)) |
| Öffentliche Seiten und Kontaktformular der Abteilung | **IST** |
| Demo-Seed erzeugt gültige `public_code`s für Chargen, Aktivitäten, Tickets | **SOLL** |

Öffentliche Demo-Flows lösen keine echten externen Wirkungen aus ([../README.md §5](../README.md#5-demo-sicherheit-und-side-effect-sandbox)).

## 6. BusinessClock

- **IST:** Ein Demo-Department ohne Grossanlass kann den Offset nutzen und reisen ([../BUSINESS-CLOCK.md](../BUSINESS-CLOCK.md)).
- **TEILWEISE:** Es gibt keinen Ausgangspunkt-Resolver; «Zurücksetzen» führt auf die reale Zeit. **SOLL:** Ausgangspunkt über den szenariobasierten Resolver der Registry ([../SEED-KONZEPT.md §7.2](../SEED-KONZEPT.md#72-szenario-interface)); keine neue Uhr-Spalte, der Offset am Department genügt. Der Zuordnungsanker `demo_scenario_key` ist eine eigene (nicht die Uhr-)Spalte.
- **SOLL:** Zeitabhängige Services des normalen Departments (Aktivitäts-Fristen, Rückgabe-Fälligkeit, Wartungsfälligkeit, Inventur, Werkstatt-Erinnerungen) migrieren auf die BusinessClock.

## 7. Abgrenzung zu Grossanlass

Kein gemeinsames Szenario. Gemeinsam sind Domain-Strukturen (Material, Chargen, QR, Werkstatt), Seed-Rahmen und BusinessClock. Grossanlass-spezifische Konzepte (Ressorts, Einsätze, Beschaffung, Disposition) gehören nach [GROSSANLASS.md](./GROSSANLASS.md).

## 8. Offene Fragen

- **Frage 8:** Welche Services normaler Departments sind zeitabhängig und migrieren auf die BusinessClock (Inventur, Wartung, Ausleihe-Fristen, Werkstatt-Erinnerungen)? Je Stelle gegen den Code zu prüfen.
- **Frage 3 (gemeinsam, siehe [../SEED-KONZEPT.md §7](../SEED-KONZEPT.md#7-szenario-registry-soll)):** Seed-Mechanik (`ensure*`-Services oder Fixtures/Registry) vor dem Ausbau dieses Szenarios entscheiden.
- Welche Wartungs-/Inventur-Abläufe sind in der Anwendung heute vollständig genug für eine Vorführung? Noch nicht gegen den Code geprüft.
- **Frage 3 (Empfehlung, Freigabe offen):** `ensure*`-Services hinter gemeinsamem Szenario-Interface mit Registry, keine Doctrine-Fixtures ([../SEED-KONZEPT.md §7.1](../SEED-KONZEPT.md#71-bewertung-der-optionen)).
- **E8 (OFFEN):** Zuordnung von `InboxDemoSeedService` (Nachrichtenzentrale-Muster) zu diesem Szenario.
- **E11 (OFFEN):** Inventar der Aktivitätstypen, siehe §2.
