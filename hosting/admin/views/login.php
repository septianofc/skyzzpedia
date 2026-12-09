<?php
declare(strict_types=1);
$cfg = $cfg ?? Database::config();
$isConfigured = $isConfigured ?? Database::isConfigured();
$hasInstaller = $hasInstaller ?? file_exists(dirname(__DIR__, 2) . '/install.php');
?>
  <!-- Admin Login Overlay (Minimalist iPhone Card Style) -->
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
        <div class="alert-err" style="background:rgba(0,122,255,.1);color:var(--primary-dark);border-color:rgba(0,122,255,.3)">
          <strong>Database belum terpasang!</strong> Jalankan installer 1-klik untuk mengatur MySQL cPanel &amp; membuat akun Super Admin.<br><br>
          <a href="/install.php" class="btn btn-primary btn-sm btn-block" style="text-decoration:none">Buka Installer Setup cPanel (/install.php)</a>
        </div>
      <?php endif; ?>

      <div id="apiHealthBanner" class="muted" style="margin-bottom:14px;padding:10px 12px;border-radius:12px;border:1px solid var(--border);background:var(--bg);display:flex;justify-content:space-between;align-items:center;gap:8px">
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
        <span>Domain: <strong><?= htmlspecialchars((string)($cfg['base_url'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></span>
        <span>App ID: <strong>APP-SKYZZ-001</strong></span>
      </div>
    </div>
  </div>
