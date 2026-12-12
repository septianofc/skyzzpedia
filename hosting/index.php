<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Public Web & Android App Links Entrypoint
 * Subdomain    : https://app.septianfr.web.id
 * Hosting Root : /home/caspedia/app.septianfr.web.id/
 *
 * Handles:
 *   /.well-known/assetlinks.json  -> Verified Android App Links Digital Asset Links JSON
 *   /open/{...}                   -> Verified App Link landing + Play Store fallback
 *   /daget/{code}                 -> SKYZZ DAGET landing + App Link open + safe preview
 *   /kustom/{page_id}             -> Enabled public Custom Page web preview
 *   /privacy-policy               -> Google Play Privacy Policy
 *   /kebijakan-layanan            -> Terms of Service
 *   /akun/account-deletion        -> Automatic verified Google Play Web Account Deletion
 */

require_once __DIR__ . '/core/Database.php';
require_once __DIR__ . '/core/SchemaUpdater.php';
require_once __DIR__ . '/core/Security.php';
require_once __DIR__ . '/core/ShortcodeEngine.php';
require_once __DIR__ . '/core/PageRenderer.php';

$path = trim((string)($_GET['path'] ?? ''), '/');
if ($path === '') {
    $uriPath = trim((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: ''), '/');
    if ($uriPath !== '' && $uriPath !== 'index.php') {
        $path = $uriPath;
    }
}

if ($path === '') {
    if (!Database::isConfigured() && file_exists(__DIR__ . '/install.php')) {
        header('Location: /install.php');
        exit;
    }
    header('Location: /admin/');
    exit;
}

if ($path === 'docs' || str_starts_with($path, 'docs/')) {
    require __DIR__ . '/docs/index.php';
    exit;
}

try {
    $pdo = Database::pdo();
    SchemaUpdater::ensure($pdo);
    $app = $pdo->query('SELECT * FROM app_configs ORDER BY id ASC LIMIT 1')->fetch() ?: [
        'app_name' => 'Skyzz Pedia',
        'store_name' => 'Skyzz Pedia',
        'package_name' => 'com.skyzzpediapay.app.id',
        'app_version' => 'v1.0.0.0',
        'theme_primary' => '#1B8EF2',
        'theme_dark' => '#0A2540',
        'theme_light' => '#EAF4FF',
        'theme_accent' => '#0EA5E9',
        'logo_url' => '/assets/img/logo.png',
        'website_url' => Database::config()['base_url'],
        'admin_email' => 'support@septianfr.web.id',
        'admin_whatsapp' => '6281234567890',
    ];
    $settings = [];
    foreach ($pdo->query('SELECT setting_key, setting_value FROM app_settings')->fetchAll() as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    $app['settings'] = $settings;
} catch (Throwable) {
    if ($path === '.well-known/assetlinks.json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => 'com.skyzzpediapay.app.id',
                'sha256_cert_fingerprints' => [],
            ],
        ]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }
    http_response_code(503);
    $installLink = file_exists(__DIR__ . '/install.php')
        ? '<p><a href="/install.php" style="display:inline-block;padding:12px 20px;background:#1B8EF2;color:#fff;border-radius:10px;text-decoration:none;font-weight:700">Buka Installer Setup cPanel</a></p>'
        : '';
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Skyzz Pedia — Persiapan Server</title></head><body style="font-family:system-ui;padding:36px;text-align:center;background:#F4F8FC;color:#0A2540"><div style="max-width:520px;margin:40px auto;background:#fff;padding:28px;border-radius:16px;box-shadow:0 10px 30px rgba(0,0,0,.06)"><h2>Skyzz Pedia — Database Belum Terhubung</h2><p style="color:#475569">Pastikan <code>config/config.php</code> sudah diatur dengan kredensial MySQL cPanel dan <code>database/schema.sql</code> sudah diimpor.</p>' . $installLink . '</div></body></html>';
    exit;
}

$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$baseUrl = rtrim((string)($app['website_url'] ?: Database::config()['base_url']), '/');
$pkg = (string)($app['package_name'] ?: 'com.skyzzpediapay.app.id');
$playUrl = 'https://play.google.com/store/apps/details?id=' . rawurlencode($pkg);
$latestVer = null;
try {
    $latestVer = $pdo->query('SELECT version_name, play_store_url, download_url FROM app_versions WHERE is_active = 1 ORDER BY version_code DESC LIMIT 1')->fetch() ?: null;
} catch (Throwable) {
}
$configuredPlayUrl = trim((string)($latestVer['play_store_url'] ?? ''));
$apkDownloadUrl = trim((string)($settings['apk_download_url'] ?? ($latestVer['download_url'] ?? '')));
$hasExternalDownload = ($configuredPlayUrl !== '' || $apkDownloadUrl !== '');
$fallbackDownloadUrl = $configuredPlayUrl !== ''
    ? $configuredPlayUrl
    : ($apkDownloadUrl !== '' ? $apkDownloadUrl : ($baseUrl . '/download'));
$fallbackBtnLabel = $configuredPlayUrl !== ''
    ? 'Unduh ' . ($app['app_name'] ?? 'Skyzz Pedia') . ' di Google Play'
    : ($apkDownloadUrl !== '' ? 'Unduh APK Resmi ' . ($app['app_name'] ?? 'Skyzz Pedia') : 'Info Unduh Aplikasi Resmi');

// 1. /.well-known/assetlinks.json — Dynamic Verified Android App Links Manifest
if ($path === '.well-known/assetlinks.json') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    $rawFp = trim((string)($settings['assetlinks_sha256_fingerprints'] ?? ''));
    $fps = array_values(array_filter(array_map(
        static fn(string $s): string => strtoupper(trim($s)),
        preg_split('/[\r\n,]+/', $rawFp) ?: []
    )));
    echo json_encode([[
        'relation' => ['delegate_permission/common.handle_all_urls'],
        'target' => [
            'namespace' => 'android_app',
            'package_name' => $pkg,
            'sha256_cert_fingerprints' => $fps,
        ],
    ]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// 1b. /turnstile-gate/cek, /turnstile-gate, /auth-gate, /turnstile-widget, or Admin custom turnstile_gate_slug
if (str_starts_with($path, 'turnstile-gate/')) {
    require __DIR__ . '/turnstile-gate/index.php';
    exit;
}

$customGateSlug = strtolower(preg_replace('/[^a-z0-9_-]/', '', (string)($settings['turnstile_gate_slug'] ?? 'turnstile-gate')) ?: 'turnstile-gate');
if ($path === 'turnstile-gate' || $path === 'auth-gate' || $path === $customGateSlug) {
    require __DIR__ . '/turnstile-gate.php';
    exit;
}

if ($path === 'turnstile-widget') {
    $_GET['mode'] = 'widget';
    require __DIR__ . '/turnstile-gate.php';
    exit;
}

// 1c. /download — Clean APK Download Info Page when no external Play Store URL is configured
if ($path === 'download') {
    $appName = $e($app['app_name']);
    $verLabel = $e((string)($latestVer['version_name'] ?? ($app['app_version'] ?? 'v1.0.0.0')));
    $pageTitle = 'Unduh ' . ($app['app_name'] ?? 'Skyzz Pedia');
    $showTopBar = true;
    require __DIR__ . '/views/layouts/iphone-head.php';
    echo '<main class="ios-shell"><section class="ios-card" style="text-align:center">';
    echo "<img src=\"{$e($app['logo_url'] ?? '/assets/img/logo.png')}\" alt=\"{$appName}\" style=\"width:64px;height:64px;border-radius:16px;object-fit:contain;margin-bottom:10px;border:0.5px solid var(--ios-border)\">";
    echo "<div><span class=\"ios-pill\">Versi {$verLabel}</span></div>";
    echo "<h1 class=\"ios-title\">Aplikasi {$appName}</h1>";
    if ($hasExternalDownload) {
        $directUrl = $configuredPlayUrl !== '' ? $configuredPlayUrl : $apkDownloadUrl;
        echo '<p class="ios-sub">Unduh versi resmi aplikasi ' . $appName . ' untuk melanjutkan akses layanan.</p>';
        echo "<a class=\"ios-btn\" href=\"{$e($directUrl)}\">{$e($fallbackBtnLabel)}</a>";
    } else {
        echo '<p class="ios-sub">Silakan minta tautan instalasi APK resmi terbaru kepada admin atau gunakan aplikasi yang sudah terpasang di perangkat Anda.</p>';
        echo "<a class=\"ios-btn\" href=\"skyzzpedia://beranda\">Buka Aplikasi {$appName}</a>";
    }
    echo '</section></main>';
    require __DIR__ . '/views/layouts/iphone-footer.php';
    exit;
}

// 2. /daget/{code} — SKYZZ DAGET Web Landing + App Scheme + Safe Fallback (iPhone Style)
if (str_starts_with($path, 'daget/')) {
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', substr($path, 6)));
    $stmt = $pdo->prepare('SELECT * FROM dagets WHERE code = :c LIMIT 1');
    $stmt->execute([':c' => $code]);
    $daget = $stmt->fetch();
    $appName = $e($app['app_name']);
    $title = $daget ? $e($daget['title']) : 'Skyzz Daget Tidak Ditemukan';
    $desc = $daget ? $e($daget['description']) : 'Pastikan tautan Skyzz Daget yang Anda buka valid.';
    $slots = $daget ? max(0, (int)$daget['max_recipients'] - (int)$daget['claimed_count']) : 0;
    $expired = $daget && !empty($daget['expires_at']) && strtotime((string)$daget['expires_at']) < time();
    $schemeUrl = 'skyzzpedia://daget/' . rawurlencode($code);
    $intentUrl = 'intent://' . parse_url($baseUrl, PHP_URL_HOST) . '/daget/' . rawurlencode($code)
        . '#Intent;scheme=https;package=' . rawurlencode($pkg)
        . ($hasExternalDownload ? ';S.browser_fallback_url=' . rawurlencode($fallbackDownloadUrl) : '')
        . ';end';

    $pageTitle = ($daget ? (string)$daget['title'] : 'Skyzz Daget') . ' — ' . ($app['app_name'] ?? 'Skyzz Pedia');
    $showTopBar = true;
    require __DIR__ . '/views/layouts/iphone-head.php';
    echo '<main class="ios-shell"><section class="ios-card" style="text-align:center">';
    echo "<img src=\"{$e($app['logo_url'] ?? '/assets/img/logo.png')}\" alt=\"{$appName}\" style=\"width:60px;height:60px;border-radius:15px;object-fit:contain;margin-bottom:10px;border:0.5px solid var(--ios-border)\">";
    echo "<div><span class=\"ios-pill\">SKYZZ DAGET • {$e($code)}</span></div>";
    echo "<h1 class=\"ios-title\">{$title}</h1><p class=\"ios-sub\">{$desc}</p>";
    if ($daget) {
        $statusText = (!$daget['is_active'] || $expired || $slots <= 0)
            ? 'Kuota habis atau sudah kedaluwarsa'
            : ('Sisa kuota: ' . $slots . ' dari ' . (int)$daget['max_recipients'] . ' penerima');
        echo "<div class=\"ios-alert " . ((!$daget['is_active'] || $expired || $slots <= 0) ? 'ios-alert-warn' : 'ios-alert-ok') . "\" style=\"margin-bottom:16px;text-align:center\">{$e($statusText)}</div>";
        echo "<a class=\"ios-btn\" href=\"{$e($schemeUrl)}\" onclick=\"var t=setTimeout(function(){if(document.visibilityState==='visible')window.location.href=" . $e(json_encode($intentUrl)) . ";},900);window.addEventListener('pagehide',function(){clearTimeout(t);},{once:true});document.addEventListener('visibilitychange',function(){if(document.visibilityState!=='visible')clearTimeout(t);});\">Buka &amp; Klaim di Aplikasi {$appName}</a>";
    }
    echo "<a class=\"ios-btn ios-btn-secondary\" href=\"{$e($fallbackDownloadUrl)}\">{$e($fallbackBtnLabel)}</a>";
    echo '</section></main>';
    require __DIR__ . '/views/layouts/iphone-footer.php';
    exit;
}

// 3. /open/{...} — Verified Android App Link Landing & Dynamic Link Fallback (iPhone Style)
if (str_starts_with($path, 'open/') || $path === 'open') {
    $sub = trim(substr($path, 4), '/');
    if ($sub === 'motazr-pay-return') {
        $refLabel = trim((string)($_GET['client_ref'] ?? $_GET['uuid'] ?? ''));
        $appName = $e($app['app_name']);
        $pageTitle = 'Status Pembayaran — ' . ($app['app_name'] ?? 'Skyzz Pedia');
        $showTopBar = true;
        require __DIR__ . '/views/layouts/iphone-head.php';
        echo '<main class="ios-shell"><section class="ios-card" style="text-align:center">';
        echo '<div><span class="ios-pill">Status Pembayaran</span></div>';
        echo '<h1 class="ios-title">Kembali ke Aplikasi ' . $appName . '</h1>';
        echo '<p class="ios-sub">Pembayaran Anda sedang diverifikasi secara otomatis oleh sistem.' . ($refLabel !== '' ? ' Referensi: <strong>' . $e($refLabel) . '</strong>.' : '') . ' Saldo akan masuk otomatis setelah status terkonfirmasi lunas.</p>';
        echo "<a class=\"ios-btn\" href=\"{$e('intent://' . parse_url($baseUrl, PHP_URL_HOST) . '/open/motazr-pay-return#Intent;scheme=https;package=' . rawurlencode($pkg) . ';end')}\">Kembali ke Aplikasi {$appName}</a>";
        echo '</section></main>';
        require __DIR__ . '/views/layouts/iphone-footer.php';
        exit;
    }
    $label = 'Buka Konten di ' . $app['app_name'];
    if ($sub !== '' && !str_contains($sub, '/')) {
        $dlStmt = $pdo->prepare('SELECT * FROM deeplinks WHERE alias_code = :a AND is_active = 1 LIMIT 1');
        $dlStmt->execute([':a' => $sub]);
        if ($dl = $dlStmt->fetch()) {
            $label = (string)$dl['title'];
            $pdo->prepare('UPDATE deeplinks SET use_count = use_count + 1 WHERE id = :id')->execute([':id' => $dl['id']]);
            $pdo->prepare('INSERT INTO deeplink_clicks (deeplink_id, ip_address, user_agent, opened_in_app) VALUES (:did, :ip, :ua, 0)')
                ->execute([':did' => $dl['id'], ':ip' => Security::clientIp(), ':ua' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
        }
    }
    $appName = $e($app['app_name']);
    $intentUrl = 'intent://' . parse_url($baseUrl, PHP_URL_HOST) . '/open/' . ltrim($sub, '/')
        . '#Intent;scheme=https;package=' . rawurlencode($pkg)
        . ($hasExternalDownload ? ';S.browser_fallback_url=' . rawurlencode($fallbackDownloadUrl) : '')
        . ';end';

    $pageTitle = $label . ' — ' . ($app['app_name'] ?? 'Skyzz Pedia');
    $showTopBar = true;
    require __DIR__ . '/views/layouts/iphone-head.php';
    echo '<main class="ios-shell"><section class="ios-card" style="text-align:center">';
    echo "<img src=\"{$e($app['logo_url'] ?? '/assets/img/logo.png')}\" alt=\"{$appName}\" style=\"width:60px;height:60px;border-radius:15px;object-fit:contain;margin-bottom:10px;border:0.5px solid var(--ios-border)\">";
    echo '<div><span class="ios-pill">Verified App Link</span></div>';
    echo "<h1 class=\"ios-title\">{$e($label)}</h1>";
    echo '<p class="ios-sub">Tautan resmi Android App Links Skyzz Pedia. Ketuk tombol di bawah untuk langsung membuka halaman tujuan di aplikasi.</p>';
    echo "<a class=\"ios-btn\" href=\"{$e($intentUrl)}\">Buka di Aplikasi {$appName}</a>";
    echo "<a class=\"ios-btn ios-btn-secondary\" href=\"{$e($fallbackDownloadUrl)}\">{$e($fallbackBtnLabel)}</a>";
    echo '</section></main>';
    require __DIR__ . '/views/layouts/iphone-footer.php';
    exit;
}

// 4. /akun/account-deletion — Automatic Verified Google Play Web Account Deletion (iPhone Style)
if ($path === 'akun/account-deletion') {
    $done = false;
    $errorMsg = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $reason = trim((string)($_POST['reason'] ?? 'Penghapusan akun mandiri melalui web'));
        $confirm = isset($_POST['confirm_delete']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '' || !$confirm) {
            $errorMsg = 'Masukkan email valid, password akun Anda, dan centang konfirmasi penghapusan permanen.';
        } else {
            $uStmt = $pdo->prepare('SELECT * FROM users WHERE email = :e AND status <> "deleted" LIMIT 1');
            $uStmt->execute([':e' => $email]);
            $uRow = $uStmt->fetch();
            if (!$uRow || !Security::verifyPassword($password, (string)$uRow['password_hash'])) {
                $errorMsg = 'Email atau password tidak sesuai. Penghapusan otomatis dibatalkan demi keamanan akun Anda.';
            } else {
                $uid = (int)$uRow['id'];
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :uid')->execute([':uid' => $uid]);
                    $pdo->prepare('DELETE FROM user_devices WHERE user_id = :uid')->execute([':uid' => $uid]);
                    $pdo->prepare('DELETE FROM firebase_devices WHERE user_id = :uid')->execute([':uid' => $uid]);
                    $anonEmail = 'deleted_' . $uid . '_' . bin2hex(random_bytes(4)) . '@deleted.local';
                    $pdo->prepare(
                        'UPDATE users SET full_name = "Pengguna Dihapus", email = :em, phone = NULL,
                                          password_hash = "!DELETED!", app_pin_hash = NULL, trx_pin_hash = NULL,
                                          photo_url = NULL, google_sub = NULL, biometric_enabled = 0, status = "deleted"
                         WHERE id = :uid'
                    )->execute([':em' => $anonEmail, ':uid' => $uid]);
                    $pdo->prepare('INSERT INTO account_deletion_logs (original_user_id, email_hash, reason, source, ip_address) VALUES (:uid, :eh, :r, "web_auto", :ip)')
                        ->execute([':uid' => $uid, ':eh' => hash('sha256', $email), ':r' => mb_substr($reason, 0, 500), ':ip' => Security::clientIp()]);
                    $pdo->prepare('INSERT INTO account_deletion_requests (user_id, email, reason, status, processed_at) VALUES (:uid, :e, :r, "completed", NOW())')
                        ->execute([':uid' => $uid, ':e' => hash('sha256', $email), ':r' => mb_substr($reason, 0, 500)]);
                    $pdo->commit();
                    $done = true;
                } catch (Throwable) {
                    $pdo->rollBack();
                    $errorMsg = 'Gagal memproses penghapusan akun. Silakan coba sesaat lagi.';
                }
            }
        }
    }
    $appName = $e($app['app_name']);
    $pageTitle = 'Penghapusan Akun Otomatis — ' . ($app['app_name'] ?? 'Skyzz Pedia');
    $showTopBar = true;
    require __DIR__ . '/views/layouts/iphone-head.php';
    echo '<main class="ios-shell"><section class="ios-card">';
    echo '<div><span class="ios-pill ios-pill-err">Account Deletion</span></div>';
    echo "<h1 class=\"ios-title\">Penghapusan Akun {$appName}</h1>";
    echo '<div class="ios-alert ios-alert-warn" style="margin-bottom:16px"><strong>Dampak penghapusan otomatis:</strong> Semua sesi login langsung dicabut, data pribadi (nama, email, HP, foto, PIN, perangkat &amp; token FCM) segera dihapus permanen, dan catatan keuangan yang wajib disimpan dianonimkan sesuai kebijakan privasi.</div>';
    if ($done) {
        echo '<div class="ios-alert ios-alert-ok">Akun Skyzz Pedia Anda telah <strong>dihapus secara permanen</strong> dan seluruh sesi perangkat telah dicabut.</div>';
    } else {
        if ($errorMsg !== '') {
            echo '<div class="ios-alert ios-alert-err" style="margin-bottom:14px">' . $e($errorMsg) . '</div>';
        }
        echo '<form method="post">';
        echo '<div class="ios-field"><label>Email Akun Terdaftar</label><input class="ios-input" type="email" name="email" required placeholder="nama@email.com"></div>';
        echo '<div class="ios-field"><label>Konfirmasi Kata Sandi Akun</label><input class="ios-input" type="password" name="password" required placeholder="Masukkan kata sandi Anda"></div>';
        echo '<div class="ios-field"><label>Alasan Penghapusan (Opsional)</label><textarea class="ios-input" name="reason" rows="3" placeholder="Tuliskan alasan Anda" style="min-height:86px;resize:vertical"></textarea></div>';
        echo '<label style="display:flex;align-items:flex-start;gap:10px;font-size:13px;color:var(--ios-muted);margin:10px 0 16px;text-align:left"><input type="checkbox" name="confirm_delete" required style="margin-top:3px"> Saya memahami akun akan dihapus permanen secara otomatis dan tidak dapat dipulihkan.</label>';
        echo '<button type="submit" class="ios-btn ios-btn-danger">Hapus Akun Saya Secara Permanen</button>';
        echo '</form>';
    }
    echo '</section></main>';
    require __DIR__ . '/views/layouts/iphone-footer.php';
    exit;
}

// 5. Public Server Custom Pages (/kustom/{slug}, /privacy-policy, /kebijakan-layanan)
$pageSlug = str_starts_with($path, 'kustom/') ? substr($path, 7) : $path;
$pageSlug = preg_replace('/[^a-zA-Z0-9_-]/', '', $pageSlug);
$stmt = $pdo->prepare('SELECT * FROM custom_pages WHERE page_id = :pid AND enabled = 1 LIMIT 1');
$stmt->execute([':pid' => $pageSlug]);
$page = $stmt->fetch();
if (!$page) {
    require __DIR__ . '/views/errors/404.php';
    exit;
}
if ((int)$page['requires_login'] === 1) {
    require __DIR__ . '/views/errors/403.php';
    exit;
}

$rendered = PageRenderer::render($pdo, $app, $page, null);
if (($rendered['page_mode'] ?? '') === 'webview_url' && !empty($rendered['external_url'])) {
    header('Location: ' . $rendered['external_url']);
    exit;
}
echo (string)($rendered['rendered_html'] ?? '');

