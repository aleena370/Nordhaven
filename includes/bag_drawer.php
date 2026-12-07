<?php
declare(strict_types=1);
/**
 * NORDHAVEN - includes/bag_drawer.php
 * Slide-out shopping bag. Include once, just before </body> (see footer.php):
 *     <?php require __DIR__ . '/bag_drawer.php'; ?>
 * The drawer is filled by assets/js/bag.js from cart.php?json=1.
 * Requires the helpers from includes/header.php (e(), url()).
 */

require_once __DIR__ . '/cart_functions.php';
?>
<link rel="stylesheet" href="<?= e(url('assets/css/bag.css')) ?>">

<div class="bag-overlay" id="bag-overlay" data-bag-close hidden></div>

<aside class="bag-drawer" id="bag-drawer" hidden aria-hidden="true" role="dialog" aria-modal="true"
       aria-labelledby="bag-title" tabindex="-1"
       data-endpoint="<?= e(url('cart.php')) ?>"
       data-csrf="<?= e(csrf_token()) ?>">
  <div class="bag-drawer__head">
    <h2 id="bag-title">Your bag <span id="bag-title-count"></span></h2>
    <button type="button" class="bag-close" data-bag-close aria-label="Close bag">&times;</button>
  </div>

  <p class="bag-notice" id="bag-notice" role="status" hidden></p>

  <div class="bag-drawer__body" id="bag-body"></div>
  <div class="bag-drawer__foot" id="bag-foot" hidden></div>
</aside>

<script src="<?= e(url('assets/js/bag.js')) ?>" defer></script>
