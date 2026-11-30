<?php
declare(strict_types=1);
// Optional: the app creates the database automatically on first request. Run: php scripts/init_db.php
define('NO_SESSION', true);
require __DIR__ . '/../src/bootstrap.php';
Database::pdo();
echo "Database ready at " . Env::path('DB_PATH', 'database/database.sqlite') . PHP_EOL;
