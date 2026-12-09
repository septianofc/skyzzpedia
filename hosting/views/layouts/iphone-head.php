<?php
declare(strict_types=1);

$headTitle = htmlspecialchars((string)($pageTitle ?? 'Skyzz Pedia'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$headAppName = htmlspecialchars((string)($app['app_name'] ?? 'Skyzz Pedia'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$headLogo = htmlspecialchars((string)($app['logo_url'] ?? '/assets/img/logo.png'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$cssVer = @filemtime(__DIR__ . '/../../assets/css/ios-ui.css') ?: 1;
$showTopBar = $showTopBar ?? true;
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="theme-color" content="#F2F2F7" media="(prefers-color-scheme: light)">
  <meta name="theme-color" content="#000000" media="(prefers-color-scheme: dark)">
  <title><?= $headTitle ?></title>
  <link rel="icon" type="image/png" href="/assets/img/logo.png">
  <link rel="manifest" href="/site.webmanifest">
  <link rel="stylesheet" href="/assets/css/ios-ui.css?v=<?= $cssVer ?>">
</head>
<body>
<?php if ($showTopBar): ?>
  <header class="ios-topbar">
    <div class="ios-topbar-inner">
      <a class="ios-brand" href="/privacy-policy">
        <img src="<?= $headLogo ?>" alt="<?= $headAppName ?>">
        <span><?= $headAppName ?></span>
      </a>
      <span class="ios-pill">Verified App</span>
    </div>
  </header>
<?php endif; ?>
