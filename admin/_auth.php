<?php
declare(strict_types=1);

/* Admin guard, CSRF and shared helpers. Include first on every admin page. */

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

const ORDER_STATUSES = ['pending', 'paid', 'shipped', 'delivered', 'cancelled'];
const REVENUE_STATUSES = ['paid', 'shipped', 'delivered'];
const IMG_DIR = __DIR__ . '/../assets/img/';
const MAX_UPLOAD_BYTES = 4 * 1024 * 1024;

function admin_redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

/* Re-checks the database on every request, so revoking admin takes effect immediately. */
function require_admin(): array
{
    $id = (int) ($_SESSION['user_id'] ?? $_SESSION['user']['id'] ?? 0);
    if ($id < 1) {
        admin_redirect('../login.php');
    }
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    $user = $st->fetch(PDO::FETCH_ASSOC);
    if (!$user || !(($user['role'] ?? '') === 'admin' || (int) ($user['is_admin'] ?? 0) === 1)) {
        admin_redirect('../index.php');
    }
    return $user;
}

$adminUser = require_admin();
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');

function admin_csrf_token(): string
{
    return $_SESSION['admin_csrf'] ??= bin2hex(random_bytes(32));
}

function admin_csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(admin_csrf_token()) . '">';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(admin_csrf_token(), $sent)) {
        http_response_code(403);
        exit('Invalid or expired form token (or the upload exceeded post_max_size). Go back, reload and try again.');
    }
}

function flash(string $message, string $type = 'ok'): void
{
    $_SESSION['admin_flash'][] = [$type, $message];
}

function post_str(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

function get_str(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

/* Public src for a stored path such as "rooms/dining.jpg", with filemtime cache-busting. */
function admin_img(?string $path, string $folder): string
{
    if (!$path) {
        return '';
    }
    $path = ltrim($path, '/');
    if (str_starts_with($path, 'assets/img/')) {
        $path = substr($path, 11);
    }
    if (!str_contains($path, '/')) {
        $path = $folder . '/' . $path;
    }
    $file = IMG_DIR . $path;
    return '../assets/img/' . $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/* Validates and stores an image. Returns "folder/name.ext", or null if no file was chosen. */
function upload_image(string $field, string $folder, string $baseName): ?string
{
    $f = $_FILES[$field] ?? null;
    if (!$f || !is_int($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        throw new RuntimeException('Upload failed. The file may be too large.');
    }
    if ($f['size'] > MAX_UPLOAD_BYTES) {
        throw new RuntimeException('Image must be 4 MB or smaller.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if ($ext === null || getimagesize($f['tmp_name']) === false) {
        throw new RuntimeException('Only JPG, PNG or WebP images are allowed.');
    }
    $name = slugify($baseName) . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], IMG_DIR . $folder . '/' . $name)) {
        throw new RuntimeException('Could not save the image. Check folder permissions.');
    }
    return $folder . '/' . $name;
}

function slugify(string $text): string
{
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($text)), '-');
    return $slug !== '' ? substr($slug, 0, 80) : 'item';
}

function status_badge(string $status): string
{
    $s = strtolower($status);
    if ($s === 'canceled') {
        $s = 'cancelled';
    }
    $class = in_array($s, ORDER_STATUSES, true) ? $s : 'pending';
    return '<span class="badge badge-' . $class . '">' . e(ucfirst($s)) . '</span>';
}

function status_form(int $orderId, string $current, string $return): string
{
    $current = strtolower($current);
    $html = '<form method="post" action="orders.php" class="inline">' . admin_csrf_field()
        . '<input type="hidden" name="order_id" value="' . $orderId . '">'
        . '<input type="hidden" name="return" value="' . e($return) . '">'
        . '<select name="status" aria-label="Status for order ' . $orderId . '">';
    // A status outside the list (e.g. an extra enum value) is shown, but cannot be chosen again.
    if (!in_array($current, ORDER_STATUSES, true)) {
        $html .= '<option value="" selected disabled>' . e(ucfirst($current)) . '</option>';
    }
    foreach (ORDER_STATUSES as $s) {
        $html .= '<option value="' . $s . '"' . ($s === $current ? ' selected' : '') . '>' . ucfirst($s) . '</option>';
    }
    return $html . '</select><button class="btn btn-sm">Update</button></form>';
}