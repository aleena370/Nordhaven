<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
$pdo = db();

$id = (int) get_str('id');
$product = ['room_id' => 0, 'name' => '', 'slug' => '', 'category' => '', 'short_description' => '',
            'base_price' => '', 'image' => '', 'is_active' => 1, 'is_featured' => 0];
$variants = [];
if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $st->execute([$id]);
    $found = $st->fetch(PDO::FETCH_ASSOC);
    if (!$found) {
        flash('Product not found.', 'error');
        admin_redirect('products.php');
    }
    $product = $found;
    $st = $pdo->prepare('SELECT * FROM product_variants WHERE product_id = ? ORDER BY id');
    $st->execute([$id]);
    $variants = $st->fetchAll(PDO::FETCH_ASSOC);
}
$rooms = $pdo->query('SELECT id, name FROM rooms ORDER BY sort_order, name')->fetchAll(PDO::FETCH_ASSOC);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['name', 'slug', 'category', 'short_description', 'base_price'] as $k) {
        $product[$k] = post_str($k);
    }
    $product['room_id']     = (int) post_str('room_id');
    $product['is_active']   = isset($_POST['is_active']) ? 1 : 0;
    $product['is_featured'] = isset($_POST['is_featured']) ? 1 : 0;

    if ($product['name'] === '') $errors[] = 'Name is required.';
    if ($product['category'] === '') $errors[] = 'Category is required.';
    if (!in_array($product['room_id'], array_map('intval', array_column($rooms, 'id')), true)) $errors[] = 'Choose a room.';
    if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $product['base_price'])) $errors[] = 'Enter a valid price, e.g. 249.00.';

    $existing = array_column($variants, null, 'id');
    $posted = is_array($_POST['v'] ?? null) ? $_POST['v'] : [];
    $default = is_string($_POST['default'] ?? null) ? $_POST['default'] : '';
    $keep = [];
    $remove = [];
    $rowsForForm = [];
    foreach ($posted as $key => $row) {
        if (!is_array($row)) continue;
        $row = array_map(fn($x) => is_string($x) ? trim($x) : '', $row);
        $vid = (int) ($row['id'] ?? 0);
        if ($vid && !isset($existing[$vid])) continue;           // not this product's variant
        if (isset($row['remove'])) {
            if ($vid) $remove[] = $vid;
            continue;
        }
        $name = $row['finish_name'] ?? '';
        if (!$vid && $name === '') continue;                      // untouched blank row
        $hex = $row['color_hex'] ?? '';
        $stock = filter_var($row['stock_qty'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $limit = filter_var($row['low_stock_threshold'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $delta = filter_var($row['price_delta'] ?? '0', FILTER_VALIDATE_FLOAT);
        if ($delta === false || abs($delta) > 99999) $errors[] = 'Price adjustment must be a number.';
        $delta = $delta === false ? 0.0 : round($delta, 2);
        if ($name === '') $errors[] = 'Every variant needs a finish name.';
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) $errors[] = 'Invalid variant colour.';
        if ($stock === false || $limit === false) $errors[] = 'Stock and threshold must be whole numbers, 0 or more.';
        $v = ['id' => $vid, 'finish_name' => $name, 'color_hex' => $hex, 'stock_qty' => (int) $stock,
              'low_stock_threshold' => (int) $limit, 'is_default' => (string) $key === $default ? 1 : 0,
              'price_delta' => $delta,
              'orig_stock' => $row['orig_stock'] ?? ''];
        $keep[] = $v;
        $rowsForForm[] = $v;
    }
    if (!$keep) $errors[] = 'Add at least one variant.';
    elseif (!array_sum(array_column($keep, 'is_default'))) $keep[0]['is_default'] = 1;

    $newImage = null;
    if (!$errors) {
        try {
            $newImage = upload_image('image', 'products', $product['name']);
            if ($newImage) $product['image'] = $newImage;
            if (!$product['image']) $errors[] = 'Please upload a product image.';
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $base = slugify($product['slug'] !== '' ? $product['slug'] : $product['name']);
            $slug = $base;
            $chk = $pdo->prepare('SELECT COUNT(*) FROM products WHERE slug = ? AND id <> ?');
            for ($n = 2; ; $n++) {
                $chk->execute([$slug, $id]);
                if (!(int) $chk->fetchColumn()) break;
                $slug = "$base-$n";
            }
            $data = [$product['room_id'], $slug, $product['name'], $product['category'], $product['short_description'],
                     $product['base_price'], $product['image'], $product['is_active'], $product['is_featured']];
            if ($id) {
                $pdo->prepare('UPDATE products SET room_id=?, slug=?, name=?, category=?, short_description=?, base_price=?, image=?, is_active=?, is_featured=? WHERE id=?')
                    ->execute([...$data, $id]);
                $pid = $id;
            } else {
                $pdo->prepare('INSERT INTO products (room_id, slug, name, category, short_description, base_price, image, is_active, is_featured) VALUES (?,?,?,?,?,?,?,?,?)')
                    ->execute($data);
                $pid = (int) $pdo->lastInsertId();
            }
            $used = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE variant_id = ?');
            foreach ($remove as $vid) {
                $used->execute([$vid]);
                if ((int) $used->fetchColumn()) {
                    throw new RuntimeException('A variant that appears in orders cannot be removed. Set its stock to 0 instead.');
                }
                $pdo->prepare('DELETE FROM product_variants WHERE id = ? AND product_id = ?')->execute([$vid, $pid]);
            }
            foreach ($keep as $v) {
                $fields = [$v['finish_name'], $v['color_hex'], $v['price_delta'], $v['low_stock_threshold'], $v['is_default']];
                if ($v['id']) {
                    $pdo->prepare('UPDATE product_variants SET finish_name=?, color_hex=?, price_delta=?, low_stock_threshold=?, is_default=? WHERE id=? AND product_id=?')
                        ->execute([...$fields, $v['id'], $pid]);
                    // Only write stock if it was edited, so sales made while the form was open survive.
                    if ((string) $v['stock_qty'] !== $v['orig_stock']) {
                        $pdo->prepare('UPDATE product_variants SET stock_qty=? WHERE id=? AND product_id=?')
                            ->execute([$v['stock_qty'], $v['id'], $pid]);
                    }
                } else {
                    $pdo->prepare('INSERT INTO product_variants (finish_name, color_hex, price_delta, low_stock_threshold, is_default, product_id, stock_qty, sku) VALUES (?,?,?,?,?,?,?,?)')
                        ->execute([...$fields, $pid, $v['stock_qty'], 'NH-' . $pid . '-' . strtoupper(bin2hex(random_bytes(3)))]);
                }
            }
            $pdo->commit();
            flash('Product saved.');
            admin_redirect('products.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($newImage) {
                @unlink(IMG_DIR . $newImage);
                $product['image'] = $found['image'] ?? '';
            }
            if ($ex instanceof PDOException) {
                error_log($ex->getMessage());
                $errors[] = 'Database error while saving. See the PHP error log.';
            } else {
                $errors[] = $ex->getMessage();
            }
        }
    } elseif ($newImage) {
        @unlink(IMG_DIR . $newImage);
    }
    $variants = $rowsForForm;
}

if (!$variants) {
    $variants = [['id' => 0, 'finish_name' => '', 'color_hex' => '#c8b59a', 'price_delta' => 0, 'stock_qty' => 0, 'low_stock_threshold' => 5, 'is_default' => 1]];
}

function variant_row(string $i, array $v): void
{ ?>
  <tr data-variant-row>
    <td><input type="hidden" name="v[<?= $i ?>][id]" value="<?= (int) $v['id'] ?>">
        <input type="hidden" name="v[<?= $i ?>][orig_stock]" value="<?= e((string) ($v['orig_stock'] ?? $v['stock_qty'])) ?>">
        <input type="text" name="v[<?= $i ?>][finish_name]" value="<?= e((string) $v['finish_name']) ?>" maxlength="100" aria-label="Finish name"></td>
    <td><input type="color" name="v[<?= $i ?>][color_hex]" value="<?= e((string) $v['color_hex']) ?>" aria-label="Colour"></td>
    <td><input type="number" class="qty" step="0.01" name="v[<?= $i ?>][price_delta]" value="<?= e((string) ($v['price_delta'] ?? 0)) ?>" aria-label="Price adjustment"></td>
    <td><input type="number" class="qty" min="0" name="v[<?= $i ?>][stock_qty]" value="<?= (int) $v['stock_qty'] ?>" aria-label="Stock"></td>
    <td><input type="number" class="qty" min="0" name="v[<?= $i ?>][low_stock_threshold]" value="<?= (int) $v['low_stock_threshold'] ?>" aria-label="Low stock threshold"></td>
    <td><input type="radio" name="default" value="<?= $i ?>"<?= $v['is_default'] ? ' checked' : '' ?> aria-label="Default"></td>
    <td><input type="checkbox" name="v[<?= $i ?>][remove]" value="1" hidden>
        <button type="button" class="btn btn-sm btn-danger" data-remove-variant>Remove</button></td>
  </tr>
<?php }

$pageTitle = $id ? 'Edit product' : 'Add product';
$active = 'products';
require __DIR__ . '/_header.php';
foreach (array_unique($errors) as $err): ?>
  <p class="flash flash-error" role="alert"><?= e($err) ?></p>
<?php endforeach; ?>
<form method="post" enctype="multipart/form-data">
  <?= admin_csrf_field() ?>
  <section class="card form-grid">
    <label>Name<input type="text" name="name" required maxlength="150" value="<?= e((string) $product['name']) ?>"></label>
    <label>Slug <small class="muted">(blank = from name)</small><input type="text" name="slug" maxlength="80" value="<?= e((string) $product['slug']) ?>"></label>
    <label>Room<select name="room_id" required><option value="">Choose…</option>
      <?php foreach ($rooms as $r): ?><option value="<?= (int) $r['id'] ?>"<?= (int) $product['room_id'] === (int) $r['id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?>
    </select></label>
    <label>Category<input type="text" name="category" required maxlength="80" value="<?= e((string) $product['category']) ?>"></label>
    <label>Base price<input type="number" name="base_price" required min="0" step="0.01" value="<?= e((string) $product['base_price']) ?>"></label>
    <label>Image <small class="muted">(JPG, PNG, WebP, max 4 MB)</small><input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
    <label class="full">Short description<textarea name="short_description" rows="3" maxlength="255"><?= e((string) $product['short_description']) ?></textarea></label>
    <?php if ($src = admin_img((string) $product['image'], 'products')): ?><img class="preview" src="<?= e($src) ?>" alt="Current image"><?php endif; ?>
    <div class="full checks">
      <label><input type="checkbox" name="is_active"<?= $product['is_active'] ? ' checked' : '' ?>> Active</label>
      <label><input type="checkbox" name="is_featured"<?= $product['is_featured'] ? ' checked' : '' ?>> Featured</label>
    </div>
  </section>
  <section class="card">
    <div class="card-head"><h2>Variants</h2><button type="button" class="btn btn-sm" id="add-variant">+ Add variant</button></div>
    <div class="table-wrap"><table>
      <thead><tr><th>Finish</th><th>Colour</th><th>Price +/-</th><th>Stock</th><th>Low at</th><th>Default</th><th>Remove</th></tr></thead>
      <tbody id="variant-rows"><?php foreach (array_values($variants) as $i => $v) variant_row((string) $i, $v); ?></tbody>
    </table></div>
    <template id="variant-template"><?php variant_row('__i__', ['id' => 0, 'finish_name' => '', 'color_hex' => '#c8b59a', 'price_delta' => 0, 'stock_qty' => 0, 'low_stock_threshold' => 5, 'is_default' => 0]); ?></template>
  </section>
  <div class="inline"><button class="btn btn-accent">Save product</button><a href="products.php">Cancel</a></div>
</form>
<?php require __DIR__ . '/_footer.php';