<?php
declare(strict_types=1);
/**
 * NORDHAVEN - includes/product_card.php
 * Renders one product card. Include inside a loop with $p set to a row that has:
 *   slug, name, short_description, base_price, image, room_name,
 *   finish_count, total_stock, threshold, swatches (comma-separated hex list)
 * Requires the helpers from includes/header.php.
 */

$status  = stock_status((int) $p['total_stock'], (int) $p['threshold']);
$colors  = !empty($p['swatches']) ? explode(',', (string) $p['swatches']) : [];
$img     = asset_url('img/' . $p['image']);
$tone    = $colors[0] ?? '#d9cdb8';
$moreCnt = max(0, count($colors) - 4);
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
