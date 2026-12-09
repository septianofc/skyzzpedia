<?php
declare(strict_types=1);

$footerAppName = htmlspecialchars((string)($app['app_name'] ?? 'Skyzz Pedia'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
  <footer class="ios-footer">
    <div>&copy; <?= date('Y') ?> <?= $footerAppName ?> • <a href="/privacy-policy">Privasi</a> • <a href="/kebijakan-layanan">Layanan</a> • <a href="/akun/account-deletion">Hapus Akun</a></div>
  </footer>
</body>
</html>
