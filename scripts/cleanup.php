<?php
declare(strict_types=1);
// Optional cron job: php scripts/cleanup.php   (the app also runs this lazily once an hour)
define('NO_SESSION', true);
require __DIR__ . '/../src/bootstrap.php';
$n = PhotoService::cleanupExpired(Settings::int('retention_days'));
echo "Deleted $n expired photo(s)." . PHP_EOL;
