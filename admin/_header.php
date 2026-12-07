<?php
declare(strict_types=1);
/** @var string $pageTitle  @var string $active */
$nav = ['index' => 'Overview', 'products' => 'Products', 'rooms' => 'Rooms', 'orders' => 'Orders'];
$messages = $_SESSION['admin_flash'] ?? [];
unset($_SESSION['admin_flash']);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title><?= e($pageTitle) ?> · NORDHAVEN Admin</title>
  <link rel="stylesheet" href="../assets/css/admin.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/admin.css') ?>">
  <script src="../assets/js/admin.js" defer></script>
</head>
<body>
<div class="layout">
  <aside class="sidebar">
    <a class="brand" href="index.php">NORDHAVEN <span>Admin</span></a>
    <nav>
      <?php foreach ($nav as $key => $label): ?>
        <a href="<?= $key ?>.php"<?= $active === $key ? ' class="is-active" aria-current="page"' : '' ?>><?= $label ?></a>
      <?php endforeach; ?>
    </nav>
    <a class="back" href="../index.php">← Back to Storefront</a>
  </aside>
  <main class="content">
    <header class="page-head">
      <h1><?= e($pageTitle) ?></h1>
      <p class="muted">Signed in as <?= e((string) ($adminUser['name'] ?? $adminUser['email'] ?? 'admin')) ?></p>
    </header>
    <?php foreach ($messages as [$type, $text]): ?>
      <p class="flash flash-<?= e($type) ?>" role="status"><?= e($text) ?></p>
    <?php endforeach; ?>
