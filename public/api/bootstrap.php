<?php
declare(strict_types=1);

use Pyx\Support\Config;
use Pyx\Support\ErrorCode;
use Pyx\Support\Http;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

try {
    $config = Config::load(dirname(__DIR__, 2));
} catch (Throwable $error) {
    Http::json(['ok' => false, 'error' => ErrorCode::ServerError->value], 500);
}
