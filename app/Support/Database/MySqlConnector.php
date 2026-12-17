<?php

namespace App\Support\Database;

use Illuminate\Database\Connectors\MySqlConnector as BaseMySqlConnector;

/**
 * The mysql driver, which installs also use against MariaDB servers.
 */
class MySqlConnector extends BaseMySqlConnector
{
    use ConfiguresMariaDbSessions;
}
