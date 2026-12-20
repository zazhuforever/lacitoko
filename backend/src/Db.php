<?php
declare(strict_types=1);
namespace LaciToko;

use PDO;

final class Db
{
    public static function connect(): PDO
    {
        $e = static fn(string $k, string $d = ''): string => getenv($k) !== false ? (string)getenv($k) : $d;
        $name = $e('DB_NAME', 'lacitoko');
        $dsn = $e('DB_SOCKET') !== ''
            ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $e('DB_SOCKET'), $name)
            : sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $e('DB_HOST', 'db'), $e('DB_PORT', '3306'), $name);
        $pdo = new PDO($dsn, $e('DB_USER', 'lacitoko'), $e('DB_PASS'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => true,
        ]);
        $pdo->exec("SET time_zone = '+07:00'");
        return $pdo;
    }
}
