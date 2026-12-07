<?php
declare(strict_types=1);
/**
 * NORDHAVEN - includes/footer.php
 * Closes <main> opened in header.php. Uses $navRooms from the header.
 */
?>
  </main>

  <footer class="site-footer">
    <div class="container footer-grid">
      <div class="footer-brand">
        <a class="logo logo--light" href="<?= e(url('index.php')) ?>">NORDHAVEN</a>
        <p>Calm, honest, well-made furniture for every room of your home.</p>
      </div>

      <div>
        <h3>Shop by room</h3>
        <ul>
          <?php foreach (($navRooms ?? []) as $r): ?>
            <li><a href="<?= e(url('room.php?slug=' . rawurlencode($r['slug']))) ?>"><?= e($r['name']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>

      <div>
        <h3>Help</h3>
        <ul>
          <li><a href="#">Delivery &amp; returns</a></li>
          <li><a href="#">Assembly guides</a></li>
          <li><a href="#">Care instructions</a></li>
          <li><a href="#">Contact us</a></li>
        </ul>
      </div>

      <div>
        <h3>NORDHAVEN</h3>
        <ul>
          <li><a href="#">Our materials</a></li>
          <li><a href="#">Sustainability</a></li>
          <li><a href="#">About us</a></li>
        </ul>
      </div>
    </div>

    <div class="container footer-bottom">
      <span>&copy; <?= date('Y') ?> NORDHAVEN All rights reserved.</span>
    </div>
  </footer>

  <script>
    // Mobile menu toggle
    (function () {
      var toggle = document.querySelector('.nav-toggle');
      var nav = document.getElementById('main-nav');
      if (!toggle || !nav) return;
      toggle.addEventListener('click', function () {
        var open = nav.classList.toggle('is-open');
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    })();
    
  </script>
   <?php require __DIR__ . '/bag_drawer.php'; ?>
   <script src="<?= e(url('assets/js/animations.js')) ?>" defer></script>
</body>
</html>
