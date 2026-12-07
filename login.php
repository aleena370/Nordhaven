<?php
declare(strict_types=1);

/**
 * NORDHAVEN - login.php
 */

require_once __DIR__ . '/includes/auth.php';

$pdo = db();

if (is_logged_in()) {
    redirect_to('index.php');
}

// Optional ?next=/nordhaven/checkout.php (validated: local paths only)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($_GET['next'])) {
    $next = safe_local_path((string) $_GET['next']);
    if ($next !== null) {
        $_SESSION['intended_url'] = $next;
    }
}

const LOGIN_MAX_FAILS   = 5;     // wrong attempts allowed...
const LOGIN_LOCK_SECONDS = 60;   // ...before this session must wait

$email = '';
$error = '';
$showForgot = false;

// One-time success message (set by reset_password.php after a password change)
$notice = (string) ($_SESSION['auth_notice'] ?? '');
unset($_SESSION['auth_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    $fail = $_SESSION['login_fail'] ?? ['count' => 0, 'until' => 0];

    if (!csrf_check((string) ($_POST['csrf'] ?? ''))) {
        $error = 'Your session expired. Please try again.';

    } elseif ((int) $fail['until'] > time()) {
        $error = 'Too many attempts. Please wait ' . ((int) $fail['until'] - time()) . ' seconds and try again.';

    } else {
        $stmt = $pdo->prepare(
            'SELECT id, name, email, password_hash, role FROM users WHERE email = :email LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        // Always run password_verify (against a dummy hash if the email is unknown)
        // so response time does not reveal whether an account exists.
        $hash = $user['password_hash'] ?? AUTH_DUMMY_HASH;
        $ok   = strlen($password) <= 1024 && password_verify($password, $hash);

        if ($user && $ok) {
            // Upgrade the stored hash if PHP's default algorithm/cost has moved on
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                $upd = $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id');
                $upd->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':id' => $user['id']]);
            }

            login_user($user);                       // regenerates the session id
            header('Location: ' . pull_intended_url());
            exit;
        }

        $fail['count'] = (int) $fail['count'] + 1;
        if ($fail['count'] >= LOGIN_MAX_FAILS) {
            $fail = ['count' => 0, 'until' => time() + LOGIN_LOCK_SECONDS];
        }
        $_SESSION['login_fail'] = $fail;

        // One generic message for both "no such email" and "wrong password"
        $error = 'Incorrect email or password.';
        $showForgot = true;
    }
}

$csrf      = csrf_token();
$pageTitle = 'Log in';
$bodyClass = 'page-auth';

require __DIR__ . '/includes/header.php';
?>

<section class="auth-wrap">
  <div class="auth-card">
    <h1>Welcome back</h1>
    <p class="auth-lead">Log in to your NORDHAVEN account.</p>

    <?php if ($notice !== ''): ?>
      <p class="auth-notice" role="status"><?= e($notice) ?></p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
      <p class="auth-error" role="alert">
        <?= e($error) ?>
        <?php if ($showForgot): ?>
          <a href="<?= e(url('forgot_password.php')) ?>">Reset your password</a>
        <?php endif; ?>
      </p>
    <?php endif; ?>

    <form method="post" action="<?= e(url('login.php')) ?>">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

      <div class="afield">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="<?= e($email) ?>"
               autocomplete="email" maxlength="160" required autofocus>
      </div>

      <div class="afield">
        <div class="afield__row">
          <label for="password">Password</label>
          <a class="auth-forgot" href="<?= e(url('forgot_password.php')) ?>">Forgot password?</a>
        </div>
        <input id="password" name="password" type="password"
               autocomplete="current-password" required>
      </div>

      <button class="btn auth-btn" type="submit">Log in</button>
    </form>

    <p class="auth-alt">New to NORDHAVEN? <a href="<?= e(url('register.php')) ?>">Create an account</a></p>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>