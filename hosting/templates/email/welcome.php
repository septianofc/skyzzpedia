<?php
/** @var array $vars */
/** @var callable $e */
$fullName = (string)($vars['full_name'] ?? 'Member');
$appName = (string)($vars['app_name'] ?? 'Skyzz Pedia');
$msg = (string)($vars['message'] ?? 'Akun Anda telah aktif dan siap digunakan untuk transaksi Pulsa, Paket Data, Token PLN, dan Pembayaran QRIS.');
?>
<h2 style="margin:0 0 10px;font-size:19px;font-weight:700;color:#1C1C1E;">Selamat Datang, <?= $e($fullName) ?></h2>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#3A3A3C;"><?= $e($msg) ?></p>
<div style="background:#F9F9FB;border:1px solid #E5E5EA;border-radius:14px;padding:14px 16px;font-size:13px;line-height:1.6;color:#3A3A3C;">
  <strong>Tips Keamanan Akun:</strong><br>
  &bull; Aktifkan PIN Transaksi &amp; Biometrik di menu Profil.<br>
  &bull; Selalu periksa detail tujuan sebelum konfirmasi pembayaran.<br>
  &bull; Simpan struk resmi setiap transaksi dari riwayat aplikasi <?= $e($appName) ?>.
</div>
