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
require_once __DIR__ . '/core/Security.php';
require_once __DIR__ . '/core/ShortcodeEngine.php';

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

try {
    $pdo = Database::pdo();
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

// 1b. /turnstile-widget — Embedded Interactive Cloudflare Turnstile Widget for Android WebView Login & Register
if ($path === 'turnstile-widget') {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    $siteKey = trim((string)($settings['turnstile_site_key'] ?? ''));
    $enabled = ($settings['turnstile_enabled'] ?? '0') === '1' && $siteKey !== '';
    $purpose = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['purpose'] ?? 'login')) ?: 'login';
    $theme = in_array(($_GET['theme'] ?? 'auto'), ['light', 'dark', 'auto'], true) ? $_GET['theme'] : 'auto';
    $appName = $e($app['app_name'] ?? 'Skyzz Pedia');
    $siteKeySafe = $e($siteKey);
    $purposeSafe = $e($purpose);
    $themeSafe = $e($theme);
    $siteKeyJson = json_encode($siteKey, JSON_UNESCAPED_SLASHES);
    $purposeJson = json_encode($purpose, JSON_UNESCAPED_SLASHES);

    if (!$enabled) {
        echo "<!doctype html><html lang=\"id\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><style>body{margin:0;padding:8px;font-family:system-ui,sans-serif;background:transparent;color:#64748b;font-size:12px;text-align:center}</style></head><body><script>try{window.parent&&window.parent.postMessage({source:'skyzz_turnstile',event:'disabled',purpose:{$purposeJson},token:''},'*');}catch(_){}</script>Verifikasi Cloudflare Turnstile tidak aktif.</body></html>";
        exit;
    }

    echo <<<HTML
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
  <title>Verifikasi Keamanan — {$appName}</title>
  <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?onload=onTurnstileLoad" async defer></script>
  <style>
    html,body{margin:0;padding:0;background:transparent;font-family:system-ui,-apple-system,sans-serif;overflow:hidden}
    .wrap{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:74px;padding:4px 0;gap:6px}
    .st{font-size:11px;color:#64748b;text-align:center}
    .retry{display:none;border:1px solid #cbd5e1;background:#f8fafc;color:#0f172a;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer}
    @media (prefers-color-scheme:dark){.st{color:#94a3b8}.retry{background:#1e293b;color:#f8fafc;border-color:#334155}}
  </style>
</head>
<body>
  <div class="wrap">
    <div id="cfBox"></div>
    <div id="cfStatus" class="st">Memuat verifikasi Cloudflare Turnstile...</div>
    <button id="cfRetry" type="button" class="retry" onclick="resetWidget()">Muat Ulang Verifikasi</button>
  </div>
  <script>
    var widgetId = null;
    var purpose = {$purposeJson};
    function emit(ev, tok) {
      var msg = { source: 'skyzz_turnstile', event: ev, purpose: purpose, token: tok || '' };
      try { if (window.parent && window.parent !== window) window.parent.postMessage(msg, '*'); } catch (_) {}
      try { if (window.SkyzzTurnstile && typeof window.SkyzzTurnstile.onToken === 'function') window.SkyzzTurnstile.onToken(ev, tok || ''); } catch (_) {}
    }
    window.addEventListener('message', function(e) {
      if (e && e.data && e.data.source === 'skyzz_turnstile_cmd' && e.data.cmd === 'reset') {
        resetWidget();
      }
    });
    function resetWidget() {
      var st = document.getElementById('cfStatus');
      var rb = document.getElementById('cfRetry');
      if (rb) rb.style.display = 'none';
      if (st) st.textContent = 'Memuat ulang verifikasi...';
      emit('expired', '');
      try {
        if (window.turnstile && widgetId !== null) window.turnstile.reset(widgetId);
        else location.reload();
      } catch (_) { location.reload(); }
    }
    function onTurnstileLoad() {
      var st = document.getElementById('cfStatus');
      var rb = document.getElementById('cfRetry');
      try {
        widgetId = window.turnstile.render('#cfBox', {
          sitekey: {$siteKeyJson},
          action: '{$purposeSafe}',
          theme: '{$themeSafe}',
          callback: function(token) {
            if (st) st.textContent = 'Verifikasi keamanan berhasil.';
            if (rb) rb.style.display = 'none';
            emit('success', token);
          },
          'expired-callback': function() {
            if (st) st.textContent = 'Verifikasi kedaluwarsa, silakan centang ulang.';
            if (rb) rb.style.display = 'inline-block';
            emit('expired', '');
          },
          'error-callback': function() {
            if (st) st.textContent = 'Gagal memuat Cloudflare Turnstile. Ketuk Muat Ulang.';
            if (rb) rb.style.display = 'inline-block';
            emit('error', '');
          }
        });
        if (st) st.textContent = '';
      } catch (err) {
        if (st) st.textContent = 'Widget Turnstile tidak dapat dimuat.';
        if (rb) rb.style.display = 'inline-block';
        emit('error', '');
      }
    }
  </script>
</body>
</html>
HTML;
    exit;
}

// 2. /daget/{code} — SKYZZ DAGET Web Landing + App Link Fallback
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
    $intentUrl = 'intent://' . parse_url($baseUrl, PHP_URL_HOST) . '/daget/' . rawurlencode($code)
        . '#Intent;scheme=https;package=' . rawurlencode($pkg) . ';S.browser_fallback_url=' . rawurlencode($playUrl) . ';end';
    echo "<!doctype html><html lang=\"id\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>{$title} — {$appName}</title><style>body{margin:0;background:linear-gradient(135deg,#0A2540,#1B8EF2);min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:system-ui,-apple-system,sans-serif;padding:20px;color:#0A2540}.card{background:#fff;border-radius:24px;padding:28px;max-width:440px;width:100%;text-align:center;box-shadow:0 24px 60px rgba(0,0,0,.25)}.badge{display:inline-block;background:#EAF4FF;color:#0B4D8C;padding:6px 14px;border-radius:99px;font-weight:700;font-size:12px;margin-bottom:10px}.btn{display:block;width:100%;box-sizing:border-box;padding:14px;border-radius:14px;background:#1B8EF2;color:#fff;font-weight:800;text-decoration:none;margin-top:14px}.btn2{background:#0A2540}</style></head><body><div class=\"card\"><img src=\"/assets/img/logo.png\" alt=\"{$appName}\" style=\"width:64px;height:64px;border-radius:16px;object-fit:contain;margin-bottom:10px\"><div class=\"badge\">SKYZZ DAGET • {$e($code)}</div><h1 style=\"margin:6px 0;font-size:22px\">{$title}</h1><p style=\"color:#475569;font-size:14px\">{$desc}</p>";
    if ($daget) {
        $statusText = (!$daget['is_active'] || $expired || $slots <= 0)
            ? 'Kuota habis atau sudah kedaluwarsa'
            : ('Sisa kuota: ' . $slots . ' dari ' . (int)$daget['max_recipients'] . ' penerima');
        echo "<p style=\"font-weight:700;color:#0B4D8C\">{$e($statusText)}</p>";
        echo "<a class=\"btn\" href=\"{$e($intentUrl)}\">Buka &amp; Klaim di Aplikasi {$appName}</a>";
    }
    echo "<a class=\"btn btn2\" href=\"{$e($playUrl)}\">Unduh {$appName} di Google Play</a></div></body></html>";
    exit;
}

// 3. /open/{...} — Verified Android App Link Landing & Dynamic Link Fallback
if (str_starts_with($path, 'open/') || $path === 'open') {
    $sub = trim(substr($path, 4), '/');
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
        . '#Intent;scheme=https;package=' . rawurlencode($pkg) . ';S.browser_fallback_url=' . rawurlencode($playUrl) . ';end';
    echo "<!doctype html><html lang=\"id\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>{$e($label)} — {$appName}</title><style>body{margin:0;background:linear-gradient(135deg,#0A2540,#1B8EF2);min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:system-ui,sans-serif;padding:20px}.card{background:#fff;border-radius:24px;padding:28px;max-width:440px;width:100%;text-align:center;box-shadow:0 24px 60px rgba(0,0,0,.25)}.btn{display:block;width:100%;box-sizing:border-box;padding:14px;border-radius:14px;background:#1B8EF2;color:#fff;font-weight:800;text-decoration:none;margin-top:14px}.btn2{background:#0A2540}</style></head><body><div class=\"card\"><img src=\"/assets/img/logo.png\" alt=\"{$appName}\" style=\"width:64px;height:64px;object-fit:contain;margin-bottom:10px\"><h1 style=\"margin:6px 0;font-size:21px;color:#0A2540\">{$e($label)}</h1><p style=\"color:#475569;font-size:14px\">Tautan resmi Android App Links Skyzz Pedia. Jika aplikasi sudah terpasang, tekan tombol di bawah untuk langsung membuka halaman tujuan.</p><a class=\"btn\" href=\"{$e($intentUrl)}\">Buka di Aplikasi {$appName}</a><a class=\"btn btn2\" href=\"{$e($playUrl)}\">Pasang dari Google Play Store</a></div></body></html>";
    exit;
}

// 4. /akun/account-deletion — Automatic Verified Google Play Web Account Deletion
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
    echo "<!doctype html><html lang=\"id\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>Penghapusan Akun Otomatis — {$appName}</title><style>body{margin:0;background:#F4F8FC;font-family:system-ui,-apple-system,sans-serif;color:#0A2540;padding:24px}.card{max-width:560px;margin:24px auto;background:#fff;border-radius:18px;padding:28px;box-shadow:0 12px 30px rgba(10,37,64,.08)}h1{margin-top:0;color:#0A2540;font-size:22px}label{display:block;font-weight:600;margin:14px 0 6px}input[type=email],input[type=password],textarea{width:100%;box-sizing:border-box;padding:12px;border:1px solid #CBD5E1;border-radius:10px;font:inherit}button{margin-top:16px;width:100%;padding:13px;border:none;border-radius:10px;background:#DC2626;color:#fff;font-weight:700;cursor:pointer}.ok{background:#ECFDF5;border:1px solid #10B981;color:#065F46;padding:14px;border-radius:10px}.err{background:#FEF2F2;border:1px solid #EF4444;color:#991B1B;padding:12px;border-radius:10px;margin-bottom:12px}.warn{background:#FFF7ED;border:1px solid #FDBA74;color:#9A3412;padding:12px;border-radius:10px;font-size:13px}</style></head><body><div class=\"card\"><img src=\"/assets/img/logo.png\" alt=\"{$appName}\" style=\"height:52px;margin-bottom:12px\"><h1>Penghapusan Akun Permanen {$appName}</h1><div class=\"warn\"><strong>Dampak penghapusan otomatis:</strong> Semua sesi login langsung dicabut, data pribadi (nama, email, HP, foto, PIN, perangkat &amp; token FCM) segera dihapus, dan akun tidak dapat digunakan kembali. Catatan mutasi keuangan yang wajib disimpan secara hukum dianonimkan sesuai kebijakan privasi.</div>";
    if ($done) {
        echo '<div class="ok" style="margin-top:16px">Akun Skyzz Pedia Anda telah <strong>dihapus secara permanen</strong> dan seluruh sesi perangkat telah dicabut.</div>';
    } else {
        if ($errorMsg !== '') {
            echo '<div class="err" style="margin-top:14px">' . $e($errorMsg) . '</div>';
        }
        echo '<form method="post"><label>Email Akun Terdaftar</label><input type="email" name="email" required placeholder="nama@email.com"><label>Konfirmasi Kata Sandi Akun</label><input type="password" name="password" required placeholder="Masukkan kata sandi Anda"><label>Alasan Penghapusan (Opsional)</label><textarea name="reason" rows="3" placeholder="Tuliskan alasan Anda"></textarea><label style="display:flex;align-items:center;gap:8px;font-weight:500"><input type="checkbox" name="confirm_delete" required> Saya memahami akun akan dihapus permanen secara otomatis.</label><button type="submit">Hapus Akun Saya Secara Permanen</button></form>';
    }
    echo '</div></body></html>';
    exit;
}

// 5. Public Server Custom Pages (/kustom/{slug}, /privacy-policy, /kebijakan-layanan)
$pageSlug = str_starts_with($path, 'kustom/') ? substr($path, 7) : $path;
$pageSlug = preg_replace('/[^a-zA-Z0-9_-]/', '', $pageSlug);
$stmt = $pdo->prepare('SELECT * FROM custom_pages WHERE page_id = :pid AND enabled = 1 LIMIT 1');
$stmt->execute([':pid' => $pageSlug]);
$page = $stmt->fetch();
if (!$page) {
    http_response_code(404);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>404 — Skyzz Pedia</title></head><body style="font-family:system-ui;text-align:center;padding:48px;background:#F4F8FC;color:#0A2540"><h2>Halaman tidak ditemukan (404)</h2><p><a href="/admin/" style="color:#1B8EF2;font-weight:700">Buka Dashboard Admin</a></p></body></html>';
    exit;
}
if ((int)$page['requires_login'] === 1) {
    http_response_code(403);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Akses Terbatas</title></head><body style="font-family:system-ui;text-align:center;padding:48px"><h2>Halaman ini memerlukan login di aplikasi Skyzz Pedia.</h2></body></html>';
    exit;
}

$rendered = ShortcodeEngine::render((string)$page['unified_code'], $app, null);
$title = $e($page['name']);
echo "<!doctype html><html lang=\"id\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>{$title}</title></head><body>{$rendered}</body></html>";
