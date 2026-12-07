<?php
declare(strict_types=1);

/**
 * NORDHAVEN - forgot_password.php
 * Asks for an email and (if an account exists) sends a reset link.
 * The visitor sees the SAME confirmation either way, so the page cannot be used
 * to discover which emails have accounts.
 */

require_once __DIR__ . '/includes/password_reset.php';   // loads auth.php + mailer.php

$pdo = db();

if (is_logged_in()) {
    redirect_to('index.php');
}

$email   = '';
$error   = '';
$sent    = false;
$devLink = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));

    if (!csrf_check((string) ($_POST['csrf'] ?? ''))) {
        $error = 'Your session expired. Please try again.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 160) {
        $error = 'Please enter a valid email address.';

    } elseif (pr_session_throttled()) {
        $error = 'Too many requests. Please wait a few minutes and try again.';

    } else {
        try {
            // REMOTE_ADDR only: X-Forwarded-For can be forged by the visitor
            $devLink = pr_request($pdo, $email, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        } catch (Throwable $e) {
            error_log('[NORDHAVEN] password reset request failed: ' . $e->getMessage());
        }
        $sent = true;      // identical outcome for known email, unknown email, limit hit or failure
    }
}

$csrf      = csrf_token();
$pageTitle = 'Forgot password';
$bodyClass = 'page-auth';

require __DIR__ . '/includes/header.php';
?>

<section class="auth-wrap">
  <div class="auth-card">

    <?php if ($sent): ?>
      <h1>Check your email</h1>
      <p class="auth-lead">
        If an account exists for <strong><?= e($email) ?></strong>, we have sent a link to reset the password.
        It works once and expires in <?= (int) PR_TTL_MINUTES ?> minutes. Check your spam folder if it does not arrive.
      </p>

      <?php if ($devLink !== null): ?>
        <div class="auth-devbox">
          <strong>Local development mode.</strong> No mail server is configured, so the email was written to
          <code>storage/mail.log</code>. Here is the link:
          <a href="<?= e($devLink) ?>"><?= e($devLink) ?></a>
        </div>
      <?php endif; ?>

      <p class="auth-alt"><a href="<?= e(url('login.php')) ?>">Back to log in</a></p>

    <?php else: ?>
      <h1>Forgot your password?</h1>
      <p class="auth-lead">Enter your email and we will send you a link to choose a new one.</p>

      <?php if ($error !== ''): ?>
        <p class="auth-error" role="alert"><?= e($error) ?></p>
      <?php endif; ?>

      <form method="post" action="<?= e(url('forgot_password.php')) ?>">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

        <div class="afield">
          <label for="email">Email</label>
          <input id="email" name="email" type="email" value="<?= e($email) ?>"
                 autocomplete="email" maxlength="160" required autofocus>
        </div>

        <button class="btn auth-btn" type="submit">Send reset link</button>
      </form>

      <p class="auth-alt">Remembered it? <a href="<?= e(url('login.php')) ?>">Back to log in</a></p>
    <?php endif; ?>

  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
