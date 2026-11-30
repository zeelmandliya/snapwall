<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

// Already signed in? Send each role to its own side.
if (Admin::check()) {
    redirect('admin.php');
}
if (VisitorService::current()) {
    redirect('upload.php');
}

$error = null;
$notice = null;
$email = '';

// Coming from the Create account page: show a confirmation and pre-fill the email.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['created'] ?? '') === '1') {
    $notice = 'Account created. Sign in with your email and PIN.';
    $email = (string) ($_SESSION['created_email'] ?? '');
    unset($_SESSION['created_email']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::check($_POST['csrf'] ?? null)) {
        $error = 'Your session expired. Reload the page and try again.';
    } else {
        $email = (string) ($_POST['email'] ?? '');
        $secret = (string) ($_POST['pin'] ?? '');

        if (Admin::isAdminEmail($email)) {
            // Admin details -> admin panel
            $res = Admin::login($secret);
            if ($res['ok']) {
                redirect('admin.php');
            }
            $error = $res['error'];
        } else {
            // Visitor details -> visitor side
            $res = VisitorService::login($email, $secret);
            if ($res['ok']) {
                VisitorService::signIn($res['visitor'], isset($_POST['remember']));
                redirect('upload.php');
            }
            $error = $res['error'];
        }
    }
}

page_start('Sign in', null, 'wide');
?>
<div class="auth">
  <section class="auth-intro">
    <h1><?= e(Settings::str('welcome_text')) ?></h1>
    <p class="lede">Share your photos and watch them play on the screen. Come back later and your earlier photos play again.</p>
    <ol class="steps">
      <li><b>1</b> Create an account</li>
      <li><b>2</b> Pick photos</li>
      <li><b>3</b> Watch the screen</li>
    </ol>
  </section>

  <section class="auth-card">
    <h2>Sign in</h2>
    <?php if ($notice): ?><p class="notice ok" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <form method="post" class="card stack" autocomplete="on">
      <?= Csrf::field() ?>
      <label>Email
        <input type="email" name="email" required autocomplete="email" maxlength="254" placeholder="you@example.com" value="<?= e($email) ?>">
      </label>
      <label>PIN or password <span class="hint">Visitors use their 4-digit PIN. The organiser uses the admin password.</span>
        <input type="password" name="pin" required maxlength="128" autocomplete="current-password">
      </label>
      <label class="check"><input type="checkbox" name="remember" checked> <span>Remember me on this device</span></label>
      <button class="btn block" type="submit">Sign in</button>
    </form>
    <?php if (Settings::bool('registration_open')): ?>
      <p class="switch">New here? <a href="register.php">Create an account</a></p>
    <?php endif; ?>
  </section>
</div>
<?php page_end();
