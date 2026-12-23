<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Asia/Dubai');

require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Core/MigrationRunner.php';

$config = require __DIR__ . '/../config.php';
$pdo = Database::connect($config);
$directory = __DIR__ . '/../database/migrations';
$rollback = in_array('--rollback', $argv, true);
$result = $rollback
    ? MigrationRunner::rollbackLastBatch($pdo, $directory)
    : MigrationRunner::migrate($pdo, $directory);

if ($result === []) {
    echo $rollback ? "Nothing to roll back.\n" : "No migrations found.\n";
    exit(0);
}
foreach ($result as $row) {
    echo $row['id'] . ': ' . $row['status'] . "\n";
}
