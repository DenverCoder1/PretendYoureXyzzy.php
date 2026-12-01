<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = __DIR__ . $path;
if ($path !== '/' && is_file($file)) {
    return false;
}
$route = match (true) {
    preg_match('#^/game/\d+/?$#', $path) === 1 => '/game.html',
    preg_match('#^/(cardsets|admin|stats|viewcards)/?$#', $path) === 1 => rtrim($path, '/') . '.html',
    default => '/index.html',
};
require __DIR__ . $route;
