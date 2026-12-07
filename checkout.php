<?php
declare(strict_types=1);

/**
 * NORDHAVEN - checkout.php
 *
 *  GET                      -> checkout form + order summary
 *  POST                     -> validate, then place the order in ONE transaction:
 *                              1. lock the variant rows (SELECT ... FOR UPDATE, ordered by id)
 *                              2. re-check stock and prices against the locked rows
 *                              3. insert order + items
 *                              4. deduct stock with a guarded UPDATE
 *                              5. commit (or roll back everything on any problem)
 *  GET ?done=ORDER_NUMBER   -> confirmation page (only for the order just placed in this session)
 *
 * Requires a logged-in customer: guests are sent to login.php and returned here afterwards.
 */

require_once __DIR__ . '/includes/auth.php';   // also loads cart_functions.php (session, db(), CSRF, bag)

$pdo = db();

/* ---------------------------------------------------------------------
 * Checkout needs an account. Guests can browse and fill their bag freely;
 * the bag lives in $_SESSION['cart'] and survives login (login_user() only
 * regenerates the session id, it never clears the bag).
 * ------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !is_logged_in()) {
    // Session expired mid-form: require_login() only remembers GET requests,
    // so remember the checkout page ourselves. They come back to the form, not a blank POST.
    $_SESSION['intended_url'] = url('checkout.php');
}
require_login();   // logged out -> redirect to login.php, then back to checkout.php

/** Thrown when the bag can't be fulfilled (sold out, item removed, ...). */
final class OrderConflictException extends RuntimeException {}

/* ---------------------------------------------------------------------
 * Card validation. Checks the FORMAT only. Card details are never
 * stored, logged or passed to place_order(): they live in these function
 * arguments for the length of the request and nowhere else.
 * ------------------------------------------------------------------- */

/** Luhn checksum: catches typos. It says nothing about whether the card is real. */
function luhn_valid(string $digits): bool
{
    $sum = 0;
    $double = false;
    for ($i = strlen($digits) - 1; $i >= 0; $i--) {
        $d = (int) $digits[$i];
        if ($double) {
            $d *= 2;
            if ($d > 9) {
                $d -= 9;
            }
        }
        $sum += $d;
        $double = !$double;
    }
    return $sum % 10 === 0;
}

/** @return array<string,string> field name => message (empty array = valid) */
function validate_card(string $name, string $number, string $exp, string $cvc): array
{
    $errors = [];

    $name = trim($name);
    if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || !preg_match('/^\p{L}[\p{L}\s.\'\-]*$/u', $name)) {
        $errors['card_name'] = 'Please enter the name on the card.';
    }

    $digits = (string) preg_replace('/[\s\-]+/', '', $number);
    if (!preg_match('/^\d{13,19}$/', $digits) || !luhn_valid($digits)) {
        $errors['card_number'] = 'Please enter a valid card number.';
    }

    if (!preg_match('~^(0[1-9]|1[0-2])\s*/\s*(\d{2})$~', trim($exp), $m)) {
        $errors['card_exp'] = 'Use the format MM/YY.';
    } else {
        $cardIdx = (2000 + (int) $m[2]) * 12 + (int) $m[1];     // months since year 0
        $nowIdx  = (int) gmdate('Y') * 12 + (int) gmdate('n');
        if ($cardIdx < $nowIdx) {                                // a card is valid through the end of its month
            $errors['card_exp'] = 'This card has expired.';
        } elseif ($cardIdx > $nowIdx + 20 * 12) {
            $errors['card_exp'] = 'Please check the expiry date.';
        }
    }

    if (!preg_match('/^\d{3,4}$/', trim($cvc))) {
        $errors['card_cvc'] = 'Enter the 3 or 4 digit security code.';
    }

    return $errors;
}

/* ---------------------------------------------------------------------
 * place_order(): the transactional core
 * ------------------------------------------------------------------- */
function place_order(PDO $pdo, array $bag, array $customer, string $status = 'pending'): string
{
    // Only these two values are ever written. 'paid' = card order, 'pending' = cash on delivery.
    $status   = $status === 'paid' ? 'paid' : 'pending';
    $attempts = 0;

    while (true) {
        $attempts++;

        try {
            $pdo->beginTransaction();

            // 1. Lock the variant rows. Always in ascending id order so two
            //    checkouts touching the same items can't deadlock each other.
            $ids = array_keys($bag);
            sort($ids, SORT_NUMERIC);
            $in = implode(',', array_fill(0, count($ids), '?'));

            $stmt = $pdo->prepare(
                "SELECT id, product_id, sku, finish_name, price_delta, stock_qty
                   FROM product_variants
                  WHERE id IN ($in)
                  ORDER BY id
                    FOR UPDATE"
            );
            $stmt->execute($ids);
            $variants = [];
            foreach ($stmt->fetchAll() as $row) {
                $variants[(int) $row['id']] = $row;
            }

            // Product names/prices (no lock needed; we only read them)
            $pids = array_values(array_unique(array_map(
                static fn(array $v): int => (int) $v['product_id'],
                $variants
            )));
            $products = [];
            if ($pids) {
                $pin  = implode(',', array_fill(0, count($pids), '?'));
                $pstm = $pdo->prepare("SELECT id, name, base_price, is_active FROM products WHERE id IN ($pin)");
                $pstm->execute($pids);
                foreach ($pstm->fetchAll() as $p) {
                    $products[(int) $p['id']] = $p;
                }
            }

            // 2. Verify every line against the locked rows
            $problems = [];
            $lines    = [];
            $subtotal = 0.0;

            foreach ($bag as $vid => $qty) {
                $v = $variants[$vid] ?? null;
                $p = $v ? ($products[(int) $v['product_id']] ?? null) : null;

                if (!$v || !$p || !(int) $p['is_active']) {
                    $problems[] = 'An item in your bag is no longer available.';
                    continue;
                }

                $label = $p['name'] . ' (' . $v['finish_name'] . ')';
                $stock = (int) $v['stock_qty'];

                if ($stock <= 0) {
                    $problems[] = $label . ' just sold out.';
                    continue;
                }
                if ($stock < $qty) {
                    $problems[] = 'Only ' . $stock . ' of ' . $label . ' left.';
                    continue;
                }

                $unit      = round((float) $p['base_price'] + (float) $v['price_delta'], 2);
                $lineTotal = round($unit * $qty, 2);
                $subtotal += $lineTotal;

                $lines[] = [
                    'product_id'   => (int) $p['id'],
                    'variant_id'   => (int) $vid,
                    'product_name' => (string) $p['name'],
                    'finish_name'  => (string) $v['finish_name'],
                    'unit_price'   => $unit,
                    'quantity'     => (int) $qty,
                    'line_total'   => $lineTotal,
                ];
            }

            if ($problems) {
                throw new OrderConflictException(implode(' ', array_unique($problems)));
            }

            $subtotal = round($subtotal, 2);
            $shipping = cart_shipping($subtotal);
            $total    = round($subtotal + $shipping, 2);

            // 3. Insert the order (retry only if the random order number collides)
            $orderId     = 0;
            $orderNumber = '';
            for ($i = 0; $i < 5; $i++) {
                $orderNumber = 'NH-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
                try {
                    $ins = $pdo->prepare(
                        'INSERT INTO orders
                           (order_number, customer_name, customer_email, customer_phone,
                            address_line, city, postal_code, country,
                            subtotal, shipping_cost, total, status)
                         VALUES
                           (:num, :name, :email, :phone, :addr, :city, :postal, :country,
                            :subtotal, :shipping, :total, :status)'
                    );
                    $ins->execute([
                        ':num'      => $orderNumber,
                        ':name'     => $customer['name'],
                        ':email'    => $customer['email'],
                        ':phone'    => $customer['phone'] !== '' ? $customer['phone'] : null,
                        ':addr'     => $customer['address'],
                        ':city'     => $customer['city'],
                        ':postal'   => $customer['postal'] !== '' ? $customer['postal'] : null,
                        ':country'  => $customer['country'],
                        ':subtotal' => $subtotal,
                        ':shipping' => $shipping,
                        ':total'    => $total,
                        ':status'   => $status,
                    ]);
                    $orderId = (int) $pdo->lastInsertId();
                    break;
                } catch (PDOException $e) {
                    if (($e->errorInfo[1] ?? 0) !== 1062 || $i === 4) {
                        throw $e;        // not a duplicate order number
                    }
                }
            }

            // 4. Items + guarded stock deduction
            $itemStmt = $pdo->prepare(
                'INSERT INTO order_items
                   (order_id, product_id, variant_id, product_name, finish_name, unit_price, quantity, line_total)
                 VALUES (:oid, :pid, :vid, :pname, :fname, :unit, :qty, :total)'
            );
            $stockStmt = $pdo->prepare(
                'UPDATE product_variants
                    SET stock_qty = stock_qty - :q1
                  WHERE id = :id AND stock_qty >= :q2'
            );

            foreach ($lines as $l) {
                $stockStmt->execute([':q1' => $l['quantity'], ':id' => $l['variant_id'], ':q2' => $l['quantity']]);
                if ($stockStmt->rowCount() !== 1) {
                    // Should be impossible while the row is locked; belt and braces.
                    throw new OrderConflictException($l['product_name'] . ' is no longer available in that quantity.');
                }

                $itemStmt->execute([
                    ':oid'   => $orderId,
                    ':pid'   => $l['product_id'],
                    ':vid'   => $l['variant_id'],
                    ':pname' => $l['product_name'],
                    ':fname' => $l['finish_name'],
                    ':unit'  => $l['unit_price'],
                    ':qty'   => $l['quantity'],
                    ':total' => $l['line_total'],
                ]);
            }

            // 5. All good: make it permanent
            $pdo->commit();
            return $orderNumber;

        } catch (OrderConflictException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $code = (int) ($e->errorInfo[1] ?? 0);
            // 1213 = deadlock, 1205 = lock wait timeout: safe to retry the whole transaction
            if (($code === 1213 || $code === 1205) && $attempts < 3) {
                usleep(random_int(50, 200) * 1000);
                continue;
            }
            throw $e;
        }
    }
}

/* ---------------------------------------------------------------------
 * Confirmation page (?done=...)
 * ------------------------------------------------------------------- */
if (isset($_GET['done'])) {
    $done = (string) $_GET['done'];

    if ($done === '' || !hash_equals((string) ($_SESSION['last_order'] ?? ''), $done)) {
        redirect_to('index.php');
    }

    $stmt = $pdo->prepare('SELECT * FROM orders WHERE order_number = :n LIMIT 1');
    $stmt->execute([':n' => $done]);
    $order = $stmt->fetch();
    if (!$order) {
        redirect_to('index.php');
    }

    $stmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = :id ORDER BY id');
    $stmt->execute([':id' => $order['id']]);
    $items = $stmt->fetchAll();

    $pageTitle = 'Order confirmed';
    $bodyClass = 'page-checkout';
    require __DIR__ . '/includes/header.php';
    ?>
    <link rel="stylesheet" href="<?= e(url('assets/css/bag.css')) ?>">

    <section class="section">
      <div class="container confirm">
        <span class="badge">Order placed</span>
        <h1 class="page-title">Thank you, <?= e(explode(' ', trim((string) $order['customer_name']))[0]) ?>.</h1>
        <p class="confirm__lead">Your order <strong><?= e($order['order_number']) ?></strong> is confirmed. A confirmation will be sent to <?= e($order['customer_email']) ?>.</p>

        <div class="confirm__grid">
          <div class="summary">
            <h2>Items</h2>
            <ul class="confirm__items">
              <?php foreach ($items as $it): ?>
                <li>
                  <span><?= (int) $it['quantity'] ?> × <?= e($it['product_name']) ?> <small>(<?= e($it['finish_name']) ?>)</small></span>
                  <strong><?= e(money($it['line_total'])) ?></strong>
                </li>
              <?php endforeach; ?>
            </ul>
            <dl>
              <div><dt>Subtotal</dt><dd><?= e(money($order['subtotal'])) ?></dd></div>
              <div><dt>Delivery</dt><dd><?= (float) $order['shipping_cost'] > 0 ? e(money($order['shipping_cost'])) : 'Free' ?></dd></div>
              <div class="summary__total"><dt>Total</dt><dd><?= e(money($order['total'])) ?></dd></div>
            </dl>
          </div>

          <div class="summary">
            <h2>Delivery details</h2>
            <p class="confirm__addr">
              <?= e($order['customer_name']) ?><br>
              <?= e($order['address_line']) ?><br>
              <?= e($order['city']) ?><?= $order['postal_code'] ? ', ' . e($order['postal_code']) : '' ?><br>
              <?= e($order['country']) ?>
            </p>
            <p class="summary__hint">
              <?php if ($order['status'] === 'paid'): ?>
                Payment: paid by card.
              <?php else: ?>
                Payment: cash on delivery. Please have the exact amount ready when your order arrives.
              <?php endif; ?>
            </p>
          </div>
        </div>

        <a class="btn" href="<?= e(url('index.php')) ?>">Continue shopping</a>
      </div>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

/* ---------------------------------------------------------------------
 * Checkout form
 * ------------------------------------------------------------------- */
$bag = cart_raw();
if (!$bag) {
    redirect_to('cart.php');
}

$user = current_user();   // guaranteed by require_login() above
$old = [
    'name' => (string) ($user['name'] ?? ''), 'email' => (string) ($user['email'] ?? ''), 'phone' => '',
    'address' => '', 'city' => '', 'postal' => '', 'country' => 'Pakistan',
    'payment_method' => 'cod',
];
$card      = ['name' => '', 'exp' => ''];   // the only card fields we ever re-show; number and CVC never are
$errors    = [];
$formError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $key => $_) {
        $old[$key] = trim((string) ($_POST[$key] ?? $old[$key]));
    }

    if (!csrf_check((string) ($_POST['csrf'] ?? ''))) {
        $formError = 'Your session expired. Please try again.';
    }

    $len = static fn(string $s): int => mb_strlen($s);

    if ($len($old['name']) < 2 || $len($old['name']) > 120) {
        $errors['name'] = 'Please enter your full name.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || $len($old['email']) > 160) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if ($old['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $old['phone'])) {
        $errors['phone'] = 'Use digits, spaces, + or - (7 to 20 characters).';
    }
    if ($len($old['address']) < 5 || $len($old['address']) > 200) {
        $errors['address'] = 'Please enter your street address.';
    }
    if ($len($old['city']) < 2 || $len($old['city']) > 80) {
        $errors['city'] = 'Please enter your city.';
    }
    if ($len($old['postal']) > 20) {
        $errors['postal'] = 'Postal code is too long.';
    }
    if ($len($old['country']) < 2 || $len($old['country']) > 80) {
        $errors['country'] = 'Please enter your country.';
    }

    // Payment method: whitelist, default to cash on delivery
    if (!in_array($old['payment_method'], ['cod', 'card'], true)) {
        $old['payment_method'] = 'cod';
    }

    $card['name'] = trim((string) ($_POST['card_name'] ?? ''));
    $card['exp']  = trim((string) ($_POST['card_exp'] ?? ''));

    if ($old['payment_method'] === 'card') {
        $errors += validate_card(
            $card['name'],
            (string) ($_POST['card_number'] ?? ''),
            $card['exp'],
            (string) ($_POST['card_cvc'] ?? '')
        );
    }
    // Card number and CVC are not needed again: drop them so nothing downstream can log or store them
    unset($_POST['card_number'], $_POST['card_cvc']);

    if (!$errors && $formError === '') {
        try {
            $orderNumber = place_order($pdo, $bag, $old, $old['payment_method'] === 'card' ? 'paid' : 'pending');

            cart_clear();
            $_SESSION['last_order'] = $orderNumber;
            redirect_to('checkout.php?done=' . rawurlencode($orderNumber));

        } catch (OrderConflictException $e) {
            http_response_code(409);
            $formError = $e->getMessage() . ' Nothing was charged and no stock was taken. Please review your bag.';
        } catch (PDOException $e) {
            error_log('[NORDHAVEN] checkout failed: ' . $e->getMessage());
            http_response_code(500);
            $formError = 'Something went wrong while placing your order. Nothing was charged. Please try again.';
        }
    }
}

$cart = cart_load($pdo);          // fresh prices + stock for the summary
$csrf = csrf_token();

$pageTitle = 'Checkout';
$bodyClass = 'page-checkout';

/** Render one form field. */
$field = static function (string $name, string $label, string $type = 'text', bool $required = true, string $autocomplete = '') use ($old, $errors): string {
    $err = $errors[$name] ?? '';
    return '<div class="field' . ($err ? ' has-error' : '') . '">'
         . '<label for="f-' . $name . '">' . e($label) . ($required ? '' : ' <span>(optional)</span>') . '</label>'
         . '<input id="f-' . $name . '" name="' . $name . '" type="' . $type . '" value="' . e($old[$name]) . '"'
         . ($required ? ' required' : '')
         . ($autocomplete !== '' ? ' autocomplete="' . $autocomplete . '"' : '')
         . ($err ? ' aria-invalid="true" aria-describedby="e-' . $name . '"' : '') . '>'
         . ($err ? '<p class="field__err" id="e-' . $name . '">' . e($err) . '</p>' : '')
         . '</div>';
};

/** Render one card field (never pre-filled with a number or CVC; error <p> always present for the JS). */
$cfield = static function (string $name, string $label, string $autocomplete, string $placeholder, string $value, int $maxlen, string $inputmode = 'text') use ($errors): string {
    $err = $errors[$name] ?? '';
    return '<div class="field' . ($err ? ' has-error' : '') . '">'
         . '<label for="f-' . $name . '">' . e($label) . '</label>'
         . '<input id="f-' . $name . '" name="' . $name . '" type="text" value="' . e($value) . '"'
         . ' autocomplete="' . $autocomplete . '" inputmode="' . $inputmode . '"'
         . ' placeholder="' . e($placeholder) . '" maxlength="' . $maxlen . '" data-card-field="' . $name . '"'
         . ($err ? ' aria-invalid="true"' : '') . ' aria-describedby="e-' . $name . '">'
         . '<p class="field__err" id="e-' . $name . '"' . ($err ? '' : ' hidden') . '>' . e($err) . '</p>'
         . '</div>';
};

require __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="<?= e(url('assets/css/bag.css')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/payment.css')) ?>">

<section class="section">
  <div class="container">
    <h1 class="page-title">Checkout</h1>

    <?php if ($formError !== ''): ?>
      <p class="flash flash--err" role="alert">
        <?= e($formError) ?> <a href="<?= e(url('cart.php')) ?>">Back to bag</a>
      </p>
    <?php endif; ?>

    <div class="cart-layout">
      <form class="checkout-form" method="post" action="<?= e(url('checkout.php')) ?>" novalidate>
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

        <h2>Contact</h2>
        <div class="field-row">
          <?= $field('name', 'Full name', 'text', true, 'name') ?>
          <?= $field('email', 'Email', 'email', true, 'email') ?>
        </div>
        <?= $field('phone', 'Phone', 'tel', false, 'tel') ?>

        <h2>Delivery address</h2>
        <?= $field('address', 'Street address', 'text', true, 'street-address') ?>
        <div class="field-row">
          <?= $field('city', 'City', 'text', true, 'address-level2') ?>
          <?= $field('postal', 'Postal code', 'text', false, 'postal-code') ?>
        </div>
        <?= $field('country', 'Country', 'text', true, 'country-name') ?>

        <h2>Payment</h2>
        <?php $isCard = $old['payment_method'] === 'card'; ?>

        <fieldset class="pay-options">
          <legend class="sr-only">Payment method</legend>

          <label class="pay-opt">
            <input type="radio" name="payment_method" value="cod"<?= $isCard ? '' : ' checked' ?>>
            <span class="pay-opt__radio" aria-hidden="true"></span>
            <span class="pay-opt__body">
              <strong>Cash on Delivery</strong>
              <small>Pay in cash when your order arrives.</small>
            </span>
          </label>

          <label class="pay-opt">
            <input type="radio" name="payment_method" value="card"<?= $isCard ? ' checked' : '' ?>>
            <span class="pay-opt__radio" aria-hidden="true"></span>
            <span class="pay-opt__body">
              <strong>Credit / Debit Card</strong>
              <small>Pay now with your credit or debit card.</small>
            </span>
          </label>
        </fieldset>

        <div class="card-panel<?= $isCard ? ' is-open' : '' ?>" id="card-panel">
          <div class="card-panel__inner">
            <div class="card-panel__content">
              <p class="pay-note">Enter your card details exactly as they appear on your card.</p>

              <?= $cfield('card_name', 'Cardholder name', 'cc-name', 'Name on card', $card['name'], 80) ?>
              <?= $cfield('card_number', 'Card number', 'cc-number', '1234 5678 9012 3456', '', 23, 'numeric') ?>
              <div class="field-row">
                <?= $cfield('card_exp', 'Expiry (MM/YY)', 'cc-exp', 'MM/YY', $card['exp'], 5, 'numeric') ?>
                <?= $cfield('card_cvc', 'CVC', 'cc-csc', '123', '', 4, 'numeric') ?>
              </div>
            </div>
          </div>
        </div>

        <?php
          $labelCod  = 'Place order · ' . money($cart['total']);
          $labelCard = 'Pay ' . money($cart['total']);
        ?>
        <button class="btn summary__cta" id="place-order" type="submit"
                data-label-cod="<?= e($labelCod) ?>" data-label-card="<?= e($labelCard) ?>"
                <?= $cart['has_problem'] ? 'disabled' : '' ?>>
          <?= $cart['has_problem'] ? 'Fix your bag to continue' : e($isCard ? $labelCard : $labelCod) ?>
        </button>
      </form>

      <aside class="summary" aria-label="Order summary">
        <h2>Your order</h2>
        <ul class="confirm__items">
          <?php foreach ($cart['lines'] as $l): ?>
            <li>
              <span>
                <?= (int) $l['qty'] ?> × <?= e($l['name']) ?> <small>(<?= e($l['finish']) ?>)</small>
                <?php if ($l['problem'] === 'out'): ?><em class="inline-problem">Out of stock</em>
                <?php elseif ($l['problem'] === 'short'): ?><em class="inline-problem">Only <?= (int) $l['stock'] ?> left</em><?php endif; ?>
              </span>
              <strong><?= e(money($l['line_total'])) ?></strong>
            </li>
          <?php endforeach; ?>
        </ul>
        <dl>
          <div><dt>Subtotal</dt><dd><?= e(money($cart['subtotal'])) ?></dd></div>
          <div><dt>Delivery</dt><dd><?= $cart['shipping'] > 0 ? e(money($cart['shipping'])) : 'Free' ?></dd></div>
          <div class="summary__total"><dt>Total</dt><dd><?= e(money($cart['total'])) ?></dd></div>
        </dl>
        <a class="summary__back" href="<?= e(url('cart.php')) ?>">Edit bag</a>
      </aside>
    </div>
  </div>
</section>

<script src="<?= e(url('assets/js/payment.js')) ?>" defer></script>

<?php require __DIR__ . '/includes/footer.php'; ?>