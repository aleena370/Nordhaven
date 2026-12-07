<?php
declare(strict_types=1);

/**
 * NORDHAVEN - includes/password_reset.php
 * All password-recovery logic. forgot_password.php and reset_password.php stay thin.
 * Every query is a prepared statement; every timestamp is UTC (gmdate()).
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';

const PR_TTL_MINUTES        = 60;   // how long a reset link works
const PR_MAX_PER_USER_HOUR  = 3;    // reset emails per account per hour
const PR_MAX_PER_IP_HOUR    = 10;   // reset emails per IP address per hour
const PR_SESSION_MAX        = 5;    // form submissions per browser session...
const PR_SESSION_WINDOW     = 900;  // ...per 15 minutes (counts unknown emails too)

function pr_now(int $offsetSeconds = 0): string
{
    return gmdate('Y-m-d H:i:s', time() + $offsetSeconds);
}

/** Only this hash is stored in MySQL. */
function pr_hash(string $token): string
{
    return hash('sha256', $token);
}

/**
 * Cheap per-session throttle for the request form. Returns true if the caller
 * should be refused. Counts every submission, whether or not the email exists,
 * so it reveals nothing about accounts.
 */
function pr_session_throttled(): bool
{
    $now  = time();
    $hits = array_values(array_filter(
        (array) ($_SESSION['pr_hits'] ?? []),
        static fn($t): bool => is_int($t) && $t > $now - PR_SESSION_WINDOW
    ));

    if (count($hits) >= PR_SESSION_MAX) {
        $_SESSION['pr_hits'] = $hits;
        return true;
    }

    $hits[] = $now;
    $_SESSION['pr_hits'] = $hits;
    return false;
}

/** Occasionally delete rows that are long dead (keeps the table small). */
function pr_cleanup(PDO $pdo): void
{
    if (random_int(1, 20) !== 1) {
        return;
    }
    $stmt = $pdo->prepare('DELETE FROM password_resets WHERE expires_at < :cutoff');
    $stmt->execute([':cutoff' => pr_now(-7 * 86400)]);
}

/**
 * Handle a "forgot password" request for $email.
 *
 * Callers must show the SAME message whatever happens here. Unknown email, rate
 * limit hit, mail failure: all silent.
 *
 * @return string|null  the reset link, only when it is safe to show it on screen
 *                      (MAIL_DRIVER 'log' AND APP_DEBUG), otherwise null
 */
function pr_request(PDO $pdo, string $email, string $ip): ?string
{
    pr_cleanup($pdo);

    $stmt = $pdo->prepare('SELECT id, name, email FROM users WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();
    if (!$user) {
        return null;
    }

    // Rate limits stored in MySQL (survive cookie clearing)
    $since = pr_now(-3600);

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE user_id = :id AND created_at > :since');
    $stmt->execute([':id' => $user['id'], ':since' => $since]);
    if ((int) $stmt->fetchColumn() >= PR_MAX_PER_USER_HOUR) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE ip_address = :ip AND created_at > :since');
    $stmt->execute([':ip' => $ip, ':since' => $since]);
    if ((int) $stmt->fetchColumn() >= PR_MAX_PER_IP_HOUR) {
        return null;
    }

    $token = bin2hex(random_bytes(32));            // 256 bits, 64 hex chars
    $now   = pr_now();

    $pdo->beginTransaction();
    try {
        // Older unused links stop working: only the newest one is valid
        $stmt = $pdo->prepare('UPDATE password_resets SET used_at = :now WHERE user_id = :id AND used_at IS NULL');
        $stmt->execute([':now' => $now, ':id' => $user['id']]);

        $stmt = $pdo->prepare(
            'INSERT INTO password_resets (user_id, token_hash, ip_address, created_at, expires_at)
             VALUES (:uid, :hash, :ip, :created, :expires)'
        );
        $stmt->execute([
            ':uid'     => $user['id'],
            ':hash'    => pr_hash($token),
            ':ip'      => $ip,
            ':created' => $now,
            ':expires' => pr_now(PR_TTL_MINUTES * 60),
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $link = absolute_url('reset_password.php?token=' . $token);

    $body = "Hi " . $user['name'] . ",\n\n"
          . "We received a request to reset the password for your NORDHAVEN account.\n"
          . "Use the link below to choose a new one. It works once and expires in " . PR_TTL_MINUTES . " minutes:\n\n"
          . $link . "\n\n"
          . "If you did not ask for this, you can ignore this email. Your password will stay the same.\n\n"
          . "NORDHAVEN\n";

    send_mail($user['email'], 'Reset your NORDHAVEN password', $body);   // failures are logged inside

    return (MAIL_DRIVER === 'log' && APP_DEBUG) ? $link : null;
}

/**
 * Look up a usable token (exists, unused, not expired).
 *
 * @return array{id:int,user_id:int,name:string,email:string}|null
 */
function pr_find_valid(PDO $pdo, string $token): ?array
{
    $stmt = $pdo->prepare(
        'SELECT pr.id, pr.user_id, u.name, u.email
           FROM password_resets pr
           JOIN users u ON u.id = pr.user_id
          WHERE pr.token_hash = :hash AND pr.used_at IS NULL AND pr.expires_at > :now
          LIMIT 1'
    );
    $stmt->execute([':hash' => pr_hash($token), ':now' => pr_now()]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Set the new password and burn the token, atomically.
 * Re-checks the token under a row lock so two simultaneous submissions
 * cannot both succeed. Also revokes every other outstanding link for the user.
 */
function pr_complete(PDO $pdo, string $token, string $newPassword): bool
{
    $now = pr_now();

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT id, user_id FROM password_resets
              WHERE token_hash = :hash AND used_at IS NULL AND expires_at > :now
              LIMIT 1
                FOR UPDATE'
        );
        $stmt->execute([':hash' => pr_hash($token), ':now' => $now]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            return false;
        }

        $stmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $stmt->execute([':hash' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => $row['user_id']]);

        $stmt = $pdo->prepare('UPDATE password_resets SET used_at = :now WHERE user_id = :id AND used_at IS NULL');
        $stmt->execute([':now' => $now, ':id' => $row['user_id']]);

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
