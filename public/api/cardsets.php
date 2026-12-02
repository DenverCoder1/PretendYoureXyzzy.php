<?php
declare(strict_types=1);

require __DIR__ . "/bootstrap.php";

use Pyx\Db\CardRepository;
use Pyx\Db\Connection;
use Pyx\Support\ErrorCode;
use Pyx\Support\Http;

try {
    $pdo = Connection::open(
        $config->string("DB_HOST"),
        $config->int("DB_PORT", 3306),
        $config->string("DB_NAME", "pyx"),
        $config->string("DB_USER"),
        $config->string("DB_PASSWORD"),
        $config->string("DB_SSL_CA"),
    );
    Http::json([
        "ok" => true,
        "cardSets" => new CardRepository($pdo)->sets(
            $config->bool("INCLUDE_INACTIVE_CARDSETS", true),
        ),
    ]);
} catch (Throwable $error) {
    error_log($error->getMessage());
    Http::json(["ok" => false, "error" => ErrorCode::ServerError->value], 503);
}
