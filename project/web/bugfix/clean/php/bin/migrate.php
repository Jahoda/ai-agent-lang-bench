<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

Ledger\Database::fromEnvironment()->migrate();
