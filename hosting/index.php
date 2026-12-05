<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Public Server Web Entrypoint
 * Serves /kustom/{id_halaman} (server web page, NOT Android Deep Link),
 * /privacy-policy, /kebijakan-layanan, and /akun/account-deletion.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/core/Security.php';
require_once __DIR__ . '/core/ShortcodeEngine.php';

$path = trim((string)($_GET['path'] ?? ''), '/');
if ($path === '') {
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
        'website_url' => 'https://app.septianfr.web.id',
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
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Skyzz Pedia</title></head><body style="font-family:system-ui;padding:36px;text-align:center"><h2>Skyzz Pedia — Persiapan Database</h2><p>Impor database/schema.sql dan atur config/config.php pada cPanel hosting Anda.</p></body></html>';
    exit;
}

// Google Play Compliant Web Account Deletion Page
if ($path === 'akun/account-deletion') {
    $submitted = false;
    $errorMsg = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
    echo "<!doctype html><html lang=\"id\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>Penghapusan Akun - {$appName}</title><style>body{margin:0;background:#F4F8FC;font-family:system-ui,-apple-system,sans-serif;color:#0F1F33;padding:24px}.card{max-width:560px;margin:24px auto;background:#fff;border-radius:18px;padding:28px;box-shadow:0 12px 30px rgba(11,77,140,.08)}h1{margin-top:0;color:#0B4D8C;font-size:22px}label{display:block;font-weight:600;margin:14px 0 6px}input,textarea{width:100%;box-sizing:border-box;padding:12px;border:1px solid #CBD5E1;border-radius:10px;font:inherit}button{margin-top:16px;width:100%;padding:13px;border:none;border-radius:10px;background:#DC2626;color:#fff;font-weight:700;cursor:pointer}.ok{background:#ECFDF5;border:1px solid #10B981;color:#065F46;padding:14px;border-radius:10px}.err{background:#FEF2F2;border:1px solid #EF4444;color:#991B1B;padding:12px;border-radius:10px;margin-bottom:12px}</style></head><body><div class=\"card\"><img src=\"/assets/img/logo.png\" alt=\"{$appName}\" style=\"height:52px;margin-bottom:12px\"><h1>Penghapusan Akun {$appName}</h1><p>Formulir resmi permintaan penghapusan akun dan data pribadi untuk aplikasi Android <strong>com.skyzzpediapay.app.id</strong>. Permintaan akan diproses maksimal 7 hari kerja setelah verifikasi.</p><p style=\"font-size:13px;color:#475569\">Catatan: Log transaksi finansial tertentu dapat diarsipkan terbatas sesuai ketentuan hukum dan audit akuntansi.</p>";
    if ($submitted) {
        echo '<div class="ok">Permintaan penghapusan akun Anda telah diterima. Tim dukungan Skyzz Pedia akan menghubungi email Anda.</div>';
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
$stmt = $pdo->prepare('SELECT * FROM custom_pages WHERE page_id = :pid AND enabled = 1 LIMIT 1');
$stmt->execute([':pid' => $pageSlug]);
$page = $stmt->fetch();
if (!$page) {
    http_response_code(404);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>404 - Skyzz Pedia</title></head><body style="font-family:system-ui;text-align:center;padding:48px"><h2>Halaman tidak ditemukan</h2></body></html>';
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
