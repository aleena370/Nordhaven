<?php
declare(strict_types=1);

/**
 * NORDHAVEN - includes/cart_functions.php
 *
 * Session bag logic shared by cart.php, checkout.php and the slide-out drawer.
 * The bag lives in $_SESSION['cart'] as [variant_id => quantity].
 * Prices are NEVER stored in the session; they are always read from MySQL.
 *
 * Safe to include before any output (it starts the session itself).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/nordhaven');
}

const CART_MAX_PER_LINE  = 10;      // max units of one finish per order
const SHIPPING_FREE_OVER = 500.00;  // matches the "free delivery over $500" banner
const SHIPPING_FLAT      = 29.00;   // flat delivery fee below that

/* ---------------------------------------------------------------------
 * Small utilities
 * ------------------------------------------------------------------- */

function redirect_to(string $path): never
{
    header('Location: ' . BASE_URL . '/' . ltrim($path, '/'));
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return (string) $_SESSION['csrf'];
}

function csrf_check(string $token): bool
{
    return $token !== '' && hash_equals((string) ($_SESSION['csrf'] ?? ''), $token);
}

function cart_shipping(float $subtotal): float
{
    if ($subtotal <= 0) {
        return 0.0;
    }
    return $subtotal > SHIPPING_FREE_OVER ? 0.0 : SHIPPING_FLAT;
}

/* ---------------------------------------------------------------------
 * Reading / writing the session bag
 * ------------------------------------------------------------------- */

/** Normalised bag: [int variant_id => int qty], quantities clamped to 1..CART_MAX_PER_LINE */
function cart_raw(): array
{
    $out  = [];
    $cart = $_SESSION['cart'] ?? [];
    if (!is_array($cart)) {
        return [];
    }
    foreach ($cart as $id => $qty) {
        $id  = (int) $id;
        $qty = (int) $qty;
        if ($id > 0 && $qty > 0) {
            $out[$id] = min($qty, CART_MAX_PER_LINE);
        }
    }
    return $out;
}

function cart_remove(int $variantId): void
{
    $cart = cart_raw();
    unset($cart[$variantId]);
    $_SESSION['cart'] = $cart;
}

function cart_clear(): void
{
    $_SESSION['cart'] = [];
}

/** @return array{ok:bool,message:string} */
function cart_add(PDO $pdo, int $variantId, int $qty): array
{
    if ($variantId <= 0) {
        return ['ok' => false, 'message' => 'Please choose a finish first.'];
    }
    $qty = max(1, min($qty, CART_MAX_PER_LINE));

    $stmt = $pdo->prepare(
        'SELECT v.stock_qty, v.finish_name, p.name
           FROM product_variants v
           JOIN products p ON p.id = v.product_id
          WHERE v.id = :id AND p.is_active = 1'
    );
    $stmt->execute([':id' => $variantId]);
    $v = $stmt->fetch();

    if (!$v) {
        return ['ok' => false, 'message' => 'That item is no longer available.'];
    }

    $stock = (int) $v['stock_qty'];
    $label = $v['name'] . ' (' . $v['finish_name'] . ')';

    if ($stock <= 0) {
        return ['ok' => false, 'message' => $label . ' is out of stock.'];
    }

    $cart = cart_raw();
    $have = $cart[$variantId] ?? 0;
    $cap  = min($stock, CART_MAX_PER_LINE);

    if ($have >= $cap) {
        return ['ok' => false, 'message' => "You already have the maximum available ($cap) of $label in your bag."];
    }

    $new = $have + $qty;
    $msg = $label . ' added to your bag.';
    if ($new > $cap) {
        $new = $cap;
        $msg = $stock < CART_MAX_PER_LINE
            ? "Only $stock available, so your bag now has $stock."
            : 'The limit is ' . CART_MAX_PER_LINE . ' per item, so your bag was adjusted.';
    }

    $cart[$variantId] = $new;
    $_SESSION['cart'] = $cart;
    return ['ok' => true, 'message' => $msg];
}

/** @return array{ok:bool,message:string} */
function cart_set_qty(PDO $pdo, int $variantId, int $qty): array
{
    $cart = cart_raw();
    if (!isset($cart[$variantId])) {
        return ['ok' => false, 'message' => 'That item is not in your bag.'];
    }

    if ($qty <= 0) {
        unset($cart[$variantId]);
        $_SESSION['cart'] = $cart;
        return ['ok' => true, 'message' => 'Item removed.'];
    }

    $stmt = $pdo->prepare('SELECT stock_qty FROM product_variants WHERE id = :id');
    $stmt->execute([':id' => $variantId]);
    $stock = (int) ($stmt->fetchColumn() ?: 0);

    $qty = min($qty, CART_MAX_PER_LINE);
    $msg = 'Bag updated.';
    if ($stock > 0 && $qty > $stock) {
        $qty = $stock;
        $msg = "Only $stock available, so your bag now has $stock.";
    }

    $cart[$variantId] = $qty;
    $_SESSION['cart'] = $cart;
    return ['ok' => true, 'message' => $msg];
}

/* ---------------------------------------------------------------------
 * Loading the bag with live prices and stock
 * ------------------------------------------------------------------- */

function cart_image_url(?string $relative): ?string
{
    $relative = ltrim((string) $relative, '/');
    if ($relative === '' || !is_file(__DIR__ . '/../assets/img/' . $relative)) {
        return null;
    }
    return BASE_URL . '/assets/img/' . $relative;
}

/**
 * @return array{lines:array<int,array>,subtotal:float,shipping:float,total:float,count:int,has_problem:bool}
 */
function cart_load(PDO $pdo): array
{
    $raw   = cart_raw();
    $lines = [];
    $subtotal = 0.0;
    $count = 0;
    $hasProblem = false;

    if ($raw) {
        $ids = array_keys($raw);
        $in  = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $pdo->prepare(
            "SELECT v.id AS variant_id, v.sku, v.finish_name, v.color_hex, v.price_delta, v.stock_qty,
                    p.id AS product_id, p.slug, p.name, p.base_price, p.image
               FROM product_variants v
               JOIN products p ON p.id = v.product_id
              WHERE v.id IN ($in) AND p.is_active = 1"
        );
        $stmt->execute($ids);

        $found = [];
        foreach ($stmt->fetchAll() as $r) {
            $found[(int) $r['variant_id']] = $r;
        }

        $clean = [];
        foreach ($raw as $vid => $qty) {
            if (!isset($found[$vid])) {
                continue;               // variant or product was removed: drop it from the bag
            }
            $r     = $found[$vid];
            $stock = (int) $r['stock_qty'];
            $unit  = round((float) $r['base_price'] + (float) $r['price_delta'], 2);
            $lineTotal = round($unit * $qty, 2);

            $problem = null;
            if ($stock <= 0) {
                $problem = 'out';
            } elseif ($qty > $stock) {
                $problem = 'short';
            }
            if ($problem !== null) {
                $hasProblem = true;
            }

            $clean[$vid] = $qty;
            $subtotal   += $lineTotal;
            $count      += $qty;

            $lines[] = [
                'variant_id' => $vid,
                'product_id' => (int) $r['product_id'],
                'name'       => (string) $r['name'],
                'slug'       => (string) $r['slug'],
                'url'        => BASE_URL . '/product.php?slug=' . rawurlencode((string) $r['slug']),
                'finish'     => (string) $r['finish_name'],
                'color'      => (string) $r['color_hex'],
                'sku'        => (string) $r['sku'],
                'image'      => cart_image_url((string) $r['image']),
                'unit_price' => $unit,
                'qty'        => $qty,
                'line_total' => $lineTotal,
                'stock'      => $stock,
                'max_qty'    => max(0, min(CART_MAX_PER_LINE, $stock)),
                'problem'    => $problem,
            ];
        }
        $_SESSION['cart'] = $clean;
    } else {
        $_SESSION['cart'] = [];
    }

    $subtotal = round($subtotal, 2);
    $shipping = cart_shipping($subtotal);

    return [
        'lines'       => $lines,
        'subtotal'    => $subtotal,
        'shipping'    => $shipping,
        'total'       => round($subtotal + $shipping, 2),
        'count'       => $count,
        'has_problem' => $hasProblem,
    ];
}

/** JSON-ready bag state for the drawer. $result is merged in (ok/message). */
function cart_state(PDO $pdo, array $result = []): array
{
    $c = cart_load($pdo);
    return array_merge(
        ['ok' => true, 'message' => ''],
        $result,
        [
            'count'       => $c['count'],
            'lines'       => $c['lines'],
            'subtotal'    => $c['subtotal'],
            'shipping'    => $c['shipping'],
            'total'       => $c['total'],
            'free_over'   => SHIPPING_FREE_OVER,
            'has_problem' => $c['has_problem'],
        ]
    );
}
