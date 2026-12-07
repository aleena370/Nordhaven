<?php
declare(strict_types=1);

/**
 * NORDHAVEN - includes/header.php
 *
 * Expected (optional) variables set by the page BEFORE including this file:
 *   $pageTitle        string  e.g. 'Living Room'  (home page can leave it unset)
 *   $pageDescription  string  meta description
 *   $bodyClass        string  extra class on <body>
 *
 * Include this before any output: it starts the session.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

/* ---------------------------------------------------------------------
 * Data for the navigation
 * ------------------------------------------------------------------- */
try {
    $navRooms = db()->query('SELECT slug, name FROM rooms ORDER BY sort_order')->fetchAll();
} catch (PDOException $e) {
    error_log('[NORDHAVEN] nav query failed: ' . $e->getMessage());
    $navRooms = [];
}

$fullTitle = isset($pageTitle) && $pageTitle !== ''
    ? $pageTitle . ' | NORDHAVEN'
    : 'NORDHAVEN | Modern Nordic Furniture';
$metaDescription = $pageDescription ?? 'NORDHAVEN: calm, honest, well-made furniture for every room of your home.';
$bagCount = cart_count();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($fullTitle) ?></title>
  <meta name="description" content="<?= e($metaDescription) ?>">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/auth.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/animations.css')) ?>">
</head>
<body class="<?= e($bodyClass ?? '') ?>">

  <div class="announce">
    Free delivery on orders over $500 &nbsp;·&nbsp; 30-day returns
  </div>

  <header class="site-header">
    <div class="container header-inner">
      <button class="nav-toggle" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="main-nav">
        <span></span><span></span><span></span>
      </button>

      <a class="logo" href="<?= e(url('index.php')) ?>" aria-label="NORDHAVEN home">NORDHAVEN</a>

      <nav class="main-nav" id="main-nav" aria-label="Main">
        <ul>
          <?php foreach ($navRooms as $r): ?>
            <li><a href="<?= e(url('room.php?slug=' . rawurlencode($r['slug']))) ?>"><?= e($r['name']) ?></a></li>
          <?php endforeach; ?>
          <li><a href="<?= e(url('products.php')) ?>">All products</a></li>
        </ul>
      </nav>
       
      <div class="account-nav">
  <?php $authUser = current_user(); ?>
  <?php if ($authUser): ?>
    <span class="account-name" title="<?= e($authUser['email']) ?>"><?= e($authUser['name']) ?></span>
    <?php if (($authUser['role'] ?? '') === 'admin'): ?>
      <a href="<?= e(url('admin/index.php')) ?>">Admin</a>
    <?php endif; ?>
    <form class="account-logout" method="post" action="<?= e(url('logout.php')) ?>">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <button type="submit" class="nav-link-btn">Logout</button>
    </form>
  <?php else: ?>
    <a href="<?= e(url('login.php')) ?>">Login</a>
  <?php endif; ?>
</div>

      <a class="bag-btn" href="<?= e(url('cart.php')) ?>" id="bag-toggle" aria-label="Shopping bag, <?= $bagCount ?> items">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M5 8h14l-1 12H6L5 8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>
        </svg>
        <span class="bag-count<?= $bagCount === 0 ? ' is-empty' : '' ?>" id="bag-count"><?= $bagCount ?></span>
      </a>
    </div>
  </header>

  <main id="main">
