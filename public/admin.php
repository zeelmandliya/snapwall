<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

// Admins sign in on the normal sign-in page (index.php) with ADMIN_EMAIL and ADMIN_PASSWORD.
if (!Admin::check()) {
    redirect('index.php');
}

$tab = in_array($_GET['tab'] ?? '', ['photos', 'settings', 'visitors'], true) ? (string) $_GET['tab'] : 'photos';
$message = null;
$isError = false;

if (($_GET['saved'] ?? '') === '1') { $message = 'Settings saved. The screen applies them on its next slide.'; }
if (($_GET['saved'] ?? '') === 'reset') { $message = 'Settings reset to defaults.'; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!Csrf::check($_POST['csrf'] ?? null)) {
        $message = 'Your session expired. Reload the page and try again.';
        $isError = true;
    } else {
        switch ($action) {
            case 'logout':
                Admin::logout();
                redirect('index.php');
            case 'remove':
                $message = PhotoService::remove((int) ($_POST['photo_id'] ?? 0), 'admin') ? 'Photo removed from the screen.' : 'Photo not found.';
                break;
            case 'cleanup':
                $message = PhotoService::cleanupExpired(Settings::int('retention_days')) . ' expired photo(s) deleted.';
                break;
            case 'save_settings':
                Settings::save($_POST);
                redirect('admin.php?tab=settings&saved=1');
            case 'reset_settings':
                Settings::reset();
                redirect('admin.php?tab=settings&saved=reset');
            case 'delete_visitor':
                VisitorService::deleteAccount((int) ($_POST['visitor_id'] ?? 0));
                $message = 'Visitor and all their photos deleted.';
                break;
        }
    }
}

$pdo = Database::pdo();
$day = $pdo->prepare('SELECT COUNT(*) FROM photos WHERE uploaded_at > ?');
$day->execute([now(-86400)]);
$stats = [
    'On the screen'   => (int) $pdo->query("SELECT COUNT(*) FROM photos WHERE status = 'approved'")->fetchColumn(),
    'Visitors'        => (int) $pdo->query('SELECT COUNT(*) FROM visitors')->fetchColumn(),
    'Uploads, 24 h'   => (int) $day->fetchColumn(),
    'Slides shown'    => (int) $pdo->query('SELECT COALESCE(SUM(display_count), 0) FROM photos')->fetchColumn(),
];

page_start('Admin', null, 'wide');
?>
<section class="hero admin-head">
  <h1>Admin</h1>
  <div class="row">
    <a class="btn small ghost" href="display.php" target="_blank" rel="noopener">Open the screen</a>
    <form method="post" action="admin.php"><?= Csrf::field() ?><input type="hidden" name="action" value="logout"><button class="btn small ghost" type="submit">Sign out</button></form>
  </div>
</section>

<dl class="stats">
  <?php foreach ($stats as $label => $n): ?><div><dt><?= e($label) ?></dt><dd><?= e($n) ?></dd></div><?php endforeach; ?>
</dl>

<nav class="tabs" aria-label="Admin sections">
  <?php foreach (['photos' => 'Photos', 'visitors' => 'Visitors', 'settings' => 'Settings'] as $k => $label): ?>
    <a href="admin.php?tab=<?= e($k) ?>" <?= $tab === $k ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($message): ?><p class="notice<?= $isError ? ' error' : '' ?>" role="status"><?= e($message) ?></p><?php endif; ?>

<?php if ($tab === 'photos'):
    $rows = $pdo->query(
        "SELECT p.id, p.filename, p.uploaded_at, p.display_count, v.name, v.email
         FROM photos p JOIN visitors v ON v.id = p.visitor_id
         WHERE p.status = 'approved' ORDER BY p.uploaded_at DESC, p.id DESC LIMIT 200"
    )->fetchAll(); ?>
  <p class="lede">Photos play as soon as they are uploaded. Remove anything that should not be on the screen.</p>
  <div class="row">
    <form method="post" action="admin.php?tab=photos"><?= Csrf::field() ?><input type="hidden" name="action" value="cleanup"><button class="btn small ghost" type="submit">Delete expired photos now</button></form>
  </div>
  <?php if (!$rows): ?><p class="empty-note">No photos on the screen.</p><?php endif; ?>
  <ul class="grid admin">
    <?php foreach ($rows as $r): ?>
    <li class="photo">
      <img src="media.php?f=<?= e(substr($r['filename'], 0, -4)) ?>" alt="Photo by <?= e($r['name']) ?>" loading="lazy">
      <div class="meta"><strong><?= e($r['name']) ?></strong><span><?= e($r['email']) ?></span><span><?= e($r['uploaded_at']) ?> UTC, shown <?= e($r['display_count']) ?>x</span></div>
      <form method="post" action="admin.php?tab=photos"><?= Csrf::field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="photo_id" value="<?= e($r['id']) ?>"><button class="btn small danger block" type="submit">Remove</button></form>
    </li>
    <?php endforeach; ?>
  </ul>

<?php elseif ($tab === 'visitors'):
    $rows = $pdo->query(
        "SELECT v.id, v.name, v.email, v.created_at,
                COUNT(CASE WHEN p.status = 'approved' THEN 1 END) AS photos, MAX(p.uploaded_at) AS last_upload
         FROM visitors v LEFT JOIN photos p ON p.visitor_id = v.id
         GROUP BY v.id ORDER BY v.created_at DESC, v.id DESC LIMIT 200"
    )->fetchAll(); ?>
  <p class="lede">Deleting a visitor erases their profile, consent records and every photo.</p>
  <?php if (!$rows): ?><p class="empty-note">No visitors yet.</p><?php endif; ?>
  <?php if ($rows): ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Name</th><th>Email</th><th>Photos</th><th>Last upload (UTC)</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= e($r['name']) ?></td><td><?= e($r['email']) ?></td><td><?= e($r['photos']) ?></td><td><?= e($r['last_upload'] ?? 'never') ?></td>
        <td><form method="post" action="admin.php?tab=visitors" onsubmit="return confirm('Delete this visitor and all their photos?');">
          <?= Csrf::field() ?><input type="hidden" name="action" value="delete_visitor"><input type="hidden" name="visitor_id" value="<?= e($r['id']) ?>">
          <button class="btn small danger" type="submit">Delete</button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>

<?php else:
    $defs = Settings::defs();
    $vals = Settings::all();
    $groups = [];
    foreach ($defs as $k => $d) { $groups[$d['group']][$k] = $d; }
    $limitFile = ini_bytes('upload_max_filesize');
    $limitPost = ini_bytes('post_max_size');
    $warnings = [];
    if ($limitFile && $vals['max_file_mb'] * 1048576 > $limitFile) {
        $warnings[] = 'Your server only accepts files up to ' . ini_get('upload_max_filesize') . ' (php.ini upload_max_filesize). Larger photos will fail.';
    }
    if ($limitPost && $vals['max_files'] * $vals['max_file_mb'] * 1048576 > $limitPost) {
        $warnings[] = 'Your server only accepts requests up to ' . ini_get('post_max_size') . ' (php.ini post_max_size). A full batch of big photos may fail.';
    } ?>
  <form method="post" action="admin.php?tab=settings" class="settings">
    <?= Csrf::field() ?><input type="hidden" name="action" value="save_settings">
    <?php foreach ($groups as $group => $items): ?>
    <fieldset class="card stack">
      <legend><?= e($group) ?></legend>
      <?php if ($group === 'Uploads'): foreach ($warnings as $w): ?><p class="notice error"><?= e($w) ?></p><?php endforeach; endif; ?>
      <?php foreach ($items as $k => $d): $v = $vals[$k]; ?>
        <?php if ($d['type'] === 'bool'): ?>
          <label class="check"><input type="checkbox" name="<?= e($k) ?>" value="1" <?= $v ? 'checked' : '' ?>>
            <span><?= e($d['label']) ?><?php if (!empty($d['hint'])): ?> <span class="hint"><?= e($d['hint']) ?></span><?php endif; ?></span></label>
        <?php elseif ($d['type'] === 'int'): ?>
          <label><?= e($d['label']) ?> <span class="hint"><?= e($d['hint'] ?? '') ?> (<?= e($d['min']) ?> to <?= e($d['max']) ?>)</span>
            <input type="number" name="<?= e($k) ?>" min="<?= e($d['min']) ?>" max="<?= e($d['max']) ?>" value="<?= e($v) ?>"></label>
        <?php elseif ($d['type'] === 'select'): ?>
          <label><?= e($d['label']) ?>
            <select name="<?= e($k) ?>"><?php foreach ($d['options'] as $ov => $ol): ?><option value="<?= e($ov) ?>" <?= (string) $v === (string) $ov ? 'selected' : '' ?>><?= e($ol) ?></option><?php endforeach; ?></select></label>
        <?php else: ?>
          <label><?= e($d['label']) ?> <span class="hint"><?= e($d['hint'] ?? '') ?></span>
            <input type="text" name="<?= e($k) ?>" maxlength="<?= e($d['max']) ?>" value="<?= e($v) ?>"></label>
        <?php endif; ?>
      <?php endforeach; ?>
    </fieldset>
    <?php endforeach; ?>
    <div class="row"><button class="btn" type="submit">Save settings</button></div>
  </form>
  <form method="post" action="admin.php?tab=settings" class="danger-zone" onsubmit="return confirm('Reset every setting to its default?');">
    <?= Csrf::field() ?><input type="hidden" name="action" value="reset_settings">
    <p>Back to the defaults from .env.</p><button class="btn small ghost" type="submit">Reset to defaults</button>
  </form>
<?php endif;
page_end();
