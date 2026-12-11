<?php
declare(strict_types=1);
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

require_once dirname(__DIR__) . '/core/Database.php';
$isConfigured = Database::isConfigured();
$hasInstaller = file_exists(dirname(__DIR__) . '/install.php');
$cfg = Database::config();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Skyzz Pedia — Admin Control Panel</title>
  <link rel="icon" type="image/png" href="/assets/img/logo.png">
  <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/assets/css/admin.css') ?: 1 ?>">
</head>
<body>
<?php
require __DIR__ . '/views/login.php';
require __DIR__ . '/views/shell.php';
?>

  <div id="toastHost" class="toast-host" aria-live="polite"></div>

  <script src="/admin/assets/js/admin-core.js?v=<?= @filemtime(__DIR__ . '/assets/js/admin-core.js') ?: 1 ?>"></script>
  <script src="/admin/assets/js/admin-commerce.js?v=<?= @filemtime(__DIR__ . '/assets/js/admin-commerce.js') ?: 1 ?>"></script>
  <script src="/admin/assets/js/admin-system.js?v=<?= @filemtime(__DIR__ . '/assets/js/admin-system.js') ?: 1 ?>"></script>
  <script src="/admin/assets/js/admin-notifications.js?v=<?= @filemtime(__DIR__ . '/assets/js/admin-notifications.js') ?: 1 ?>"></script>
  <script src="/admin/assets/js/admin-membership.js?v=<?= @filemtime(__DIR__ . '/assets/js/admin-membership.js') ?: 1 ?>"></script>
  <script src="/admin/assets/js/admin-smtp.js?v=<?= @filemtime(__DIR__ . '/assets/js/admin-smtp.js') ?: 1 ?>"></script>
  <script src="/admin/assets/js/admin-docs.js?v=<?= @filemtime(__DIR__ . '/assets/js/admin-docs.js') ?: 1 ?>"></script>
  <script src="/admin/assets/js/admin-pages-extra.js?v=<?= @filemtime(__DIR__ . '/assets/js/admin-pages-extra.js') ?: 1 ?>"></script>
</body>
</html>
