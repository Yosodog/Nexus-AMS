<?php

namespace App\Support\Database;

use PDO;

/**
 * Gives MariaDB sessions the timestamp column rules that MySQL 8 uses by default.
 *
 * MariaDB before 10.10 ships with explicit_defaults_for_timestamp off. With it off, the first
 * NOT NULL timestamp column of a new table silently gains DEFAULT CURRENT_TIMESTAMP ON UPDATE
 * CURRENT_TIMESTAMP, and any later one gains a zero-date default that strict mode rejects, so
 * migrations either fail or create columns that rewrite themselves on every update.
 */
trait ConfiguresMariaDbSessions
{
    /**
     * @param  array<string, mixed>  $config
     */
    protected function configureConnection(PDO $connection, array $config): void
    {
        parent::configureConnection($connection, $config);

        if (str_contains((string) $connection->getAttribute(PDO::ATTR_SERVER_VERSION), 'MariaDB')) {
            $connection->exec('SET SESSION explicit_defaults_for_timestamp = 1;');
        }
    }
}
