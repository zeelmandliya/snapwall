<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

if (Admin::check()) {
    redirect('admin.php');
}
if (VisitorService::current()) {
    redirect('upload.php');
}

$open = Settings::bool('registration_open');
$error = null;
$old = ['name' => '', 'email' => ''];

if ($open && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::check($_POST['csrf'] ?? null)) {
        $error = 'Your session expired. Reload the page and try again.';
    } else {
        $old = ['name' => (string) ($_POST['name'] ?? ''), 'email' => (string) ($_POST['email'] ?? '')];
        $pin = (string) ($_POST['pin'] ?? '');
        if ($pin !== (string) ($_POST['pin2'] ?? '')) {
            $error = 'The two PINs do not match.';
        } else {
            $res = VisitorService::register($old['name'], $old['email'], $pin);
            if ($res['ok']) {
                // Account created: send them to the sign-in page to sign in with their new details.
                $_SESSION['created_email'] = $res['visitor']['email'];
                redirect('index.php?created=1');
            }
            $error = $res['error'];
        }
    }
}

page_start('Create account', null, 'wide');
?>
<div class="auth">
  <section class="auth-intro">
    <h1>Create your account.</h1>
    <p class="lede">Your email recognises you when you come back, and your PIN keeps your photos yours. Your name is only used to greet you and is not shown on the screen.</p>
    <ol class="steps">
      <li><b>1</b> Create an account</li>
      <li><b>2</b> Pick photos</li>
      <li><b>3</b> Watch the screen</li>
    </ol>
  </section>

  <section class="auth-card">
    <h2>Create account</h2>
    <?php if (!$open): ?>
      <p class="notice" role="status">New accounts are closed right now. If you already have one, <a href="index.php">sign in</a>.</p>
    <?php else: ?>
      <?php if ($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
      <form method="post" class="card stack" autocomplete="on">
        <?= Csrf::field() ?>
        <label>Your name <span class="hint">Used to greet you. Not shown on the screen.</span>
          <input type="text" name="name" required maxlength="40" autocomplete="name" placeholder="e.g. Priya" value="<?= e($old['name']) ?>">
        </label>
        <label>Email
          <input type="email" name="email" required maxlength="254" autocomplete="email" placeholder="you@example.com" value="<?= e($old['email']) ?>">
        </label>
        <label>Choose a 4-digit PIN
          <input type="password" name="pin" required inputmode="numeric" pattern="\d{4}" maxlength="4" autocomplete="new-password">
        </label>
        <label>Repeat the PIN
          <input type="password" name="pin2" required inputmode="numeric" pattern="\d{4}" maxlength="4" autocomplete="new-password">
        </label>
        <p class="hint">By creating an account you accept that photos you upload are shown on a public screen. Read the <a href="privacy.php" target="_blank" rel="noopener">privacy notice</a>. You confirm consent again at every upload.</p>
        <button class="btn block" type="submit">Create account</button>
      </form>
      <p class="switch">Already have an account? <a href="index.php">Sign in</a></p>
    <?php endif; ?>
  </section>
</div>
<?php page_end();
