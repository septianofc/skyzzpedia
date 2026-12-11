<?php
declare(strict_types=1);
/** @var string $label */
/** @var string|null $href */
/** @var string|null $onclick */
$label = (string)($label ?? 'Lanjutkan');
$href = (string)($href ?? '#');
$onclick = (string)($onclick ?? '');
?>
<div class="ios-bottom-cta" style="margin-top:16px;">
  <a class="ios-btn" href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"<?= $onclick !== '' ? ' onclick="' . htmlspecialchars($onclick, ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
    <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
  </a>
</div>
