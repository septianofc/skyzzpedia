<?php
declare(strict_types=1);
/** @var array $settings */
$settings = $settings ?? [];
$checks = [
    ['label' => 'Cloudflare Turnstile Gate', 'ok' => ($settings['turnstile_enabled'] ?? '0') === '1'],
    ['label' => 'Google reCAPTCHA v3', 'ok' => ($settings['recaptcha_v3_enabled'] ?? '0') === '1'],
    ['label' => 'Google Sign-In Web Client ID', 'ok' => trim((string)($settings['google_web_client_id'] ?? '')) !== ''],
    ['label' => 'Verifikasi PIN Transaksi', 'ok' => ($settings['pin_trx_enabled'] ?? '1') === '1'],
];
?>
<div class="ios-card" style="padding:14px 16px;">
  <h3 style="margin:0 0 10px;font-size:14px;font-weight:700;">Checklist Keamanan Aktif</h3>
  <?php foreach ($checks as $item): ?>
    <div style="display:flex;justify-content:space-between;padding:6px 0;font-size:12.5px;border-bottom:0.5px solid rgba(0,0,0,.08);">
      <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
      <strong style="color:<?= $item['ok'] ? '#34C759' : '#FF9500' ?>;"><?= $item['ok'] ? 'Aktif' : 'Belum Aktif' ?></strong>
    </div>
  <?php endforeach; ?>
</div>
