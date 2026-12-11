<?php
declare(strict_types=1);
http_response_code(503);

if (str_starts_with((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/v1')) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Layanan sedang dalam pemeliharaan berkala (HTTP 503).',
        'error' => ['code' => 'SERVICE_UNAVAILABLE'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$pageTitle = '503 — Pemeliharaan Sistem | Skyzz Pedia';
$app = $app ?? ['app_name' => 'Skyzz Pedia', 'logo_url' => '/assets/img/logo.png'];
require __DIR__ . '/../layouts/iphone-head.php';
?>
<main class="ios-shell">
  <section class="ios-card" style="text-align:center">
    <span class="ios-pill ios-pill-warn">HTTP 503</span>
    <h1 class="ios-title">Sedang Dalam Pemeliharaan</h1>
    <p class="ios-sub">Tim kami sedang melakukan peningkatan sistem agar transaksi semakin cepat dan stabil.</p>
    <a class="ios-btn" href="javascript:location.reload()">Muat Ulang</a>
  </section>
</main>
<?php require __DIR__ . '/../layouts/iphone-footer.php'; ?>
