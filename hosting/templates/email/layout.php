<?php
/** @var string $appName */
/** @var string $year */
/** @var string $contentHtml */
/** @var callable $e */
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= $e($appName) ?></title>
</head>
<body style="margin:0;padding:0;background:#F2F2F7;font-family:-apple-system,BlinkMacSystemFont,'SF Pro Text','Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1C1C1E;-webkit-font-smoothing:antialiased;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F2F2F7;padding:28px 14px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;background:#FFFFFF;border-radius:22px;border:1px solid #E5E5EA;overflow:hidden;box-shadow:0 8px 24px rgba(0,0,0,0.05);">
          <tr>
            <td style="padding:22px 24px 16px;border-bottom:1px solid #F2F2F7;background:#FFFFFF;">
              <div style="font-size:12px;font-weight:700;letter-spacing:0.6px;text-transform:uppercase;color:#007AFF;margin-bottom:4px;"><?= $e($appName) ?></div>
              <div style="font-size:18px;font-weight:700;color:#1C1C1E;">Notifikasi Resmi Akun</div>
            </td>
          </tr>
          <tr>
            <td style="padding:22px 24px;">
              <?= $contentHtml ?>
            </td>
          </tr>
          <tr>
            <td style="padding:16px 24px 22px;background:#F9F9FB;border-top:1px solid #F2F2F7;font-size:12px;line-height:1.6;color:#8E8E93;text-align:center;">
              Email ini dikirim secara otomatis oleh sistem <?= $e($appName) ?>. Jangan bagikan kode verifikasi atau informasi rahasia akun kepada siapa pun.<br>
              &copy; <?= $e($year) ?> <?= $e($appName) ?>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
