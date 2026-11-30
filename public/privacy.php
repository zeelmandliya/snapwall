<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$days = Settings::int('retention_days');
page_start('Privacy and consent', VisitorService::current());
?>
<section class="hero"><h1>Privacy and consent</h1><p class="lede">Version <?= e(CONSENT_VERSION) ?>. Plain language, because your photo is shown in public.</p></section>
<div class="prose">
  <h2>What is shown</h2>
  <p>Photos you upload play on a public screen. Your name and email are not shown on the screen, but anyone near the screen can see your photos.</p>
  <h2>What we store</h2>
  <p>Your name, email, a scrambled (hashed) copy of your PIN, your photos, and a record of when you agreed to this notice. Photos are re-saved without location or camera data. Your IP address is stored only as an irreversible hash.</p>
  <h2>Your consent</h2>
  <p>You tick a consent box before every upload. By ticking it you confirm that you are happy for the photo to be shown publicly and that anyone recognisable in it is happy too. Do not upload photos of children or of people who have not agreed.</p>
  <h2>How long we keep photos</h2>
  <p>Photos are deleted automatically after <?= e($days) ?> days.</p>
  <h2>Your control</h2>
  <p>Sign in and open <em>My photos</em> to delete any photo, or delete your whole account. Deleted photos are removed from the screen straight away and their files are erased. The organiser can also remove any photo.</p>
  <h2>Who sees your email</h2>
  <p>Only the organiser. It is used to recognise you when you come back and is never shown on the screen.</p>
</div>
<?php page_end();
