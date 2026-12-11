<?php
declare(strict_types=1);
http_response_code(401);

if (str_starts_with((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/v1')) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Sesi berakhir atau autentikasi diperlukan (HTTP 401).',
        'error' => ['code' => 'UNAUTHORIZED'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$pageTitle = '401 — Autentikasi Diperlukan | Skyzz Pedia';
$app = $app ?? ['app_name' => 'Skyzz Pedia', 'logo_url' => '/assets/img/logo.png'];
require __DIR__ . '/../layouts/iphone-head.php';
?>
<main class="ios-shell">
  <section class="ios-card" style="text-align:center">
    <span class="ios-pill ios-pill-warn">HTTP 401</span>
    <h1 class="ios-title">Autentikasi Diperlukan</h1>
    <p class="ios-sub">Silakan masuk ke akun Skyzz Pedia untuk mengakses halaman atau layanan ini.</p>
    <a class="ios-btn" href="/turnstile-gate/?mode=login">Masuk Akun</a>
    <a class="ios-btn ios-btn-secondary" href="/privacy-policy">Kebijakan Layanan</a>
  </section>
</main>
<?php require __DIR__ . '/../layouts/iphone-footer.php'; ?>
