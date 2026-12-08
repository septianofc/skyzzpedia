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
  <!-- Admin Login Overlay -->
  <div id="loginView" class="login-screen">
    <div class="login-card">
      <div class="login-brand">
        <img src="/assets/img/logo.png" alt="Logo Skyzz Pedia" class="brand-logo">
        <div>
          <h1>Skyzz Pedia Admin</h1>
          <p>Pusat Kendali Server &amp; Aplikasi Dinamis</p>
        </div>
      </div>

      <?php if (!$isConfigured && $hasInstaller): ?>
        <div class="alert-err" style="background:rgba(27,142,242,.12);color:#0B4D8C;border-color:rgba(27,142,242,.35)">
          <strong>Database belum terpasang!</strong> Jalankan installer 1-klik untuk mengatur MySQL cPanel &amp; membuat akun Super Admin.<br><br>
          <a href="/install.php" class="btn btn-primary btn-sm btn-block" style="text-decoration:none">Buka Installer Setup cPanel (/install.php)</a>
        </div>
      <?php endif; ?>

      <div id="apiHealthBanner" class="muted" style="margin-bottom:12px;padding:8px 10px;border-radius:10px;border:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;gap:8px">
        <span id="apiHealthText">Memeriksa koneksi API server...</span>
        <button id="checkApiBtn" type="button" class="btn btn-outline btn-sm">Tes API</button>
      </div>

      <form id="loginForm" autocomplete="off">
        <div class="field">
          <label for="admUser">Username atau Email Admin</label>
          <input id="admUser" type="text" required placeholder="admin">
        </div>
        <div class="field">
          <label for="admPass">Password</label>
          <input id="admPass" type="password" required placeholder="Masukkan password admin">
        </div>
        <div id="loginError" class="alert-err hidden"></div>
        <button type="submit" id="loginBtn" class="btn btn-primary btn-block">Masuk Dashboard</button>
      </form>
      <div class="login-meta">
        <span>Domain: <strong><?= htmlspecialchars((string)$cfg['base_url'], ENT_QUOTES, 'UTF-8') ?></strong></span>
        <span>App ID: <strong>APP-SKYZZ-001</strong></span>
      </div>
    </div>
  </div>

  <!-- Main Admin Shell -->
  <div id="appShell" class="shell hidden">
    <div id="sidebarBackdrop" class="backdrop hidden"></div>
    <aside id="sidebar" class="sidebar">
      <div class="sidebar-head">
        <img src="/assets/img/logo.png" alt="Skyzz Pedia" class="sidebar-logo">
        <div>
          <div class="sidebar-title">Skyzz Pedia</div>
          <div class="sidebar-sub">Control Panel v1.0</div>
        </div>
        <button id="closeSidebarBtn" class="icon-btn mobile-only" type="button" aria-label="Tutup Menu">&times;</button>
      </div>
      <div class="sidebar-search">
        <input id="menuSearch" type="search" placeholder="Cari 41 menu admin...">
      </div>
      <nav id="sidebarNav" class="sidebar-nav" aria-label="Navigasi Admin"></nav>
      <div class="sidebar-foot">
        <div id="adminIdentity" class="admin-id"></div>
        <button id="logoutBtn" class="btn btn-danger btn-sm btn-block" type="button">Keluar</button>
      </div>
    </aside>

    <div class="main-wrap">
      <header class="topbar">
        <div class="topbar-left">
          <button id="openSidebarBtn" class="icon-btn mobile-only" type="button" aria-label="Buka Menu">&#9776;</button>
          <div>
            <h2 id="pageTitle">Dashboard</h2>
            <span id="pageSubtitle" class="muted">Ringkasan operasional Skyzz Pedia</span>
          </div>
        </div>
        <div class="topbar-actions">
          <span id="cacheBadge" class="pill pill-info">Cache: -</span>
          <button id="bumpCacheBtn" class="btn btn-accent btn-sm" type="button">Sinkronkan APK</button>
          <button id="refreshBtn" class="btn btn-outline btn-sm" type="button">Muat Ulang</button>
        </div>
      </header>
      <main id="workspace" class="workspace"></main>
    </div>
  </div>

  <div id="toastHost" class="toast-host" aria-live="polite"></div>

  <script src="/admin/assets/js/admin-core.js?v=<?= @filemtime(__DIR__ . '/assets/js/admin-core.js') ?: 1 ?>"></script>
  <script src="/admin/assets/js/admin-commerce.js?v=<?= @filemtime(__DIR__ . '/assets/js/admin-commerce.js') ?: 1 ?>"></script>
  <script src="/admin/assets/js/admin-system.js?v=<?= @filemtime(__DIR__ . '/assets/js/admin-system.js') ?: 1 ?>"></script>
</body>
</html>
