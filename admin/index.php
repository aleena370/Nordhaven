<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id  = (int) post_str('variant_id');
    $add = filter_var(post_str('add'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
    if ($id > 0 && $add !== false) {
        // Relative update, so a sale made in the meantime is not overwritten.
        $st = $pdo->prepare('UPDATE product_variants SET stock_qty = stock_qty + ? WHERE id = ?');
        $st->execute([$add, $id]);
        flash($st->rowCount() ? "Added $add units." : 'Variant not found.', $st->rowCount() ? 'ok' : 'error');
    } else {
        flash('Enter a restock quantity of 1 or more.', 'error');
    }
    admin_redirect('index.php');
}

$revenue  = (float) $pdo->query("SELECT COALESCE(SUM(total), 0) FROM orders WHERE status IN ('paid','shipped','delivered')")->fetchColumn();
$orders   = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$products = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_active = 1')->fetchColumn();
$lowCount = (int) $pdo->query('SELECT COUNT(*) FROM product_variants WHERE stock_qty <= low_stock_threshold')->fetchColumn();

$recent = $pdo->query(
    'SELECT o.id, o.order_number, o.customer_name AS customer, o.total, o.status, o.created_at
     FROM orders o
     ORDER BY o.created_at DESC, o.id DESC LIMIT 8'
)->fetchAll(PDO::FETCH_ASSOC);

$low = $pdo->query(
    'SELECT v.id, v.finish_name, v.color_hex, v.stock_qty, v.low_stock_threshold, p.id AS product_id, p.name
     FROM product_variants v JOIN products p ON p.id = v.product_id
     WHERE v.stock_qty <= v.low_stock_threshold
     ORDER BY v.stock_qty, p.name LIMIT 50'
)->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Overview';
$active = 'index';
require __DIR__ . '/_header.php';
?>
<section class="kpis">
  <div class="card kpi"><span>Total revenue</span><strong><?= e((string) money($revenue)) ?></strong><small>Paid, shipped, delivered</small></div>
  <div class="card kpi"><span>Total orders</span><strong><?= $orders ?></strong><small>All statuses</small></div>
  <div class="card kpi"><span>Active products</span><strong><?= $products ?></strong><small>Visible in store</small></div>
  <div class="card kpi"><span>Low / out of stock</span><strong><?= $lowCount ?></strong><small>Variants</small></div>
</section>

<section class="card">
  <div class="card-head"><h2>Recent orders</h2><a href="orders.php">View all →</a></div>
  <div class="table-wrap"><table>
    <thead><tr><th>Order</th><th>Customer</th><th>Date</th><th>Total</th><th>Status</th><th>Update</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $o): ?>
      <tr>
        <td><a href="orders.php?id=<?= (int) $o['id'] ?>"><?= e((string) ($o['order_number'] ?: '#' . $o['id'])) ?></a></td>
        <td><?= e((string) ($o['customer'] ?? 'Guest')) ?></td>
        <td><?= e(date('M j, Y', strtotime((string) $o['created_at']))) ?></td>
        <td><?= e((string) money((float) $o['total'])) ?></td>
        <td><?= status_badge((string) $o['status']) ?></td>
        <td><?= status_form((int) $o['id'], (string) $o['status'], 'index') ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$recent): ?><tr><td colspan="6" class="empty">No orders yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<section class="card">
  <div class="card-head"><h2>Low stock alerts</h2><span class="muted">Showing up to 50</span></div>
  <div class="table-wrap"><table>
    <thead><tr><th>Product</th><th>Finish</th><th>Stock</th><th>Threshold</th><th>Restock</th></tr></thead>
    <tbody>
    <?php foreach ($low as $v): $out = (int) $v['stock_qty'] <= 0; ?>
      <tr>
        <td><a href="product_form.php?id=<?= (int) $v['product_id'] ?>"><?= e($v['name']) ?></a></td>
        <td><svg class="swatch" viewBox="0 0 10 10" aria-hidden="true"><circle cx="5" cy="5" r="5" fill="<?= e((string) $v['color_hex']) ?>"/></svg><?= e($v['finish_name']) ?></td>
        <td><span class="badge <?= $out ? 'badge-out' : 'badge-low' ?>"><?= (int) $v['stock_qty'] ?> · <?= $out ? 'Out' : 'Low' ?></span></td>
        <td><?= (int) $v['low_stock_threshold'] ?></td>
        <td><form method="post" class="inline"><?= admin_csrf_field() ?>
          <input type="hidden" name="variant_id" value="<?= (int) $v['id'] ?>">
          <input type="number" name="add" min="1" max="100000" value="10" class="qty" aria-label="Units to add">
          <button class="btn btn-sm btn-accent">Add</button></form></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$low): ?><tr><td colspan="5" class="empty">Everything is well stocked.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<?php require __DIR__ . '/_footer.php';