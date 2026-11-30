<?php
declare(strict_types=1);
// Used by run.php: simulates one visitor uploading 3 photos at the same moment as other workers.
define('NO_SESSION', true);
require __DIR__ . '/../src/bootstrap.php';

[$script, $visitorId, $image] = $argv;
$ids = [];
for ($i = 0; $i < 3; $i++) {
    $r = PhotoService::storeFromPath((int) $visitorId, $image, 'worker.jpg');
    if (!$r['ok']) {
        fwrite(STDERR, 'store failed: ' . $r['error'] . PHP_EOL);
        exit(1);
    }
    $ids[] = $r['id'];
}
PhotoService::enqueueBatch((int) $visitorId, $ids);
echo json_encode($ids);
