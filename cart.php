<?php
declare(strict_types=1);

/**
 * NORDHAVEN - cart.php
 *
 *  POST action=add|update|remove|clear  -> changes the session bag
 *       - from the drawer (fetch): returns JSON with the new bag state
 *       - from a normal form: flash message + redirect back to this page
 *  GET  ?json=1                         -> bag state as JSON (drawer)
 *  GET                                  -> full "Your bag" page
 */

require_once __DIR__ . '/includes/cart_functions.php';

$pdo    = db();
$isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';

function send_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload);
    exit;
}

/* ---------------------------------------------------------------------
 * Mutations
 * ------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $vid    = (int) ($_POST['variant_id'] ?? 0);
    $qty    = (int) ($_POST['qty'] ?? 1);

    // "add" is allowed without a token (it only touches the visitor's own bag);
    // everything else must carry the session's CSRF token.
    if ($action !== 'add' && !csrf_check((string) ($_POST['csrf'] ?? ''))) {
        $result = ['ok' => false, 'message' => 'Your session expired. Please reload the page and try again.'];
    } else {
        switch ($action) {
            case 'add':
                $result = cart_add($pdo, $vid, $qty);
                break;
            case 'update':
                $result = cart_set_qty($pdo, $vid, $qty);
                break;
            case 'remove':
                cart_remove($vid);
                $result = ['ok' => true, 'message' => 'Item removed.'];
                break;
            case 'clear':
                cart_clear();
                $result = ['ok' => true, 'message' => 'Your bag is empty.'];
                break;
            default:
                $result = ['ok' => false, 'message' => 'Unknown action.'];
        }
    }

    if ($isAjax) {
        send_json(cart_state($pdo, $result));
    }

    $_SESSION['flash'] = $result;
    redirect_to('cart.php');
}

if (isset($_GET['json'])) {
    send_json(cart_state($pdo));
}

/* ---------------------------------------------------------------------
 * Full bag page
 * ------------------------------------------------------------------- */
$cart  = cart_load($pdo);
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$csrf  = csrf_token();

$pageTitle = 'Your bag';
$bodyClass = 'page-cart';

require __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="<?= e(url('assets/css/bag.css')) ?>">

<section class="section">
  <div class="container">
    <h1 class="page-title">Your bag</h1>

    <?php if ($flash && $flash['message'] !== ''): ?>
      <p class="flash <?= $flash['ok'] ? 'flash--ok' : 'flash--err' ?>" role="status"><?= e($flash['message']) ?></p>
    <?php endif; ?>

    <?php if (!$cart['lines']): ?>
      <div class="empty">
        <h2>Your bag is empty</h2>
        <p>Browse by room or see everything we make.</p>
        <a class="btn" href="<?= e(url('products.php')) ?>">Shop all products</a>
      </div>

    <?php else: ?>
      <div class="cart-layout">
        <div class="cart-lines">
          <?php foreach ($cart['lines'] as $l): ?>
            <article class="cline">
              <a class="cline__img" href="<?= e($l['url']) ?>" style="--tone: <?= e($l['color']) ?>;">
                <?php if ($l['image']): ?>
                  <img src="<?= e($l['image']) ?>" alt="">
                <?php else: ?>
                  <span><?= e(mb_substr($l['name'], 0, 4)) ?></span>
                <?php endif; ?>
              </a>

              <div class="cline__main">
                <a class="cline__name" href="<?= e($l['url']) ?>"><?= e($l['name']) ?></a>
                <div class="cline__finish"><span class="dot" style="background: <?= e($l['color']) ?>;"></span><?= e($l['finish']) ?> · <?= e($l['sku']) ?></div>
                <div class="cline__unit"><?= e(money($l['unit_price'])) ?> each</div>

                <?php if ($l['problem'] === 'out'): ?>
                  <p class="cline__problem">This finish is out of stock. Remove it to continue.</p>
                <?php elseif ($l['problem'] === 'short'): ?>
                  <p class="cline__problem">Only <?= (int) $l['stock'] ?> left. Please lower the quantity.</p>
                <?php endif; ?>

                <div class="cline__actions">
                  <form method="post" action="<?= e(url('cart.php')) ?>" class="cline__qty">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="variant_id" value="<?= (int) $l['variant_id'] ?>">
                    <label class="sr-only" for="q<?= (int) $l['variant_id'] ?>">Quantity</label>
                    <input id="q<?= (int) $l['variant_id'] ?>" type="number" name="qty" min="0"
                           max="<?= (int) max(1, $l['max_qty']) ?>" value="<?= (int) $l['qty'] ?>" inputmode="numeric">
                    <button class="link-btn" type="submit">Update</button>
                  </form>

                  <form method="post" action="<?= e(url('cart.php')) ?>">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="remove">
                    <input type="hidden" name="variant_id" value="<?= (int) $l['variant_id'] ?>">
                    <button class="link-btn link-btn--muted" type="submit">Remove</button>
                  </form>
                </div>
              </div>

              <div class="cline__total"><?= e(money($l['line_total'])) ?></div>
            </article>
          <?php endforeach; ?>

          <form method="post" action="<?= e(url('cart.php')) ?>" class="clear-form">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="clear">
            <button class="link-btn link-btn--muted" type="submit">Empty bag</button>
          </form>
        </div>

        <aside class="summary" aria-label="Order summary">
          <h2>Order summary</h2>
          <dl>
            <div><dt>Subtotal (<?= (int) $cart['count'] ?> item<?= $cart['count'] === 1 ? '' : 's' ?>)</dt><dd><?= e(money($cart['subtotal'])) ?></dd></div>
            <div><dt>Delivery</dt><dd><?= $cart['shipping'] > 0 ? e(money($cart['shipping'])) : 'Free' ?></dd></div>
            <div class="summary__total"><dt>Total</dt><dd><?= e(money($cart['total'])) ?></dd></div>
          </dl>

          <?php if ($cart['shipping'] > 0): ?>
            <p class="summary__hint">Add <?= e(money(SHIPPING_FREE_OVER - $cart['subtotal'] + 0.01)) ?> more for free delivery.</p>
          <?php endif; ?>

          <?php if ($cart['has_problem']): ?>
            <button class="btn summary__cta" type="button" disabled>Fix items to check out</button>
          <?php else: ?>
            <a class="btn summary__cta" href="<?= e(url('checkout.php')) ?>">Checkout</a>
          <?php endif; ?>
          <a class="summary__back" href="<?= e(url('products.php')) ?>">Continue shopping</a>
        </aside>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
