<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action') === 'delete') {
    $id = (int) post_str('id');
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT COUNT(*) FROM order_items oi JOIN product_variants v ON v.id = oi.variant_id WHERE v.product_id = ?');
        $st->execute([$id]);
        if ((int) $st->fetchColumn() > 0) {
            // Keep order history intact.
            $pdo->prepare('UPDATE products SET is_active = 0, is_featured = 0 WHERE id = ?')->execute([$id]);
            flash('This product appears in orders, so it was deactivated instead of deleted.');
        } else {
            $pdo->prepare('DELETE FROM product_variants WHERE product_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
            flash('Product deleted.');
        }
        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($ex->getMessage());
        flash('Could not delete the product. See the PHP error log.', 'error');
    }
    admin_redirect('products.php');
}

$q      = get_str('q');
$room   = (int) get_str('room');
$status = get_str('status');
$where  = [];
$args   = [];
if ($q !== '') {
    $where[] = '(p.name LIKE ? OR p.category LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($args, $like, $like);
}
if ($room > 0) {
    $where[] = 'p.room_id = ?';
    $args[] = $room;
}
$filters = ['active' => 'p.is_active = 1', 'inactive' => 'p.is_active = 0', 'featured' => 'p.is_featured = 1'];
if (isset($filters[$status])) {
    $where[] = $filters[$status];
}
$sql = 'SELECT p.*, r.name AS room_name,
          (SELECT COALESCE(SUM(v.stock_qty), 0) FROM product_variants v WHERE v.product_id = p.id) AS total_stock,
          (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = p.id) AS variant_count
        FROM products p LEFT JOIN rooms r ON r.id = p.room_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY p.name';
$st = $pdo->prepare($sql);
$st->execute($args);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);
$rooms = $pdo->query('SELECT id, name FROM rooms ORDER BY sort_order, name')->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Products';
$active = 'products';
require __DIR__ . '/_header.php';
?>
<div class="toolbar">
  <form method="get" class="filters">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name or category" aria-label="Search">
    <select name="room" aria-label="Room"><option value="">All rooms</option>
      <?php foreach ($rooms as $r): ?><option value="<?= (int) $r['id'] ?>"<?= $room === (int) $r['id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?>
    </select>
    <select name="status" aria-label="Status"><option value="">Any status</option>
      <?php foreach (array_keys($filters) as $f): ?><option value="<?= $f ?>"<?= $status === $f ? ' selected' : '' ?>><?= ucfirst($f) ?></option><?php endforeach; ?>
    </select>
    <button class="btn">Filter</button>
    <a href="products.php">Reset</a>
  </form>
  <a class="btn btn-accent" href="product_form.php">+ Add product</a>
</div>

<section class="card">
  <p class="muted"><?= count($rows) ?> product(s)</p>
  <div class="table-wrap"><table>
    <thead><tr><th></th><th>Name</th><th>Room</th><th>Category</th><th>Price</th><th>Stock</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): $src = admin_img($p['image'], 'products'); ?>
      <tr>
        <td><?php if ($src): ?><img class="thumb" src="<?= e($src) ?>" alt=""><?php endif; ?></td>
        <td><strong><?= e($p['name']) ?></strong></td>
        <td><?= e((string) ($p['room_name'] ?? '—')) ?></td>
        <td><?= e((string) $p['category']) ?></td>
        <td><?= e((string) money((float) $p['base_price'])) ?></td>
        <td><?= (int) $p['total_stock'] ?> <small class="muted">/ <?= (int) $p['variant_count'] ?> var.</small></td>
        <td><span class="badge <?= $p['is_active'] ? 'badge-ok' : 'badge-out' ?>"><?= $p['is_active'] ? 'Active' : 'Inactive' ?></span>
          <?php if ($p['is_featured']): ?><span class="badge badge-low">Featured</span><?php endif; ?></td>
        <td><div class="inline">
          <a class="btn btn-sm" href="product_form.php?id=<?= (int) $p['id'] ?>">Edit</a>
          <form method="post" data-confirm="Delete this product?"><?= admin_csrf_field() ?>
            <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <button class="btn btn-sm btn-danger">Delete</button></form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="empty">No products match.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<?php require __DIR__ . '/_footer.php';
