<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — One-Click cPanel Subdomain Web Installer & Diagnostic
 * Target Subdomain : https://app.septianfr.web.id
 * Target Path      : /home/caspedia/app.septianfr.web.id/
 * Auto-locks after installation is completed. Delete this file after setup.
 */

$rootDir = __DIR__;
$lockFile = $rootDir . '/config/.installed.lock';
$configFile = $rootDir . '/config/config.php';
$schemaFile = $rootDir . '/database/schema.sql';

// Auto-lock check
if (file_exists($lockFile) && file_exists($configFile)) {
    http_response_code(403);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Installer Terkunci</title></head><body style="font-family:system-ui;background:#F3F6FA;padding:36px;text-align:center"><div style="max-width:480px;margin:40px auto;background:#fff;padding:28px;border-radius:16px"><h2>Instalasi Sudah Selesai</h2><p>Installer otomatis dikunci demi keamanan. Silakan hapus file <code>install.php</code> melalui File Manager cPanel.</p><p><a href="/admin/" style="display:inline-block;padding:11px 20px;background:#1B8EF2;color:#fff;border-radius:10px;text-decoration:none;font-weight:700">Masuk Dashboard Admin</a></p></div></body></html>';
    exit;
}

$checks = [
    ['label' => 'Versi PHP >= 8.2 (' . PHP_VERSION . ')', 'ok' => version_compare(PHP_VERSION, '8.2.0', '>=')],
    ['label' => 'Ekstensi PDO MySQL', 'ok' => extension_loaded('pdo_mysql')],
    ['label' => 'Ekstensi cURL (H2H & FCM)', 'ok' => extension_loaded('curl')],
    ['label' => 'Ekstensi OpenSSL', 'ok' => extension_loaded('openssl')],
    ['label' => 'Ekstensi Fileinfo (Upload Gambar)', 'ok' => extension_loaded('fileinfo')],
    ['label' => 'Folder config/ dapat ditulis', 'ok' => is_writable($rootDir . '/config')],
    ['label' => 'File .htaccess subdomain tersedia', 'ok' => file_exists($rootDir . '/.htaccess')],
    ['label' => 'File database/schema.sql tersedia', 'ok' => file_exists($schemaFile)],
];

$err = '';
$done = false;
$installedSummary = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $baseUrl = rtrim(trim((string)($_POST['base_url'] ?? 'https://app.septianfr.web.id')), '/');
    $dbHost = trim((string)($_POST['db_host'] ?? 'localhost'));
    $dbPort = trim((string)($_POST['db_port'] ?? '3306'));
    $dbName = trim((string)($_POST['db_name'] ?? ''));
    $dbUser = trim((string)($_POST['db_user'] ?? ''));
    $dbPass = (string)($_POST['db_pass'] ?? '');
    $admUser = strtolower(preg_replace('/[^a-zA-Z0-9_.-]/', '', trim((string)($_POST['admin_user'] ?? 'admin'))));
    $admEmail = strtolower(trim((string)($_POST['admin_email'] ?? 'admin@septianfr.web.id')));
    $admPass = (string)($_POST['admin_pass'] ?? '');

    if ($dbName === '' || $dbUser === '') {
        $err = 'Nama Database dan User Database MySQL cPanel wajib diisi.';
    } elseif ($admUser === '' || !filter_var($admEmail, FILTER_VALIDATE_EMAIL) || strlen($admPass) < 8) {
        $err = 'Username admin, email valid, dan password minimal 8 karakter wajib diisi.';
    } else {
        try {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName);
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

            // Import schema.sql cleanly statement-by-statement
            $sqlRaw = file_get_contents($schemaFile);
            if ($sqlRaw === false) {
                throw new RuntimeException('Gagal membaca database/schema.sql');
            }
            $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
            foreach (splitSqlStatements($sqlRaw) as $stmtSql) {
                if ($stmtSql !== '') {
                    $pdo->exec($stmtSql);
                }
            }
            $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

            // Create / update Super Admin with native PHP Argon2id/Bcrypt hash
            $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
            $hash = password_hash($admPass, $algo);
            $pdo->prepare(
                'INSERT INTO admins (role_id, username, email, full_name, password_hash, is_active)
                 VALUES (1, :u, :e, "Super Administrator", :h, 1)
                 ON DUPLICATE KEY UPDATE email = VALUES(email), password_hash = VALUES(password_hash), is_active = 1'
            )->execute([':u' => $admUser, ':e' => $admEmail, ':h' => $hash]);

            // Sync website URL in app_configs
            $pdo->prepare(
                'UPDATE app_configs SET website_url = :w, privacy_policy_url = :p, terms_url = :t, account_deletion_url = :d ORDER BY id ASC LIMIT 1'
            )->execute([
                ':w' => $baseUrl,
                ':p' => $baseUrl . '/privacy-policy',
                ':t' => $baseUrl . '/kebijakan-layanan',
                ':d' => $baseUrl . '/akun/account-deletion',
            ]);

            // Ensure uploads directories exist
            foreach (['uploads', 'uploads/qris', 'uploads/topups', 'uploads/trx_proofs', 'uploads/avatars'] as $dir) {
                $full = $rootDir . '/' . $dir;
                if (!is_dir($full)) {
                    @mkdir($full, 0755, true);
                }
            }

            // Generate strong secrets & write config/config.php
            $tokenSecret = bin2hex(random_bytes(32));
            $cronSecret = bin2hex(random_bytes(24));
            $cfgExport = "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export([
                'app_env' => 'production',
                'base_url' => $baseUrl,
                'hosting_root' => $rootDir,
                'timezone' => 'Asia/Jakarta',
                'db' => [
                    'host' => $dbHost,
                    'port' => $dbPort,
                    'name' => $dbName,
                    'user' => $dbUser,
                    'pass' => $dbPass,
                    'charset' => 'utf8mb4',
                ],
                'security' => [
                    'token_secret' => $tokenSecret,
                    'cron_secret' => $cronSecret,
                    'access_ttl_seconds' => 86400,
                    'refresh_ttl_seconds' => 2592000,
                    'admin_ttl_seconds' => 43200,
                    'cors_origins' => [$baseUrl],
                    'rate_limit_per_minute' => 240,
                    'upload_max_bytes' => 3145728,
                    'upload_dir' => $rootDir . '/uploads',
                ],
            ], true) . ";\n";

            if (file_put_contents($configFile, $cfgExport, LOCK_EX) === false) {
                throw new RuntimeException('Gagal menulis config/config.php. Periksa izin folder config/ (chmod 755).');
            }
            @file_put_contents($lockFile, 'installed:' . gmdate('c'));

            $done = true;
            $installedSummary = [
                'root' => $rootDir,
                'base_url' => $baseUrl,
                'admin_user' => $admUser,
                'cron_cmd' => '/usr/local/bin/php ' . $rootDir . '/cron/runner.php >/dev/null 2>&1',
            ];
        } catch (Throwable $e) {
            $err = 'Instalasi gagal: ' . $e->getMessage();
        }
    }
}

function splitSqlStatements(string $sql): array
{
    $stmts = [];
    $buf = '';
    $inSingle = false;
    $inDouble = false;
    $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';
        if (!$inSingle && !$inDouble && $ch === '-' && $next === '-') {
            while ($i < $len && $sql[$i] !== "\n") {
                $i++;
            }
            continue;
        }
        if ($ch === "'" && !$inDouble) {
            $escaped = ($i > 0 && $sql[$i - 1] === '\\');
            if (!$escaped) {
                $inSingle = !$inSingle;
            }
        } elseif ($ch === '"' && !$inSingle) {
            $escaped = ($i > 0 && $sql[$i - 1] === '\\');
            if (!$escaped) {
                $inDouble = !$inDouble;
            }
        }
        if ($ch === ';' && !$inSingle && !$inDouble) {
            $trim = trim($buf);
            if ($trim !== '') {
                $stmts[] = $trim;
            }
            $buf = '';
            continue;
        }
        $buf .= $ch;
    }
    if (trim($buf) !== '') {
        $stmts[] = trim($buf);
    }
    return $stmts;
}

$e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Installer Skyzz Pedia — cPanel Subdomain</title>
  <style>
    body{margin:0;font-family:system-ui,-apple-system,sans-serif;background:#F3F6FA;color:#102033;padding:20px}
    .wrap{max-width:740px;margin:16px auto;background:#fff;border-radius:18px;padding:28px;box-shadow:0 16px 40px rgba(11,77,140,.08)}
    .brand{display:flex;align-items:center;gap:14px;margin-bottom:20px}
    .brand img{width:52px;height:52px;border-radius:12px;border:1px solid #E2E9F2;padding:3px}
    h1{margin:0;font-size:21px;color:#0B4D8C}
    .sub{font-size:13px;color:#5F7085;margin-top:2px}
    .checks{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-bottom:20px}
    .chk{padding:9px 12px;border-radius:10px;font-size:12.5px;border:1px solid #E2E9F2;background:#F8FAFC}
    .chk.ok{border-color:#86EFAC;background:#F0FDF4;color:#166534}
    .chk.no{border-color:#FCA5A5;background:#FEF2F2;color:#991B1B}
    .grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
    label{display:block;font-size:12px;font-weight:700;color:#475569;margin-bottom:4px}
    input{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #CBD5E1;border-radius:10px;font:inherit;margin-bottom:10px}
    .btn{display:inline-block;width:100%;padding:13px;border:0;border-radius:12px;background:#1B8EF2;color:#fff;font-weight:800;font-size:14px;cursor:pointer;text-align:center;text-decoration:none}
    .err{background:#FEF2F2;border:1px solid #EF4444;color:#991B1B;padding:12px;border-radius:10px;margin-bottom:14px;font-size:13px}
    .okbox{background:#F0FDF4;border:1px solid #22C55E;color:#14532D;padding:16px;border-radius:12px;margin-bottom:16px}
    code{background:#EEF2F6;padding:2px 6px;border-radius:6px;font-size:12px}
    @media(max-width:640px){.checks,.grid{grid-template-columns:1fr}}
  </style>
</head>
<body>
  <div class="wrap">
    <div class="brand">
      <img src="/assets/img/logo.png" alt="Skyzz Pedia">
      <div>
        <h1>Skyzz Pedia — Installer cPanel Subdomain</h1>
        <div class="sub">Folder Terdeteksi: <code><?= $e($rootDir) ?></code></div>
      </div>
    </div>

    <?php if ($done): ?>
      <div class="okbox">
        <h3 style="margin-top:0">Instalasi Berhasil &amp; Server Siap Digunakan!</h3>
        <p>Database telah diimpor, akun Super Admin <strong><?= $e($installedSummary['admin_user']) ?></strong> telah aktif, dan <code>config/config.php</code> telah dibuat.</p>
        <p><strong>Perintah Cron Job cPanel (Setiap 1 Menit):</strong><br><code><?= $e($installedSummary['cron_cmd']) ?></code></p>
        <p><strong>PENTING:</strong> Hapus file <code>install.php</code> dari <code><?= $e($installedSummary['root']) ?></code> demi keamanan.</p>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <a class="btn" href="/admin/">Buka Dashboard Admin Sekarang</a>
        <a class="btn" style="background:#0B4D8C" href="/api/v1/app/health" target="_blank">Tes JSON API /api/v1/app/health</a>
      </div>
    <?php else: ?>
      <div class="checks">
        <?php foreach ($checks as $c): ?>
          <div class="chk <?= $c['ok'] ? 'ok' : 'no' ?>"><?= $c['ok'] ? '&#10004;' : '&#10008;' ?> <?= $e($c['label']) ?></div>
        <?php endforeach; ?>
      </div>
      <?php if ($err !== ''): ?><div class="err"><?= $e($err) ?></div><?php endif; ?>
      <form method="post" autocomplete="off">
        <h3>1. Konfigurasi Subdomain &amp; Database MySQL cPanel</h3>
        <label>URL Subdomain Utama</label>
        <input name="base_url" value="<?= $e($_POST['base_url'] ?? 'https://app.septianfr.web.id') ?>" required>
        <div class="grid">
          <div><label>MySQL Host</label><input name="db_host" value="<?= $e($_POST['db_host'] ?? 'localhost') ?>" required></div>
          <div><label>MySQL Port</label><input name="db_port" value="<?= $e($_POST['db_port'] ?? '3306') ?>" required></div>
          <div><label>Nama Database (mis. caspedia_skyzz)</label><input name="db_name" value="<?= $e($_POST['db_name'] ?? '') ?>" required></div>
          <div><label>User Database (mis. caspedia_user)</label><input name="db_user" value="<?= $e($_POST['db_user'] ?? '') ?>" required></div>
        </div>
        <label>Password Database MySQL</label>
        <input type="password" name="db_pass" value="">

        <h3>2. Buat Akun Super Admin Panel</h3>
        <div class="grid">
          <div><label>Username Admin</label><input name="admin_user" value="<?= $e($_POST['admin_user'] ?? 'admin') ?>" required></div>
          <div><label>Email Admin</label><input type="email" name="admin_email" value="<?= $e($_POST['admin_email'] ?? 'admin@septianfr.web.id') ?>" required></div>
        </div>
        <label>Password Super Admin (minimal 8 karakter)</label>
        <input type="password" name="admin_pass" required minlength="8" placeholder="Buat password kuat untuk login admin">
        <button class="btn" type="submit">Instal Database &amp; Aktifkan Server Sekarang</button>
      </form>
    <?php endif; ?>
  </div>
</body>
</html>
