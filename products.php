<?php
declare(strict_types=1);

/**
 * NORDHAVEN - products.php
 * All products, with optional filters:
 *   ?room=bedroom  &category=Chairs  &q=oak  &sort=price_asc
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$pdo = db();

/* ---------- Filter options ---------- */
$rooms = $pdo->query('SELECT slug, name FROM rooms ORDER BY sort_order')->fetchAll();
$roomSlugs = array_column($rooms, 'slug');

$categories = $pdo->query(
    'SELECT DISTINCT category FROM products WHERE is_active = 1 ORDER BY category'
)->fetchAll(PDO::FETCH_COLUMN);

$sortOptions = [
    'featured'   => ['label' => 'Featured',           'sql' => 'p.is_featured DESC, p.id'],
    'price_asc'  => ['label' => 'Price: low to high', 'sql' => 'p.base_price ASC, p.id'],
    'price_desc' => ['label' => 'Price: high to low', 'sql' => 'p.base_price DESC, p.id'],
    'name'       => ['label' => 'Name A–Z',           'sql' => 'p.name ASC'],
];

/* ---------- Read + validate the request ---------- */
$roomSlug = (string) ($_GET['room'] ?? '');
if (!in_array($roomSlug, $roomSlugs, true)) {
    $roomSlug = '';
}

$category = (string) ($_GET['category'] ?? '');
if (!in_array($category, $categories, true)) {
    $category = '';
}

$sort = (string) ($_GET['sort'] ?? 'featured');
if (!isset($sortOptions[$sort])) {
    $sort = 'featured';
}

$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);

/* ---------- Query ---------- */
$where  = ['p.is_active = 1'];
$params = [];

if ($roomSlug !== '') {
    $where[] = 'r.slug = :room';
    $params[':room'] = $roomSlug;
}
if ($category !== '') {
    $where[] = 'p.category = :cat';
    $params[':cat'] = $category;
}
if ($q !== '') {
    // escape LIKE wildcards in the visitor's text
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(p.name LIKE :q1 OR p.short_description LIKE :q2 OR p.category LIKE :q3)';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
}

$sql = "SELECT p.id, p.slug, p.name, p.short_description, p.base_price, p.image,
               r.name                                   AS room_name,
               COUNT(v.id)                              AS finish_count,
               COALESCE(SUM(v.stock_qty), 0)            AS total_stock,
               COALESCE(MAX(v.low_stock_threshold), 0)  AS threshold,
               GROUP_CONCAT(v.color_hex ORDER BY v.is_default DESC, v.id SEPARATOR ',') AS swatches
          FROM products p
          JOIN rooms r ON r.id = p.room_id
          LEFT JOIN product_variants v ON v.product_id = p.id
         WHERE " . implode(' AND ', $where) . "
         GROUP BY p.id, p.slug, p.name, p.short_description, p.base_price, p.image, r.name
         ORDER BY " . $sortOptions[$sort]['sql'];

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

/** Build a products.php URL keeping current filters, with overrides. */
$listUrl = static function (array $override = []) use ($roomSlug, $category, $sort, $q): string {
    $query = array_merge(['room' => $roomSlug, 'category' => $category, 'q' => $q, 'sort' => $sort], $override);
    foreach (['room', 'category', 'q'] as $k) {
        if ($query[$k] === '') unset($query[$k]);
    }
    if ($query['sort'] === 'featured') unset($query['sort']);
    return url('products.php' . ($query ? '?' . http_build_query($query) : ''));
};

$hasFilters = ($roomSlug !== '' || $category !== '' || $q !== '');

$pageTitle       = 'All products';
$pageDescription = 'Browse every NORDHAVEN piece: sofas, beds, desks, tables, chairs and storage.';
$bodyClass       = 'page-products';

require __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="<?= e(url('assets/css/product.css')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/bag.css')) ?>">

<section class="room-hero">
  <div class="container room-hero__inner">
    <nav class="crumbs" aria-label="Breadcrumb">
      <a href="<?= e(url('index.php')) ?>">Home</a><span>/</span><span aria-current="page">All products</span>
    </nav>
    <h1>All products</h1>
    <p>Everything we make, with live availability.</p>

    <form class="search" method="get" action="<?= e(url('products.php')) ?>" role="search">
      <?php if ($roomSlug !== ''): ?><input type="hidden" name="room" value="<?= e($roomSlug) ?>"><?php endif; ?>
      <?php if ($category !== ''): ?><input type="hidden" name="category" value="<?= e($category) ?>"><?php endif; ?>
      <?php if ($sort !== 'featured'): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php endif; ?>
      <label class="sr-only" for="q">Search products</label>
      <input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Search oak, shelf, chair…" maxlength="60">
      <button class="btn" type="submit">Search</button>
    </form>
  </div>
</section>

<section class="section">
  <div class="container">

    <div class="filter-block">
      <span class="filter-label">Room</span>
      <div class="chips">
        <a class="chip<?= $roomSlug === '' ? ' is-active' : '' ?>" href="<?= e($listUrl(['room' => ''])) ?>">All rooms</a>
        <?php foreach ($rooms as $r): ?>
          <a class="chip<?= $roomSlug === $r['slug'] ? ' is-active' : '' ?>" href="<?= e($listUrl(['room' => $r['slug']])) ?>"><?= e($r['name']) ?></a>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="toolbar">
      <div class="filter-block" style="margin: 0;">
        <span class="filter-label">Type</span>
        <div class="chips">
          <a class="chip<?= $category === '' ? ' is-active' : '' ?>" href="<?= e($listUrl(['category' => ''])) ?>">All</a>
          <?php foreach ($categories as $c): ?>
            <a class="chip<?= $category === $c ? ' is-active' : '' ?>" href="<?= e($listUrl(['category' => $c])) ?>"><?= e($c) ?></a>
          <?php endforeach; ?>
        </div>
      </div>

      <form class="sort" method="get" action="<?= e(url('products.php')) ?>">
        <?php if ($roomSlug !== ''): ?><input type="hidden" name="room" value="<?= e($roomSlug) ?>"><?php endif; ?>
        <?php if ($category !== ''): ?><input type="hidden" name="category" value="<?= e($category) ?>"><?php endif; ?>
        <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
        <label for="sort">Sort by</label>
        <select id="sort" name="sort" onchange="this.form.submit()">
          <?php foreach ($sortOptions as $key => $opt): ?>
            <option value="<?= e($key) ?>"<?= $key === $sort ? ' selected' : '' ?>><?= e($opt['label']) ?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn--ghost" type="submit">Apply</button></noscript>
      </form>
    </div>

    <p class="result-count">
      <?= count($products) ?> product<?= count($products) === 1 ? '' : 's' ?>
      <?php if ($hasFilters): ?> · <a class="link-arrow" href="<?= e(url('products.php')) ?>">Clear all filters</a><?php endif; ?>
    </p>

    <?php if (!$products): ?>
      <div class="empty">
        <h2>No products found</h2>
        <p>Try a different search or remove a filter.</p>
        <a class="btn btn--ghost" href="<?= e(url('products.php')) ?>">Show everything</a>
      </div>
    <?php else: ?>
      <div class="product-grid">
        <?php foreach ($products as $p) { require __DIR__ . '/includes/product_card.php'; } ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
