<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'POST only.'], 405);
}
$visitor = VisitorService::current();
if (!$visitor) {
    json_out(['ok' => false, 'error' => 'Please sign in again.'], 401);
}
if (!Csrf::check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_out(['ok' => false, 'error' => 'Your session expired. Reload the page.'], 419);
}
if (!Settings::bool('uploads_open')) {
    json_out(['ok' => false, 'error' => 'Uploads are paused right now.'], 403);
}
// When the body exceeds post_max_size PHP drops $_POST and $_FILES completely.
if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_out(['ok' => false, 'error' => 'That upload is too large for the server.'], 413);
}
if (empty($_POST['consent'])) {
    json_out(['ok' => false, 'error' => 'Please tick the consent box first.'], 422);
}

$files = UploadValidator::normalize($_FILES['photos'] ?? []);
if (!$files) {
    json_out(['ok' => false, 'error' => 'Choose at least one photo.'], 422);
}
if (count($files) > PhotoService::maxFiles()) {
    json_out(['ok' => false, 'error' => 'Choose up to ' . PhotoService::maxFiles() . ' photos at a time.'], 422);
}

$visitorId = (int) $visitor['id'];
if (PhotoService::recentUploadCount($visitorId) + count($files) > PhotoService::perHourLimit()) {
    json_out(['ok' => false, 'error' => 'Upload limit reached. Try again later.'], 429);
}

$duration = PhotoService::cleanDuration($_POST['duration'] ?? null);   // the visitor's timer choice, validated
$results = [];
$newIds = [];
foreach ($files as $f) {
    $name = (string) $f['name'];
    $err = UploadValidator::uploadError((int) $f['error']);
    if ($err === null && !is_uploaded_file((string) $f['tmp_name'])) {
        $err = 'Invalid upload.';
    }
    if ($err === null) {
        $res = PhotoService::storeFromPath($visitorId, (string) $f['tmp_name'], $name, $duration);
        if ($res['ok']) {
            $newIds[] = $res['id'];
        } else {
            $err = $res['error'];
        }
    }
    $results[] = ['name' => $name, 'ok' => $err === null, 'error' => $err];
}

if ($newIds) {
    VisitorService::recordConsent($visitorId);
    PhotoService::enqueueBatch($visitorId, $newIds);   // the screen picks these up on its next poll
}

json_out(['ok' => count($newIds) > 0, 'uploaded' => count($newIds), 'results' => $results]);
