<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$visitor = VisitorService::current();
if (!$visitor) {
    redirect('index.php');
}
$id = (int) $visitor['id'];
$message = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::check($_POST['csrf'] ?? null)) {
        $message = 'Your session expired. Reload the page and try again.';
    } elseif (($_POST['action'] ?? '') === 'delete_photo') {
        $message = PhotoService::remove((int) ($_POST['photo_id'] ?? 0), 'visitor', $id)
            ? 'Photo deleted. It is off the screen and its file is erased.'
            : 'That photo was not found.';
    } elseif (($_POST['action'] ?? '') === 'delete_account') {
        VisitorService::deleteAccount($id);
        VisitorService::signOut();
        redirect('index.php');
    }
}

$photos = PhotoService::forVisitor($id);
page_start('My photos', $visitor, 'wide');
?>
<section class="hero">
  <h1>Your photos</h1>
  <p class="lede">Take any photo off the screen whenever you like. Deleting erases the file for good.</p>
</section>
<?php if ($message): ?><p class="notice" role="status"><?= e($message) ?></p><?php endif; ?>

<?php if (!$photos): ?>
  <p class="empty-note">Nothing here yet. <a href="upload.php">Upload your first photo.</a></p>
<?php else: ?>
  <ul class="grid">
    <?php foreach ($photos as $p):
        $when = gmdate('j M Y', (int) strtotime($p['uploaded_at'] . ' UTC'));
        $shown = (int) $p['display_count']; ?>
    <li class="photo">
      <img src="media.php?f=<?= e(substr($p['filename'], 0, -4)) ?>" alt="Your photo from <?= e($when) ?>" loading="lazy">
      <div class="meta"><span><?= e($when) ?></span><span>Shown <?= e($shown) ?> <?= $shown === 1 ? 'time' : 'times' ?></span></div>
      <form method="post">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="delete_photo">
        <input type="hidden" name="photo_id" value="<?= e($p['id']) ?>">
        <button class="btn small danger block" type="submit">Delete</button>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<form method="post" class="danger-zone" onsubmit="return confirm('Delete your profile and every photo? This cannot be undone.');">
  <?= Csrf::field() ?>
  <input type="hidden" name="action" value="delete_account">
  <p>Want to leave completely? This erases your profile, consent records and all photos.</p>
  <button class="btn small danger" type="submit">Delete my account</button>
</form>
<?php page_end();
