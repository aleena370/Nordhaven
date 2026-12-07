<?php
declare(strict_types=1);

/**
 * NORDHAVEN - register.php
 */

require_once __DIR__ . '/includes/auth.php';

$pdo = db();

if (is_logged_in()) {
    redirect_to('index.php');
}

$old    = ['name' => '', 'email' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['name']  = trim((string) ($_POST['name'] ?? ''));
    $old['email'] = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $password     = (string) ($_POST['password'] ?? '');
    $confirm      = (string) ($_POST['password_confirm'] ?? '');

    if (!csrf_check((string) ($_POST['csrf'] ?? ''))) {
        $errors['form'] = 'Your session expired. Please try again.';
    }

    if (mb_strlen($old['name']) < 2 || mb_strlen($old['name']) > 100) {
        $errors['name'] = 'Please enter your name (2 to 100 characters).';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 160) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if (strlen($password) < 8) {
        $errors['password'] = 'Use at least 8 characters.';
    } elseif (strlen($password) > 72) {
        // bcrypt silently ignores everything after 72 bytes, so refuse instead of truncating
        $errors['password'] = 'Please keep your password under 72 characters.';
    } elseif (mb_strtolower($password) === $old['email']) {
        $errors['password'] = 'Your password should not be your email address.';
    }
    if (!isset($errors['password']) && $password !== $confirm) {
        $errors['password_confirm'] = 'The passwords do not match.';
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO users (name, email, password_hash, role)
                 VALUES (:name, :email, :hash, 'customer')"
            );
            $stmt->execute([
                ':name'  => $old['name'],
                ':email' => $old['email'],
                ':hash'  => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $id = (int) $pdo->lastInsertId();

            // Log the new customer straight in (new session id, bag preserved)
            login_user([
                'id' => $id, 'name' => $old['name'], 'email' => $old['email'], 'role' => 'customer',
            ]);
            header('Location: ' . pull_intended_url());
            exit;

        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {        // UNIQUE(email) violated
                $errors['email'] = 'An account with this email already exists. Try logging in instead.';
            } else {
                error_log('[NORDHAVEN] register failed: ' . $e->getMessage());
                $errors['form'] = 'Something went wrong. Please try again.';
            }
        }
    }
}

$csrf      = csrf_token();
$pageTitle = 'Create account';
$bodyClass = 'page-auth';

/** Render one field with its error message. */
$field = static function (string $name, string $label, string $type, string $autocomplete, string $hint = '') use ($old, $errors): string {
    $err   = $errors[$name] ?? '';
    $value = $type === 'password' ? '' : ($old[$name] ?? '');
    return '<div class="afield' . ($err ? ' has-error' : '') . '">'
         . '<label for="' . $name . '">' . e($label) . '</label>'
         . '<input id="' . $name . '" name="' . $name . '" type="' . $type . '" value="' . e($value) . '"'
         . ' autocomplete="' . $autocomplete . '" required'
         . ($type === 'password' ? ' minlength="8" maxlength="72"' : '')
         . ($err ? ' aria-invalid="true" aria-describedby="e-' . $name . '"' : '') . '>'
         . ($hint !== '' && !$err ? '<p class="afield__hint">' . e($hint) . '</p>' : '')
         . ($err ? '<p class="afield__err" id="e-' . $name . '">' . e($err) . '</p>' : '')
         . '</div>';
};

require __DIR__ . '/includes/header.php';
?>

<section class="auth-wrap">
  <div class="auth-card">
    <h1>Create your account</h1>
    <p class="auth-lead">Save your details and check out faster next time.</p>

    <?php if (!empty($errors['form'])): ?>
      <p class="auth-error" role="alert"><?= e($errors['form']) ?></p>
    <?php endif; ?>

    <form method="post" action="<?= e(url('register.php')) ?>">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

      <?= $field('name', 'Full name', 'text', 'name') ?>
      <?= $field('email', 'Email', 'email', 'email') ?>
      <?= $field('password', 'Password', 'password', 'new-password', 'At least 8 characters.') ?>
      <?= $field('password_confirm', 'Confirm password', 'password', 'new-password') ?>

      <button class="btn auth-btn" type="submit">Create account</button>
    </form>

    <p class="auth-alt">Already have an account? <a href="<?= e(url('login.php')) ?>">Log in</a></p>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
