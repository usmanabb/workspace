<?php

declare(strict_types=1);

final class Database
{
    public static function connect(array $config, bool $serverOnly = false): PDO
    {
        $dsn = 'mysql:host=' . $config['host'] . ';port=' . $config['port'];
        if (!$serverOnly) {
            $dsn .= ';dbname=' . $config['database'];
        }
        $dsn .= ';charset=utf8mb4';

        return new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
