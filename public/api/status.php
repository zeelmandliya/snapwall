<?php
declare(strict_types=1);
define('NO_SESSION', true);
require __DIR__ . '/../../src/bootstrap.php';

json_out(['new_waiting' => PlayQueue::newWaiting()]);
