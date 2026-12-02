#!/usr/bin/env php
<?php
declare(strict_types=1);

require dirname(__DIR__) . "/vendor/autoload.php";

use Dotenv\Dotenv;
use Pyx\Db\Connection;

$root = dirname(__DIR__);
if (is_file($root . "/.env.local")) {
    Dotenv::createImmutable($root, ".env.local")->load();
}
if (is_file($root . "/.env.admin")) {
    Dotenv::createImmutable($root, ".env.admin")->load();
}
$get = static fn(string $key, string $default = ""): string => (string) ($_ENV[
    $key
] ?? getenv($key) ?:
$default);
$pdo = Connection::open(
    $get("DB_HOST"),
    (int) $get("DB_PORT", "3306"),
    $get("DB_NAME", "pyx"),
    $get("DB_ADMIN_USER"),
    $get("DB_ADMIN_PASSWORD"),
    $get("DB_SSL_CA"),
);
$database = $get("DB_NAME", "pyx");
$hasLegacyColumn = $pdo->prepare(
    "SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'card_sets' AND COLUMN_NAME = 'watermark'",
);
$hasLegacyColumn->execute([$database]);
if ($hasLegacyColumn->fetchColumn() !== false) {
    $pdo->exec("ALTER TABLE card_sets RENAME COLUMN watermark TO code");
}
$hasLegacyIndex = $pdo->prepare(
    "SELECT 1 FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'card_sets' AND INDEX_NAME = 'card_sets_name_watermark'",
);
$hasLegacyIndex->execute([$database]);
if ($hasLegacyIndex->fetchColumn() !== false) {
    $pdo->exec(
        "ALTER TABLE card_sets RENAME INDEX card_sets_name_watermark TO card_sets_name_code",
    );
}
$schema = file_get_contents($root . "/database/schema.sql");
if ($schema === false) {
    throw new RuntimeException("Cannot read database/schema.sql");
}
foreach (array_filter(array_map("trim", explode(";", $schema))) as $statement) {
    $pdo->exec($statement);
}
echo "Database schema is up to date.\n";

