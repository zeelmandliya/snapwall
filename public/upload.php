<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$visitor = VisitorService::current();
if (!$visitor) {
    redirect('index.php');
}
$previous = count(PhotoService::forVisitor((int) $visitor['id']));
$open = Settings::bool('uploads_open');
$maxMb = PhotoService::maxBytes() / 1048576;
$maxFiles = PhotoService::maxFiles();
$allowDuration = Settings::bool('allow_duration');
$maxSec = Settings::int('max_photo_seconds');
$durations = array_values(array_filter([5, 10, 15, 20, 30, 45, 60, 90, 120], static fn (int $d): bool => $d <= $maxSec));

page_start('Upload', $visitor);
?>
<section class="hero">
  <h1><?= $previous > 0 ? 'Welcome back, ' . e($visitor['name']) . '.' : 'Hi ' . e($visitor['name']) . '.' ?></h1>
  <p class="lede">
    <?= $previous > 0
        ? 'Your new photo plays first, then your earlier photos follow.'
        : 'Pick your photos. As soon as the upload finishes, they play on the screen.' ?>
  </p>
</section>

<?php if (!$open): ?>
  <p class="notice" role="status">Uploads are paused right now. Please check back soon.</p>
<?php else: ?>
<form id="upload-form" class="card stack" novalidate
      data-csrf="<?= e(Csrf::token()) ?>"
      data-max-mb="<?= e($maxMb) ?>"
      data-max-files="<?= e($maxFiles) ?>">
  <div id="drop" class="drop" tabindex="0" role="button" aria-label="Choose photos">
    <strong>Drop photos here or tap to choose</strong>
    <span class="hint">JPG, PNG or WebP. Up to <?= e($maxFiles) ?> photos, <?= e($maxMb) ?> MB each.</span>
  </div>
  <input id="photos" type="file" accept="image/jpeg,image/png,image/webp" multiple hidden>
  <ul id="preview" class="thumbs"></ul>

  <?php if ($allowDuration): ?>
  <label>Show each photo for
    <select id="duration" name="duration">
      <option value="0">Screen default (<?= e(Settings::int('slide_seconds')) ?> seconds)</option>
      <?php foreach ($durations as $d): ?><option value="<?= e($d) ?>"><?= e($d) ?> seconds</option><?php endforeach; ?>
    </select>
  </label>
  <?php endif; ?>

  <label class="check">
    <input id="consent" type="checkbox" name="consent" value="1">
    <span>I agree that these photos are shown on a public screen, and everyone in them is happy for that.
      <a href="privacy.php" target="_blank" rel="noopener">Privacy notice</a></span>
  </label>

  <div class="bar" aria-hidden="true"><i id="bar"></i></div>
  <p id="status" class="notice" role="status" hidden></p>
  <button id="send" class="btn block" type="submit">Upload and show</button>
</form>
<script src="assets/js/upload.js"></script>
<?php endif; ?>
<?php page_end();
