<?php

declare(strict_types=1);

/**
 * NORDHAVEN - index.php (homepage)
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$pdo = db();

/* ---------------------------------------------------------------------
 * Rooms for the "Shop the Room" cards (with product count + lowest price)
 * ------------------------------------------------------------------- */
$rooms = $pdo->query(
  'SELECT r.id, r.slug, r.name, r.tagline, r.hero_image,
            COUNT(p.id)        AS product_count,
            MIN(p.base_price)  AS from_price
       FROM rooms r
       LEFT JOIN products p ON p.room_id = r.id AND p.is_active = 1
      GROUP BY r.id, r.slug, r.name, r.tagline, r.hero_image, r.sort_order
      ORDER BY r.sort_order'
)->fetchAll();

/* ---------------------------------------------------------------------
 * Featured products with live stock totals and swatch colours.
 * Stock is summed across all finishes (variants) of each product.
 * ------------------------------------------------------------------- */
$products = $pdo->query(
  "SELECT p.id, p.slug, p.name, p.short_description, p.base_price, p.image,
            r.name                                   AS room_name,
            COUNT(v.id)                              AS finish_count,
            COALESCE(SUM(v.stock_qty), 0)            AS total_stock,
            COALESCE(MAX(v.low_stock_threshold), 0)  AS threshold,
            GROUP_CONCAT(v.color_hex ORDER BY v.is_default DESC, v.id SEPARATOR ',') AS swatches
       FROM products p
       JOIN rooms r              ON r.id = p.room_id
       LEFT JOIN product_variants v ON v.product_id = p.id
      WHERE p.is_active = 1
      GROUP BY p.id, p.slug, p.name, p.short_description, p.base_price, p.image, r.name
      ORDER BY p.is_featured DESC, p.id
      LIMIT 8"
)->fetchAll();

/* Fallback colours for room cards until real photos are added in assets/img/rooms/ */
$roomTones = [
  'living-room' => ['#d9cdb8', '#a99673'],
  'bedroom'     => ['#cfd6d3', '#8a9a98'],
  'workspace'   => ['#d8c3a0', '#9c7f56'],
  'dining'      => ['#c9b7a2', '#8b6f55'],
];

$pageTitle       = null; // use the default homepage title
$pageDescription = 'Calm, honest, well-made furniture for every room. Shop by room: living room, bedroom, workspace and dining.';
$bodyClass       = 'page-home';

require __DIR__ . '/includes/header.php';
?>

<!-- ===================== HERO ===================== -->
<section class="hero">
  <div class="container hero-inner">
    <span class="eyebrow">New season · Nordic living</span>
    <h1>Furniture that makes a house feel like home.</h1>
    <p>Simple shapes, honest materials and flat-pack convenience. Start with the room you want to change and we'll show you everything that belongs in it.</p>
    <div class="hero-actions">
      <a class="btn" href="#shop-the-room">Shop the room</a>
      <a class="btn btn--ghost" href="<?= e(url('products.php')) ?>">Browse all products</a>
    </div>
  </div>
</section>

<!-- ===================== SHOP THE ROOM ===================== -->
<section class="section" id="shop-the-room">
  <div class="container">
    <div class="section-head">
      <div>
        <h2>Shop the room</h2>
        <p>Start with a space. Every piece is picked to work together.</p>
      </div>
    </div>

    <div class="room-grid">
      <?php foreach ($rooms as $room):
        $tone = $roomTones[$room['slug']] ?? ['#d9cdb8', '#a99673'];
        $img  = asset_url('img/' . $room['hero_image']);
        if ($img) {
          $diskPath = __DIR__ . '/assets/img/' . $room['hero_image'];
          $ver = is_file($diskPath) ? (string) filemtime($diskPath) : '1';
          $img .= (str_contains($img, '?') ? '&' : '?') . 'v=' . rawurlencode($ver);
        }
      ?>
        <a class="room-card"
          href="<?= e(url('room.php?slug=' . rawurlencode($room['slug']))) ?>"
          style="--a: <?= e($tone[0]) ?>; --b: <?= e($tone[1]) ?>;">
          <?php if ($img): ?>
            <img class="room-card__img" src="<?= e($img) ?>" alt="" loading="lazy">
          <?php endif; ?>
          <div class="room-card__body">
            <div class="room-card__meta">
              <?= (int) $room['product_count'] ?> products
              <?php if ($room['from_price'] !== null): ?> · from <?= e(money($room['from_price'])) ?><?php endif; ?>
            </div>
            <h3><?= e($room['name']) ?></h3>
            <p><?= e($room['tagline']) ?></p>
            <span class="room-card__cta">Shop the room <span aria-hidden="true">&rarr;</span></span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ===================== FEATURED PRODUCTS ===================== -->
<section class="section" style="padding-top: 0;">
  <div class="container">
    <div class="section-head">
      <div>
        <h2>Popular right now</h2>
        <p>Live availability, updated with every order.</p>
      </div>
      <a class="link-arrow" href="<?= e(url('products.php')) ?>">See all products</a>
    </div>

    <div class="product-grid">
      <?php foreach ($products as $p):
        $status   = stock_status((int) $p['total_stock'], (int) $p['threshold']);
        $colors   = $p['swatches'] !== null && $p['swatches'] !== '' ? explode(',', $p['swatches']) : [];
        $img      = asset_url('img/' . $p['image']);
        $tone     = $colors[0] ?? '#d9cdb8';
        $moreCnt  = max(0, count($colors) - 4);
      ?>
        <a class="pcard" href="<?= e(url('product.php?slug=' . rawurlencode($p['slug']))) ?>">
          <div class="pcard__media" style="--tone: <?= e($tone) ?>;">
            <?php if ($img): ?>
              <img src="<?= e($img) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
            <?php else: ?>
              <span class="pcard__placeholder"><?= e($p['name']) ?></span>
            <?php endif; ?>
            <span class="badge badge--<?= e($status['key']) ?> pcard__badge"><?= e($status['label']) ?></span>
          </div>

          <div class="pcard__body">
            <span class="pcard__room"><?= e($p['room_name']) ?></span>
            <h3 class="pcard__name"><?= e($p['name']) ?></h3>
            <p class="pcard__desc"><?= e($p['short_description']) ?></p>

            <?php if ($colors): ?>
              <div class="swatches" aria-label="<?= (int) $p['finish_count'] ?> finishes available">
                <?php foreach (array_slice($colors, 0, 4) as $hex): ?>
                  <span class="swatch" style="background: <?= e($hex) ?>;"></span>
                <?php endforeach; ?>
                <?php if ($moreCnt > 0): ?><span class="swatches__more">+<?= $moreCnt ?></span><?php endif; ?>
              </div>
            <?php endif; ?>

            <div class="pcard__price"><?= e(money($p['base_price'])) ?></div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ===================== VALUES STRIP ===================== -->
<section class="values">
  <div class="container values-grid">
    <div class="value">
      <h3>Free delivery over $500</h3>
      <p>Flat-pack to your door, with assembly guides included.</p>
    </div>
    <div class="value">
      <h3>30-day returns</h3>
      <p>Not quite right? Send it back, no fuss.</p>
    </div>
    <div class="value">
      <h3>Honest materials</h3>
      <p>Solid oak, ash, beech and recycled fabrics.</p>
    </div>
    <div class="value">
      <h3>Built to last</h3>
      <p>Every piece is tested for load and everyday use.</p>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>