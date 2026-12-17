<?php

namespace App\Support\Database;

use Illuminate\Database\Connectors\MariaDbConnector as BaseMariaDbConnector;

class MariaDbConnector extends BaseMariaDbConnector
{
    use ConfiguresMariaDbSessions;
}
