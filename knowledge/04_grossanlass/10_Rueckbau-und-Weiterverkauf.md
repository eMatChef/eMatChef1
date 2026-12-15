# 10 Rückbau und Weiterverkauf

Was nach dem Einsatz mit dem Material geschieht: zurücknehmen, einlagern, zurückgeben, reparieren, entsorgen oder verkaufen. Der Weiterverkauf bringt dem Anlass zusätzliches Geld. Vorher: Packen, Ausgabe, Rücknahme ([07](./07_Packen-Ausgabe-Ruecknahme.md)); Bestandsmodell: [02_core/07](../02_core/07_Material-Bestand-und-Chargen.md); Shop-Adresse und Codes: [02_core/02](../02_core/02_Public-Codes-und-QR.md#shop-für-den-weiterverkauf-shopematchefch).

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Es gibt **eine** Weiterverkaufsplattform auf `shop.ematchef.ch`, verbunden mit Materialverwaltung, Chargen, Bewegungsbuch und Disposition. Keine zweite Verkaufslogik, keine parallele Bestandsführung.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27; Konzept vom 2026-10-07, `docs/grossanlass/README.md`) Interne Verwaltung unter Material → Weiterverkauf mit Angeboten, Anfragen, Reservierungen und Verkäufen. `ga-mw` verwaltet Menge, Preis, Zustand, Bilder, Verfügbarkeit, Abholort und Sichtbarkeit.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Käufer sind bestehende eMatChef-Abteilungen, neu eingerichtete Abteilungen oder externe Personen ohne eMatChef.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Weiterverkauf ist eine Markierung an der Charge und gilt auch für geschenktes Material ([02_core/07](../02_core/07_Material-Bestand-und-Chargen.md)).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Zeitplan: Die Plattform wird **bis Februar 2027** gebraucht. **Vorkasse** gehört erst zur Version Herbst 2027. Departments als Verkäufer sind später möglich, aber nicht in dieser Version.

## Fachlicher Ablauf

1. **Vorbereiten:** Sobald das Material **fest gekauft oder abgemacht** ist (Bestellung oder Zusage), kann der `ga-mw` die Menge freiwillig als Weiterverkauf markieren, mit Preis, erwartetem Zustand und «verfügbar ab». Das Material wird während des Anlasses ganz normal verwendet.
2. **Angebot anlegen:** Der `ga-mw` fasst eine oder mehrere Chargen zu einem Angebot zusammen und setzt Menge, Zustand, Bilder, Abholort, Zahlungsart und Sichtbarkeit. Der **Preis** kommt von der Charge bzw. dem Artikel.
3. **Shop öffnen:** Der `ga-mw` stellt ein, **von wann bis wann** der Shop offen ist, und sieht vorher eine **Vorschau**, bevor etwas online geht.
4. **Reservierung:** Ein Käufer reserviert über den Shop. Externe geben Name, Adresse, Telefonnummer und E-Mail an. Die Menge ist gesperrt und im Bewegungsbuch geführt. Ohne Reaktion verfällt die Reservierung nach **7 Tagen**.
5. **Bestätigung:** Der `ga-mw` bestätigt oder lehnt ab. Bei Vorkasse bestätigt er den Zahlungseingang **von Hand** (Herbst 2027).
6. **Rückbau:** Nach dem Einsatz wird der tatsächliche Zustand je Menge bestätigt. Verkaufbar sind «gut» und «Gebrauchsspuren». Weichen Menge oder Zustand ab, erscheint eine Warnung bei den Reservierungen.
7. **Übergabe:** Selbstabholung oder Transport über die Disposition. Mit der **bestätigten Übergabe** gilt die Menge als verkauft (`sold_handover`) und der Erlös wird gebucht.
8. **Käufer mit eMatChef:** Beim zuständigen `mw` entsteht eine Materialübernahme; er prüft und übernimmt die Ware bewusst in seinen Bestand. Der Käufer sieht dabei mehr als ein Externer: wie viele **Tage** das Material im Einsatz war, **wo**, den **Hersteller** und den **Einkaufspreis**.

## Fachliche Regeln

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Wege der Rücknahme:** Geliehenes oder gemietetes Material geht zurück an den Eigentümer (keine Wahl). Defektes Material geht in die Werkstatt (Zustand bestimmt der Rücknehmende). Verbrauchsmaterial wird als verbraucht gebucht. Material mit Weiterverkaufs-Markierung in gutem Zustand geht ins Angebot. Alles andere wird eingelagert.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der **Abbau gehört zum Auftrag**: Dort sieht man, welches Material beiseite gelegt werden muss, weil es weiterverkauft oder verbraucht wird.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Rücknehmende (auch ein Helfer mit Schicht, [06](./06_Wareneingang-und-Lager.md)) darf einlagern. Ausnahmen vom vorgesehenen Weg ändern `mw`, `cmw`, `lw`, `clw`; die Aufteilung einer Menge auf mehrere Wege geschieht in einem Schritt, jede Teilmenge wird einzeln im Bewegungsbuch gebucht.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Verkauf und Entsorgung bucht der `ga-mw`. **Alle Beteiligten** (auch die Ressortleitung des Auftrags) dürfen den Weg mitbestimmen, also Vorschläge machen und mitreden.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der **Rücktransport** vom Bauprojekt zum Lager ist ein normaler Fahrauftrag in Gegenrichtung ([08](./08_Transporte-und-Disposition.md)). Ist: Fahrten gehen nur zum Gelände hin.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Für Leihmaterial gibt es eine **Fälligkeitsliste** («bald zurückzugeben»). Ist: Retour-Ansicht mit Fälligkeit vorhanden, eine Liste mit Vorwarnung nicht.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Entsorgung, Verbrauch und Verlust** brauchen einen **Pflichtgrund**; bei Verlust wird der Verursacher aus der Ausgabe festgehalten ([07](./07_Packen-Ausgabe-Ruecknahme.md)). Ist: diese Wege sind nicht gebaut.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Shop ist öffentlich; Sichtbarkeit je Angebot in drei Stufen wie bei der Leihe (organisationsweit, eMatChef-weit, öffentlich). Nach Ablauf des Zeitfensters zeigt die Seite «Das Angebotsfenster ist geschlossen».
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Zahlung: **bar vor Ort** oder **Vorkasse**, wie beim Angebot gewählt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Verkauft ist erst, was **übergeben** wurde. Herkunft und Chargenbewegungen bleiben nachvollziehbar.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Käuferdaten werden **nicht gelöscht**. Hinweis: Das ist mit den Datenschutzregeln (Zweck, Information der Betroffenen) abzugleichen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Wohin der **Erlös** geht, wird in den Stammdaten des Anlasses festgelegt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Allgemein soll der **aktuelle Stand jedes Moduls exportierbar** sein (Planung, Fahrzeuge usw., siehe Arbeitsvorrat Task 14).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der **Erlös** des Weiterverkaufs geht in den **Anlass-Topf** ([05](./05_Materialbedarf-und-Beschaffung.md): Gesamtrahmen und Anlass-Topf = Logistik-Ressort, frühere Festlegung `kosten.md` D3).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Geliehenes Material** darf nur mit **Zustimmung des Eigentümers** verkauft werden.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Mitbestimmen heisst: Alle machen Vorschläge, es **entscheidet der `ga-mw`**.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Ein Angebot endet **nicht später** als das Shop-Fenster. Keine Ausnahmen (Entscheid PO, 2026-10-30).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Die Prüfung der Personendaten (Information der Käufer, Aufbewahrung) übernimmt der PO.

## Ist

- `IMPLEMENTIERT` Bewegungsarten an der Charge: `returned_to_store`, `to_workshop`, `returned_to_owner`, `sold_handover`, `disposed`, `consumed`, `lost` (`DepartmentGrossanlassChargeMovement`); Einsatz-Status `returned`.
- `IMPLEMENTIERT` Kostenstatus `for_sale` und `sold` (`GrossanlassCostService`). Der Status ist unabhängig von der Ware ([materialfluss.md §10.2](../../docs/grossanlass/materialfluss.md)).
- `IMPLEMENTIERT` Verkauf an ein Gast-Department (`guest_share kind=sale`, `GrossanlassGaesteService`): sofort abgeschlossen, ohne Übergabe. Geht in der Plattform auf (`GEPLANT`).
- `IMPLEMENTIERT` Retour-Ansicht mit Leih-Chargen und Fälligkeit (`GrossanlassMaterialRetourView.vue`); `returned_to_firm` ganze Charge.
- `IMPLEMENTIERT` (UI-Prototyp, ohne API) Rückbau (`views/grossanlass/rueckbau/`, `gaRueckbauMock.ts`), Weiterverkauf (`views/grossanlass/weiterverkauf/`, `gaVerkaufMock.ts`), Demo-Shop `/qr-demo/material` (`QrMaterialDemoView.vue`).
- `IMPLEMENTIERT` (2026-10-29, nur Backend) Shop-Grundlage: Angebote (`DepartmentGrossanlassOffer`) und Reservierungen (`DepartmentGrossanlassOfferReservation`), Shop-Name und Zeitfenster am Anlass (`shop_name`, `shop_opens_at`, `shop_closes_at` in den Stammdaten), Verwaltung durch `ga-mw`/`ga-cmw` (`GrossanlassOfferService`, `…/grossanlass/shop/offers`, Veröffentlichen/Beenden, Reservierungen bestätigen/ablehnen), öffentliche API `GET /api/public/ga-shop/{departmentId}` und `POST …/offers/{id}/reserve` (20 Anfragen/min je IP; nur veröffentlichte, öffentlich sichtbare Angebote im offenen Fenster; Menge unter Sperre, Reservierung verfällt nach 7 Tagen; ein Angebot endet nicht nach dem Fenster). Test: `GrossanlassSetupIntegrationTest::testShopOffers…`.
- `IMPLEMENTIERT` (2026-10-30) Ein Angebot endet nie später als das Shop-Fenster, keine Ausnahmen: Anlegen und Ändern mit späterem Ende werden abgelehnt (`assertWithinShopWindow`), Veröffentlichen prüft es ebenfalls; wird das Fenster verkürzt, rücken spätere Enden auf das neue Fensterende (`GrossanlassPlanungService::applyShop`), beim Verlängern bleiben bestehende Enden. Ein Angebot ohne eigenes Ende endet mit dem Fenster (der öffentliche Shop zeigt nur im Fenster). Test: `testOfferNeverEndsAfterTheShopWindow`.
- `IMPLEMENTIERT` (2026-10-29) Vorschau: `GET …/grossanlass/shop/preview` (nur `mw`/`cmw`) zeigt den öffentlichen Shop auch ausserhalb des Fensters und mit Entwürfen (öffentliche Sichtbarkeit), mit Hinweis, ob der Shop jetzt wirklich offen ist; in der Verwaltung der Knopf «Vorschau». Test: `GrossanlassSetupIntegrationTest::testShopOffers…`.
- `IMPLEMENTIERT` (2026-10-29) Oberflächen: Verwaltung als Reiter «Shop» unter Material (`GrossanlassShopView`: Shop-Fenster und -Name, Angebote anlegen/ändern/veröffentlichen/beenden, Reservierungen bestätigen/ablehnen, Link zur öffentlichen Vorschau) und öffentlicher Shop `/shop/{Anlass}` (`ShopView`, ohne Anmeldung; auf der Subdomain `shop.*` ist nur dieser Pfad erreichbar, `VITE_SHOP_HOST`). Der Prototyp-Reiter «Weiterverkauf» (Mocks) bleibt, bis der Rückbau echte Daten liefert.
- `IMPLEMENTIERT` (2026-10-29) Übergabe und Erlös: Das Angebot kann an eine Charge gebunden werden (`commitment_id`). `POST …/shop/reservations/{id}/hand-over` (nur bestätigte Reservierungen) setzt sie auf «übergeben», bucht mit Charge die Bewegung `sold_handover` und den Erlös (Preis × Menge) über `GrossanlassCostService::recordGuestSaleProceeds` in die Kosten des Anlasses; übergebene Mengen bleiben gesperrt. Ohne Charge bleibt es beim Status.
- `IMPLEMENTIERT` (2026-10-30) Public Code `offer` (Register und Auflösung von Chat A): Beim Veröffentlichen stellt `GrossanlassOfferService::setStatus` den Code aus (`ensureCode`, stabil bei Wiederholung), die Verwaltung zeigt ihn am Angebot (`public_code`); der Druck-Typ `offer` ist in der Liste von `PrintTaskController`.
- `IMPLEMENTIERT` (2026-10-30) Angebotsadresse `shop.ematchef.ch/shop/{shop-name}/{angebotsname}-{public-code}`: `GET /api/public/ga-shop/offer/{code}` (nur veröffentlichte, öffentliche Angebote im Shop-Fenster, sonst «gibt es nicht»), Seite `ShopOfferView` leitet bei abweichenden Namen auf die richtige Adresse weiter; die Shop-Übersicht verlinkt jedes Angebot. Alte Shop-Namen brauchen keine Weiterleitungstabelle: massgebend ist allein der Code, `shop-name` und `angebotsname` sind nur lesbar; jede Adresse mit gültigem Code führt (per `path` der Antwort) auf die aktuelle Adresse. Der Angebots-QR liegt per Knopf «QR drucken» in der Verwaltung im Druckkorb (`entity_type` `offer`, `{QR-Host}/{CODE}`).
- `IMPLEMENTIERT` (2026-10-30) Shop-Subdomain eingerichtet: lokal `shop.ematchef.test` (Nginx `server_name`, Vite `allowedHosts`, `VITE_SHOP_HOST`, CORS), Server-Vorlagen für `shop.dev.`, `shop.staging.` und `shop.ematchef.ch` (Caddy, CORS, Build), Anleitung `deploy/SHOP-SUBDOMAIN.md`; auf dem Shop-Host zeigt die Oberfläche nur den öffentlichen Shop (Test `shopHost.spec.ts`). Der laufende Nginx ist nicht neu geladen; DNS-Einträge und Reload macht der PO nach der Anleitung.
- `IMPLEMENTIERT` (2026-10-30) Startseite des Shop-Hosts: `GET /api/public/ga-shop` liefert die Shops mit gerade offenem Fenster (nur Anlass-ID, Shop-Name oder Anlassname und Fenster; keine archivierten, keine Personen), die Seite `/shop` (`ShopHomeView`) zeigt sie zur Auswahl oder «Zurzeit ist kein Shop geöffnet»; auf dem Shop-Host führt die Wurzel `/` dorthin statt zur Hauptseite. Tests: `testShopOffers…` (`openShops`), `ShopHomeView.spec.ts`.
- `IMPLEMENTIERT` (2026-12-15, Entscheid PO) Shop mit Anmeldung: Der Shop hat den schlanken Kopf der QR-Seiten (`ShopSiteLayout`: Logo, Login bzw. Benutzer-Chip). Angemeldet lädt `ShopView` `GET /api/ga-shop/{departmentId}` (und reserviert über `POST …/offers/{id}/reserve`): zusätzlich zu den öffentlichen Angeboten die eMatChef-weiten (Benutzer mit irgendeiner Mitgliedschaft) und organisationsweiten (Mitgliedschaft in der Organisation des Anlasses); der Server prüft die Sichtbarkeit je Anfrage (`GrossanlassOfferService::visibilitiesFor`). Die Angebotsadresse per Public Code bleibt öffentlich. Tests: `testShopOffers…`, `ShopView.spec.ts`.
- Nicht vorhanden: Webserver-Konfiguration für `shop.ematchef.ch` (Deployment), Zahlungsart, Übergabe mit `sold_handover` und Erlösbuchung, Materialübernahme beim Käufer, Anfragen, Teilmengen bei der Rücknahme, Rücktransport vom Bauprojekt, Entsorgung, Verbrauch, Verlust.

## Tests

Nicht in diesem Durchgang ausgeführt. Frontend-Mocks haben Specs (`gaVerkaufMock.spec.ts`, `gaRueckbauMock.spec.ts`).

## Offen

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Der Shop geht erst auf, wenn der PO die Käuferinformation (Datenschutz) und die Aufbewahrung der Käuferdaten freigegeben hat; das Datum legt der PO fest. Bis dahin bleibt der öffentliche Shop geschlossen (Freigabe vor dem Shop-Start). `GEPLANT`: technischer Schalter, falls nötig.

## Entscheid des Masters zur Umsetzung (2026-10-29)

- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) Shop: Zuerst die Oberflächen (Verwaltung unter Material → Weiterverkauf, öffentlicher Shop, Vorschau) mit dem Prototyp `QrMaterialDemoView` als Vorlage, danach Übergabe und Erlös (`sold_handover`, Anlass-Topf). Zahlungsart und Vorkasse folgen im Herbst 2027, Datenschutz der Käuferdaten liegt beim PO (Frage 6). Der Public-Code-Typ `offer` kommt von Chat A.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Die Shop-Subdomain wird **jetzt** eingerichtet, auch lokal: `shop.ematchef.test` neben den bestehenden Test-Hosts (nginx `server_name`, Hosts-Eintrag beim PO) und in den Caddy-Vorlagen (`shop.`, `shop.staging.`, `shop.dev.` ematchef.ch). DNS und Server für `shop.ematchef.ch` richtet der PO ein; Chat B liefert Konfiguration und Anleitung in `deploy/`. Der öffentliche Shop bleibt bis zur Freigabe der Käuferinformation geschlossen (Frage 6 entschieden).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Die **Startseite** der Shop-Subdomain (`shop.ematchef.ch/`, lokal `shop.ematchef.test/`) zeigt die **derzeit geöffneten öffentlichen Shops** zur Auswahl. Ist keiner offen, erscheint die Meldung, dass **kein Shop geöffnet** ist. Angezeigt werden nur Shops mit offenem Shop-Fenster und freigegebener Käuferinformation (Frage 6); keine internen Daten. `GEPLANT`
