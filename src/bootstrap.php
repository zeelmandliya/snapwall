<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
const CONSENT_VERSION = 'v1';

spl_autoload_register(static function (string $class): void {
    $file = ROOT . '/src/' . $class . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

require_once ROOT . '/src/helpers.php';

Env::load(ROOT . '/.env');

// Set APP_DEBUG=1 in .env to see PHP errors in the browser while setting up. Turn it off afterwards.
if (Env::get('APP_DEBUG') === '1') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

// Any uncaught error: log it, and show a readable page instead of a bare "HTTP ERROR 500".
set_exception_handler(static function (Throwable $e): void {
    error_log('Snapwall: ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!doctype html><meta charset="utf-8"><title>Something went wrong</title>'
        . '<body style="font-family:system-ui,sans-serif;max-width:42rem;margin:4rem auto;padding:0 1rem;line-height:1.5">'
        . '<h1>Something went wrong</h1>';
    if (Env::get('APP_DEBUG') === '1') {
        echo '<p><strong>' . htmlspecialchars(get_class($e)) . '</strong>: ' . htmlspecialchars($e->getMessage()) . '</p>'
            . '<p>' . htmlspecialchars(basename($e->getFile())) . ', line ' . (int) $e->getLine() . '</p>';
    } else {
        echo '<p>Please try again. If it keeps happening, set APP_DEBUG=1 in .env to see the details, or read the PHP error log.</p>';
    }
    echo '</body>';
});
date_default_timezone_set('UTC');

// Public display endpoints and tests define NO_SESSION so they never open a session.
if (!defined('NO_SESSION') && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}
