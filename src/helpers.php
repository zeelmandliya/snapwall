<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

/** Current UTC time in the same format SQLite's CURRENT_TIMESTAMP uses. */
function now(int $offsetSeconds = 0): string
{
    return gmdate('Y-m-d H:i:s', time() + $offsetSeconds);
}

/** Convert a php.ini size such as "6M" to bytes (0 when unset). */
function ini_bytes(string $key): int
{
    $v = trim((string) ini_get($key));
    if ($v === '') {
        return 0;
    }
    $n = (int) $v;
    return match (strtolower(substr($v, -1))) {
        'g' => $n * 1073741824,
        'm' => $n * 1048576,
        'k' => $n * 1024,
        default => $n,
    };
}

/** Opening part of every visitor/admin page. $width '' = narrow form column, 'wide' = full grid width. */
function page_start(string $title, ?array $visitor = null, string $width = ''): void
{
    $event  = Settings::str('event_title');
    $accent = Settings::str('accent');
    $here   = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $link   = static fn (string $file, string $label): string =>
        '<a href="' . e($file) . '"' . ($here === $file ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
    ?><!doctype html>
<html lang="en" data-accent="<?= e($accent) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | <?= e($event) ?></title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="top">
  <a class="brand" href="index.php"><?= e($event) ?></a>
  <?php if ($visitor): ?>
  <nav aria-label="Main">
    <?= $link('upload.php', 'Upload') ?>
    <?= $link('my-photos.php', 'My photos') ?>
    <form method="post" action="logout.php"><?= Csrf::field() ?><button class="link" type="submit">Sign out</button></form>
  </nav>
  <?php elseif (!Admin::check()): ?>
  <nav aria-label="Main">
    <?= $link('index.php', 'Sign in') ?>
    <?php if (Settings::bool('registration_open')): ?><?= $link('register.php', 'Create account') ?><?php endif; ?>
  </nav>
  <?php endif; ?>
</header>
<main class="wrap <?= e($width) ?>">
<?php
}

function page_end(): void
{
    ?>
</main>
<footer class="foot">
  <a href="privacy.php">Privacy and consent</a>
  <a href="display.php" target="_blank" rel="noopener">Open the screen</a>
</footer>
</body>
</html>
<?php
}
