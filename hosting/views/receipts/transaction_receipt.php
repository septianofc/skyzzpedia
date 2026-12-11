<?php
declare(strict_types=1);
/** @var array $receipt */
$receipt = $receipt ?? [];
$esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<div class="skyzz-receipt-card">
  <div class="skyzz-receipt-head">
    <div style="font-size:12px;font-weight:700;color:#007AFF;"><?= $esc($receipt['header'] ?? 'SKYZZ PEDIA — STRUK RESMI') ?></div>
    <div class="skyzz-receipt-amount"><?= $esc($receipt['amount_formatted'] ?? 'Rp 0') ?></div>
    <span class="ios-chip"><?= $esc($receipt['status'] ?? 'BERHASIL') ?></span>
  </div>
  <div class="skyzz-receipt-rows">
    <?php foreach (($receipt['rows'] ?? []) as $row): ?>
      <div class="skyzz-receipt-row">
        <span><?= $esc($row['label'] ?? '') ?></span>
        <span><?= $esc($row['value'] ?? '-') ?></span>
      </div>
    <?php endforeach; ?>
  </div>
  <p style="text-align:center;margin:12px 0 0;font-size:11.5px;color:#6B7280;"><?= $esc($receipt['footer'] ?? 'Terima kasih telah bertransaksi.') ?></p>
</div>
