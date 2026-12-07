<?php
declare(strict_types=1);

/**
 * NORDHAVEN - product.php?slug=sora-oak-desk
 *
 * Also serves a tiny JSON stock feed for the live indicators:
 *   product.php?slug=sora-oak-desk&stock=1
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$pdo  = db();
$slug = trim((string) ($_GET['slug'] ?? ''));

/* ---------------------------------------------------------------------
 * JSON stock feed (polled by the page every few seconds)
 * Uses the variant_stock_status view so the rules live in one place.
 * ------------------------------------------------------------------- */
if (isset($_GET['stock'])) {
    $stmt = $pdo->prepare(
        'SELECT s.variant_id, s.stock_qty, s.stock_status
           FROM variant_stock_status s
           JOIN products p ON p.id = s.product_id
          WHERE p.slug = :slug AND p.is_active = 1'
    );
    $stmt->execute([':slug' => $slug]);
    $rows = array_map(static fn(array $r): array => [
        'id'     => (int) $r['variant_id'],
        'qty'    => (int) $r['stock_qty'],
        'status' => (string) $r['stock_status'],
    ], $stmt->fetchAll());

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['variants' => $rows, 'ts' => time()]);
    exit;
}

/* ---------------------------------------------------------------------
 * Load product, dimensions and variants
 * ------------------------------------------------------------------- */
$stmt = $pdo->prepare(
    'SELECT p.id, p.slug, p.name, p.category, p.short_description, p.description,
            p.base_price, p.image, p.room_id,
            r.slug AS room_slug, r.name AS room_name,
            d.width_cm, d.depth_cm, d.height_cm, d.weight_kg, d.max_load_kg, d.material
       FROM products p
       JOIN rooms r ON r.id = p.room_id
       LEFT JOIN product_dimensions d ON d.product_id = p.id
      WHERE p.slug = :slug AND p.is_active = 1
      LIMIT 1'
);
$stmt->execute([':slug' => $slug]);
$product = $stmt->fetch();

if (!$product) {
    http_response_code(404);
    $pageTitle = 'Product not found';
    require __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container">'
       . '<h1>We couldn&rsquo;t find that product</h1>'
       . '<p style="margin: .8rem 0 1.5rem; color: var(--ink-soft);">It may have been removed or the link is incorrect.</p>'
       . '<a class="btn" href="' . e(url('index.php')) . '">Back to home</a>'
       . '</div></section>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$stmt = $pdo->prepare(
    'SELECT v.id, v.sku, v.finish_name, v.color_hex, v.price_delta, v.stock_qty, s.stock_status
       FROM product_variants v
       JOIN variant_stock_status s ON s.variant_id = v.id
      WHERE v.product_id = :pid
      ORDER BY v.is_default DESC, v.id'
);
$stmt->execute([':pid' => $product['id']]);
$variants = $stmt->fetchAll();
$selected = $variants[0] ?? null;   // default finish is listed first

/* More from the same room (same card + live badge as elsewhere) */
$stmt = $pdo->prepare(
    "SELECT p.id, p.slug, p.name, p.short_description, p.base_price, p.image,
            r.name                                   AS room_name,
            COUNT(v.id)                              AS finish_count,
            COALESCE(SUM(v.stock_qty), 0)            AS total_stock,
            COALESCE(MAX(v.low_stock_threshold), 0)  AS threshold,
            GROUP_CONCAT(v.color_hex ORDER BY v.is_default DESC, v.id SEPARATOR ',') AS swatches
       FROM products p
       JOIN rooms r ON r.id = p.room_id
       LEFT JOIN product_variants v ON v.product_id = p.id
      WHERE p.room_id = :rid AND p.id <> :pid AND p.is_active = 1
      GROUP BY p.id, p.slug, p.name, p.short_description, p.base_price, p.image, r.name
      ORDER BY p.is_featured DESC, p.id
      LIMIT 4"
);
$stmt->execute([':rid' => $product['room_id'], ':pid' => $product['id']]);
$related = $stmt->fetchAll();

/* ---------------------------------------------------------------------
 * Presentation helpers (local to this page)
 * ------------------------------------------------------------------- */
const STOCK_LABELS = [
    'in_stock'     => 'In Stock',
    'low_stock'    => 'Low Stock',
    'out_of_stock' => 'Out of Stock',
];
const STOCK_CLASS = [
    'in_stock'     => '',
    'low_stock'    => 'badge--low',
    'out_of_stock' => 'badge--out',
];

/** 72.0 -> "72", 11.5 -> "11.5" */
function fmt_num(float $n): string
{
    return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
}

function stock_note(string $status, int $qty): string
{
    return match ($status) {
        'low_stock'    => 'Only ' . $qty . ' left',
        'out_of_stock' => 'Currently unavailable',
        default        => 'Ready to ship',
    };
}

$img      = asset_url('img/' . $product['image']);
$tone     = $selected['color_hex'] ?? '#d9cdb8';
$hasSpecs = $product['width_cm'] !== null;
$basePrice = (float) $product['base_price'];

$pageTitle       = $product['name'];
$pageDescription = $product['short_description'];
$bodyClass       = 'page-product';

require __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="<?= e(url('assets/css/product.css')) ?>">

<div class="container">
  <nav class="crumbs" aria-label="Breadcrumb">
    <a href="<?= e(url('index.php')) ?>">Home</a><span>/</span>
    <a href="<?= e(url('room.php?slug=' . rawurlencode($product['room_slug']))) ?>"><?= e($product['room_name']) ?></a><span>/</span>
    <span aria-current="page"><?= e($product['name']) ?></span>
  </nav>

  <!-- ===================== PRODUCT ===================== -->
  <div class="pdp">
    <div class="pdp__media" id="pdp-media" style="--tone: <?= e($tone) ?>;">
      <?php if ($img): ?>
        <img src="<?= e($img) ?>" alt="<?= e($product['name']) ?>">
      <?php else: ?>
        <span class="pcard__placeholder"><?= e($product['name']) ?></span>
      <?php endif; ?>
    </div>

    <div class="pdp__info">
      <span class="pcard__room"><?= e($product['room_name']) ?> · <?= e($product['category']) ?></span>
      <h1><?= e($product['name']) ?></h1>
      <p class="pdp__lead"><?= e($product['short_description']) ?></p>

      <div class="pdp__price" id="pdp-price">
        <?= e(money($basePrice + (float) ($selected['price_delta'] ?? 0))) ?>
      </div>

      <?php if ($selected): ?>
      <!-- Add-to-bag is wired up in the next step (cart.php) -->
      <form id="bag-form" method="post" action="<?= e(url('cart.php')) ?>">
        <input type="hidden" name="action" value="add">

        <fieldset class="finish">
          <legend>Finish: <strong id="finish-name"><?= e($selected['finish_name']) ?></strong></legend>
          <div class="finish__swatches" role="radiogroup" aria-label="Finish">
            <?php foreach ($variants as $i => $v):
                $status = (string) $v['stock_status'];
                $outCls = $status === 'out_of_stock' ? ' is-out' : '';
            ?>
              <label class="finish__opt<?= $outCls ?>" title="<?= e($v['finish_name'] . ' · ' . STOCK_LABELS[$status]) ?>">
                <input type="radio" name="variant_id" value="<?= (int) $v['id'] ?>"
                       <?= $i === 0 ? 'checked' : '' ?>
                       data-name="<?= e($v['finish_name']) ?>"
                       data-sku="<?= e($v['sku']) ?>"
                       data-color="<?= e($v['color_hex']) ?>"
                       data-price="<?= e(number_format($basePrice + (float) $v['price_delta'], 2, '.', '')) ?>"
                       data-qty="<?= (int) $v['stock_qty'] ?>"
                       data-status="<?= e($status) ?>">
                <span class="finish__dot" style="background: <?= e($v['color_hex']) ?>;"></span>
                <span class="sr-only"><?= e($v['finish_name']) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </fieldset>

        <div class="stock" aria-live="polite">
          <span id="stock-badge" class="badge <?= e(STOCK_CLASS[$selected['stock_status']]) ?>"><?= e(STOCK_LABELS[$selected['stock_status']]) ?></span>
          <span id="stock-note"><?= e(stock_note((string) $selected['stock_status'], (int) $selected['stock_qty'])) ?></span>
        </div>

        <div class="buy-row">
          <div class="qty">
            <label for="qty">Qty</label>
            <input id="qty" name="qty" type="number" value="1" min="1"
                   max="<?= max(1, min(10, (int) $selected['stock_qty'])) ?>" inputmode="numeric">
          </div>
          <button class="btn pdp__cta" id="add-btn" type="submit"
                  <?= $selected['stock_status'] === 'out_of_stock' ? 'disabled' : '' ?>>
            <?= $selected['stock_status'] === 'out_of_stock' ? 'Out of stock' : 'Add to bag' ?>
          </button>
        </div>

        <p class="pdp__sku">Article no. <span id="pdp-sku"><?= e($selected['sku']) ?></span></p>
      </form>
      <?php else: ?>
        <p class="stock"><span class="badge badge--out">Out of Stock</span> <span>No finishes are available right now.</span></p>
      <?php endif; ?>

      <?php if (!empty($product['description'])): ?>
        <p class="pdp__desc"><?= e($product['description']) ?></p>
      <?php endif; ?>
    </div>
  </div>

  <!-- ===================== SPECIFICATIONS ===================== -->
  <?php if ($hasSpecs): ?>
  <section class="specs" aria-labelledby="specs-title">
    <div class="specs__head">
      <h2 id="specs-title">Dimensions &amp; specifications</h2>
      <div class="unit-toggle" role="group" aria-label="Units">
        <button type="button" data-unit="cm" aria-pressed="true">cm</button>
        <button type="button" data-unit="in" aria-pressed="false">inches</button>
      </div>
    </div>

    <table class="spec-table">
      <tbody>
        <tr><th scope="row">Width</th>   <td data-cm="<?= e($product['width_cm']) ?>"><?= e(fmt_num((float) $product['width_cm'])) ?> cm</td></tr>
        <tr><th scope="row">Depth</th>   <td data-cm="<?= e($product['depth_cm']) ?>"><?= e(fmt_num((float) $product['depth_cm'])) ?> cm</td></tr>
        <tr><th scope="row">Height</th>  <td data-cm="<?= e($product['height_cm']) ?>"><?= e(fmt_num((float) $product['height_cm'])) ?> cm</td></tr>
        <tr><th scope="row">Weight</th>  <td data-kg="<?= e($product['weight_kg']) ?>"><?= e(fmt_num((float) $product['weight_kg'])) ?> kg</td></tr>
        <tr><th scope="row">Max load</th><td data-kg="<?= e($product['max_load_kg']) ?>"><?= e(fmt_num((float) $product['max_load_kg'])) ?> kg</td></tr>
        <tr><th scope="row">Material</th><td><?= e($product['material']) ?></td></tr>
      </tbody>
    </table>
    <p class="specs__note">Switching to inches also shows weights in pounds.</p>
  </section>
  <?php endif; ?>

  <!-- ===================== MORE FROM THE ROOM ===================== -->
  <?php if ($related): ?>
  <section class="section related">
    <div class="section-head">
      <h2>More for your <?= e(strtolower($product['room_name'])) ?></h2>
      <a class="link-arrow" href="<?= e(url('room.php?slug=' . rawurlencode($product['room_slug']))) ?>">Shop the room</a>
    </div>
    <div class="product-grid">
      <?php foreach ($related as $p) { require __DIR__ . '/includes/product_card.php'; } ?>
    </div>
  </section>
  <?php endif; ?>
</div>

<script>
(function () {
  'use strict';

  var STATUS = {
    in_stock:     { label: 'In Stock',     cls: '' },
    low_stock:    { label: 'Low Stock',    cls: 'badge--low' },
    out_of_stock: { label: 'Out of Stock', cls: 'badge--out' }
  };

  /* ---------- Finish swatches + live stock ---------- */
  var form = document.getElementById('bag-form');
  if (form) {
    var radios   = form.querySelectorAll('input[name="variant_id"]');
    var badge    = document.getElementById('stock-badge');
    var note     = document.getElementById('stock-note');
    var price    = document.getElementById('pdp-price');
    var fname    = document.getElementById('finish-name');
    var sku      = document.getElementById('pdp-sku');
    var qty      = document.getElementById('qty');
    var btn      = document.getElementById('add-btn');
    var media    = document.getElementById('pdp-media');

    function money(n) {
      var parts = Number(n).toFixed(2).split('.');
      return '$' + parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '.' + parts[1];
    }

    function noteFor(status, q) {
      if (status === 'low_stock')    return 'Only ' + q + ' left';
      if (status === 'out_of_stock') return 'Currently unavailable';
      return 'Ready to ship';
    }

    function render() {
      var r = form.querySelector('input[name="variant_id"]:checked');
      if (!r) return;
      var status = r.dataset.status;
      var q = parseInt(r.dataset.qty, 10) || 0;
      var s = STATUS[status] || STATUS.out_of_stock;

      badge.className = 'badge ' + s.cls;
      badge.textContent = s.label;
      note.textContent = noteFor(status, q);
      price.textContent = money(r.dataset.price);
      fname.textContent = r.dataset.name;
      sku.textContent = r.dataset.sku;
      media.style.setProperty('--tone', r.dataset.color);

      var out = status === 'out_of_stock';
      btn.disabled = out;
      btn.textContent = out ? 'Out of stock' : 'Add to bag';
      qty.max = Math.max(1, Math.min(10, q));
      if (parseInt(qty.value, 10) > parseInt(qty.max, 10)) qty.value = qty.max;
    }

    radios.forEach(function (r) { r.addEventListener('change', render); });

    /* Poll the stock feed so badges stay current without a reload */
    var feed = <?= json_encode(url('product.php?slug=' . rawurlencode($product['slug']) . '&stock=1')) ?>;

    function refreshStock() {
      if (document.hidden) return;
      fetch(feed, { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
        .then(function (res) { return res.ok ? res.json() : null; })
        .then(function (data) {
          if (!data || !data.variants) return;
          data.variants.forEach(function (v) {
            var r = form.querySelector('input[name="variant_id"][value="' + v.id + '"]');
            if (!r) return;
            r.dataset.qty = v.qty;
            r.dataset.status = v.status;
            var label = r.closest('.finish__opt');
            if (label) {
              label.classList.toggle('is-out', v.status === 'out_of_stock');
              label.title = r.dataset.name + ' \u00b7 ' + (STATUS[v.status] || STATUS.out_of_stock).label;
            }
          });
          render();
        })
        .catch(function () { /* offline: keep what we have */ });
    }
    setInterval(refreshStock, 15000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) refreshStock(); });
    render();
  }

  /* ---------- cm / inches toggle ---------- */
  var buttons = document.querySelectorAll('.unit-toggle [data-unit]');
  if (buttons.length) {
    var lenCells = document.querySelectorAll('.spec-table [data-cm]');
    var wtCells  = document.querySelectorAll('.spec-table [data-kg]');

    function fmt(n) { return String(Number(n.toFixed(1))); }

    function setUnit(unit) {
      lenCells.forEach(function (td) {
        var cm = parseFloat(td.dataset.cm);
        td.textContent = unit === 'in' ? fmt(cm / 2.54) + ' in' : fmt(cm) + ' cm';
      });
      wtCells.forEach(function (td) {
        var kg = parseFloat(td.dataset.kg);
        td.textContent = unit === 'in' ? fmt(kg * 2.20462) + ' lb' : fmt(kg) + ' kg';
      });
      buttons.forEach(function (b) {
        b.setAttribute('aria-pressed', b.dataset.unit === unit ? 'true' : 'false');
      });
      try { localStorage.setItem('nordhaven_unit', unit); } catch (e) {}
    }

    buttons.forEach(function (b) {
      b.addEventListener('click', function () { setUnit(b.dataset.unit); });
    });

    var saved = null;
    try { saved = localStorage.getItem('nordhaven_unit'); } catch (e) {}
    if (saved === 'in') setUnit('in');
  }
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
