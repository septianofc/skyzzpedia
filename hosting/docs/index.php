<?php
declare(strict_types=1);
/**
 * Skyzz Pedia — BukaOlshop API Version 1.1 Interactive Documentation Portal
 * Accessible at https://app.septianfr.web.id/docs
 */
require_once dirname(__DIR__) . '/core/Database.php';

$cfg = Database::config();
$baseUrl = rtrim((string)($cfg['base_url'] ?? 'https://app.septianfr.web.id'), '/');
$apiBase = $baseUrl . '/api/v1';

$tabs = [
    'overview'     => 'Ringkasan v1.1',
    'auth'         => 'Auth & Keamanan',
    'products'     => 'Kategori & Produk',
    'transactions' => 'Transaksi & Struk',
    'wallet'       => 'Saldo, Top Up & QRIS',
    'daget'        => 'Skyzz Daget',
    'membership'   => 'Membership & Poin',
    'callbacks'    => 'Webhook & Closed API',
    'shortcodes'   => 'Shortcodes & Bridge',
];

$activeTab = strtolower(preg_replace('/[^a-z_]/', '', (string)($_GET['tab'] ?? 'overview')) ?: 'overview');
if (!array_key_exists($activeTab, $tabs)) {
    $activeTab = 'overview';
}
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>BukaOlshop v1.1 — Skyzz Pedia API Docs</title>
  <link rel="icon" type="image/png" href="/assets/img/logo.png">
  <link rel="stylesheet" href="/docs/assets/docs.css?v=<?= @filemtime(__DIR__ . '/assets/docs.css') ?: 1 ?>">
</head>
<body>
  <header class="docs-topbar">
    <div class="docs-brand">
      <img src="/assets/img/logo.png" alt="Skyzz Pedia" class="docs-logo">
      <div>
        <div class="docs-title">Skyzz Pedia API Portal <span class="docs-badge">BukaOlshop v1.1</span></div>
        <div class="docs-sub">Base Endpoint: <code><?= $e($apiBase) ?></code></div>
      </div>
    </div>
    <div class="docs-top-actions">
      <a class="docs-btn docs-btn-outline" href="/admin/">Admin Panel</a>
    </div>
  </header>

  <div class="docs-layout">
    <aside class="docs-sidebar">
      <div class="docs-nav-title">Navigasi Dokumentasi</div>
      <nav class="docs-nav">
        <?php foreach ($tabs as $key => $label): ?>
          <a class="docs-nav-link <?= $activeTab === $key ? 'active' : '' ?>" href="/docs?tab=<?= $e($key) ?>">
            <?= $e($label) ?>
          </a>
        <?php endforeach; ?>
      </nav>
    </aside>

    <main class="docs-main">
      <?php
      $secFile = __DIR__ . '/sections/' . $activeTab . '.php';
      if (is_file($secFile)) {
          include $secFile;
      }
      ?>

      <section class="docs-card">
        <div class="docs-card-head">
          <h2>Contoh Integrasi Multi-Bahasa</h2>
          <div class="docs-lang-bar" id="langBar">
            <button type="button" class="docs-chip active" data-lang="curl">cURL</button>
            <button type="button" class="docs-chip" data-lang="javascript">JavaScript</button>
            <button type="button" class="docs-chip" data-lang="php">PHP</button>
            <button type="button" class="docs-chip" data-lang="python">Python</button>
            <button type="button" class="docs-chip" data-lang="kotlin">Kotlin</button>
          </div>
        </div>
        <div class="docs-topic-bar" id="topicBar">
          <button type="button" class="docs-chip active" data-topic="auth">Auth &amp; OTP</button>
          <button type="button" class="docs-chip" data-topic="products">Produk &amp; Kategori</button>
          <button type="button" class="docs-chip" data-topic="transactions">Transaksi PPOB</button>
          <button type="button" class="docs-chip" data-topic="wallet">Top Up &amp; Mutasi</button>
          <button type="button" class="docs-chip" data-topic="membership">Membership</button>
        </div>
        <div class="docs-code-wrap">
          <button type="button" class="docs-copy-btn" id="copyCodeBtn">Salin Kode</button>
          <pre class="docs-pre"><code id="codePreview">Memuat contoh kode...</code></pre>
        </div>
      </section>
    </main>
  </div>

  <script src="/docs/assets/docs.js?v=<?= @filemtime(__DIR__ . '/assets/docs.js') ?: 1 ?>"></script>
</body>
</html>
