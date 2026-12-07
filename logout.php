<?php
declare(strict_types=1);

/**
 * NORDHAVEN - logout.php
 * Logs out on POST with a valid CSRF token (the header's Logout button).
 * A plain GET just goes home, so a stray link or image tag can't log anyone out.
 * Only $_SESSION['user'] and related login state are cleared: the bag survives.
 */

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check((string) ($_POST['csrf'] ?? ''))) {
    logout_user();
}

redirect_to('index.php');
