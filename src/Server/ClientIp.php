<?php
declare(strict_types=1);

namespace Pyx\Server;

use Workerman\Protocols\Http\Request;

final class ClientIp
{
    /** @param list<string> $trustedProxies */
    public static function from(
        string $socketIp,
        Request $request,
        array $trustedProxies,
    ): string {
        return self::fromHeaders(
            $socketIp,
            (string) $request->header("x-forwarded-for", ""),
            $trustedProxies,
        );
    }

    /** @param list<string> $trustedProxies */
    public static function fromHeaders(
        string $socketIp,
        string $forwardedFor,
        array $trustedProxies,
    ): string {
        $socketIp = self::normalize($socketIp);
        if (!in_array($socketIp, $trustedProxies, true)) {
            return $socketIp;
        }
        $entries = array_reverse(
            array_map("trim", explode(",", $forwardedFor)),
        );
        foreach ($entries as $entry) {
            $candidate = self::normalize($entry);
            if (
                $candidate !== "" &&
                !in_array($candidate, $trustedProxies, true)
            ) {
                return $candidate;
            }
        }
        return $socketIp;
    }

    private static function normalize(string $ip): string
    {
        if (str_contains($ip, ":") && str_starts_with($ip, "[")) {
            $close = strpos($ip, "]");
            return $close === false ? "" : substr($ip, 1, $close - 1);
        }
        if (
            substr_count($ip, ":") === 1 &&
            filter_var(strstr($ip, ":", true), FILTER_VALIDATE_IP)
        ) {
            return (string) strstr($ip, ":", true);
        }
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : "";
    }
}
