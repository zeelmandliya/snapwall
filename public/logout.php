<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Csrf::check($_POST['csrf'] ?? null)) {
    VisitorService::signOut();
}
redirect('index.php');
