<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Ledger\App;
use Ledger\Database;
use Ledger\Http\Request;

(new App(Database::fromEnvironment()))
    ->handle(Request::fromGlobals())
    ->send();
