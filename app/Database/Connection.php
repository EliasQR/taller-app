<?php

declare(strict_types=1);

namespace TallerApp\Database;

use PDO;

final class Connection
{
    private static ?PDO $instance = null;

    /**
     * @param array{host: string, port: int, database: string, charset: string, username: string, password: string} $config
     */
    public static function get(array $config): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['database'],
            $config['charset'],
        );

        self::$instance = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        return self::$instance;
    }

    private function __construct()
    {
    }
}
