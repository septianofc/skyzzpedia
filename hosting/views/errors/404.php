<?php
declare(strict_types=1);
http_response_code(404);

if (str_starts_with((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/v1')) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Endpoint atau halaman tidak ditemukan (HTTP 404).',
        'error' => ['code' => 'NOT_FOUND'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$pageTitle = '404 — Halaman Tidak Ditemukan | Skyzz Pedia';
$app = $app ?? ['app_name' => 'Skyzz Pedia', 'logo_url' => '/assets/img/logo.png'];
require __DIR__ . '/../layouts/iphone-head.php';
?>
<main class="ios-shell">
  <section class="ios-card" style="text-align:center">
    <span class="ios-pill ios-pill-warn">HTTP 404</span>
    <h1 class="ios-title">Halaman Tidak Ditemukan</h1>
    <p class="ios-sub">Tautan yang Anda buka tidak tersedia atau sudah dipindahkan.</p>
    <a class="ios-btn" href="/privacy-policy">Informasi Layanan</a>
    <a class="ios-btn ios-btn-secondary" href="/admin/">Dashboard Admin</a>
  </section>
</main>
<?php require __DIR__ . '/../layouts/iphone-footer.php'; ?>
