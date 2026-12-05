<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Public Web Entrypoint
 * Serves Google Play compliant Legal Pages (/privacy-policy, /kebijakan-layanan, /akun/account-deletion),
 * Public Custom Page previews (/kustom/{slug}), and App Link Web Fallbacks (/open/{path}).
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
    $app = $pdo->query('SELECT * FROM applications ORDER BY id ASC LIMIT 1')->fetch() ?: [
        'app_name' => 'Skyzz Pedia',
        'store_name' => 'Skyzz Pedia',
        'package_name' => 'com.skyzzpediapay.app.id',
        'theme_primary' => '#1B8EF2',
        'theme_dark' => '#0B4D8C',
        'theme_accent' => '#FF6B00',
        'website_url' => 'https://app.septianfr.web.id',
        'admin_email' => 'support@septianfr.web.id',
        'admin_whatsapp' => '6281234567890',
        'settings_json' => '{}',
    ];
    $app['settings'] = json_decode((string)($app['settings_json'] ?? '{}'), true) ?: [];
} catch (Throwable $e) {
    http_response_code(503);
    echo '<!doctype html><html><head><meta charset="utf-8"><title>Skyzz Pedia</title></head><body style="font-family:system-ui;padding:32px;text-align:center"><h2>Skyzz Pedia sedang menyiapkan database</h2><p>Pastikan config/config.php telah diatur dan database/schema.sql telah diimpor.</p></body></html>';
    exit;
}

// 1. Account Deletion Web Page (Mandatory for Google Play Store Policy)
if ($path === 'akun/account-deletion') {
    $submitted = false;
    $errorMsg = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $reason = trim((string)($_POST['reason'] ?? ''));
        if (!$email) {
            $errorMsg = 'Masukkan alamat email akun Skyzz Pedia yang valid.';
        } else {
            $mStmt = $pdo->prepare('SELECT id FROM members WHERE email = :e LIMIT 1');
            $mStmt->execute([':e' => $email]);
            $memberRow = $mStmt->fetch();
            $pdo->prepare('INSERT INTO account_deletion_requests (member_id, email, reason) VALUES (:mid, :e, :r)')
                ->execute([':mid' => $memberRow['id'] ?? null, ':e' => $email, ':r' => mb_substr($reason, 0, 500)]);
            $submitted = true;
        }
    }
    $appName = htmlspecialchars((string)$app['app_name'], ENT_QUOTES, 'UTF-8');
    echo "<!doctype html><html lang=\"id\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>Penghapusan Akun - {$appName}</title><style>body{margin:0;background:#F4F8FC;font-family:system-ui,-apple-system,sans-serif;color:#102033;padding:24px}.card{max-width:560px;margin:24px auto;background:#fff;border-radius:18px;padding:28px;box-shadow:0 12px 30px rgba(11,77,140,.08)}h1{margin-top:0;color:#0B4D8C;font-size:22px}label{display:block;font-weight:600;margin:14px 0 6px}input,textarea{width:100%;box-sizing:border-box;padding:12px;border:1px solid #CBD5E1;border-radius:10px;font:inherit}button{margin-top:16px;width:100%;padding:13px;border:none;border-radius:10px;background:#DC2626;color:#fff;font-weight:700;cursor:pointer}.ok{background:#ECFDF5;border:1px solid #10B981;color:#065F46;padding:14px;border-radius:10px}.err{background:#FEF2F2;border:1px solid #EF4444;color:#991B1B;padding:12px;border-radius:10px;margin-bottom:12px}</style></head><body><div class=\"card\"><img src=\"/assets/img/logo.png\" alt=\"{$appName}\" style=\"height:52px;margin-bottom:12px\"><h1>Permintaan Penghapusan Akun {$appName}</h1><p>Anda dapat meminta penghapusan akun dan data pribadi terkait aplikasi Android <strong>com.skyzzpediapay.app.id</strong> melalui formulir ini. Permintaan diproses maksimal 7 hari kerja setelah verifikasi.</p><p style=\"font-size:13px;color:#475569\">Catatan: Riwayat transaksi keuangan tertentu dapat tetap diarsipkan secara terbatas sesuai ketentuan hukum dan audit akuntansi yang berlaku.</p>";
    if ($submitted) {
        echo '<div class="ok">Permintaan penghapusan akun Anda telah diterima dan dicatat. Tim Skyzz Pedia akan menghubungi email Anda untuk konfirmasi akhir.</div>';
    } else {
        if ($errorMsg !== '') {
            echo '<div class="err">' . htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        echo '<form method="post"><label>Email Akun Terdaftar</label><input type="email" name="email" required placeholder="nama@email.com"><label>Alasan Penghapusan (Opsional)</label><textarea name="reason" rows="3" placeholder="Tuliskan alasan Anda"></textarea><button type="submit">Ajukan Penghapusan Akun</button></form>';
    }
    echo '</div></body></html>';
    exit;
}

// 2. Legal Pages or Public Custom Pages (/privacy-policy, /kebijakan-layanan, /kustom/{slug})
$pageSlug = $path;
if (str_starts_with($path, 'kustom/')) {
    $pageSlug = substr($path, 7);
}
if (str_starts_with($path, 'open/')) {
    $sub = substr($path, 5);
    $schemeTarget = 'skyzzpedia://' . htmlspecialchars($sub, ENT_QUOTES, 'UTF-8');
    echo "<!doctype html><html lang=\"id\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>Buka di Skyzz Pedia</title><meta http-equiv=\"refresh\" content=\"1;url={$schemeTarget}\"></head><body style=\"font-family:system-ui;text-align:center;padding:48px 20px;background:#F4F8FC\"><img src=\"/assets/img/logo.png\" style=\"height:72px\"><h2>Membuka Skyzz Pedia...</h2><p><a href=\"{$schemeTarget}\" style=\"display:inline-block;padding:12px 24px;background:#1B8EF2;color:#fff;text-decoration:none;border-radius:10px;font-weight:700\">Buka Aplikasi</a></p></body></html>";
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM app_pages WHERE page_id = :pid AND enabled = 1 LIMIT 1');
$stmt->execute([':pid' => $pageSlug]);
$page = $stmt->fetch();
if (!$page) {
    http_response_code(404);
    echo '<!doctype html><html><head><meta charset="utf-8"><title>404 - Skyzz Pedia</title></head><body style="font-family:system-ui;text-align:center;padding:48px"><h2>Halaman tidak ditemukan</h2></body></html>';
    exit;
}
if ((int)$page['requires_login'] === 1) {
    http_response_code(403);
    echo '<!doctype html><html><head><meta charset="utf-8"><title>Khusus Aplikasi</title></head><body style="font-family:system-ui;text-align:center;padding:48px"><h2>Halaman ini memerlukan login di aplikasi Skyzz Pedia.</h2></body></html>';
    exit;
}

$rendered = ShortcodeEngine::render((string)$page['unified_code'], $app, null);
$title = htmlspecialchars((string)$page['name'], ENT_QUOTES, 'UTF-8');
echo "<!doctype html><html lang=\"id\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>{$title}</title></head><body>{$rendered}</body></html>";
