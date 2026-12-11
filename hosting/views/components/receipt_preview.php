<?php
declare(strict_types=1);
/**
 * Reusable Thermal / Digital Receipt Preview Component
 * Expects $receipt = ['header','ref_id','product_name','destination','serial_number','price','status','created_at','footer']
 */
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$r = $receipt ?? [];
?>
<div style="max-width:340px;margin:0 auto;background:#FFFFFF;color:#111827;border:1px dashed #CBD5E1;border-radius:16px;padding:18px;font-family:'SF Mono',Menlo,Consolas,monospace;font-size:12px;line-height:1.6;">
  <div style="text-align:center;font-weight:800;font-size:13px;margin-bottom:8px;"><?= $e($r['header'] ?? 'SKYZZ PEDIA') ?></div>
  <div style="border-top:1px dashed #CBD5E1;margin:8px 0;"></div>
  <div style="display:flex;justify-content:space-between;"><span>Ref ID</span><strong><?= $e($r['ref_id'] ?? '-') ?></strong></div>
  <div style="display:flex;justify-content:space-between;"><span>Tanggal</span><span><?= $e($r['created_at'] ?? '-') ?></span></div>
  <div style="display:flex;justify-content:space-between;"><span>Produk</span><span><?= $e($r['product_name'] ?? '-') ?></span></div>
  <div style="display:flex;justify-content:space-between;"><span>Tujuan</span><span><?= $e($r['destination'] ?? '-') ?></span></div>
  <div style="display:flex;justify-content:space-between;"><span>SN / Token</span><strong><?= $e($r['serial_number'] ?? '-') ?></strong></div>
  <div style="border-top:1px dashed #CBD5E1;margin:8px 0;"></div>
  <div style="display:flex;justify-content:space-between;font-size:14px;font-weight:800;">
    <span>TOTAL</span>
    <span>Rp <?= number_format((int)($r['price'] ?? 0), 0, ',', '.') ?></span>
  </div>
  <div style="text-align:center;margin-top:10px;font-size:11px;color:#64748B;"><?= $e($r['footer'] ?? 'Simpan struk ini sebagai bukti pembayaran resmi.') ?></div>
</div>
