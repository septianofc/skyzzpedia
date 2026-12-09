<?php
declare(strict_types=1);
ini_set('display_errors', '0');

require_once __DIR__ . '/core/Database.php';

$accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
$format = strtolower((string)($_GET['format'] ?? ''));
$wantsHtml = $format === 'html' || (str_contains($accept, 'text/html') && !str_contains($accept, 'application/json'));

$configured = Database::isConfigured();
$dbTest = $configured ? Database::testConnection() : ['ok' => false, 'tables' => 0, 'error' => 'Not configured'];
$httpCode = ($configured && !empty($dbTest['ok'])) ? 200 : 503;

if (!$wantsHtml) {
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    echo json_encode([
        'success' => $httpCode === 200,
        'status' => $httpCode === 200 ? 'ok' : 'degraded',
        'php_version' => PHP_VERSION,
        'configured' => $configured,
        'database' => $dbTest,
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code($httpCode);
$pageTitle = 'Status Server — Skyzz Pedia';
$app = ['app_name' => 'Skyzz Pedia', 'logo_url' => '/assets/img/logo.png'];
require __DIR__ . '/views/layouts/iphone-head.php';
?>
<main class="ios-shell">
  <section class="ios-card">
    <span class="ios-pill <?= $httpCode === 200 ? 'ios-pill-ok' : 'ios-pill-warn' ?>">
      <?= $httpCode === 200 ? 'Sistem Online' : 'Perlu Konfigurasi' ?>
    </span>
    <h1 class="ios-title">Status Server Skyzz Pedia</h1>
    <p class="ios-sub">Pemantauan ketersediaan PHP, MySQL cPanel, dan endpoint API.</p>
    <div style="background:var(--ios-bg);border-radius:14px;padding:14px;font-size:13.5px;display:grid;gap:8px">
      <div style="display:flex;justify-content:space-between"><span>Versi PHP</span><strong><?= htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') ?></strong></div>
      <div style="display:flex;justify-content:space-between"><span>Konfigurasi DB</span><strong><?= $configured ? 'Aktif' : 'Belum' ?></strong></div>
      <div style="display:flex;justify-content:space-between"><span>Koneksi MySQL</span><strong><?= !empty($dbTest['ok']) ? 'Terhubung (' . (int)($dbTest['tables'] ?? 0) . ' tabel)' : 'Terputus' ?></strong></div>
    </div>
    <a class="ios-btn" style="margin-top:16px" href="/api/v1/app/health">Buka JSON /api/v1/app/health</a>
  </section>
</main>
<?php require __DIR__ . '/views/layouts/iphone-footer.php'; ?>
