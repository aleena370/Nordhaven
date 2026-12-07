<?php
declare(strict_types=1);

/**
 * NORDHAVEN - includes/functions.php
 *
 * Shared helpers. No output, no session start, no DB access, so it is safe to
 * require at the very top of any page (before queries or the header include).
 * Always use require_once.
 */

// URL path where the site lives (C:\xampp\htdocs\nordhaven -> /nordhaven)
if (!defined('BASE_URL')) {
    define('BASE_URL', '/nordhaven');
}

/** HTML-escape. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Site URL for a path, e.g. url('product.php?slug=x'). */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

/** Format a price. Change the symbol here to switch currency site-wide. */
function money(float|int|string $amount): string
{
    return '$' . number_format((float) $amount, 2);
}

/**
 * URL of a file in /assets if it exists on disk, otherwise null.
 * Lets the layout fall back gracefully when an image is missing.
 */
function asset_url(string $relativePath): ?string
{
    $relativePath = ltrim($relativePath, '/');
    if ($relativePath === '' || !is_file(__DIR__ . '/../assets/' . $relativePath)) {
        return null;
    }
    return url('assets/' . $relativePath);
}

/**
 * Turn a stock quantity into a badge descriptor.
 * Mirrors the variant_stock_status view in MySQL.
 *
 * @return array{key:string,label:string}
 */
function stock_status(int $qty, int $lowThreshold): array
{
    if ($qty <= 0) {
        return ['key' => 'out', 'label' => 'Out of Stock'];
    }
    if ($qty <= $lowThreshold) {
        return ['key' => 'low', 'label' => 'Low Stock'];
    }
    return ['key' => 'in', 'label' => 'In Stock'];
}

/** Total items in the session bag. Bag format: $_SESSION['cart'][variant_id] = qty */
function cart_count(): int
{
    $cart = $_SESSION['cart'] ?? [];
    return is_array($cart) ? (int) array_sum($cart) : 0;
}
