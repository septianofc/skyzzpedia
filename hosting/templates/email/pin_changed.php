<?php
/** @var array $vars */
/** @var callable $e */
$fullName = (string)($vars['full_name'] ?? 'Member');
$pinType = (string)($vars['pin_type'] ?? 'Keamanan');
$changedAt = (string)($vars['changed_at'] ?? date('d M Y H:i'));
?>
<h2 style="margin:0 0 10px;font-size:18px;font-weight:700;color:#1C1C1E;">Pembaruan PIN Akun</h2>
<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#3A3A3C;">
  Halo <strong><?= $e($fullName) ?></strong>, PIN <strong><?= $e($pinType) ?></strong> pada akun Anda telah diperbarui pada <?= $e($changedAt) ?>.
</p>
<p style="margin:0;font-size:13px;line-height:1.6;color:#6E6E73;">
  Jika Anda tidak melakukan perubahan ini, segera hubungi dukungan resmi melalui menu Bantuan di aplikasi.
</p>
