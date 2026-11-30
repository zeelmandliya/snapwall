<?php
// Local-only self-check. Open http://localhost/<your-path>/public/check.php and read the FAIL lines.
// It refuses requests that do not come from this computer. Delete the file when everything works.
ini_set('display_errors', '1');
error_reporting(E_ALL);
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Local only.');
}
header('Content-Type: text/plain; charset=utf-8');
$root = dirname(__DIR__);

function line(bool $ok, string $label, string $detail = ''): void
{
    echo ($ok ? '[ OK ] ' : '[FAIL] ') . $label . ($detail !== '' && !$ok ? '  -> ' . $detail : ($detail !== '' ? '  (' . $detail . ')' : '')) . "\n";
}

echo "Snapwall self-check\n\nPHP and extensions\n";
line(version_compare(PHP_VERSION, '8.1.0', '>='), 'PHP 8.1 or newer', PHP_VERSION);
foreach (['pdo_sqlite', 'gd', 'fileinfo', 'mbstring', 'ctype', 'session'] as $ext) {
    line(extension_loaded($ext), "extension $ext", "enable extension=$ext in php.ini and restart Apache");
}
line(extension_loaded('exif'), 'extension exif (optional, fixes rotated phone photos)', 'enable extension=exif');
if (extension_loaded('gd')) {
    $g = gd_info();
    line(!empty($g['JPEG Support']), 'GD JPEG support');
    line(!empty($g['PNG Support']), 'GD PNG support');
    line(!empty($g['WebP Support']), 'GD WebP support', 'WebP uploads will be refused');
}

echo "\nFiles and permissions\n";
line(is_file("$root/.env"), '.env exists', 'copy .env.example to .env');
foreach (['database', 'storage', 'storage/uploads'] as $d) {
    line(is_dir("$root/$d") && is_writable("$root/$d"), "$d is writable by the web server", "run: chmod -R 777 $root/$d");
}
line(is_file("$root/database/schema.sql"), 'database/schema.sql exists');

echo "\nSyntax check of every PHP file\n";
$bad = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f->getExtension() !== 'php') {
        continue;
    }
    try {
        token_get_all((string) file_get_contents($f->getPathname()), TOKEN_PARSE);
    } catch (ParseError $e) {
        $bad++;
        echo '[FAIL] ' . substr($f->getPathname(), strlen($root) + 1) . ' line ' . $e->getLine() . ': ' . $e->getMessage() . "\n";
    }
}
line($bad === 0, 'all PHP files parse');

echo "\nStart-up\n";
try {
    define('NO_SESSION', true);
    require $root . '/src/bootstrap.php';
    line(true, 'bootstrap loaded');
    $pdo = Database::pdo();
    line(true, 'database opened', Env::path('DB_PATH', 'database/database.sqlite'));
    line(true, 'tables created', 'visitors: ' . $pdo->query('SELECT COUNT(*) FROM visitors')->fetchColumn());
    $dbFile = Env::path('DB_PATH', 'database/database.sqlite');
    $who = function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '?') : get_current_user();
    $owner = function_exists('posix_getpwuid') && is_file($dbFile) ? (posix_getpwuid((int) fileowner($dbFile))['name'] ?? '?') : '?';
    echo "       web server runs as: $who; database file owner: $owner; permissions: " . (is_file($dbFile) ? substr(sprintf('%o', fileperms($dbFile)), -4) : 'n/a') . "\n";
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS _write_test (x INTEGER)');
        $pdo->exec('INSERT INTO _write_test (x) VALUES (1)');
        $pdo->exec('DROP TABLE _write_test');
        line(true, 'database accepts writes (accounts and uploads can be saved)');
    } catch (Throwable $e) {
        line(false, 'database is READ-ONLY for the web server', $e->getMessage() . ' | fix: chmod -R 777 ' . $root . '/database');
    }
    line(true, 'settings readable', 'event name: ' . Settings::str('event_title'));
    line(Admin::configured(), 'admin sign-in enabled', 'set ADMIN_PASSWORD in .env (not empty, not change-me)');
    line(true, 'admin email is', Admin::email());
} catch (Throwable $e) {
    line(false, 'start-up failed', get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
}
echo "\nURL you are on: " . ($_SERVER['REQUEST_URI'] ?? '') . "\n";
