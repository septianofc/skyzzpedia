<?php
declare(strict_types=1);
/**
 * Reusable Global Loading Overlay Component (supports default, logo, gif, video)
 * Expects $overlayConfig = ['mode','url','text']
 */
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$ov = $overlayConfig ?? [];
$mode = (string)($ov['mode'] ?? 'default');
$url = trim((string)($ov['url'] ?? ''));
$text = trim((string)($ov['text'] ?? 'Memproses permintaan Anda...'));
?>
<div id="skyzzLoadingOverlay" style="position:fixed;inset:0;z-index:9999;display:none;align-items:center;justify-content:center;background:rgba(10,18,32,0.52);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);">
  <div style="background:#FFFFFF;border-radius:22px;padding:24px 28px;min-width:220px;max-width:300px;text-align:center;box-shadow:0 20px 50px rgba(0,0,0,0.2);">
    <?php if (($mode === 'logo' || $mode === 'gif') && $url !== ''): ?>
      <img src="<?= $e($url) ?>" alt="Memuat" style="width:68px;height:68px;object-fit:contain;border-radius:16px;margin:0 auto 12px;display:block;">
    <?php elseif ($mode === 'video' && $url !== ''): ?>
      <video src="<?= $e($url) ?>" autoplay loop muted playsinline style="width:96px;height:96px;object-fit:cover;border-radius:16px;margin:0 auto 12px;display:block;"></video>
    <?php else: ?>
      <div style="width:38px;height:38px;border:3.5px solid #E5E5EA;border-top-color:#007AFF;border-radius:50%;margin:0 auto 12px;animation:skyzzSpin .85s linear infinite;"></div>
    <?php endif; ?>
    <div style="font-size:13.5px;font-weight:600;color:#1C1C1E;"><?= $e($text) ?></div>
  </div>
</div>
<style>@keyframes skyzzSpin{to{transform:rotate(360deg)}}</style>
