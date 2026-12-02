#!/usr/bin/env php
<?php
declare(strict_types=1);

require dirname(__DIR__) . "/vendor/autoload.php";

use Dotenv\Dotenv;
use Pyx\Deck\Code;
use Pyx\Db\Connection;
use Pyx\Support\DeckLoader;

$root = dirname(__DIR__);
if ($argc < 2 || !is_file($argv[1])) {
    fwrite(
        STDERR,
        "Usage: php bin/import-deck.php deck.json [--base] [--weight=N]\n",
    );
    exit(2);
}
foreach ([".env.local", ".env.admin"] as $file) {
    if (is_file($root . "/" . $file)) {
        Dotenv::createImmutable($root, $file)->load();
    }
}
$get = static fn(string $key, string $default = ""): string => (string) ($_ENV[
    $key
] ?? getenv($key) ?:
$default);
$json = file_get_contents($argv[1]);
$deck = json_decode(
    $json === false ? "" : $json,
    true,
    512,
    JSON_THROW_ON_ERROR,
);
if (
    !is_array($deck) ||
    !isset($deck["name"], $deck["code"], $deck["calls"], $deck["responses"]) ||
    !is_string($deck["code"]) ||
    !Code::isValid($deck["code"])
) {
    throw new InvalidArgumentException("Invalid custom deck JSON.");
}
$base = in_array("--base", $argv, true);
$weight = 0;
foreach ($argv as $arg) {
    if (str_starts_with($arg, "--weight=")) {
        $weight = (int) substr($arg, 9);
    }
}
$pdo = Connection::open(
    $get("DB_HOST"),
    (int) $get("DB_PORT", "3306"),
    $get("DB_NAME", "pyx"),
    $get("DB_ADMIN_USER"),
    $get("DB_ADMIN_PASSWORD"),
    $get("DB_SSL_CA"),
);
$pdo->beginTransaction();
try {
    $select = $pdo->prepare(
        "SELECT id FROM card_sets WHERE name = ? AND code = ? FOR UPDATE",
    );
    $select->execute([$deck["name"], $deck["code"]]);
    $id = $select->fetchColumn();
    if ($id === false) {
        $insert = $pdo->prepare(
            "INSERT INTO card_sets (name, description, code, weight, base_deck) VALUES (?, ?, ?, ?, ?)",
        );
        $insert->execute([
            $deck["name"],
            (string) ($deck["description"] ?? ""),
            $deck["code"],
            $weight,
            (int) $base,
        ]);
        $id = (int) $pdo->lastInsertId();
    } else {
        $id = (int) $id;
        $update = $pdo->prepare(
            "UPDATE card_sets SET description = ?, weight = ?, base_deck = ?, active = 1 WHERE id = ?",
        );
        $update->execute([
            (string) ($deck["description"] ?? ""),
            $weight,
            (int) $base,
            $id,
        ]);
        $pdo->prepare("DELETE FROM black_cards WHERE card_set_id = ?")->execute(
            [$id],
        );
        $pdo->prepare("DELETE FROM white_cards WHERE card_set_id = ?")->execute(
            [$id],
        );
    }
    $black = $pdo->prepare(
        "INSERT INTO black_cards (card_set_id, text, pick, draw) VALUES (?, ?, ?, ?)",
    );
    foreach ($deck["calls"] as $call) {
        $segments = $call["text"] ?? null;
        if (
            !is_array($segments) ||
            count($segments) < 2 ||
            count($segments) > 4 ||
            !array_is_list($segments)
        ) {
            continue;
        }
        $segments = array_map(
            static fn($part) => is_string($part)
                ? DeckLoader::cleanText($part)
                : "",
            $segments,
        );
        $pick = count($segments) - 1;
        $text = DeckLoader::callText($segments);
        $black->execute([$id, $text, $pick, max(0, $pick - 1)]);
    }
    $white = $pdo->prepare(
        "INSERT INTO white_cards (card_set_id, text) VALUES (?, ?)",
    );
    foreach ($deck["responses"] as $response) {
        $parts = $response["text"] ?? null;
        if (
            is_array($parts) &&
            count($parts) === 1 &&
            is_string($parts[0]) &&
            $parts[0] !== ""
        ) {
            $white->execute([$id, DeckLoader::cleanText($parts[0])]);
        }
    }
    $pdo->commit();
    echo "Imported {$deck["name"]} as card set {$id}.\n";
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $error;
}

