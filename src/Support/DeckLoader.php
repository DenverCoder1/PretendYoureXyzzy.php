<?php
declare(strict_types=1);

namespace Pyx\Support;

use Pyx\Deck\Code;

final class DeckLoader
{
    private const BLANK = "________";

    public static function cleanText(string $text): string
    {
        return html_entity_decode(
            $text,
            ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5,
            "UTF-8",
        );
    }

    private static function formatBlanks(string $text): string
    {
        return preg_replace("/_+/", self::BLANK, self::cleanText($text)) ??
            $text;
    }

    /** @param list<string> $segments */
    public static function callText(array $segments): string
    {
        $segments = array_map(self::formatBlanks(...), $segments);
        $last = array_key_last($segments);
        if (
            $last !== null &&
            $last > 0 &&
            $segments[$last] === "" &&
            preg_match('/[?!.]$/', $segments[$last - 1]) === 1
        ) {
            array_pop($segments);
            return implode(self::BLANK, $segments);
        }
        return implode(self::BLANK, $segments);
    }

    /** @return array<string,mixed> */
    public static function normalize(string $raw): array
    {
        $input = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (
            !is_array($input) ||
            !isset($input["name"], $input["calls"], $input["responses"])
        ) {
            throw new \InvalidArgumentException("Invalid deck shape.");
        }
        $name = trim((string) $input["name"]);
        $description = (string) ($input["description"] ?? "");
        $code = $input["code"] ?? ($input["watermark"] ?? null);
        if (
            $name === "" ||
            !is_string($code) ||
            !Code::isValid($code) ||
            !is_array($input["calls"]) ||
            !is_array($input["responses"])
        ) {
            throw new \InvalidArgumentException("Invalid deck metadata.");
        }

        $calls = [];
        foreach ($input["calls"] as $call) {
            $parts = is_array($call) ? $call["text"] ?? null : null;
            if (!is_array($parts) || !array_is_list($parts)) {
                continue;
            }
            if (count($parts) < 1 || count($parts) > 4) {
                throw new \InvalidArgumentException(
                    "Black cards must have a PICK of 1, 2, or 3.",
                );
            }
            $safe = [];
            foreach ($parts as $part) {
                if (!is_string($part)) {
                    throw new \InvalidArgumentException(
                        "Card text segments must be strings.",
                    );
                }
                $safe[] = self::formatBlanks($part);
            }
            $calls[] =
                count($safe) === 1
                    ? ["text" => $safe, "pick" => 1]
                    : ["text" => $safe];
        }
        $responses = [];
        foreach ($input["responses"] as $response) {
            $parts = is_array($response) ? $response["text"] ?? null : null;
            if (
                !is_array($parts) ||
                count($parts) !== 1 ||
                !is_string($parts[0]) ||
                $parts[0] === ""
            ) {
                continue;
            }
            $responses[] = ["text" => [self::cleanText($parts[0])]];
        }
        return [
            "name" => self::cleanText($name),
            "description" => self::cleanText($description),
            "code" => $code,
            "calls" => $calls,
            "responses" => $responses,
        ];
    }

    /**
     * @return list<array{name:string,file:string,code:string}>
     */
    public static function localPresets(string $root): array
    {
        $directory = $root . "/decks";
        if (!is_dir($directory)) {
            return [];
        }
        $paths = glob($directory . "/*.json");
        if ($paths === false) {
            throw new \RuntimeException("Unable to scan local preset decks.");
        }
        usort(
            $paths,
            static fn(string $left, string $right): int => strnatcasecmp(
                basename($left),
                basename($right),
            ),
        );

        $presets = [];
        foreach ($paths as $path) {
            if (!is_file($path)) {
                continue;
            }
            $input = json_decode(
                (string) file_get_contents($path),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
            $name = is_array($input)
                ? trim((string) ($input["name"] ?? ""))
                : "";
            $code = is_array($input)
                ? $input["code"] ?? ($input["watermark"] ?? null)
                : null;
            if ($name === "" || !is_string($code) || !Code::isValid($code)) {
                throw new \RuntimeException(
                    "Invalid metadata in local preset deck " .
                        basename($path) .
                        ".",
                );
            }
            $presets[] = [
                "name" => self::cleanText($name),
                "file" => basename($path),
                "code" => $code,
            ];
        }
        return $presets;
    }

    /** @return array<string,mixed> */
    public static function loadLocalPreset(
        string $root,
        string $filename,
    ): array {
        $directory = realpath($root . "/decks");
        if (
            $directory === false ||
            $filename === "" ||
            $filename !== basename($filename) ||
            str_contains($filename, "\\") ||
            pathinfo($filename, PATHINFO_EXTENSION) !== "json"
        ) {
            throw new \InvalidArgumentException("Invalid local preset deck.");
        }
        $path = realpath($directory . DIRECTORY_SEPARATOR . $filename);
        if (
            $path === false ||
            dirname($path) !== $directory ||
            !is_file($path)
        ) {
            throw new \InvalidArgumentException("Local preset deck not found.");
        }
        return self::normalize((string) file_get_contents($path));
    }

    /** @return array<string,mixed> */
    public static function fetch(string $url, Config $config): array
    {
        $code = self::crcastCodeFromUrl($url);
        if ($code !== null) {
            return self::fetchCrcast($code, $config);
        }
        $code = self::manyDecksCodeFromUrl($url);
        if ($code !== null) {
            return self::fetchManyDecks($code, $config);
        }
        return self::normalize(self::fetchBody($url, $config));
    }

    private static function crcastCodeFromUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if (
            !is_array($parts) ||
            strtolower((string) ($parts["scheme"] ?? "")) !== "https" ||
            strtolower((string) ($parts["host"] ?? "")) !== "api.crcast.cc" ||
            isset($parts["user"]) ||
            isset($parts["pass"]) ||
            isset($parts["query"]) ||
            isset($parts["fragment"]) ||
            isset($parts["port"])
        ) {
            return null;
        }
        if (
            preg_match(
                "#\A/v1/cc/decks/([A-Za-z0-9]{1,20})(?:/cards)?/?\z#",
                (string) ($parts["path"] ?? ""),
                $matches,
            ) !== 1
        ) {
            return null;
        }
        return $matches[1];
    }

    private static function manyDecksCodeFromUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if (
            !is_array($parts) ||
            strtolower((string) ($parts["scheme"] ?? "")) !== "https" ||
            strtolower((string) ($parts["host"] ?? "")) !==
                "decks.rereadgames.com" ||
            isset($parts["user"]) ||
            isset($parts["pass"]) ||
            isset($parts["query"]) ||
            isset($parts["fragment"]) ||
            isset($parts["port"])
        ) {
            return null;
        }
        if (
            preg_match(
                "#\A/api/decks/([A-Za-z0-9]{1,20})/?\z#",
                (string) ($parts["path"] ?? ""),
                $matches,
            ) !== 1
        ) {
            return null;
        }
        return $matches[1];
    }

    /** @return array<string,mixed> */
    public static function fetchCrcast(string $code, Config $config): array
    {
        if (preg_match("/\A[A-Za-z0-9]{1,20}\z/", $code) !== 1) {
            throw new \InvalidArgumentException("Invalid crcast code.");
        }
        $url = "https://api.crcast.cc/v1/cc/decks/" . rawurlencode($code);
        $metadata = json_decode(
            self::fetchBody($url, $config),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $cards = json_decode(
            self::fetchBody($url . "/cards", $config),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        return self::normalizeCrcast($code, $metadata, $cards);
    }

    /** @return array<string,mixed> */
    public static function normalizeCrcast(
        string $code,
        mixed $metadata,
        mixed $cards,
    ): array {
        $crcastCode = is_array($metadata)
            ? $metadata["code"] ?? ($metadata["watermark"] ?? null)
            : null;
        if (
            !is_array($metadata) ||
            !is_array($cards) ||
            ($metadata["error"] ?? null) !== 0 ||
            ($cards["error"] ?? null) !== 0 ||
            !is_string($crcastCode) ||
            strcasecmp($code, $crcastCode) !== 0 ||
            !isset($cards["calls"], $cards["responses"])
        ) {
            throw new \InvalidArgumentException(
                "Invalid crcast deck response.",
            );
        }
        return self::normalize(
            json_encode(
                [
                    "name" => $metadata["name"] ?? null,
                    "description" => $metadata["description"] ?? "",
                    "code" => $crcastCode,
                    "calls" => $cards["calls"],
                    "responses" => $cards["responses"],
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }

    /** @return array<string,mixed> */
    public static function fetchManyDecks(string $code, Config $config): array
    {
        if (preg_match("/\A[A-Za-z0-9]{1,20}\z/", $code) !== 1) {
            throw new \InvalidArgumentException("Invalid ManyDecks code.");
        }
        $deck = json_decode(
            self::fetchBody(
                "https://decks.rereadgames.com/api/decks/" .
                    rawurlencode($code),
                $config,
            ),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        return self::normalizeManyDecks($code, $deck);
    }

    /** @return array<string,mixed> */
    public static function normalizeManyDecks(string $code, mixed $deck): array
    {
        if (
            !is_array($deck) ||
            !isset($deck["name"], $deck["calls"], $deck["responses"]) ||
            !is_array($deck["calls"]) ||
            !is_array($deck["responses"])
        ) {
            throw new \InvalidArgumentException(
                "Invalid ManyDecks deck response.",
            );
        }

        $calls = [];
        foreach ($deck["calls"] as $call) {
            if (!is_array($call) || !array_is_list($call)) {
                throw new \InvalidArgumentException(
                    "Invalid ManyDecks black card.",
                );
            }
            $parts = [""];
            foreach ($call as $lineIndex => $line) {
                if (!is_array($line) || !array_is_list($line)) {
                    throw new \InvalidArgumentException(
                        "Invalid ManyDecks card line.",
                    );
                }
                if ($lineIndex > 0) {
                    $parts[array_key_last($parts)] .= "\n";
                }
                foreach ($line as $segment) {
                    if (is_string($segment)) {
                        $parts[array_key_last($parts)] .= $segment;
                    } elseif (is_array($segment) && $segment === []) {
                        $parts[] = "";
                    } else {
                        throw new \InvalidArgumentException(
                            "Invalid ManyDecks card segment.",
                        );
                    }
                }
            }
            $calls[] = ["text" => $parts];
        }

        $responses = [];
        foreach ($deck["responses"] as $response) {
            if (!is_string($response)) {
                throw new \InvalidArgumentException(
                    "Invalid ManyDecks white card.",
                );
            }
            if ($response === "") {
                continue;
            }
            $responses[] = ["text" => [$response]];
        }

        return self::normalize(
            json_encode(
                [
                    "name" => $deck["name"],
                    "code" => strtoupper($code),
                    "calls" => $calls,
                    "responses" => $responses,
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }

    private static function fetchBody(string $url, Config $config): string
    {
        $parts = parse_url($url);
        if (
            !is_array($parts) ||
            !in_array(
                strtolower((string) ($parts["scheme"] ?? "")),
                ["http", "https"],
                true,
            ) ||
            !isset($parts["host"]) ||
            isset($parts["user"], $parts["pass"])
        ) {
            throw new \InvalidArgumentException("Invalid deck URL.");
        }
        $host = strtolower((string) $parts["host"]);
        self::allowUrl($url, $config->list("ALLOWED_DECK_URLS", "*"));
        $addresses = self::resolve($host);
        $address =
            $addresses[0] ??
            throw new \RuntimeException("Deck host did not resolve.");
        $ch = curl_init();
        $limit = $config->int("MAX_DECK_BYTES", 1048576);
        $body = "";
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => [
                sprintf(
                    "%s:%d:%s",
                    $host,
                    (int) ($parts["port"] ??
                        ($parts["scheme"] === "https" ? 443 : 80)),
                    str_contains($address, ":") ? "[{$address}]" : $address,
                ),
            ],
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (
                &$body,
                $limit,
            ): int {
                $body .= $chunk;
                return strlen($body) > $limit ? 0 : strlen($chunk);
            },
        ]);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (
            $response === false ||
            $error !== "" ||
            $status < 200 ||
            $status >= 300 ||
            strlen($body) > $limit
        ) {
            throw new \RuntimeException("Unable to fetch deck.");
        }
        return $body;
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $records = dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $ips = [];
        foreach ($records as $record) {
            $ip = (string) ($record["ip"] ?? ($record["ipv6"] ?? ""));
            if (
                $ip !== "" &&
                filter_var(
                    $ip,
                    FILTER_VALIDATE_IP,
                    FILTER_FLAG_GLOBAL_RANGE | FILTER_FLAG_NO_RES_RANGE,
                )
            ) {
                $ips[] = $ip;
            }
        }
        return array_values(array_unique($ips));
    }

    /** @param list<string> $patterns */
    private static function allowUrl(string $url, array $patterns): void
    {
        foreach ($patterns as $pattern) {
            if ($pattern === "*" || fnmatch($pattern, $url, FNM_CASEFOLD)) {
                return;
            }
        }
        throw new \InvalidArgumentException("Deck URL is not allowed.");
    }
}
