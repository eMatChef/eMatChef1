<?php

/**
 * Nur für den eingebauten PHP-Server (`php -S`): scripts/e2e-ga-logistics.sh und den Rückweg in deploy/SERVER-UPDATE.md.
 * Der normale Betrieb läuft über PHP-FPM und docker/nginx/backend.conf.
 */
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$file = __DIR__ . $uri;
if ($uri !== '/' && is_file($file)) {
    return false;
}

require __DIR__ . '/index.php';
