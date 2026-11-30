<?php
declare(strict_types=1);
// Everyone's photos, newest first, for the strip / wall on the screen.
define('NO_SESSION', true);
require __DIR__ . '/../../src/bootstrap.php';

$limit = max(6, min(200, (int) ($_GET['limit'] ?? Settings::int('gallery_size'))));
$rows = Database::pdo()->query(
    "SELECT p.id, p.filename, v.name
     FROM photos p JOIN visitors v ON v.id = p.visitor_id
     WHERE p.status = 'approved'
     ORDER BY p.uploaded_at DESC, p.id DESC LIMIT " . $limit
)->fetchAll();

json_out(['photos' => array_map(static fn (array $r): array => [
    'id'    => (int) $r['id'],
    'name'  => $r['name'],
    'url'   => 'media.php?f=' . substr($r['filename'], 0, -4),
    'thumb' => 'media.php?f=' . substr($r['filename'], 0, -4) . '&t=1',
], $rows)]);
