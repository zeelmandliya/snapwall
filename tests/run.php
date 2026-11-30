<?php
declare(strict_types=1);
/**
 * Dependency-free test runner.   Run: php tests/run.php
 * Uses a throwaway database and upload folder in the system temp dir, never your real data.
 */
$tmp = sys_get_temp_dir() . '/snapwall-test-' . bin2hex(random_bytes(4));
mkdir($tmp . '/uploads', 0775, true);
putenv('DB_PATH=' . $tmp . '/test.sqlite');
putenv('UPLOAD_DIR=' . $tmp . '/uploads');
putenv('APP_SECRET=test-secret');
putenv('MAX_FILE_MB=5');
putenv('REPLAY_LIMIT=10');
putenv('ADMIN_EMAIL=Boss@Example.com');
putenv('ADMIN_PASSWORD=correct-horse-battery');
define('NO_SESSION', true);
require __DIR__ . '/../src/bootstrap.php';

if (!extension_loaded('gd') || !extension_loaded('fileinfo') || !extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "Need PHP extensions: gd, fileinfo, pdo_sqlite\n");
    exit(2);
}

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  PASS  $name\n"; }
    else { $fail++; echo "  FAIL  $name" . ($detail ? "  ($detail)" : '') . "\n"; }
}
function section(string $t): void { echo "\n$t\n"; }

function make_jpeg(int $w = 64, int $h = 48): string
{
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 80, 60));
    $p = tempnam(sys_get_temp_dir(), 'snapimg');
    imagejpeg($im, $p);
    return $p;
}
function make_png(): string
{
    $im = imagecreatetruecolor(40, 40);
    imagefill($im, 0, 0, imagecolorallocate($im, 20, 120, 220));
    $p = tempnam(sys_get_temp_dir(), 'snapimg');
    imagepng($im, $p);
    return $p;
}
function new_visitor(?string $email = null): array
{
    $email ??= 'u' . bin2hex(random_bytes(3)) . '@example.com';
    $r = VisitorService::register('Test User', $email, '1234');
    return $r['visitor'];
}
function drain(int $n): array
{
    $out = [];
    for ($i = 0; $i < $n; $i++) { $out[] = PlayQueue::next(); }
    return $out;
}

// ------------------------------------------------------------------
section('Create account and sign in');
$r = VisitorService::register('Priya', 'Priya@Example.com', '4321');
check('account is created', $r['ok']);
$id = (int) $r['visitor']['id'];
check('email is stored lower-case', $r['visitor']['email'] === 'priya@example.com');
$r2 = VisitorService::login(' priya@example.com ', '4321');
check('returning visitor found by email (case and spaces ignored)', $r2['ok'] && (int) $r2['visitor']['id'] === $id);
check('registering the same email again is refused', !VisitorService::register('Other', 'PRIYA@example.com', '1111')['ok']);
$dupName = VisitorService::register('Priya', 'other@example.com', '1111');
check('two people can share a name', $dupName['ok'] && (int) $dupName['visitor']['id'] !== $id);
check('PIN is stored hashed', !str_contains((string) $r['visitor']['pin_hash'], '4321') && password_verify('4321', $r['visitor']['pin_hash']));
check('wrong PIN rejected', !VisitorService::login('priya@example.com', '9999')['ok']);
check('sign-in never creates an account', !VisitorService::login('ghost@example.com', '1234')['ok'] && (int) Database::pdo()->query("SELECT COUNT(*) FROM visitors WHERE email = 'ghost@example.com'")->fetchColumn() === 0);
check('invalid email rejected', !VisitorService::register('A', 'not-an-email', '1234')['ok']);
check('non-numeric PIN rejected', !VisitorService::register('A', 'a@example.com', 'abcd')['ok']);
check('3-digit PIN rejected', !VisitorService::register('A', 'a@example.com', '123')['ok']);
check('account without a name rejected', !VisitorService::register('', 'noname@example.com', '1234')['ok']);
check('the admin email cannot be registered as a visitor', !VisitorService::register('Boss', 'boss@example.com', '1234')['ok']);
Settings::set('registration_open', '0');
check('closed registration refuses new accounts', !VisitorService::register('Late', 'late@example.com', '1234')['ok']);
check('closed registration still lets existing visitors sign in', VisitorService::login('priya@example.com', '4321')['ok']);
Settings::reset();

section('PIN lockout');
$lock = VisitorService::register('Lock', 'lock@example.com', '1234')['visitor'];
for ($i = 0; $i < 5; $i++) { VisitorService::login('lock@example.com', '0000'); }
check('correct PIN refused while locked', !VisitorService::login('lock@example.com', '1234')['ok']);
Database::pdo()->prepare('UPDATE visitors SET locked_until = ? WHERE id = ?')->execute([now(-1), $lock['id']]);
check('correct PIN works after lock expires', VisitorService::login('lock@example.com', '1234')['ok']);

section('Remember-me token');
$tok = VisitorService::createRememberToken($id);
check('valid token identifies visitor', (int) (VisitorService::fromRememberToken($tok)['id'] ?? 0) === $id);
check('only a hash of the token is stored', (int) Database::pdo()->query("SELECT COUNT(*) FROM remember_tokens WHERE token_hash = '$tok'")->fetchColumn() === 0);
check('unknown token rejected', VisitorService::fromRememberToken(str_repeat('a', 64)) === null);
Database::pdo()->exec("UPDATE remember_tokens SET expires_at = '2000-01-01 00:00:00'");
check('expired token rejected', VisitorService::fromRememberToken($tok) === null);

section('CSRF');
$_SESSION = [];
$t = Csrf::token();
check('correct token accepted', Csrf::check($t));
check('wrong token rejected', !Csrf::check('nope'));
check('missing token rejected', !Csrf::check(null));

// ------------------------------------------------------------------
section('Settings');
check('defaults come from .env / built-ins', Settings::int('slide_seconds') === 10 && Settings::int('max_file_mb') === 5 && Settings::bool('uploads_open') === true);
Settings::set('slide_seconds', '1');
check('number below the minimum is clamped', Settings::int('slide_seconds') === 3);
Settings::set('slide_seconds', '9999');
check('number above the maximum is clamped', Settings::int('slide_seconds') === 120);
Settings::set('slide_seconds', 'abc');
check('non-numeric number falls back to the default', Settings::int('slide_seconds') === 10);
Settings::set('transition', 'bogus');
check('unknown choice falls back to the default', Settings::str('transition') === 'fade');
Settings::set('transition', 'zoom');
check('valid choice is saved and sent to the screen', Settings::str('transition') === 'zoom' && Settings::displayConfig()['transition'] === 'zoom');
Settings::set('event_title', "  My\n   Party  " . str_repeat('x', 100));
check('text is cleaned and length-limited', strlen(Settings::str('event_title')) === 40 && !str_contains(Settings::str('event_title'), "\n"));
Settings::set('max_file_mb', '1');
check('upload size setting changes the real limit', PhotoService::maxBytes() === 1048576);
Settings::set('uploads_open', '0');
check('uploads can be paused', Settings::bool('uploads_open') === false);
Settings::save(['slide_seconds' => '15']);
check('form save: missing number -> default, unticked box -> false', Settings::int('slide_seconds') === 15 && Settings::int('max_file_mb') === 5 && Settings::bool('show_timer') === false);
check('unknown setting name is refused', (function () { try { Settings::set('nope', '1'); return false; } catch (InvalidArgumentException $e) { return true; } })());
Settings::reset();
check('reset restores every default', Settings::int('slide_seconds') === 10 && Settings::bool('uploads_open') === true && Settings::str('event_title') === 'Snapwall');

// ------------------------------------------------------------------
section('Admin sign-in');
check('admin email matches regardless of case and spaces', Admin::isAdminEmail('  boss@example.COM '));
check('a visitor email is not the admin email', !Admin::isAdminEmail('priya@example.com'));
check('admin sign-in is on when a real password is set', Admin::configured());
$_SESSION = [];
check('wrong admin password refused', !Admin::login('wrong')['ok'] && !Admin::check());
check('correct admin password signs in', Admin::login('correct-horse-battery')['ok'] && Admin::check());
Admin::logout();
check('logout clears the admin session', !Admin::check());
$_SESSION['visitor_id'] = 1;
Admin::login('correct-horse-battery');
check('admin sign-in drops any visitor session', !isset($_SESSION['visitor_id']) && Admin::check());
Admin::logout();
VisitorService::signIn(['id' => 1], false);
check('visitor sign-in drops any admin session', !Admin::check() && ($_SESSION['visitor_id'] ?? 0) === 1);
$_SESSION = [];
Database::pdo()->exec('DELETE FROM admin_throttle');
for ($i = 0; $i < 5; $i++) { Admin::login('nope'); }
check('5 wrong admin passwords lock sign-in, even for the right password', !Admin::login('correct-horse-battery')['ok'] && !Admin::check());
Database::pdo()->exec("UPDATE admin_throttle SET locked_until = '2000-01-01 00:00:00'");
check('admin can sign in again after the lock expires', Admin::login('correct-horse-battery')['ok']);
Admin::logout();
putenv('ADMIN_PASSWORD=change-me');
check('placeholder admin password keeps admin sign-in off', !Admin::configured() && !Admin::login('change-me')['ok']);
putenv('ADMIN_PASSWORD=correct-horse-battery');

// ------------------------------------------------------------------
section('File validation');
$jpg = make_jpeg();
$png = make_png();
check('valid JPEG accepted', UploadValidator::validatePath($jpg, 5 * 1048576)['ok']);
check('valid PNG accepted', UploadValidator::validatePath($png, 5 * 1048576)['ok']);
check('oversized file rejected', !UploadValidator::validatePath($jpg, 100)['ok']);
$empty = tempnam(sys_get_temp_dir(), 'snapimg');
check('empty file rejected', !UploadValidator::validatePath($empty, 5 * 1048576)['ok']);
$fakePhp = tempnam(sys_get_temp_dir(), 'snapimg') . '.jpg';
file_put_contents($fakePhp, '<?php echo "owned"; ?>');
check('PHP file renamed to .jpg rejected', !UploadValidator::validatePath($fakePhp, 5 * 1048576)['ok']);
$gif = tempnam(sys_get_temp_dir(), 'snapimg');
file_put_contents($gif, base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
check('GIF (not allowed type) rejected', !UploadValidator::validatePath($gif, 5 * 1048576)['ok']);
$text = tempnam(sys_get_temp_dir(), 'snapimg');
file_put_contents($text, 'just some text');
check('text file rejected', !UploadValidator::validatePath($text, 5 * 1048576)['ok']);
check('missing file rejected', !UploadValidator::validatePath('/no/such/file', 100)['ok']);
check('upload error code mapped to message', UploadValidator::uploadError(UPLOAD_ERR_INI_SIZE) !== null && UploadValidator::uploadError(UPLOAD_ERR_OK) === null);
$norm = UploadValidator::normalize(['name' => ['a.jpg', ''], 'tmp_name' => ['/x', ''], 'error' => [0, UPLOAD_ERR_NO_FILE], 'size' => [1, 0]]);
check('normalize flattens $_FILES and drops empty slots', count($norm) === 1 && $norm[0]['name'] === 'a.jpg');

section('Storing photos');
$v = new_visitor();
$polyglot = make_jpeg();
file_put_contents($polyglot, '<?php system($_GET["c"]); ?>', FILE_APPEND);   // valid JPEG with code appended
check('JPEG with appended PHP passes validation (it is still a real image)', UploadValidator::validatePath($polyglot, 5 * 1048576)['ok']);
$res = PhotoService::storeFromPath((int) $v['id'], $polyglot, '../../evil name.jpg');
check('polyglot is stored', $res['ok']);
$stored = PhotoService::uploadDir() . '/' . $res['filename'];
check('stored file was re-encoded: appended PHP is gone', is_file($stored) && !str_contains((string) file_get_contents($stored), '<?php'));
check('stored name is random hex, not the user filename', (bool) preg_match('/^[a-f0-9]{32}\.jpg$/', $res['filename']));
check('stored file is a JPEG', (new finfo(FILEINFO_MIME_TYPE))->file($stored) === 'image/jpeg');
$pngRes = PhotoService::storeFromPath((int) $v['id'], $png, 'x.png');
check('PNG is converted to JPEG', $pngRes['ok'] && str_ends_with($pngRes['filename'], '.jpg'));
check('invalid upload creates no file or row', (function () use ($v, $text) {
    $before = count(glob(PhotoService::uploadDir() . '/*'));
    $r = PhotoService::storeFromPath((int) $v['id'], $text, 'a.jpg');
    return !$r['ok'] && count(glob(PhotoService::uploadDir() . '/*')) === $before;
})());

// ------------------------------------------------------------------
section('Slideshow queue');
Database::pdo()->exec('DELETE FROM play_queue');
$a = new_visitor();
$aid = (int) $a['id'];
$p1 = PhotoService::storeFromPath($aid, make_jpeg(), 'one.jpg')['id'];
$p2 = PhotoService::storeFromPath($aid, make_jpeg(), 'two.jpg')['id'];
PhotoService::enqueueBatch($aid, [$p1, $p2]);
check('new uploads are waiting', PlayQueue::newWaiting() >= 2);
$first = drain(2);
check('new photos play in upload order, marked "new"', $first[0]['id'] === $p1 && $first[1]['id'] === $p2 && $first[0]['kind'] === 'new');
check('first visit queues no replays', PlayQueue::newWaiting() === 0 && (int) Database::pdo()->query('SELECT COUNT(*) FROM play_queue WHERE played_at IS NULL')->fetchColumn() === 0);

$p3 = PhotoService::storeFromPath($aid, make_jpeg(), 'three.jpg')['id'];
PhotoService::enqueueBatch($aid, [$p3]);
$seq = drain(3);
check('returning visitor: new photo first', $seq[0]['id'] === $p3 && $seq[0]['kind'] === 'new');
check('returning visitor: earlier photos follow', $seq[1]['id'] === $p1 && $seq[2]['id'] === $p2 && $seq[1]['kind'] === 'welcome_back');
check('slide url points at media.php with the random key', (bool) preg_match('/^media\.php\?f=[a-f0-9]{32}$/', $seq[0]['url']));

$b = new_visitor();
$q1 = PhotoService::storeFromPath((int) $b['id'], make_jpeg(), 'b.jpg')['id'];
PhotoService::enqueueBatch($aid, [PhotoService::storeFromPath($aid, make_jpeg(), 'four.jpg')['id']]);   // A queues replays...
PhotoService::enqueueBatch((int) $b['id'], [$q1]);                                                       // ...then B uploads
$order = drain(2);
check('another visitor\'s new photo jumps ahead of earlier replays', $order[0]['kind'] === 'new' && $order[1]['id'] === $q1 && $order[1]['kind'] === 'new');

Database::pdo()->exec('DELETE FROM play_queue');
$arch = PlayQueue::next();
check('empty queue falls back to archive rotation', $arch !== null && $arch['kind'] === 'archive');

$removedId = $p1;
PhotoService::enqueueBatch($aid, [PhotoService::storeFromPath($aid, make_jpeg(), 'five.jpg')['id']]);
check('visitor can remove own photo', PhotoService::remove($removedId, 'visitor', $aid));
check('visitor cannot remove someone else\'s photo', !PhotoService::remove($q1, 'visitor', $aid));
$ids = array_map(fn ($s) => $s['id'], drain(6));
check('removed photo never plays again', !in_array($removedId, $ids, true));
check('removed photo file is erased', !is_file(PhotoService::uploadDir() . '/' . Database::pdo()->query("SELECT filename FROM photos WHERE id = $removedId")->fetchColumn()));

// ------------------------------------------------------------------
section('Photo timers and gallery');
check('visitor timer: a valid choice is kept', PhotoService::cleanDuration('15') === 15);
check('visitor timer: too short is raised to 3 seconds', PhotoService::cleanDuration('1') === 3);
check('visitor timer: capped at the admin maximum', PhotoService::cleanDuration('999') === 30);
check('visitor timer: blank, zero or text means "screen default"', PhotoService::cleanDuration('0') === null && PhotoService::cleanDuration(null) === null && PhotoService::cleanDuration('abc') === null);
Settings::set('allow_duration', '0');
check('visitor timer is ignored when the admin turns it off', PhotoService::cleanDuration('15') === null);
Settings::reset();
Database::pdo()->exec('DELETE FROM play_queue');
$tp = PhotoService::storeFromPath($aid, make_jpeg(), 'timer.jpg', 12);
PhotoService::enqueueBatch($aid, [$tp['id']]);
$slide = PlayQueue::next();
check('a photo plays for the seconds its visitor chose', $slide['id'] === $tp['id'] && $slide['seconds'] === 12);
$tp2 = PhotoService::storeFromPath($aid, make_jpeg(), 'plain.jpg');
PhotoService::enqueueBatch($aid, [$tp2['id']]);
$slide2 = PlayQueue::next();
check('a photo without a timer plays for the screen default', $slide2['id'] === $tp2['id'] && $slide2['seconds'] === 10);
$big = PhotoService::storeFromPath($aid, make_jpeg(1200, 900), 'big.jpg');
$thumb = PhotoService::ensureThumb($big['filename']);
$dim = $thumb ? getimagesize($thumb) : false;
check('thumbnail is created at 480 px wide', $dim && $dim[0] === 480 && $dim[1] === 360);
check('asking again reuses the same thumbnail', PhotoService::ensureThumb($big['filename']) === $thumb);
PhotoService::remove($big['id'], 'admin');
check('removing a photo also deletes its thumbnail', !is_file($thumb));
check('thumbnail of a missing photo is null', PhotoService::ensureThumb(str_repeat('a', 32) . '.jpg') === null);

// ------------------------------------------------------------------
section('Retention and erasure');
$old = PhotoService::storeFromPath($aid, make_jpeg(), 'old.jpg');
Database::pdo()->prepare('UPDATE photos SET uploaded_at = ? WHERE id = ?')->execute([now(-40 * 86400), $old['id']]);
check('photos older than the retention period are deleted', PhotoService::cleanupExpired(30) >= 1 && !is_file(PhotoService::uploadDir() . '/' . $old['filename']));
VisitorService::recordConsent($aid);
check('consent is recorded with version', (int) Database::pdo()->query("SELECT COUNT(*) FROM consents WHERE visitor_id = $aid AND text_version = '" . CONSENT_VERSION . "'")->fetchColumn() === 1);
$files = array_column(PhotoService::forVisitor($aid), 'filename');
VisitorService::deleteAccount($aid);
check('account deletion removes visitor, photos, consent rows', VisitorService::find($aid) === null
    && (int) Database::pdo()->query("SELECT COUNT(*) FROM photos WHERE visitor_id = $aid")->fetchColumn() === 0
    && (int) Database::pdo()->query("SELECT COUNT(*) FROM consents WHERE visitor_id = $aid")->fetchColumn() === 0);
check('account deletion erases the files', array_sum(array_map(fn ($f) => (int) is_file(PhotoService::uploadDir() . '/' . $f), $files)) === 0);

// ------------------------------------------------------------------
section('Concurrent uploads (6 PHP processes at the same time)');
$workers = 6;
$before = (int) Database::pdo()->query('SELECT COUNT(*) FROM photos')->fetchColumn();
$img = make_jpeg();
$procs = [];
$env = array_merge(getenv(), ['DB_PATH' => $tmp . '/test.sqlite', 'UPLOAD_DIR' => $tmp . '/uploads']);
for ($i = 0; $i < $workers; $i++) {
    $vis = new_visitor();
    $cmd = [PHP_BINARY, __DIR__ . '/concurrent_worker.php', (string) $vis['id'], $img];
    $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    $procs[$i] = ['proc' => $procs[$i], 'pipes' => $pipes];
}
$okWorkers = 0;
$errors = '';
foreach ($procs as $p) {
    stream_get_contents($p['pipes'][1]);
    $errors .= stream_get_contents($p['pipes'][2]);
    if (proc_close($p['proc']) === 0) { $okWorkers++; }
}
$after = (int) Database::pdo()->query('SELECT COUNT(*) FROM photos')->fetchColumn();
$unique = (int) Database::pdo()->query('SELECT COUNT(DISTINCT filename) FROM photos')->fetchColumn();
check("all $workers workers finished without errors", $okWorkers === $workers, trim($errors));
check('every photo was saved exactly once (no lost or duplicate rows)', $after - $before === $workers * 3);
check('all stored filenames are unique', $unique === $after);
check('no stray files: files on disk match active photos', (function () {
    $disk = array_map('basename', glob(PhotoService::uploadDir() . '/*.jpg'));
    $db = Database::pdo()->query("SELECT filename FROM photos WHERE status = 'approved'")->fetchAll(PDO::FETCH_COLUMN);
    sort($disk); sort($db);
    return $disk === $db;
})());

echo "\n" . str_repeat('-', 40) . "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
