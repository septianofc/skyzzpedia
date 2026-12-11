<?php
declare(strict_types=1);
$toastId = (string)($toastId ?? 'skyzzToast');
?>
<div id="<?= htmlspecialchars($toastId, ENT_QUOTES, 'UTF-8') ?>" role="status" aria-live="polite"
     style="display:none;position:fixed;left:50%;bottom:20px;transform:translateX(-50%);background:#1C1C1E;color:#FFFFFF;padding:10px 16px;border-radius:999px;font-size:13px;font-weight:600;box-shadow:0 8px 24px rgba(0,0,0,.22);z-index:9999;"></div>
