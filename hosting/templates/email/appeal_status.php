<?php
/** @var array $vars */
/** @var callable $e */
$status = strtolower((string)($vars['status'] ?? 'approved'));
$approved = $status === 'approved';
$targetLabel = (string)($vars['appeal_type'] ?? 'Akun');
$note = (string)($vars['admin_note'] ?? ($approved ? 'Pengajuan banding Anda telah disetujui.' : 'Pengajuan banding belum dapat disetujui.'));
?>
<h2 style="margin:0 0 10px;font-size:18px;font-weight:700;color:#1C1C1E;">Status Banding <?= $e($targetLabel) ?></h2>
<div style="background:<?= $approved ? '#ECFAF0' : '#FFF1F0' ?>;border:1px solid <?= $approved ? '#B7E8C3' : '#FFCCC7' ?>;border-radius:14px;padding:14px 16px;margin-bottom:14px;font-size:14px;font-weight:700;color:<?= $approved ? '#1B7F37' : '#CF1322' ?>;">
  <?= $approved ? 'DISETUJUI' : 'DITOLAK' ?>
</div>
<p style="margin:0;font-size:14px;line-height:1.6;color:#3A3A3C;"><?= $e($note) ?></p>
