<?php
declare(strict_types=1);

require __DIR__ . "/bootstrap.php";

use Pyx\Support\DeckLoader;
use Pyx\Support\ErrorCode;
use Pyx\Support\Http;
use Pyx\Support\SessionCookie;

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    Http::json(["ok" => false, "error" => ErrorCode::BadRequest->value], 405);
}
Http::checkOrigin($config);
if (
    SessionCookie::verify(
        $_COOKIE[SessionCookie::NAME] ?? null,
        $config->string("APP_SECRET"),
    ) === null
) {
    Http::json(
        ["ok" => false, "error" => ErrorCode::NotRegistered->value],
        401,
    );
}
if (!$config->bool("CUSTOM_DECKS_ENABLED", true)) {
    Http::json(["ok" => false, "error" => ErrorCode::AccessDenied->value], 403);
}

$body = Http::jsonBody();
$codeSource = $body["source"] ?? "crcast";
if (
    isset($body["code"]) &&
    (!is_string($codeSource) ||
        !in_array($codeSource, ["crcast", "manydecks"], true))
) {
    Http::json(["ok" => false, "error" => ErrorCode::BadRequest->value], 422);
}
$ip = $_SERVER["REMOTE_ADDR"] ?? "unknown";
$rateKey = sha1($ip);
$rateFile = dirname(__DIR__, 2) . "/storage/run/deck-rate-" . $rateKey;
$rate = is_file($rateFile)
    ? json_decode((string) file_get_contents($rateFile), true)
    : [];
$rate = is_array($rate)
    ? array_values(
        array_filter(
            $rate,
            static fn($time) => is_int($time) && $time > time() - 60,
        ),
    )
    : [];
if (count($rate) >= 10) {
    Http::json(["ok" => false, "error" => ErrorCode::TooFast->value], 429);
}
$rate[] = time();
file_put_contents($rateFile, json_encode($rate), LOCK_EX);

$source =
    isset($body["url"]) && is_string($body["url"])
        ? "url:" . $body["url"]
        : (isset($body["json"]) && is_string($body["json"])
            ? "json:" . hash("sha256", $body["json"])
            : (isset($body["preset"]) && is_string($body["preset"])
                ? "preset:" . $body["preset"]
                : (isset($body["code"]) && is_string($body["code"])
                    ? ($codeSource === "manydecks" ? "manydecks:" : "crcast:") .
                        strtoupper($body["code"])
                    : "")));
$cachePath =
    $source === ""
        ? ""
        : dirname(__DIR__, 2) .
            "/storage/run/deck-request-" .
            hash("sha256", $source) .
            ".json";
if ($cachePath !== "" && is_file($cachePath)) {
    $cached = json_decode((string) file_get_contents($cachePath), true);
    if (is_array($cached) && (int) ($cached["expires"] ?? 0) >= time()) {
        if (isset($cached["error"]) && is_string($cached["error"])) {
            Http::json(["ok" => false, "error" => $cached["error"]], 422);
        }
        if (
            isset($cached["token"], $cached["deckInfo"]) &&
            is_string($cached["token"]) &&
            is_array($cached["deckInfo"])
        ) {
            $deckPath =
                dirname(__DIR__, 2) .
                "/storage/decks/" .
                $cached["token"] .
                ".json";
            if (is_file($deckPath) && filemtime($deckPath) >= time()) {
                Http::json([
                    "ok" => true,
                    "deckToken" => $cached["token"],
                    "deckInfo" => $cached["deckInfo"],
                ]);
            }
        }
    }
}

try {
    $normalized =
        isset($body["url"]) && is_string($body["url"])
            ? DeckLoader::fetch($body["url"], $config)
            : (isset($body["json"]) && is_string($body["json"])
                ? DeckLoader::normalize($body["json"])
                : (isset($body["preset"]) && is_string($body["preset"])
                    ? DeckLoader::loadLocalPreset(
                        dirname(__DIR__, 2),
                        $body["preset"],
                    )
                    : (isset($body["code"]) && is_string($body["code"])
                        ? ($codeSource === "manydecks"
                            ? DeckLoader::fetchManyDecks($body["code"], $config)
                            : DeckLoader::fetchCrcast($body["code"], $config))
                        : throw new InvalidArgumentException())));
    if (
        strlen(json_encode($normalized, JSON_UNESCAPED_UNICODE) ?: "") >
        $config->int("MAX_DECK_BYTES", 1048576)
    ) {
        throw new InvalidArgumentException("Deck is too large.");
    }
    $token = hash(
        "sha256",
        json_encode(
            $normalized,
            JSON_UNESCAPED_SLASHES |
                JSON_UNESCAPED_UNICODE |
                JSON_THROW_ON_ERROR,
        ),
    );
    $path = dirname(__DIR__, 2) . "/storage/decks/" . $token . ".json";
    $ttl =
        array_key_exists("url", $body) || array_key_exists("code", $body)
            ? 900
            : 43200;
    $temp = $path . "." . bin2hex(random_bytes(4)) . ".tmp";
    file_put_contents(
        $temp,
        json_encode(
            $normalized,
            JSON_UNESCAPED_SLASHES |
                JSON_UNESCAPED_UNICODE |
                JSON_THROW_ON_ERROR,
        ),
        LOCK_EX,
    );
    rename($temp, $path);
    touch($path, time() + $ttl);
    $deckInfo = [
        "name" => $normalized["name"],
        "description" => $normalized["description"],
        "code" => $normalized["code"],
        "blackCardsInDeck" => count($normalized["calls"]),
        "whiteCardsInDeck" => count($normalized["responses"]),
    ];
    if ($cachePath !== "") {
        file_put_contents(
            $cachePath,
            json_encode(
                [
                    "expires" => time() + $ttl,
                    "token" => $token,
                    "deckInfo" => $deckInfo,
                ],
                JSON_THROW_ON_ERROR,
            ),
            LOCK_EX,
        );
    }
    Http::json(["ok" => true, "deckToken" => $token, "deckInfo" => $deckInfo]);
} catch (Throwable $error) {
    error_log("Custom deck rejected: " . $error->getMessage());
    if ($cachePath !== "") {
        file_put_contents(
            $cachePath,
            json_encode(
                [
                    "expires" => time() + 30,
                    "error" => ErrorCode::CustomSetCannotFind->value,
                ],
                JSON_THROW_ON_ERROR,
            ),
            LOCK_EX,
        );
    }
    Http::json(
        ["ok" => false, "error" => ErrorCode::CustomSetCannotFind->value],
        422,
    );
}
