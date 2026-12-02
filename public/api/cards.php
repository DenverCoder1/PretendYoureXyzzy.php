<?php
declare(strict_types=1);

require __DIR__ . "/bootstrap.php";

use Pyx\Db\CardRepository;
use Pyx\Db\Connection;
use Pyx\Support\ErrorCode;
use Pyx\Support\Http;

$setId = filter_input(INPUT_GET, "cardSetId", FILTER_VALIDATE_INT);
$page = filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT) ?: 1;
$kind = ($_GET["kind"] ?? "white") === "black" ? "black" : "white";
if (!is_int($setId) || $setId < 1 || $page < 1) {
    Http::json(["ok" => false, "error" => ErrorCode::BadRequest->value], 400);
}
try {
    $pdo = Connection::open(
        $config->string("DB_HOST"),
        $config->int("DB_PORT", 3306),
        $config->string("DB_NAME", "pyx"),
        $config->string("DB_USER"),
        $config->string("DB_PASSWORD"),
        $config->string("DB_SSL_CA"),
    );
    $repository = new CardRepository($pdo);
    $includeInactive = $config->bool("INCLUDE_INACTIVE_CARDSETS", true);
    $cardSet = $repository->set($setId, $includeInactive);
    if ($cardSet === null) {
        Http::json(
            ["ok" => false, "error" => ErrorCode::BadRequest->value],
            400,
        );
    }

    $cards = $repository->cards($setId, $kind, $page, 101);
    $hasMore = count($cards) > 100;
    if ($hasMore) {
        array_pop($cards);
    }
    $cards = array_map(static function (array $card) use (
        $cardSet,
        $kind,
    ): array {
        $card += [
            "cid" => $card["id"],
            "T" => $card["text"],
            "C" => $cardSet["code"],
            "type" => $kind,
        ];
        if ($kind === "black") {
            $card += ["PK" => $card["pick"], "D" => $card["draw"]];
        }
        return $card;
    }, $cards);

    Http::json([
        "ok" => true,
        "cardSet" => $cardSet,
        "cards" => $cards,
        "hasMore" => $hasMore,
    ]);
} catch (Throwable $error) {
    error_log($error->getMessage());
    Http::json(["ok" => false, "error" => ErrorCode::ServerError->value], 503);
}
