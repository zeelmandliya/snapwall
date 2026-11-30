<?php
declare(strict_types=1);
define('NO_SESSION', true);
require __DIR__ . '/../../src/bootstrap.php';

PhotoService::runCleanupIfDue();
json_out([
    'photo'  => PlayQueue::next(),
    'config' => Settings::displayConfig(),   // lets the admin change the screen live
]);
