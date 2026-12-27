<?php

declare(strict_types=1);

namespace App\Tests;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use RuntimeException;

/**
 * The test database (compose.test.yaml), migrated by `make test`; emptied before each test that
 * uses it.
 */
final class TestDatabase
{
    private static ?Connection $connection = null;

    private function __construct()
    {
    }

    public static function emptied(): Connection
    {
        $db = self::connection();
        $db->executeStatement(
            'TRUNCATE activities, title_pushes, settings, messenger_messages, peaks, country_peaks,'
            . ' peak_countries, towns,'
            . ' town_countries CASCADE',
        );

        return $db;
    }

    public static function connection(): Connection
    {
        if (self::$connection === null) {
            $url = getenv('DATABASE_URL');
            if (!is_string($url) || $url === '') {
                throw new RuntimeException('DATABASE_URL is not set: run the tests with `make test`.');
            }
            $params = new DsnParser(['postgresql' => 'pdo_pgsql'])->parse($url);
            self::$connection = DriverManager::getConnection($params);
        }

        return self::$connection;
    }
}
