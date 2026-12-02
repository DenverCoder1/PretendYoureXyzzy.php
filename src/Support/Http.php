<?php
declare(strict_types=1);

namespace Pyx\Support;

final class Http
{
    public static function checkOrigin(Config $config): void
    {
        $origin = $_SERVER["HTTP_ORIGIN"] ?? "";
        $allowed = $config->list("ALLOWED_ORIGINS", $config->string("APP_URL"));
        if ($origin !== "" && !in_array($origin, $allowed, true)) {
            self::json(
                ["ok" => false, "error" => ErrorCode::AccessDenied->value],
                403,
            );
        }
    }

    /** @return array<string,mixed> */
    public static function jsonBody(): array
    {
        if (
            !str_starts_with(
                strtolower($_SERVER["CONTENT_TYPE"] ?? ""),
                "application/json",
            )
        ) {
            self::json(
                ["ok" => false, "error" => ErrorCode::BadRequest->value],
                415,
            );
        }
        $raw = file_get_contents("php://input") ?: "";
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            self::json(
                ["ok" => false, "error" => ErrorCode::BadRequest->value],
                400,
            );
        }
        return $body;
    }

    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header("Content-Type: application/json; charset=utf-8");
        header("X-Content-Type-Options: nosniff");
        echo json_encode(
            $data,
            JSON_UNESCAPED_SLASHES |
                JSON_UNESCAPED_UNICODE |
                JSON_THROW_ON_ERROR,
        );
        exit();
    }
}
