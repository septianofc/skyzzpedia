<?php
declare(strict_types=1);
http_response_code(403);

if (str_starts_with((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/v1')) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Akses ditolak oleh server (HTTP 403).',
        'error' => ['code' => 'FORBIDDEN'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$pageTitle = '403 — Akses Ditolak | Skyzz Pedia';
$app = $app ?? ['app_name' => 'Skyzz Pedia', 'logo_url' => '/assets/img/logo.png'];
require __DIR__ . '/../layouts/iphone-head.php';
?>
<main class="ios-shell">
  <section class="ios-card" style="text-align:center">
    <span class="ios-pill ios-pill-err">HTTP 403</span>
    <h1 class="ios-title">Akses Tidak Diizinkan</h1>
    <p class="ios-sub">Resource ini diproteksi oleh kebijakan keamanan server atau memerlukan akses resmi dari aplikasi.</p>
    <a class="ios-btn" href="/privacy-policy">Halaman Informasi Resmi</a>
    <a class="ios-btn ios-btn-secondary" href="/admin/">Buka Panel Admin</a>
  </section>
</main>
<?php require __DIR__ . '/../layouts/iphone-footer.php'; ?>
