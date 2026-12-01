<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Pyx\Db\CardRepository;
use Pyx\Db\Connection;
use Pyx\Support\ErrorCode;
use Pyx\Support\Http;

$setId = filter_input(INPUT_GET, 'cardSetId', FILTER_VALIDATE_INT);
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1;
$kind = ($_GET['kind'] ?? 'white') === 'black' ? 'black' : 'white';
if (!is_int($setId) || $setId < 1 || $page < 1) {
    Http::json(['ok' => false, 'error' => ErrorCode::BadRequest->value], 400);
}
try {
    $pdo = Connection::open(
        $config->string('DB_HOST'), $config->int('DB_PORT', 3306), $config->string('DB_NAME', 'pyx'),
        $config->string('DB_USER'), $config->string('DB_PASSWORD'), $config->string('DB_SSL_CA')
    );
    Http::json(['ok' => true, 'cards' => (new CardRepository($pdo))->cards($setId, $kind, $page, 100)]);
} catch (Throwable $error) {
    error_log($error->getMessage());
    Http::json(['ok' => false, 'error' => ErrorCode::ServerError->value], 503);
}
