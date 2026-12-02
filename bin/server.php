#!/usr/bin/env php
<?php
declare(strict_types=1);

require dirname(__DIR__) . "/vendor/autoload.php";

use Pyx\Server\GameServer;
use Pyx\Support\Config;
use Workerman\Connection\TcpConnection;
use Workerman\Protocols\Http\Request;
use Workerman\Worker;

$root = dirname(__DIR__);
$config = Config::load($root);

Worker::$pidFile = $root . "/storage/run/pyx.pid";
Worker::$statusFile = $root . "/storage/run/pyx.status";
Worker::$logFile = $root . "/storage/logs/workerman.log";

$worker = new Worker(
    "websocket://" . $config->string("WS_LISTEN", "127.0.0.1:8080"),
);
$worker->count = 1;
$server = new GameServer($config, $root);
$worker->onWorkerStart = static fn() => $server->boot();
$worker->onConnect = static function (TcpConnection $connection) use (
    $server,
): void {
    $connection->maxPackageSize = 16 * 1024;
    $connection->onWebSocketConnect = static function (
        TcpConnection $client,
        Request $request,
    ) use ($server): void {
        $server->handshake($client, $request);
    };
};
$worker->onMessage = static fn(
    TcpConnection $connection,
    string $raw,
) => $server->message($connection, $raw);
$worker->onClose = static fn(
    TcpConnection $connection,
) => $server->disconnected($connection);

Worker::runAll();

