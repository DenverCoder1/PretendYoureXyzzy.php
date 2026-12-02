<?php
declare(strict_types=1);

require __DIR__ . "/bootstrap.php";

use Pyx\Support\ErrorCode;
use Pyx\Support\Http;
use Pyx\Support\SessionCookie;

Http::checkOrigin($config);
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    Http::json(["ok" => false, "error" => ErrorCode::BadRequest->value], 405);
}
if (
    !SessionCookie::verify(
        $_COOKIE[SessionCookie::NAME] ?? null,
        $config->string("APP_SECRET"),
    )
) {
    SessionCookie::issue(
        $config->string("APP_SECRET"),
        $config->string("APP_ENV", "production") === "production",
    );
}
Http::json(["ok" => true]);
