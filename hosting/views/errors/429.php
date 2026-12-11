<?php
declare(strict_types=1);
http_response_code(429);

if (str_starts_with((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/v1')) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Terlalu banyak permintaan. Coba beberapa saat lagi (HTTP 429).',
        'error' => ['code' => 'RATE_LIMITED'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$pageTitle = '429 — Terlalu Banyak Permintaan | Skyzz Pedia';
$app = $app ?? ['app_name' => 'Skyzz Pedia', 'logo_url' => '/assets/img/logo.png'];
require __DIR__ . '/../layouts/iphone-head.php';
?>
<main class="ios-shell">
  <section class="ios-card" style="text-align:center">
    <span class="ios-pill ios-pill-warn">HTTP 429</span>
    <h1 class="ios-title">Permintaan Dibatasi</h1>
    <p class="ios-sub">Sistem mendeteksi aktivitas terlalu cepat. Tunggu sebentar sebelum mencoba kembali.</p>
    <a class="ios-btn" href="javascript:location.reload()">Coba Lagi</a>
  </section>
</main>
<?php require __DIR__ . '/../layouts/iphone-footer.php'; ?>
