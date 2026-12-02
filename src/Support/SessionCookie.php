<?php
declare(strict_types=1);

namespace Pyx\Support;

final class SessionCookie
{
    public const NAME = "pyx_sid";
    private const LIFETIME_SECONDS = 31536000;

    public static function issue(string $secret, bool $secure): string
    {
        $token = bin2hex(random_bytes(32));
        $signature = hash_hmac("sha256", $token, $secret);
        $value = $token . "." . $signature;
        setcookie(self::NAME, $value, [
            "expires" => time() + self::LIFETIME_SECONDS,
            "path" => "/",
            "secure" => $secure,
            "httponly" => true,
            "samesite" => "Strict",
        ]);
        return $value;
    }

    public static function verify(?string $cookie, string $secret): ?string
    {
        if (
            !is_string($cookie) ||
            !preg_match('/^[a-f0-9]{64}\.([a-f0-9]{64})$/', $cookie, $matches)
        ) {
            return null;
        }
        [$token, $signature] = explode(".", $cookie, 2);
        if (!hash_equals($signature, hash_hmac("sha256", $token, $secret))) {
            return null;
        }
        return $token;
    }
}
