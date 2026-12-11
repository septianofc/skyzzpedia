<?php
declare(strict_types=1);
?>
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
        <input id="menuSearch" type="search" placeholder="Cari menu admin...">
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
      <?php require __DIR__ . '/partials/quick_status.php'; ?>
      <main id="workspace" class="workspace"></main>
    </div>
  </div>
<?php require __DIR__ . '/partials/modal_help.php'; ?>
