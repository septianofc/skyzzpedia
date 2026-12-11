<?php
declare(strict_types=1);
/** @var array $receipt */
$receipt = $receipt ?? [];
$esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<div class="skyzz-receipt-card">
  <div class="skyzz-receipt-head">
    <div style="font-size:12px;font-weight:700;color:#007AFF;">Struk Pembayaran QRIS</div>
    <div class="skyzz-receipt-amount"><?= $esc($receipt['amount_formatted'] ?? 'Rp 0') ?></div>
    <span class="ios-chip"><?= $esc($receipt['status'] ?? 'BERHASIL') ?></span>
  </div>
  <div class="skyzz-receipt-rows">
    <div class="skyzz-receipt-row"><span>Merchant</span><span><?= $esc($receipt['merchant_name'] ?? '-') ?></span></div>
    <div class="skyzz-receipt-row"><span>RRN</span><span><?= $esc($receipt['rrn'] ?? '-') ?></span></div>
    <div class="skyzz-receipt-row"><span>Referensi</span><span><?= $esc($receipt['ref_id'] ?? '-') ?></span></div>
    <div class="skyzz-receipt-row"><span>Waktu</span><span><?= $esc($receipt['created_at'] ?? '-') ?></span></div>
  </div>
  <p style="text-align:center;margin:12px 0 0;font-size:11.5px;color:#6B7280;"><?= $esc($receipt['footer'] ?? 'Pembayaran QRIS diproses aman.') ?></p>
</div>
