<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) post_str('id');
    $name = post_str('name');
    $tagline = post_str('tagline');
    $sort = filter_var(post_str('sort_order'), FILTER_VALIDATE_INT);
    $st = $pdo->prepare('SELECT slug, hero_image FROM rooms WHERE id = ?');
    $st->execute([$id]);
    $room = $st->fetch(PDO::FETCH_ASSOC);
    if (!$room || $name === '' || $sort === false) {
        flash('Name and a whole-number sort order are required.', 'error');
    } else {
        $new = null;
        try {
            $new = upload_image('hero', 'rooms', (string) $room['slug']);
            $pdo->prepare('UPDATE rooms SET name = ?, tagline = ?, sort_order = ?, hero_image = ? WHERE id = ?')
                ->execute([$name, $tagline, $sort, $new ?? $room['hero_image'], $id]);
            flash("Saved $name.");
        } catch (PDOException $ex) {
            if ($new) @unlink(IMG_DIR . $new);
            error_log($ex->getMessage());
            flash('Database error while saving the room.', 'error');
        } catch (RuntimeException $ex) {
            flash($ex->getMessage(), 'error');
        }
    }
    admin_redirect('rooms.php');
}

$rooms = $pdo->query('SELECT * FROM rooms ORDER BY sort_order, name')->fetchAll(PDO::FETCH_ASSOC);
$pageTitle = 'Rooms';
$active = 'rooms';
require __DIR__ . '/_header.php';
?>
<div class="room-grid">
<?php foreach ($rooms as $r): ?>
  <form method="post" enctype="multipart/form-data" class="card room">
    <?= admin_csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
    <?php if ($src = admin_img($r['hero_image'], 'rooms')): ?><img src="<?= e($src) ?>" alt="<?= e($r['name']) ?> hero"><?php endif; ?>
    <p class="muted">/<?= e($r['slug']) ?> · <?= e((string) $r['hero_image']) ?></p>
    <label>Name<input type="text" name="name" required maxlength="100" value="<?= e($r['name']) ?>"></label>
    <label>Tagline<input type="text" name="tagline" maxlength="255" value="<?= e((string) $r['tagline']) ?>"></label>
    <label>Sort order<input type="number" name="sort_order" required value="<?= (int) $r['sort_order'] ?>"></label>
    <label>Replace hero image<input type="file" name="hero" accept="image/jpeg,image/png,image/webp"></label>
    <button class="btn btn-accent">Save room</button>
  </form>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/_footer.php';
