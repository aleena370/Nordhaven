<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
require_once __DIR__ . '/../includes/mailer.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) post_str('order_id');
    $new = strtolower(post_str('status'));
    if ($id > 0 && in_array($new, ORDER_STATUSES, true)) {
        $st = $pdo->prepare('SELECT id, order_number, customer_name, customer_email, total, status FROM orders WHERE id = ?');
        $st->execute([$id]);
        $order = $st->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            flash('Order not found.', 'error');
        } elseif ((string) $order['status'] === $new) {
            $ref = (string) ($order['order_number'] ?: '#' . $id);
            flash("Order $ref is already " . ucfirst($new) . '.');
        } else {
            $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$new, $id]);
            $ref   = (string) ($order['order_number'] ?: '#' . $id);
            $label = ucfirst($new);

            $notifyStatuses = ['paid', 'shipped', 'delivered', 'cancelled'];
            if (in_array($new, $notifyStatuses, true)) {
                $email = trim((string) ($order['customer_email'] ?? ''));
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $name    = trim((string) ($order['customer_name'] ?? '')) ?: 'Customer';
                    $amount  = money((float) $order['total']);
                    $subject = "NORDHAVEN — Order $ref is now $label";
                    $body    = "Hi $name,\n\n"
                             . "Your NORDHAVEN order ($ref) status has been updated to: $label.\n"
                             . "Order Total: $amount\n\n"
                             . "Thank you for shopping with NORDHAVEN.";

                    if (send_mail($email, $subject, $body)) {
                        flash("Order $ref set to $label. Customer email sent.");
                    } else {
                        flash("Order $ref set to $label, but customer email failed (check PHP error log).", 'error');
                    }
                } else {
                    flash("Order $ref set to $label, but customer email is missing or invalid.", 'error');
                }
            } else {
                flash("Order $ref set to $label.");
            }
        }
    } else {
        flash('Invalid status update.', 'error');
    }
    // Fixed whitelist of destinations: no open redirect.
    $return = post_str('return');
    admin_redirect($return === 'index' ? 'index.php' : 'orders.php' . ($return === 'detail' ? "?id=$id" : ''));
}

$one    = (int) get_str('id');
$filter = get_str('status');
$page   = max(1, (int) get_str('page'));
$per    = 20;
$where  = '';
$args   = [];
if ($one > 0) {
    $where = ' WHERE o.id = ?';
    $args = [$one];
    $page = 1;
} elseif (in_array($filter, ORDER_STATUSES, true)) {
    $where = ' WHERE o.status = ?';
    $args = [$filter];
}
$st = $pdo->prepare('SELECT COUNT(*) FROM orders o' . $where);
$st->execute($args);
$total = (int) $st->fetchColumn();
$pages = max(1, (int) ceil($total / $per));
$page = min($page, $pages);

$st = $pdo->prepare(
    'SELECT o.* FROM orders o' . $where .
    ' ORDER BY o.created_at DESC, o.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per)
);
$st->execute($args);
$orders = $st->fetchAll(PDO::FETCH_ASSOC);

$items = [];
if ($orders) {
    $ids = array_column($orders, 'id');
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare(
        "SELECT order_id, product_name, finish_name, quantity, unit_price, line_total
         FROM order_items WHERE order_id IN ($marks) ORDER BY id"
    );
    $st->execute($ids);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $items[$row['order_id']][] = $row;
    }
}

$pageTitle = $one ? "Order #$one" : 'Orders';
$active = 'orders';
require __DIR__ . '/_header.php';
?>
<nav class="chips">
  <a href="orders.php"<?= !$one && $filter === '' ? ' class="is-active"' : '' ?>>All</a>
  <?php foreach (ORDER_STATUSES as $s): ?><a href="orders.php?status=<?= $s ?>"<?= $filter === $s ? ' class="is-active"' : '' ?>><?= ucfirst($s) ?></a><?php endforeach; ?>
</nav>
<p class="muted"><?= $total ?> order(s)</p>
<?php if ($orders): ?><p><button type="button" class="btn btn-sm" data-toggle-all="details.order-details">Expand / collapse all</button></p><?php endif; ?>
<?php foreach ($orders as $o): $oid = (int) $o['id'];
  $addr = implode(', ', array_filter([(string) $o['address_line'], (string) $o['city'], (string) $o['postal_code'], (string) $o['country']], 'strlen')); ?>
  <article class="card order">
    <div class="order-top">
      <div><strong><?= e((string) ($o['order_number'] ?: '#' . $oid)) ?></strong> <?= status_badge((string) $o['status']) ?><br>
        <?= e((string) $o['customer_name']) ?> <span class="muted"><?= e((string) $o['customer_email']) ?></span></div>
      <div><strong><?= e((string) money((float) $o['total'])) ?></strong><br>
        <span class="muted"><?= e(date('M j, Y H:i', strtotime((string) $o['created_at']))) ?></span></div>
      <?= status_form($oid, (string) $o['status'], $one ? 'detail' : 'list') ?>
    </div>
    <details class="order-details"<?= $one ? ' open' : '' ?>>
      <summary>Items &amp; details</summary>
      <div class="order-meta">
        <?php if ($addr !== ''): ?><span>Ship to: <?= e($addr) ?></span><?php endif; ?>
        <?php if (!empty($o['customer_phone'])): ?><span>Phone: <?= e((string) $o['customer_phone']) ?></span><?php endif; ?>
        <span>Subtotal <?= e((string) money((float) $o['subtotal'])) ?> · Shipping <?= e((string) money((float) $o['shipping_cost'])) ?></span>
      </div>
      <div class="table-wrap"><table>
        <thead><tr><th>Product</th><th>Finish</th><th>Qty</th><th>Unit price</th><th>Line total</th></tr></thead>
        <tbody>
        <?php foreach ($items[$oid] ?? [] as $i): ?>
          <tr><td><?= e((string) $i['product_name']) ?></td><td><?= e((string) ($i['finish_name'] ?? '—')) ?></td>
            <td><?= (int) $i['quantity'] ?></td><td><?= e((string) money((float) $i['unit_price'])) ?></td>
            <td><?= e((string) money((float) $i['line_total'])) ?></td></tr>
        <?php endforeach; ?>
        <?php if (empty($items[$oid])): ?><tr><td colspan="5" class="empty">No items recorded.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </details>
  </article>
<?php endforeach; ?>
<?php if (!$orders): ?><p class="card empty">No orders found.</p><?php endif; ?>
<?php if ($pages > 1): ?>
  <nav class="chips"><?php for ($n = 1; $n <= $pages; $n++): ?><a href="orders.php?<?= e(http_build_query(['status' => $filter, 'page' => $n])) ?>"<?= $n === $page ? ' class="is-active"' : '' ?>><?= $n ?></a><?php endfor; ?></nav>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php';