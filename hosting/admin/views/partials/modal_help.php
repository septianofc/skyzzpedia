<?php
declare(strict_types=1);
?>
<div id="adminHelpModal" class="hidden" style="position:fixed;inset:0;z-index:999;background:rgba(15,23,42,.55);display:none;align-items:center;justify-content:center;padding:18px;">
  <div class="card" style="max-width:520px;width:100%;margin:0;">
    <div class="card-head">
      <h3 style="margin:0;">Panduan Cepat Control Panel</h3>
      <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('adminHelpModal').style.display='none'">Tutup</button>
    </div>
    <p class="muted" style="margin:0 0 10px;">Gunakan tombol <strong>Sinkronkan APK</strong> di kanan atas setelah mengubah halaman kustom, navigasi, tema, atau status pemblokiran produk/kategori agar cache aplikasi langsung diperbarui.</p>
    <div class="btn-group">
      <a class="btn btn-primary btn-sm" href="/docs" target="_blank" rel="noopener">Buka Docs API v1.1</a>
      <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('adminHelpModal').style.display='none'">Mengerti</button>
    </div>
  </div>
</div>
