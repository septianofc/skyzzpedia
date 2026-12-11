<?php
/** @var array $vars */
/** @var callable $e */
$code = (string)($vars['otp_code'] ?? '000000');
$purposeLabel = (string)($vars['purpose_label'] ?? 'Verifikasi Akun');
$ttl = (string)($vars['ttl_minutes'] ?? '10');
$email = (string)($vars['email'] ?? '');
?>
<p style="margin:0 0 12px;font-size:15px;line-height:1.5;color:#1C1C1E;">
  Halo<?= $email !== '' ? ' <strong>' . $e($email) . '</strong>' : '' ?>,
</p>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#3A3A3C;">
  Gunakan kode verifikasi berikut untuk menyelesaikan proses <strong><?= $e($purposeLabel) ?></strong> Anda:
</p>
<div style="background:#F2F7FF;border:1px solid #CFE3FF;border-radius:16px;padding:18px 16px;text-align:center;margin:0 0 18px;">
  <div style="font-size:11px;font-weight:700;letter-spacing:0.8px;color:#007AFF;text-transform:uppercase;margin-bottom:6px;">Kode Verifikasi OTP</div>
  <div style="font-size:32px;font-weight:800;letter-spacing:8px;color:#0A2540;font-family:'SF Mono',Menlo,Consolas,monospace;"><?= $e($code) ?></div>
</div>
<p style="margin:0 0 8px;font-size:13px;line-height:1.6;color:#636366;">
  Kode ini berlaku selama <strong><?= $e($ttl) ?> menit</strong> dan hanya dapat digunakan satu kali.
</p>
<p style="margin:0;font-size:13px;line-height:1.6;color:#8E8E93;">
  Jika Anda tidak merasa melakukan permintaan ini, abaikan email ini dan segera ubah kata sandi Anda.
</p>
