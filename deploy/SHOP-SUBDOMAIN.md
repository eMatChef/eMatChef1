# Shop-Subdomain (shop.ematchef.ch)

Der Shop liegt auf eigener Subdomain. Es ist dieselbe App; auf dem `shop.`-Host zeigt die Oberfläche **nur** den Shop
(`/shop`, angemeldet mit Etiketten und Lieferanten, `/shop/{Anlass}` und `/shop/{shop-name}/{angebotsname}-{code}`), jede andere Adresse leitet auf `VITE_MAIN_SITE_ORIGIN` weiter
(`frontend/src/router/index.ts`, `isShopHost()`, Test `frontend/src/utils/shopHost.spec.ts`). Die API ist dieselbe; öffentlich sind nur
`/api/public/ga-shop/…` (ratenbegrenzt, `ga_shop`). Entscheid PO 2026-10-30, Frage 36.

## Lokal (shop.ematchef.test)

1. Hosts-Eintrag (Windows, als Administrator; ggf. auch in WSL):
   `127.0.0.1 shop.ematchef.test`
2. Das mkcert-Wildcard-Zertifikat für `*.ematchef.test` deckt den Host ab (nur nötig mit HTTPS-Override).
3. Konfiguration neu laden:
   - Frontend-Container neu erstellen (neue Umgebungsvariable `VITE_SHOP_HOST`, neuer erlaubter Host in Vite):
     `docker compose up -d --force-recreate frontend`
   - Nginx neu laden (neuer `server_name`):
     `docker exec ematchef-nginx-1 nginx -s reload`
     (bei Fehler «host not found in upstream» zuerst `docker compose up -d --force-recreate nginx`)
4. Prüfen: `http://shop.ematchef.test/shop/<Department-ID>` zeigt den Shop, `http://shop.ematchef.test/login` leitet auf die Hauptseite.

## Server (Develop, Staging, Produktion)

| Umgebung | Host | DNS (Cloudflare) | Caddy |
| --- | --- | --- | --- |
| Develop | `shop.dev.ematchef.ch` | A-Record `shop.dev` auf den Develop-Droplet | `deploy/caddy/Caddyfile.develop.example` (Host steht im App-Block) |
| Staging | `shop.staging.ematchef.ch` | A-Record `shop.staging` auf den Staging-Droplet | `deploy/caddy/Caddyfile.staging.example` (Host steht im App-Block) |
| Produktion | `shop.ematchef.ch` | A-Record `shop` auf den Prod-Droplet | `deploy/caddy/Caddyfile.shop-prod.example` |

- Frontend neu bauen (`scripts/build-droplet-frontend.sh <develop|staging|prod>` setzt `VITE_SHOP_HOST`) und ausliefern.
- Backend: `CORS_ALLOW_ORIGIN` enthält jetzt den Shop-Host (Vorlagen in `deploy/`), weil die App produktiv die API auf `api.*` cross-origin aufruft;
  nach der Änderung Backend neu starten (Cache leeren).
- Zertifikat: Caddy bezieht es pro Host selbst; DNS muss vorher stehen.
- Die Weiterverkäufe brauchen keine Anmeldung. Etiketten und Lieferanten sehen nur Angemeldete: Dafür muss `AUTH_COOKIE_DOMAIN` den Shop-Host abdecken
  (`.ematchef.ch`) und `CORS_ALLOW_ORIGIN` ihn enthalten. Beides steht so in den Vorlagen.
