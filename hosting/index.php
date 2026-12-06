<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Public Server Web Entrypoint (Subdomain: https://app.septianfr.web.id)
 * Handles:
 *   /                     -> redirects to /admin/ (or /install.php if not yet configured)
 *   /kustom/{page_id}     -> renders enabled public custom page (server web page, NOT Android Deep Link)
 *   /privacy-policy       -> Google Play Privacy Policy page
 *   /kebijakan-layanan    -> Terms of Service page
 *   /akun/account-deletion-> Google Play Account Deletion form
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
        'theme_dark' => '#0B4D8C',
        'theme_light' => '#E8F4FE',
        'theme_accent' => '#FF6B00',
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
} catch (Throwable $e) {
    http_response_code(503);
    $installLink = file_exists(__DIR__ . '/install.php')
        ? '<p><a href="/install.php" style="display:inline-block;padding:12px 20px;background:#1B8EF2;color:#fff;border-radius:10px;text-decoration:none;font-weight:700">Buka Installer Setup cPanel</a></p>'
        : '';
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Skyzz Pedia — Persiapan Server</title></head><body style="font-family:system-ui;padding:36px;text-align:center;background:#F4F8FC;color:#0F1F33"><div style="max-width:520px;margin:40px auto;background:#fff;padding:28px;border-radius:16px;box-shadow:0 10px 30px rgba(0,0,0,.06)"><h2>Skyzz Pedia — Database Belum Terhubung</h2><p style="color:#475569">Pastikan <code>config/config.php</code> sudah diatur dengan kredensial MySQL cPanel dan <code>database/schema.sql</code> sudah diimpor.</p>' . $installLink . '</div></body></html>';
    exit;
}

// Google Play Compliant Web Account Deletion Page
if ($path === 'akun/account-deletion') {
    $submitted = false;
    $errorMsg = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $reason = trim((string)($_POST['reason'] ?? ''));
        if (!$email) {
            $errorMsg = 'Masukkan alamat email akun Skyzz Pedia yang valid.';
        } else {
            $uStmt = $pdo->prepare('SELECT id FROM users WHERE email = :e LIMIT 1');
            $uStmt->execute([':e' => $email]);
            $uRow = $uStmt->fetch();
            $pdo->prepare('INSERT INTO account_deletion_requests (user_id, email, reason) VALUES (:uid, :e, :r)')
                ->execute([':uid' => $uRow['id'] ?? null, ':e' => $email, ':r' => mb_substr($reason, 0, 500)]);
            $submitted = true;
        }
    }
    $appName = htmlspecialchars((string)$app['app_name'], ENT_QUOTES, 'UTF-8');
    echo "<!doctype html><html lang=\"id\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>Penghapusan Akun - {$appName}</title><style>body{margin:0;background:#F4F8FC;font-family:system-ui,-apple-system,sans-serif;color:#0F1F33;padding:24px}.card{max-width:560px;margin:24px auto;background:#fff;border-radius:18px;padding:28px;box-shadow:0 12px 30px rgba(11,77,140,.08)}h1{margin-top:0;color:#0B4D8C;font-size:22px}label{display:block;font-weight:600;margin:14px 0 6px}input,textarea{width:100%;box-sizing:border-box;padding:12px;border:1px solid #CBD5E1;border-radius:10px;font:inherit}button{margin-top:16px;width:100%;padding:13px;border:none;border-radius:10px;background:#DC2626;color:#fff;font-weight:700;cursor:pointer}.ok{background:#ECFDF5;border:1px solid #10B981;color:#065F46;padding:14px;border-radius:10px}.err{background:#FEF2F2;border:1px solid #EF4444;color:#991B1B;padding:12px;border-radius:10px;margin-bottom:12px}</style></head><body><div class=\"card\"><img src=\"/assets/img/logo.png\" alt=\"{$appName}\" style=\"height:52px;margin-bottom:12px\"><h1>Penghapusan Akun {$appName}</h1><p>Formulir resmi permintaan penghapusan akun untuk aplikasi Android <strong>com.skyzzpediapay.app.id</strong>. Permintaan diproses maksimal 7 hari kerja setelah verifikasi.</p>";
    if ($submitted) {
        echo '<div class="ok">Permintaan penghapusan akun Anda telah diterima dan tercatat di sistem Skyzz Pedia.</div>';
    } else {
        if ($errorMsg !== '') {
            echo '<div class="err">' . htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        echo '<form method="post"><label>Email Akun Terdaftar</label><input type="email" name="email" required placeholder="nama@email.com"><label>Alasan Penghapusan (Opsional)</label><textarea name="reason" rows="3" placeholder="Tuliskan alasan Anda"></textarea><button type="submit">Ajukan Penghapusan Akun</button></form>';
    }
    echo '</div></body></html>';
    exit;
}

// Public Server Custom Pages (/kustom/{slug}, /privacy-policy, /kebijakan-layanan)
$pageSlug = str_starts_with($path, 'kustom/') ? substr($path, 7) : $path;
$pageSlug = preg_replace('/[^a-zA-Z0-9_-]/', '', $pageSlug);
$stmt = $pdo->prepare('SELECT * FROM custom_pages WHERE page_id = :pid AND enabled = 1 LIMIT 1');
$stmt->execute([':pid' => $pageSlug]);
$page = $stmt->fetch();
if (!$page) {
    http_response_code(404);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>404 - Skyzz Pedia</title></head><body style="font-family:system-ui;text-align:center;padding:48px"><h2>Halaman tidak ditemukan</h2><p><a href="/admin/">Buka Dashboard Admin</a></p></body></html>';
    exit;
}
if ((int)$page['requires_login'] === 1) {
    http_response_code(403);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Akses Terbatas</title></head><body style="font-family:system-ui;text-align:center;padding:48px"><h2>Halaman ini memerlukan login di aplikasi Skyzz Pedia.</h2></body></html>';
    exit;
}

$rendered = ShortcodeEngine::render((string)$page['unified_code'], $app, null);
$title = htmlspecialchars((string)$page['name'], ENT_QUOTES, 'UTF-8');
echo "<!doctype html><html lang=\"id\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>{$title}</title></head><body>{$rendered}</body></html>";
