<?php
declare(strict_types=1);

/**
 * NORDHAVEN - includes/auth.php
 *
 * Authentication helpers. Safe to require before any output: it loads
 * functions.php and cart_functions.php (which starts the session, loads db()
 * and provides csrf_token() / csrf_check() / redirect_to()).
 *
 * Session layout:
 *   $_SESSION['user']         ['id','name','email','role']  (absent when logged out)
 *   $_SESSION['intended_url'] local path to return to after login
 *   $_SESSION['cart']         untouched by login/logout
 */

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/cart_functions.php';

/**
 * A real bcrypt hash (cost 10) used only to make "unknown email" logins take
 * about as long as "wrong password" logins. Its result is always ignored.
 */
const AUTH_DUMMY_HASH = '$2y$10$.vGA1O9wmRjrwAVXD98HNOgsNpDczlqm3Jq7KnEd1rVAGv3Fykk1a';

/* ---------------------------------------------------------------------
 * Who is logged in?
 * ------------------------------------------------------------------- */

/** @return array{id:int,name:string,email:string,role:string}|null */
function current_user(): ?array
{
    $u = $_SESSION['user'] ?? null;
    if (!is_array($u) || empty($u['id'])) {
        return null;
    }
    return $u;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

/** Fast check from the session (use require_admin() to protect pages). */
function is_admin(): bool
{
    $u = current_user();
    return $u !== null && ($u['role'] ?? '') === 'admin';
}

/* ---------------------------------------------------------------------
 * Login / logout (shared by login.php, register.php, logout.php)
 * ------------------------------------------------------------------- */

/** Start an authenticated session for a users row. Keeps the bag. */
function login_user(array $row): void
{
    session_regenerate_id(true);            // new session id: defeats session fixation
    $_SESSION['user'] = [
        'id'    => (int) $row['id'],
        'name'  => (string) $row['name'],
        'email' => (string) $row['email'],
        'role'  => (string) $row['role'],
    ];
    unset($_SESSION['csrf'], $_SESSION['login_fail']);   // fresh CSRF token for the new session
}

/** End the login but keep everything else, notably $_SESSION['cart']. */
function logout_user(): void
{
    unset($_SESSION['user'], $_SESSION['intended_url'], $_SESSION['login_fail']);
    session_regenerate_id(true);
    unset($_SESSION['csrf']);
}

/* ---------------------------------------------------------------------
 * "Return to where you were" (open-redirect safe)
 * ------------------------------------------------------------------- */

/** Returns $path only if it is a local path inside this site, otherwise null. */
function safe_local_path(?string $path): ?string
{
    $path = (string) $path;
    if ($path === '' || $path[0] !== '/') {
        return null;
    }
    if (str_starts_with($path, '//') || str_contains($path, '\\') || preg_match('/[\x00-\x1f]/', $path)) {
        return null;
    }
    if (!str_starts_with($path, BASE_URL . '/')) {
        return null;
    }
    return $path;
}

/** Where to go after login/registration; clears the stored value. */
function pull_intended_url(): string
{
    $target = safe_local_path($_SESSION['intended_url'] ?? null);
    unset($_SESSION['intended_url']);
    return $target ?? url('index.php');
}

/* ---------------------------------------------------------------------
 * Guards for protected pages (call before any output)
 * ------------------------------------------------------------------- */

function require_login(): void
{
    if (is_logged_in()) {
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $target = safe_local_path($_SERVER['REQUEST_URI'] ?? '');
        if ($target !== null) {
            $_SESSION['intended_url'] = $target;
        }
    }
    redirect_to('login.php');
}

/**
 * Admin-only pages. The role is re-read from MySQL on every call, so demoting
 * or deleting an admin takes effect immediately, not at their next login.
 */
function require_admin(): void
{
    require_login();

    $u    = current_user();
    $stmt = db()->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $u['id']]);
    $role = $stmt->fetchColumn();

    if ($role === false) {                  // account was deleted
        logout_user();
        redirect_to('login.php');
    }

    $_SESSION['user']['role'] = (string) $role;   // keep the session copy in sync

    if ($role !== 'admin') {
        http_response_code(403);
        $pageTitle = 'Access denied';
        require __DIR__ . '/header.php';
        echo '<section class="section"><div class="container" style="max-width: 560px;">'
           . '<h1>Access denied</h1>'
           . '<p style="margin: .8rem 0 1.5rem; color: var(--ink-soft);">You do not have permission to view this page.</p>'
           . '<a class="btn" href="' . e(url('index.php')) . '">Back to home</a>'
           . '</div></section>';
        require __DIR__ . '/footer.php';
        exit;
    }
}
