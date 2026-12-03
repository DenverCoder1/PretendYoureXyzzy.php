<?php
declare(strict_types=1);

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    header("Allow: GET");
    exit();
}

$token = $_GET["deckToken"] ?? "";
if (!is_string($token) || preg_match("/\A[a-f0-9]{64}\z/", $token) !== 1) {
    http_response_code(404);
    exit();
}

$path = dirname(__DIR__, 2) . "/storage/decks/" . $token . ".json";
if (!is_file($path) || filemtime($path) < time()) {
    http_response_code(404);
    exit();
}

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: private, max-age=300");
readfile($path);
