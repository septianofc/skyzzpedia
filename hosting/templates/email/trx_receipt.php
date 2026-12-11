<?php
/** @var array $vars */
/** @var callable $e */
$refId = (string)($vars['ref_id'] ?? '-');
$product = (string)($vars['product_name'] ?? 'Produk PPOB');
$dest = (string)($vars['destination'] ?? '-');
$sn = (string)($vars['serial_number'] ?? '-');
$total = number_format((int)($vars['total_amount'] ?? 0), 0, ',', '.');
$status = strtoupper((string)($vars['status'] ?? 'SUCCESS'));
?>
<h2 style="margin:0 0 10px;font-size:18px;font-weight:700;color:#1C1C1E;">Bukti Transaksi Resmi</h2>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#3A3A3C;">
  Berikut ringkasan struk transaksi Anda:
</p>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F9F9FB;border:1px solid #E5E5EA;border-radius:14px;padding:12px 16px;font-size:13px;">
  <tr><td style="padding:6px 0;color:#8E8E93;">No. Referensi</td><td align="right" style="padding:6px 0;font-weight:700;color:#1C1C1E;"><?= $e($refId) ?></td></tr>
  <tr><td style="padding:6px 0;color:#8E8E93;">Produk</td><td align="right" style="padding:6px 0;font-weight:600;color:#1C1C1E;"><?= $e($product) ?></td></tr>
  <tr><td style="padding:6px 0;color:#8E8E93;">Tujuan</td><td align="right" style="padding:6px 0;font-weight:600;color:#1C1C1E;"><?= $e($dest) ?></td></tr>
  <tr><td style="padding:6px 0;color:#8E8E93;">SN / Token</td><td align="right" style="padding:6px 0;font-weight:700;color:#007AFF;"><?= $e($sn) ?></td></tr>
  <tr><td style="padding:6px 0;color:#8E8E93;">Total Bayar</td><td align="right" style="padding:6px 0;font-weight:700;color:#1C1C1E;">Rp <?= $e($total) ?></td></tr>
  <tr><td style="padding:6px 0;color:#8E8E93;">Status</td><td align="right" style="padding:6px 0;font-weight:700;color:#34C759;"><?= $e($status) ?></td></tr>
</table>
