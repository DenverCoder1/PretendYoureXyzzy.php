<?php
declare(strict_types=1);

namespace Pyx\Db;

use PDO;
use Pdo\Mysql;

final class Connection
{
    public static function open(
        string $host,
        int $port,
        string $database,
        string $user,
        string $password,
        string $sslCa = "",
    ): PDO {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ];
        if ($sslCa !== "") {
            $options[Mysql::ATTR_SSL_CA] = $sslCa;
            $options[Mysql::ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
        return new PDO(
            "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
            $user,
            $password,
            $options,
        );
    }
}
