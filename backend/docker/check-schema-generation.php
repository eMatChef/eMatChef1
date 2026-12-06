<?php

declare(strict_types=1);

/**
 * Bricht den Start ab, wenn die Datenbank noch das alte Schema (vor dem Neuaufbau) trägt.
 *
 * Erkennung: Die Tabelle `doctrine_migration_versions` enthält Einträge, aber nicht die Basismigration.
 * Dann würde `doctrine:migrations:migrate` versuchen, die Basismigration auf ein bestehendes Schema anzuwenden.
 * Eine leere Datenbank oder eine Datenbank mit der Basismigration läuft normal weiter.
 *
 * Umstellung einer bestehenden Datenbank: deploy/neuaufbau-cutover.sh (Ablauf: docs/MIGRATIONSPFAD-NEUAUFBAU.md).
 * Nutzung: php docker/check-schema-generation.php
 */

const BASE_MIGRATION = 'DoctrineMigrations\\Version20261026120000';

$url = getenv('DATABASE_URL');
if ($url === false || $url === '') {
    fwrite(STDERR, "[schema-check] DATABASE_URL is not set.\n");
    exit(1);
}

$base = preg_replace('/\?.*$/', '', $url) ?? $url;
$parts = parse_url($base);
if ($parts === false || !isset($parts['host'])) {
    fwrite(STDERR, "[schema-check] Invalid DATABASE_URL.\n");
    exit(1);
}

$dsn = sprintf(
    'pgsql:host=%s;port=%d;dbname=%s',
    $parts['host'],
    (int) ($parts['port'] ?? 5432),
    isset($parts['path']) ? ltrim((string) $parts['path'], '/') : 'postgres',
);

$pdo = new PDO($dsn, urldecode($parts['user'] ?? ''), urldecode($parts['pass'] ?? ''), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$hasTable = (bool) $pdo->query("SELECT to_regclass('public.doctrine_migration_versions') IS NOT NULL")->fetchColumn();
if (!$hasTable) {
    fwrite(STDOUT, "[schema-check] Leere Datenbank, Basismigration wird angewendet.\n");
    exit(0);
}

$total = (int) $pdo->query('SELECT count(*) FROM doctrine_migration_versions')->fetchColumn();
$stmt = $pdo->prepare('SELECT count(*) FROM doctrine_migration_versions WHERE version = ?');
$stmt->execute([BASE_MIGRATION]);
$hasBase = (int) $stmt->fetchColumn() > 0;

if ($total === 0 || $hasBase) {
    fwrite(STDOUT, "[schema-check] OK.\n");
    exit(0);
}

fwrite(STDERR, <<<MSG
[schema-check] ABBRUCH: Diese Datenbank hat das alte Schema ({$total} alte Migrationen, Basismigration fehlt).
[schema-check] Die Datenbank wurde nicht verändert. Umstellung mit deploy/neuaufbau-cutover.sh,
[schema-check] Ablauf in docs/MIGRATIONSPFAD-NEUAUFBAU.md.

MSG);
exit(1);
