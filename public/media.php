<?php
declare(strict_types=1);
// Photos live outside the web root. This script is the only way to read them,
// and it only serves photos that are still approved. Names are random, so they cannot be guessed.
// Add &t=1 for the small thumbnail used by the gallery.
define('NO_SESSION', true);
require __DIR__ . '/../src/bootstrap.php';

$key = (string) ($_GET['f'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $key)) {
    http_response_code(404);
    exit;
}
$st = Database::pdo()->prepare("SELECT filename FROM photos WHERE filename = ? AND status = 'approved'");
$st->execute([$key . '.jpg']);
$path = PhotoService::uploadDir() . '/' . $key . '.jpg';
if (!$st->fetch() || !is_file($path)) {
    http_response_code(404);
    exit;
}
if (($_GET['t'] ?? '') === '1') {
    $path = PhotoService::ensureThumb($key . '.jpg') ?? $path;   // falls back to the full photo
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=300');
readfile($path);
