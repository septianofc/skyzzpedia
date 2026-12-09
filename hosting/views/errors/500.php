<?php
declare(strict_types=1);
http_response_code(500);

if (str_starts_with((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/v1')) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Terjadi gangguan internal sementara pada server (HTTP 500).',
        'error' => ['code' => 'INTERNAL_SERVER_ERROR'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$pageTitle = '500 — Gangguan Server | Skyzz Pedia';
$app = $app ?? ['app_name' => 'Skyzz Pedia', 'logo_url' => '/assets/img/logo.png'];
require __DIR__ . '/../layouts/iphone-head.php';
?>
<main class="ios-shell">
  <section class="ios-card" style="text-align:center">
    <span class="ios-pill ios-pill-err">HTTP 500</span>
    <h1 class="ios-title">Terjadi Gangguan Server</h1>
    <p class="ios-sub">Server sedang memulihkan permintaan secara otomatis. Muat ulang beberapa saat lagi atau periksa diagnostik Admin.</p>
    <a class="ios-btn" href="/health">Cek Status Server</a>
    <a class="ios-btn ios-btn-secondary" href="/admin/">Dashboard Admin</a>
  </section>
</main>
<?php require __DIR__ . '/../layouts/iphone-footer.php'; ?>
