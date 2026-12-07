<?php
declare(strict_types=1);

/**
 * NORDHAVEN - room.php?slug=living-room[&category=Chairs][&sort=price_asc]
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$pdo  = db();
$slug = trim((string) ($_GET['slug'] ?? ''));

$stmt = $pdo->prepare('SELECT id, slug, name, tagline, hero_image FROM rooms WHERE slug = :slug LIMIT 1');
$stmt->execute([':slug' => $slug]);
$room = $stmt->fetch();

if (!$room) {
    http_response_code(404);
    $pageTitle = 'Room not found';
    require __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container empty">'
       . '<h1>We couldn&rsquo;t find that room</h1>'
       . '<p>Try one of the rooms in the menu above.</p>'
       . '<a class="btn" href="' . e(url('index.php')) . '">Back to home</a>'
       . '</div></section>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

/* ---------- Filters (validated against whitelists) ---------- */
$catStmt = $pdo->prepare('SELECT DISTINCT category FROM products WHERE room_id = :rid AND is_active = 1 ORDER BY category');
$catStmt->execute([':rid' => $room['id']]);
$categories = $catStmt->fetchAll(PDO::FETCH_COLUMN);

$category = (string) ($_GET['category'] ?? '');
if (!in_array($category, $categories, true)) {
    $category = '';
}

$sortOptions = [
    'featured'   => ['label' => 'Featured',           'sql' => 'p.is_featured DESC, p.id'],
    'price_asc'  => ['label' => 'Price: low to high', 'sql' => 'p.base_price ASC, p.id'],
    'price_desc' => ['label' => 'Price: high to low', 'sql' => 'p.base_price DESC, p.id'],
    'name'       => ['label' => 'Name A–Z',           'sql' => 'p.name ASC'],
];
$sort = (string) ($_GET['sort'] ?? 'featured');
if (!isset($sortOptions[$sort])) {
    $sort = 'featured';
}

/* ---------- Products with live stock totals ---------- */
$sql = "SELECT p.id, p.slug, p.name, p.short_description, p.base_price, p.image,
               r.name                                   AS room_name,
               COUNT(v.id)                              AS finish_count,
               COALESCE(SUM(v.stock_qty), 0)            AS total_stock,
               COALESCE(MAX(v.low_stock_threshold), 0)  AS threshold,
               GROUP_CONCAT(v.color_hex ORDER BY v.is_default DESC, v.id SEPARATOR ',') AS swatches
          FROM products p
          JOIN rooms r ON r.id = p.room_id
          LEFT JOIN product_variants v ON v.product_id = p.id
         WHERE p.room_id = :rid AND p.is_active = 1"
     . ($category !== '' ? ' AND p.category = :cat' : '')
     . " GROUP BY p.id, p.slug, p.name, p.short_description, p.base_price, p.image, r.name
         ORDER BY " . $sortOptions[$sort]['sql'];

$params = [':rid' => $room['id']];
if ($category !== '') {
    $params[':cat'] = $category;
}
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

$allRooms = $pdo->query('SELECT slug, name FROM rooms ORDER BY sort_order')->fetchAll();

/** Build a room.php URL keeping the current room, with overrides. */
$roomUrl = static function (array $override = []) use ($room, $category, $sort): string {
    $q = array_merge(['slug' => $room['slug'], 'category' => $category, 'sort' => $sort], $override);
    if ($q['category'] === '')       unset($q['category']);
    if ($q['sort'] === 'featured')   unset($q['sort']);
    return url('room.php?' . http_build_query($q));
};

$pageTitle       = $room['name'];
$pageDescription = $room['tagline'] . ' Shop furniture for your ' . strtolower($room['name']) . ' at NORDHAVEN.';
$bodyClass       = 'page-room';

require __DIR__ . '/includes/header.php';

$heroImg = asset_url('img/' . $room['hero_image']);
if ($heroImg) {
    $diskPath = __DIR__ . '/assets/img/' . $room['hero_image'];
    $ver = is_file($diskPath) ? (string) filemtime($diskPath) : '1';
    $heroImg .= (str_contains($heroImg, '?') ? '&' : '?') . 'v=' . rawurlencode($ver);
}
?>
<link rel="stylesheet" href="<?= e(url('assets/css/product.css')) ?>">

<section class="room-hero">
  <div class="container room-hero__inner<?= $heroImg ? ' has-img' : '' ?>">
    <div>
      <nav class="crumbs" aria-label="Breadcrumb">
        <a href="<?= e(url('index.php')) ?>">Home</a><span>/</span><span aria-current="page"><?= e($room['name']) ?></span>
      </nav>
      <h1><?= e($room['name']) ?></h1>
      <p><?= e($room['tagline']) ?></p>

      <div class="chips" aria-label="Other rooms">
        <?php foreach ($allRooms as $r): ?>
          <a class="chip<?= $r['slug'] === $room['slug'] ? ' is-active' : '' ?>"
             href="<?= e(url('room.php?slug=' . rawurlencode($r['slug']))) ?>"><?= e($r['name']) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php if ($heroImg): ?>
      <img class="room-hero__img" src="<?= e($heroImg) ?>" alt="">
    <?php endif; ?>
  </div>
</section>

<section class="section">
  <div class="container">

    <div class="toolbar">
      <div class="chips" aria-label="Filter by category">
        <a class="chip<?= $category === '' ? ' is-active' : '' ?>" href="<?= e($roomUrl(['category' => ''])) ?>">All</a>
        <?php foreach ($categories as $c): ?>
          <a class="chip<?= $category === $c ? ' is-active' : '' ?>" href="<?= e($roomUrl(['category' => $c])) ?>"><?= e($c) ?></a>
        <?php endforeach; ?>
      </div>

      <form class="sort" method="get" action="<?= e(url('room.php')) ?>">
        <input type="hidden" name="slug" value="<?= e($room['slug']) ?>">
        <?php if ($category !== ''): ?><input type="hidden" name="category" value="<?= e($category) ?>"><?php endif; ?>
        <label for="sort">Sort by</label>
        <select id="sort" name="sort" onchange="this.form.submit()">
          <?php foreach ($sortOptions as $key => $opt): ?>
            <option value="<?= e($key) ?>"<?= $key === $sort ? ' selected' : '' ?>><?= e($opt['label']) ?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn--ghost" type="submit">Apply</button></noscript>
      </form>
    </div>

    <p class="result-count"><?= count($products) ?> product<?= count($products) === 1 ? '' : 's' ?></p>

    <?php if (!$products): ?>
      <div class="empty">
        <h2>Nothing here yet</h2>
        <p>No products match this filter.</p>
        <a class="btn btn--ghost" href="<?= e($roomUrl(['category' => ''])) ?>">Clear filter</a>
      </div>
    <?php else: ?>
      <div class="product-grid">
        <?php foreach ($products as $p) { require __DIR__ . '/includes/product_card.php'; } ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
