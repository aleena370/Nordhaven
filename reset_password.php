<?php
declare(strict_types=1);

/**
 * NORDHAVEN - reset_password.php?token=...
 * Validates the emailed token, sets a new password, burns the token and sends the
 * user to login.php.
 */

require_once __DIR__ . '/includes/password_reset.php';   // loads auth.php + mailer.php

// The URL carries a secret: never leak it through Referer headers or the browser cache
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$pdo = db();

if (is_logged_in()) {
    redirect_to('index.php');
}

$token = strtolower(trim((string) ($_POST['token'] ?? $_GET['token'] ?? '')));
$valid = preg_match('/^[a-f0-9]{64}$/', $token) ? pr_find_valid($pdo, $token) : null;

$errors = [];

if ($valid && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['password_confirm'] ?? '');

    if (!csrf_check((string) ($_POST['csrf'] ?? ''))) {
        $errors['form'] = 'Your session expired. Please try again.';
    }

    if (strlen($password) < 8) {
        $errors['password'] = 'Use at least 8 characters.';
    } elseif (strlen($password) > 72) {
        $errors['password'] = 'Please keep your password under 72 characters.';   // bcrypt limit
    } elseif (mb_strtolower($password) === mb_strtolower((string) $valid['email'])) {
        $errors['password'] = 'Your password should not be your email address.';
    }
    if (!isset($errors['password']) && $password !== $confirm) {
        $errors['password_confirm'] = 'The passwords do not match.';
    }

    if (!$errors) {
        try {
            if (pr_complete($pdo, $token, $password)) {
                session_regenerate_id(true);
                $_SESSION['auth_notice'] = 'Your password has been updated. Please log in with your new password.';
                redirect_to('login.php');
            }
            $valid = null;      // used or expired between loading the page and submitting
        } catch (Throwable $e) {
            error_log('[NORDHAVEN] password reset failed: ' . $e->getMessage());
            $errors['form'] = 'Something went wrong. Please try again.';
        }
    }
}

$csrf      = csrf_token();
$pageTitle = 'Reset password';
$bodyClass = 'page-auth';

/** Render one password field with its error. */
$field = static function (string $name, string $label, string $hint = '') use ($errors): string {
    $err = $errors[$name] ?? '';
    return '<div class="afield' . ($err ? ' has-error' : '') . '">'
         . '<label for="' . $name . '">' . e($label) . '</label>'
         . '<input id="' . $name . '" name="' . $name . '" type="password" autocomplete="new-password"'
         . ' minlength="8" maxlength="72" required' . ($name === 'password' ? ' autofocus' : '')
         . ($err ? ' aria-invalid="true" aria-describedby="e-' . $name . '"' : '') . '>'
         . ($hint !== '' && !$err ? '<p class="afield__hint">' . e($hint) . '</p>' : '')
         . ($err ? '<p class="afield__err" id="e-' . $name . '">' . e($err) . '</p>' : '')
         . '</div>';
};

require __DIR__ . '/includes/header.php';
?>

<section class="auth-wrap">
  <div class="auth-card">

    <?php if (!$valid): ?>
      <h1>This link is no longer valid</h1>
      <p class="auth-lead">Reset links work once and expire after <?= (int) PR_TTL_MINUTES ?> minutes. Request a new one and we will email it right away.</p>
      <a class="btn auth-btn" href="<?= e(url('forgot_password.php')) ?>">Request a new link</a>
      <p class="auth-alt"><a href="<?= e(url('login.php')) ?>">Back to log in</a></p>

    <?php else: ?>
      <h1>Choose a new password</h1>
      <p class="auth-lead">For <strong><?= e($valid['email']) ?></strong></p>

      <?php if (!empty($errors['form'])): ?>
        <p class="auth-error" role="alert"><?= e($errors['form']) ?></p>
      <?php endif; ?>

      <form method="post" action="<?= e(url('reset_password.php')) ?>">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="token" value="<?= e($token) ?>">

        <?= $field('password', 'New password', 'At least 8 characters.') ?>
        <?= $field('password_confirm', 'Confirm new password') ?>

        <button class="btn auth-btn" type="submit">Update password</button>
      </form>
    <?php endif; ?>

  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
