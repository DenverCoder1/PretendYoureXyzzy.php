<?php
declare(strict_types=1);

require __DIR__ . "/bootstrap.php";

use Pyx\Support\Http;

Http::json(["ok" => true, "config" => $config->public()]);
