<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Standalone Unified Single-File Cloudflare Turnstile Gate
 * Path   : /turnstile-gate/index.php (accessible directly at https://app.septianfr.web.id/turnstile-gate?mode=login)
 * Drop-in: Zero modifications required to .htaccess, index.php, or any other hosting file.
 *
 * Handles:
 *   GET  (?mode=login|register|widget&purpose=login|register&theme=auto|light|dark)
 *        -> Minimalist iPhone UI + Cloudflare Turnstile + optional reCAPTCHA v3 + Honeypot + HMAC Dwell Token
 *   POST (action=ticket|login|register)
 *        -> Anti-spam detection (honeypot + dwell timing + Turnstile siteverify + optional reCAPTCHA v3),
 *           logs bot/VPS spam attempts to security_events, issues single-use gate_ticket OR executes login/register.
 */

ini_set('display_errors', '0');

$rootDir = dirname(__DIR__);

/* ==========================================================================
   1. Self-Contained Config & Database Loader (No Required Sibling Upgrades)
   ========================================================================== */
$loadConfig = static function () use ($rootDir): array {
    $local = $rootDir . '/config/config.php';
    $example = $rootDir . '/config/config.example.php';
    $raw = file_exists($local) ? require $local : (file_exists($example) ? require $example : []);
    if (!is_array($raw)) {
        $raw = [];
    }
    $sec = is_array($raw['security'] ?? null) ? $raw['security'] : [];
    $tokenSecret = trim((string)($sec['token_secret'] ?? ''));
    if ($tokenSecret === '') {
        $tokenSecret = hash('sha256', $rootDir . '|' . php_uname('n') . '|skyzzpedia');
    }
    $baseUrl = rtrim((string)($raw['base_url'] ?? 'https://app.septianfr.web.id'), '/');
    $cors = $sec['cors_origins'] ?? $sec['allowed_origins'] ?? [$baseUrl];
    $db = is_array($raw['db'] ?? null) ? $raw['db'] : [];

    $tz = (string)($raw['timezone'] ?? 'Asia/Jakarta');
    @date_default_timezone_set($tz);

    return [
        'base_url' => $baseUrl,
        'db' => [
            'host' => (string)($db['host'] ?? 'localhost'),
            'port' => (string)($db['port'] ?? '3306'),
            'name' => (string)($db['name'] ?? ''),
            'user' => (string)($db['user'] ?? ''),
            'pass' => (string)($db['pass'] ?? ''),
            'charset' => (string)($db['charset'] ?? 'utf8mb4'),
        ],
        'security' => [
            'token_secret' => $tokenSecret,
            'access_ttl_seconds' => (int)($sec['access_ttl_seconds'] ?? $sec['access_token_ttl'] ?? 86400),
            'refresh_ttl_seconds' => (int)($sec['refresh_ttl_seconds'] ?? $sec['refresh_token_ttl'] ?? 2592000),
            'cors_origins' => is_array($cors) ? $cors : [$baseUrl],
        ],
    ];
};

$cfg = $loadConfig();
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

$sendCors = static function () use ($cfg): void {
    $origins = $cfg['security']['cors_origins'] ?? [];
    $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin !== '' && (in_array('*', $origins, true) || in_array($origin, $origins, true))) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-App-Id, X-App-Package, X-App-Version, X-App-Version-Code, X-Device-Uuid, X-Turnstile-Token, X-Gate-Ticket, X-Recaptcha-Token, X-Recaptcha-Pass, X-Request-Timestamp, X-Request-Nonce, X-Play-Integrity-Token');
};

$jsonOut = static function (array $payload, int $status = 200) use ($sendCors): never {
    $sendCors();
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

$jsonErr = static function (string $msg, string $code = 'ERROR', int $status = 400, mixed $details = null) use ($jsonOut): never {
    $out = ['success' => false, 'error_code' => $code, 'message' => $msg];
    if ($details !== null) {
        $out['data'] = $details;
    }
    $jsonOut($out, $status);
};

$jsonOk = static function (mixed $data = null, string $msg = 'OK', int $status = 200) use ($jsonOut): never {
    $jsonOut(['success' => true, 'message' => $msg, 'data' => $data], $status);
};

if ($method === 'OPTIONS') {
    $sendCors();
    http_response_code(204);
    exit;
}

$getHeader = static function (string $name): string {
    $upper = strtoupper(str_replace('-', '_', $name));
    foreach (['HTTP_' . $upper, 'REDIRECT_HTTP_' . $upper, $upper] as $k) {
        if (!empty($_SERVER[$k])) {
            return trim((string)$_SERVER[$k]);
        }
    }
    return '';
};

$clientIp = static function (): string {
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    $cfIp = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
    if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP)) {
        if ($remote === '127.0.0.1' || $remote === '::1') {
            return $cfIp;
        }
        $cfCidrs = [
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
            '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
            '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        ];
        if (filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ipLong = ip2long($remote);
            if ($ipLong !== false) {
                foreach ($cfCidrs as $cidr) {
                    [$net, $bitsStr] = explode('/', $cidr, 2);
                    $netLong = ip2long($net);
                    $bits = (int)$bitsStr;
                    if ($netLong !== false) {
                        $mask = $bits === 0 ? 0 : (-1 << (32 - $bits));
                        if (($ipLong & $mask) === ($netLong & $mask)) {
                            return $cfIp;
                        }
                    }
                }
            }
        }
    }
    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
};

$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

try {
    $db = $cfg['db'];
    if ($db['name'] === '' || $db['user'] === '') {
        throw new RuntimeException('CONFIG_DB_INCOMPLETE');
    }
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $db['host'], $db['port'], $db['name'], $db['charset']);
    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $app = $pdo->query('SELECT * FROM app_configs ORDER BY id ASC LIMIT 1')->fetch() ?: [
        'app_id' => 'APP-SKYZZ-001',
        'app_name' => 'Skyzz Pedia',
        'store_name' => 'Skyzz Pedia',
        'logo_url' => '/assets/img/logo.png',
        'website_url' => $cfg['base_url'],
        'admin_whatsapp' => '',
        'admin_email' => '',
    ];
    $settings = [];
    foreach ($pdo->query('SELECT setting_key, setting_value FROM app_settings')->fetchAll() as $row) {
        $settings[(string)$row['setting_key']] = (string)$row['setting_value'];
    }
} catch (Throwable $ex) {
    if ($method === 'POST') {
        $jsonErr('Database server belum terhubung atau konfigurasi DB belum lengkap.', 'SERVER_UNAVAILABLE', 503);
    }
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Skyzz Pedia — Server Belum Siap</title></head><body style="margin:0;padding:28px;font-family:-apple-system,BlinkMacSystemFont,sans-serif;background:#F2F2F7;color:#1C1C1E;display:flex;align-items:center;justify-content:center;min-height:100vh"><div style="max-width:420px;width:100%;background:#fff;border-radius:20px;padding:24px;box-shadow:0 4px 20px rgba(0,0,0,.05)"><h2 style="margin:0 0 8px;font-size:20px">Server Belum Terhubung</h2><p style="margin:0;font-size:14px;color:#6E6E73;line-height:1.5">Pastikan <code>config/config.php</code> dan tabel database Skyzz Pedia sudah terpasang di cPanel.</p></div></body></html>';
    exit;
}

$tokenSecret = (string)$cfg['security']['token_secret'];
$ip = $clientIp();

$b64UrlEncode = static fn(string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');

$signDwell = static fn(string $purpose, string $ipAddr, int $ts): string =>
    hash_hmac('sha256', 'dwell|' . $purpose . '|' . $ipAddr . '|' . $ts, $tokenSecret);

$verifyDwell = static function (string $purpose, string $ipAddr, int $ts, string $sig) use ($signDwell): bool {
    if ($ts <= 0 || $sig === '') {
        return false;
    }
    $age = time() - $ts;
    if ($age < 1 || $age > 1800) {
        return false;
    }
    return hash_equals($signDwell($purpose, $ipAddr, $ts), $sig);
};

$logSecurity = static function (string $eventType, string $actionTaken, array $meta = []) use ($pdo, $ip, $getHeader): void {
    unset($meta['password'], $meta['access_token'], $meta['refresh_token']);
    $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $devUuid = $getHeader('X-Device-Uuid');
    try {
        $pdo->prepare(
            'INSERT INTO security_events
                (user_id, device_uuid, event_type, action_taken, ip_address, endpoint, package_claimed, cert_status, integrity_verdict, risk_score, decision, meta_json)
             VALUES (NULL, :dev, :et, :act, :ip, "/turnstile-gate", "com.skyzzpediapay.app.id", "unchecked", "not_configured", 85, :dec, :meta)'
        )->execute([
            ':dev' => mb_substr($devUuid, 0, 100),
            ':et' => mb_substr($eventType, 0, 80),
            ':act' => mb_substr($actionTaken, 0, 40),
            ':ip' => $ip,
            ':dec' => mb_substr($actionTaken, 0, 24),
            ':meta' => $metaJson,
        ]);
    } catch (Throwable) {
        try {
            $pdo->prepare(
                'INSERT INTO security_events (user_id, device_uuid, event_type, action_taken, ip_address, meta_json)
                 VALUES (NULL, :dev, :et, :act, :ip, :meta)'
            )->execute([
                ':dev' => mb_substr($devUuid, 0, 100),
                ':et' => mb_substr($eventType, 0, 80),
                ':act' => mb_substr($actionTaken, 0, 40),
                ':ip' => $ip,
                ':meta' => $metaJson,
            ]);
        } catch (Throwable) {
        }
    }
};

$enforceRateLimit = static function (string $scope, int $maxPerMin) use ($pdo, $ip, $jsonErr): void {
    $bucket = substr($scope . ':' . $ip . ':' . date('YmdHi'), 0, 120);
    try {
        $pdo->prepare(
            'INSERT INTO rate_limits (bucket_key, hit_count, window_start) VALUES (:k, 1, NOW())
             ON DUPLICATE KEY UPDATE hit_count = hit_count + 1'
        )->execute([':k' => $bucket]);
        $c = $pdo->prepare('SELECT hit_count FROM rate_limits WHERE bucket_key = :k LIMIT 1');
        $c->execute([':k' => $bucket]);
        if ((int)$c->fetchColumn() > $maxPerMin) {
            $jsonErr('Terlalu banyak percobaan. Silakan tunggu 1 menit.', 'RATE_LIMITED', 429);
        }
    } catch (Throwable) {
    }
};

$verifyTurnstile = static function (string $token) use ($settings, $cfg, $ip): array {
    $clean = trim($token);
    if ($clean === '') {
        return ['ok' => false, 'reason' => 'Token Cloudflare Turnstile kosong.'];
    }
    $secret = trim((string)($settings['turnstile_secret_key'] ?? ''));
    if ($secret === '') {
        return ['ok' => false, 'reason' => 'Secret Key Cloudflare Turnstile belum diisi di Admin Panel.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'reason' => 'Ekstensi cURL server tidak aktif.'];
    }
    $post = ['secret' => $secret, 'response' => $clean];
    if ($ip !== '' && $ip !== '0.0.0.0') {
        $post['remoteip'] = $ip;
    }
    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_POSTFIELDS => http_build_query($post),
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $dec = is_string($raw) ? json_decode($raw, true) : null;
    if ($httpCode !== 200 || !is_array($dec) || empty($dec['success'])) {
        $errs = is_array($dec['error-codes'] ?? null) ? implode(',', $dec['error-codes']) : 'verify_failed';
        return ['ok' => false, 'reason' => 'Verifikasi Cloudflare Turnstile gagal (' . $errs . ').'];
    }
    $hostname = strtolower(trim((string)($dec['hostname'] ?? '')));
    $expectedHost = strtolower((string)(parse_url((string)$cfg['base_url'], PHP_URL_HOST) ?: 'app.septianfr.web.id'));
    if ($hostname !== '' && $expectedHost !== '' && !hash_equals($expectedHost, $hostname) && $hostname !== 'example.com') {
        return ['ok' => false, 'reason' => 'Hostname Turnstile tidak cocok dengan domain resmi.'];
    }
    return ['ok' => true];
};

$verifyRecaptcha = static function (string $token, string $expectedAction, float $minScore) use ($settings, $ip): array {
    $clean = trim($token);
    if ($clean === '') {
        return ['ok' => false, 'reason' => 'Token Google reCAPTCHA v3 kosong.'];
    }
    $secret = trim((string)($settings['recaptcha_v3_secret_key'] ?? ''));
    if ($secret === '' || !function_exists('curl_init')) {
        return ['ok' => false, 'reason' => 'Konfigurasi reCAPTCHA v3 server belum lengkap.'];
    }
    $ch = curl_init('https://www.google.com/recaptcha/api/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_POSTFIELDS => http_build_query([
            'secret' => $secret,
            'response' => $clean,
            'remoteip' => $ip,
        ]),
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $dec = is_string($raw) ? json_decode($raw, true) : null;
    if ($httpCode !== 200 || !is_array($dec) || empty($dec['success'])) {
        return ['ok' => false, 'reason' => 'Verifikasi Google reCAPTCHA v3 gagal.'];
    }
    $score = (float)($dec['score'] ?? 0.0);
    if ($score < $minScore) {
        return ['ok' => false, 'reason' => 'Skor risiko reCAPTCHA terlalu rendah (' . $score . ').'];
    }
    $act = (string)($dec['action'] ?? '');
    if ($expectedAction !== '' && $act !== '' && $act !== $expectedAction) {
        return ['ok' => false, 'reason' => 'Action reCAPTCHA tidak sesuai.'];
    }
    return ['ok' => true, 'score' => $score];
};

$issueGateTicket = static function (string $purpose, int $ttlSec = 300) use ($pdo, $ip, $tokenSecret, $b64UrlEncode): string {
    $nonce = bin2hex(random_bytes(16));
    $pdo->prepare('INSERT INTO rate_limits (bucket_key, hit_count, window_start) VALUES (:k, 1, NOW())')
        ->execute([':k' => 'gt:' . $nonce]);
    $payload = json_encode([
        'n' => $nonce,
        'p' => $purpose,
        'ip' => $ip,
        'exp' => time() + max(30, $ttlSec),
    ], JSON_UNESCAPED_SLASHES);
    $b64 = $b64UrlEncode((string)$payload);
    $sig = $b64UrlEncode(hash_hmac('sha256', 'gt|' . $b64, $tokenSecret, true));
    return $b64 . '.' . $sig;
};

$issueSession = static function (int $userId, array $in) use ($pdo, $cfg, $ip, $tokenSecret, $getHeader): array {
    $genTok = static fn(int $bytes): string => rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    $hashTok = static fn(string $t): string => hash_hmac('sha256', $t, $tokenSecret);

    $devUuid = trim((string)($in['device_uuid'] ?? $getHeader('X-Device-Uuid') ?: ('WEB-' . bin2hex(random_bytes(6)))));
    $devName = trim((string)($in['device_name'] ?? 'Turnstile Gate Web'));
    $appVer = $getHeader('X-App-Version') ?: 'v1.0.0.0';

    $accessToken = $genTok(36);
    $refreshToken = $genTok(48);
    $accessTtl = (int)($cfg['security']['access_ttl_seconds'] ?? 86400);
    $refreshTtl = (int)($cfg['security']['refresh_ttl_seconds'] ?? 2592000);

    $pdo->prepare(
        'INSERT INTO user_sessions (user_id, device_uuid, access_token_hash, refresh_token_hash, access_expires_at, refresh_expires_at)
         VALUES (:uid, :dev, :ah, :rh, DATE_ADD(NOW(), INTERVAL :attl SECOND), DATE_ADD(NOW(), INTERVAL :rttl SECOND))'
    )->execute([
        ':uid' => $userId,
        ':dev' => mb_substr($devUuid, 0, 100),
        ':ah' => $hashTok($accessToken),
        ':rh' => $hashTok($refreshToken),
        ':attl' => $accessTtl,
        ':rttl' => $refreshTtl,
    ]);

    try {
        $pdo->prepare(
            'INSERT INTO user_devices (user_id, device_uuid, device_name, app_version, last_ip)
             VALUES (:uid, :dev, :dname, :ver, :ip)
             ON DUPLICATE KEY UPDATE device_name = VALUES(device_name), app_version = VALUES(app_version), last_ip = VALUES(last_ip)'
        )->execute([
            ':uid' => $userId,
            ':dev' => mb_substr($devUuid, 0, 100),
            ':dname' => mb_substr($devName, 0, 120),
            ':ver' => mb_substr($appVer, 0, 32),
            ':ip' => $ip,
        ]);
    } catch (Throwable) {
    }

    $stmt = $pdo->prepare(
        'SELECT u.id, u.full_name, u.email, u.phone, u.photo_url, u.referral_code,
                u.membership_id, u.biometric_enabled, u.status,
                (u.app_pin_hash IS NOT NULL) AS has_app_pin,
                (u.trx_pin_hash IS NOT NULL) AS has_trx_pin,
                COALESCE(w.balance, 0) AS balance, COALESCE(w.pending_balance, 0) AS pending_balance,
                COALESCE(w.points, 0) AS points,
                m.name AS membership_name, m.badge_color AS membership_color,
                m.discount_percent, m.cashback_percent
         FROM users u
         LEFT JOIN wallets w ON w.user_id = u.id
         INNER JOIN memberships m ON m.id = u.membership_id
         WHERE u.id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $userId]);
    $u = $stmt->fetch() ?: [];

    return [
        'access_token' => $accessToken,
        'refresh_token' => $refreshToken,
        'expires_in' => $accessTtl,
        'user' => [
            'id' => (int)($u['id'] ?? $userId),
            'full_name' => (string)($u['full_name'] ?? 'Member'),
            'email' => (string)($u['email'] ?? ''),
            'phone' => (string)($u['phone'] ?? ''),
            'photo_url' => (string)($u['photo_url'] ?? ''),
            'referral_code' => (string)($u['referral_code'] ?? ''),
            'balance' => (int)($u['balance'] ?? 0),
            'pending_balance' => (int)($u['pending_balance'] ?? 0),
            'points' => (int)($u['points'] ?? 0),
            'membership_id' => (int)($u['membership_id'] ?? 1),
            'membership_name' => (string)($u['membership_name'] ?? 'Regular'),
            'membership_color' => (string)($u['membership_color'] ?? '#007AFF'),
            'discount_percent' => (float)($u['discount_percent'] ?? 0.0),
            'cashback_percent' => (float)($u['cashback_percent'] ?? 0.0),
            'biometric_enabled' => (bool)($u['biometric_enabled'] ?? false),
            'has_app_pin' => (bool)($u['has_app_pin'] ?? false),
            'has_trx_pin' => (bool)($u['has_trx_pin'] ?? false),
        ],
    ];
};

$turnstileSiteKey = trim((string)($settings['turnstile_site_key'] ?? ''));
$turnstileSecretKey = trim((string)($settings['turnstile_secret_key'] ?? ''));
$turnstileActive = ($settings['turnstile_enabled'] ?? '0') === '1'
    && $turnstileSiteKey !== ''
    && $turnstileSecretKey !== '';

$recaptchaSiteKey = trim((string)($settings['recaptcha_v3_site_key'] ?? ''));
$recaptchaSecretKey = trim((string)($settings['recaptcha_v3_secret_key'] ?? ''));
$recaptchaActive = ($settings['recaptcha_v3_enabled'] ?? '0') === '1'
    && $recaptchaSiteKey !== ''
    && $recaptchaSecretKey !== '';

$minScoreRaw = trim((string)($settings['recaptcha_v3_min_score'] ?? '0.5'));
$minScore = is_numeric($minScoreRaw) ? max(0.1, min(0.9, (float)$minScoreRaw)) : 0.5;
$registrationEnabled = ($settings['registration_enabled'] ?? '1') === '1';

/* ==========================================================================
   2. POST RECEIVER (Same File): Anti-Spam + Turnstile + Ticket / Login / Daftar
   ========================================================================== */
if ($method === 'POST') {
    $enforceRateLimit('turnstile_gate_post', 20);

    $raw = file_get_contents('php://input');
    $in = [];
    if (is_string($raw) && trim($raw) !== '') {
        $dec = json_decode($raw, true);
        if (is_array($dec)) {
            $in = $dec;
        }
    }
    if (empty($in) && !empty($_POST)) {
        $in = $_POST;
    }

    $action = strtolower(trim((string)($in['action'] ?? 'ticket')));
    if (!in_array($action, ['ticket', 'login', 'register'], true)) {
        $action = 'ticket';
    }
    $purpose = strtolower(trim((string)($in['purpose'] ?? ($action === 'register' ? 'register' : 'login'))));
    if (!in_array($purpose, ['login', 'register', 'auth'], true)) {
        $purpose = 'login';
    }
    $ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 180);

    // Layer 1: Honeypot trap (automated bots/scripts auto-fill hidden fields)
    if (trim((string)($in['website_url'] ?? '')) !== '') {
        $logSecurity('turnstile_gate_honeypot_spam', 'block', ['action' => $action, 'purpose' => $purpose, 'ua' => $ua]);
        $jsonErr('Aktivitas spam otomatis terdeteksi dan diblokir.', 'SPAM_HONEYPOT_DETECTED', 403);
    }

    // Layer 2: HMAC Dwell-time check (catches direct VPS/bot POST requests without rendering page)
    $gateTs = (int)($in['_gate_ts'] ?? 0);
    $gateSig = trim((string)($in['_gate_sig'] ?? ''));
    if (!$verifyDwell('gate', $ip, $gateTs, $gateSig)) {
        $logSecurity('turnstile_gate_timing_spam', 'block', ['action' => $action, 'purpose' => $purpose, 'ts' => $gateTs, 'ua' => $ua]);
        $jsonErr('Permintaan tidak sah atau dikirim langsung oleh bot/VPS tanpa sesi halaman.', 'SPAM_TIMING_BLOCKED', 403);
    }

    // Layer 3: Cloudflare Turnstile server-side verification
    if ($turnstileActive) {
        $cfToken = trim((string)($in['cf_turnstile_response'] ?? $in['turnstile_token'] ?? ''));
        $cfCheck = $verifyTurnstile($cfToken);
        if (empty($cfCheck['ok'])) {
            $logSecurity('turnstile_gate_verify_failed', 'block', [
                'action' => $action,
                'purpose' => $purpose,
                'reason' => $cfCheck['reason'] ?? '',
                'ua' => $ua,
            ]);
            $jsonErr($cfCheck['reason'] ?: 'Verifikasi Cloudflare Turnstile gagal.', 'TURNSTILE_FAILED', 422);
        }
    }

    // Layer 4: Optional Google reCAPTCHA v3 verification
    if ($recaptchaActive) {
        $rcToken = trim((string)($in['recaptcha_v3_token'] ?? $in['g_recaptcha_response'] ?? ''));
        $rcCheck = $verifyRecaptcha($rcToken, $action === 'register' ? 'register' : 'login', $minScore);
        if (empty($rcCheck['ok'])) {
            $logSecurity('turnstile_gate_recaptcha_failed', 'block', [
                'action' => $action,
                'purpose' => $purpose,
                'reason' => $rcCheck['reason'] ?? '',
                'ua' => $ua,
            ]);
            $jsonErr($rcCheck['reason'] ?: 'Verifikasi Google reCAPTCHA v3 gagal.', 'RECAPTCHA_FAILED', 422);
        }
    }

    // Layer 5A: Issue single-use gate_ticket
    if ($action === 'ticket') {
        $ticket = $issueGateTicket($purpose, 300);
        $jsonOk([
            'verified' => true,
            'purpose' => $purpose,
            'gate_ticket' => $ticket,
            'expires_in' => 300,
        ], 'Verifikasi Cloudflare Turnstile berhasil');
    }

    // Layer 5B: Execute Login directly inside this single file
    if ($action === 'login') {
        $maxLogin = max(5, (int)($settings['max_login_attempts'] ?? 10));
        $enforceRateLimit('auth_login', $maxLogin);

        $identity = strtolower(trim((string)($in['identifier'] ?? $in['email'] ?? $in['identity'] ?? '')));
        $password = (string)($in['password'] ?? '');
        if ($identity === '' || $password === '') {
            $jsonErr('Email/HP dan password wajib diisi', 'MISSING_CREDENTIALS', 422);
        }

        $phoneClean = preg_replace('/[^0-9]/', '', $identity);
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :e OR (:p <> "" AND phone = :p2) LIMIT 1');
        $stmt->execute([':e' => $identity, ':p' => $phoneClean, ':p2' => $phoneClean]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string)$user['password_hash'])) {
            $jsonErr('Email/nomor HP atau password salah', 'INVALID_CREDENTIALS', 401);
        }
        if ($user['status'] === 'pending_moderation') {
            $jsonErr('Akun Anda masih menunggu moderasi admin', 'ACCOUNT_PENDING', 403);
        }
        if ($user['status'] === 'deleted') {
            $jsonErr('Akun ini telah dihapus permanen dan tidak dapat digunakan kembali', 'ACCOUNT_DELETED', 403);
        }
        if ($user['status'] === 'suspended') {
            $jsonErr('Akun Anda sedang dinonaktifkan oleh administrator', 'ACCOUNT_SUSPENDED', 403, [
                'account_status' => [
                    'status' => 'suspended',
                    'email' => $user['email'],
                    'reason' => $user['suspension_reason'] ?: 'Pelanggaran ketentuan layanan',
                    'suspension_type' => $user['suspension_type'] ?: 'temporary',
                    'suspended_at' => $user['suspended_at'] ?: $user['updated_at'],
                    'can_appeal' => true,
                    'support_whatsapp' => $app['admin_whatsapp'] ?? '',
                    'support_email' => $app['admin_email'] ?? '',
                ],
            ]);
        }

        $session = $issueSession((int)$user['id'], $in);
        $jsonOk($session, 'Login berhasil', 200);
    }

    // Layer 5C: Execute Registration directly inside this single file
    if (!$registrationEnabled) {
        $jsonErr('Registrasi akun baru sedang ditutup sementara oleh admin', 'REGISTRATION_DISABLED', 403);
    }

    $fullName = trim((string)($in['full_name'] ?? ''));
    $email = strtolower(trim((string)($in['email'] ?? '')));
    $phone = preg_replace('/[^0-9]/', '', (string)($in['phone'] ?? ''));
    $password = (string)($in['password'] ?? '');
    $referralInput = strtoupper(trim((string)($in['referral_code'] ?? '')));

    if (mb_strlen($fullName) < 3) {
        $jsonErr('Nama lengkap minimal 3 karakter', 'INVALID_NAME', 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $jsonErr('Format alamat email tidak valid', 'INVALID_EMAIL', 422);
    }
    if (strlen($password) < 6) {
        $jsonErr('Password minimal 6 karakter', 'WEAK_PASSWORD', 422);
    }
    if ($phone !== '' && strlen($phone) < 9) {
        $jsonErr('Nomor telepon tidak valid', 'INVALID_PHONE', 422);
    }

    $dup = $pdo->prepare('SELECT id FROM users WHERE email = :e OR (:p <> "" AND phone = :p2) LIMIT 1');
    $dup->execute([':e' => $email, ':p' => $phone, ':p2' => $phone]);
    if ($dup->fetch()) {
        $jsonErr('Email atau nomor telepon sudah terdaftar', 'USER_EXISTS', 409);
    }

    $referrerId = null;
    if ($referralInput !== '') {
        $rStmt = $pdo->prepare('SELECT id FROM users WHERE referral_code = :rc AND status = "active" LIMIT 1');
        $rStmt->execute([':rc' => $referralInput]);
        $referrerId = $rStmt->fetchColumn() ?: null;
    }

    $status = ($settings['registration_moderation'] ?? '0') === '1' ? 'pending_moderation' : 'active';
    $prefix = strtoupper(preg_replace('/[^A-Za-z]/', '', $fullName) ?: 'SKZ');
    $refCode = substr($prefix, 0, 4) . strtoupper(bin2hex(random_bytes(3)));
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $pwHash = password_hash($password, $algo);

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO users (full_name, email, phone, password_hash, referral_code, referred_by, membership_id, status)
             VALUES (:n, :e, :p, :pw, :rc, :rb, 1, :st)'
        )->execute([
            ':n' => $fullName,
            ':e' => $email,
            ':p' => $phone !== '' ? $phone : null,
            ':pw' => $pwHash,
            ':rc' => $refCode,
            ':rb' => $referrerId,
            ':st' => $status,
        ]);
        $userId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT IGNORE INTO wallets (user_id, balance, pending_balance, points) VALUES (:uid, 0, 0, 0)')
            ->execute([':uid' => $userId]);

        if ($referrerId) {
            $bonusPoints = (int)($settings['referral_bonus_points'] ?? 25);
            $pdo->prepare('INSERT INTO referrals (referrer_user_id, referred_user_id, bonus_points, status) VALUES (:r1, :r2, :bp, "credited")')
                ->execute([':r1' => (int)$referrerId, ':r2' => $userId, ':bp' => $bonusPoints]);
            $wStmt = $pdo->prepare('SELECT id, points FROM wallets WHERE user_id = :uid LIMIT 1 FOR UPDATE');
            $wStmt->execute([':uid' => (int)$referrerId]);
            if ($rw = $wStmt->fetch()) {
                $pb = (int)$rw['points'];
                $pa = $pb + $bonusPoints;
                $pdo->prepare('UPDATE wallets SET points = :p WHERE id = :wid')->execute([':p' => $pa, ':wid' => (int)$rw['id']]);
                $pdo->prepare('INSERT INTO points (user_id, delta, points_before, points_after, reason, reference_id) VALUES (:uid, :d, :b, :a, :r, :ref)')
                    ->execute([':uid' => (int)$referrerId, ':d' => $bonusPoints, ':b' => $pb, ':a' => $pa, ':r' => 'Bonus Referral ' . $fullName, ':ref' => 'REF-' . $userId]);
            }
        }
        $pdo->commit();
    } catch (Throwable $eDb) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $jsonErr('Gagal mendaftarkan akun: ' . $eDb->getMessage(), 'REGISTER_FAILED', 500);
    }

    if ($status === 'pending_moderation') {
        $jsonOk(['pending_moderation' => true], 'Pendaftaran berhasil dan menunggu persetujuan admin', 201);
    }

    $session = $issueSession($userId, $in);
    $jsonOk($session, 'Registrasi akun Skyzz Pedia berhasil', 201);
}

/* ==========================================================================
   3. GET SENDER UI: Standalone Widget (?mode=widget) & Minimalist iPhone Login/Daftar
   ========================================================================== */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$mode = strtolower(trim((string)($_GET['mode'] ?? 'login')));
if (!in_array($mode, ['login', 'register', 'widget'], true)) {
    $mode = 'login';
}
$purpose = strtolower(trim((string)($_GET['purpose'] ?? ($mode === 'register' ? 'register' : 'login'))));
if (!in_array($purpose, ['login', 'register'], true)) {
    $purpose = 'login';
}
$theme = in_array(($_GET['theme'] ?? 'auto'), ['light', 'dark', 'auto'], true) ? (string)$_GET['theme'] : 'auto';

$nowTs = time();
$dwellSig = $signDwell('gate', $ip, $nowTs);
$appNameSafe = $e($app['app_name'] ?? 'Skyzz Pedia');
$logoSafe = $e($app['logo_url'] ?? '/assets/img/logo.png');
$siteKeyJson = json_encode($turnstileSiteKey, JSON_UNESCAPED_SLASHES);
$rcKeyJson = json_encode($recaptchaActive ? $recaptchaSiteKey : '', JSON_UNESCAPED_SLASHES);
$purposeJson = json_encode($purpose, JSON_UNESCAPED_SLASHES);
$dwellSigJson = json_encode($dwellSig, JSON_UNESCAPED_SLASHES);

if ($mode === 'widget') {
    ?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
  <title>Turnstile Gate — <?= $appNameSafe ?></title>
  <style>
    html,body{margin:0;padding:0;background:transparent;font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text",system-ui,sans-serif;overflow:hidden}
    .wrap{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:78px;padding:4px 0;gap:6px}
    .st{font-size:12px;color:#6E6E73;text-align:center;font-weight:500}
    .retry{display:none;border:0.5px solid rgba(60,60,67,.2);background:#F2F2F7;color:#1C1C1E;padding:7px 14px;border-radius:10px;font-size:12px;font-weight:600;cursor:pointer}
    .hp-trap{position:absolute;left:-9999px;width:1px;height:1px;opacity:0;pointer-events:none}
    @media (prefers-color-scheme:dark){.st{color:#98989D}.retry{background:#2C2C2E;color:#F5F5F7;border-color:rgba(255,255,255,.16)}}
  </style>
</head>
<body>
  <input type="text" id="hpWebsiteUrl" class="hp-trap" tabindex="-1" autocomplete="off" aria-hidden="true">
  <div class="wrap">
    <div id="cfBox"></div>
    <div id="cfStatus" class="st"><?= $turnstileActive ? 'Memuat Gerbang Cloudflare Turnstile...' : 'Gerbang Turnstile belum aktif di Admin Panel.' ?></div>
    <button id="cfRetry" type="button" class="retry" onclick="resetWidget()">Muat Ulang Verifikasi</button>
  </div>
  <script>
    var widgetId = null;
    var gateConfig = {
      turnstileActive: <?= $turnstileActive ? 'true' : 'false' ?>,
      turnstileSiteKey: <?= $siteKeyJson ?>,
      recaptchaSiteKey: <?= $rcKeyJson ?>,
      purpose: <?= $purposeJson ?>,
      gateTs: <?= (int)$nowTs ?>,
      gateSig: <?= $dwellSigJson ?>
    };
    function postEndpoint() {
      var p = location.pathname || '/turnstile-gate/';
      if (!p.endsWith('/index.php') && !p.endsWith('.php')) {
        p = p.replace(/\/+$/, '') + '/index.php';
      }
      return p + (location.search || '');
    }
    function emit(ev, tok, ticket, msgText) {
      var payload = {
        source: 'skyzz_turnstile',
        event: ev,
        purpose: gateConfig.purpose,
        token: tok || '',
        gate_ticket: ticket || '',
        message: msgText || ''
      };
      try { if (window.parent && window.parent !== window) window.parent.postMessage(payload, '*'); } catch (_) {}
      try { if (window.SkyzzTurnstile && typeof window.SkyzzTurnstile.onToken === 'function') window.SkyzzTurnstile.onToken(ev, ticket || tok || ''); } catch (_) {}
    }
    window.addEventListener('message', function(e) {
      if (e && e.data && e.data.source === 'skyzz_turnstile_cmd' && e.data.cmd === 'reset') resetWidget();
    });
    async function requestGateTicket(cfToken) {
      var st = document.getElementById('cfStatus');
      var rb = document.getElementById('cfRetry');
      if (st) st.textContent = 'Memvalidasi tiket Gerbang Turnstile...';
      var rcToken = '';
      if (gateConfig.recaptchaSiteKey && window.grecaptcha && window.grecaptcha.execute) {
        try { rcToken = await window.grecaptcha.execute(gateConfig.recaptchaSiteKey, { action: gateConfig.purpose }); } catch (_) {}
      }
      try {
        var res = await fetch(postEndpoint(), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            action: 'ticket',
            purpose: gateConfig.purpose,
            cf_turnstile_response: cfToken,
            recaptcha_v3_token: rcToken,
            website_url: document.getElementById('hpWebsiteUrl').value || '',
            _gate_ts: gateConfig.gateTs,
            _gate_sig: gateConfig.gateSig
          })
        });
        var data = await res.json();
        if (!res.ok || !data.success || !data.data || !data.data.gate_ticket) {
          throw new Error((data && data.message) ? data.message : 'Gagal menerbitkan tiket verifikasi.');
        }
        if (st) st.textContent = 'Terverifikasi oleh Cloudflare Turnstile.';
        if (rb) rb.style.display = 'none';
        emit('success', cfToken, data.data.gate_ticket, '');
      } catch (err) {
        if (st) st.textContent = err.message || 'Gagal validasi Gerbang Turnstile.';
        if (rb) rb.style.display = 'inline-block';
        emit('error', '', '', err.message || 'Gagal validasi');
      }
    }
    function resetWidget() {
      var st = document.getElementById('cfStatus');
      var rb = document.getElementById('cfRetry');
      if (rb) rb.style.display = 'none';
      if (st) st.textContent = 'Memuat ulang verifikasi...';
      emit('expired', '', '', '');
      try {
        if (window.turnstile && widgetId !== null) window.turnstile.reset(widgetId);
        else location.reload();
      } catch (_) { location.reload(); }
    }
    function onGateTurnstileLoad() {
      var st = document.getElementById('cfStatus');
      var rb = document.getElementById('cfRetry');
      try {
        widgetId = window.turnstile.render('#cfBox', {
          sitekey: gateConfig.turnstileSiteKey,
          action: gateConfig.purpose,
          theme: '<?= $e($theme) ?>',
          callback: function(token) { requestGateTicket(token); },
          'expired-callback': function() {
            if (st) st.textContent = 'Verifikasi kedaluwarsa, silakan centang ulang.';
            if (rb) rb.style.display = 'inline-block';
            emit('expired', '', '', '');
          },
          'error-callback': function() {
            if (st) st.textContent = 'Gagal memuat Cloudflare Turnstile. Ketuk Muat Ulang.';
            if (rb) rb.style.display = 'inline-block';
            emit('error', '', '', '');
          }
        });
        if (st) st.textContent = '';
      } catch (err) {
        if (st) st.textContent = 'Widget Turnstile tidak dapat dimuat.';
        if (rb) rb.style.display = 'inline-block';
        emit('error', '', '', '');
      }
    }
    if (!gateConfig.turnstileActive) {
      emit('disabled', '', '', '');
    } else if (window.turnstile && widgetId === null) {
      onGateTurnstileLoad();
    }
  </script>
  <?php if ($turnstileActive): ?>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?onload=onGateTurnstileLoad" defer></script>
  <?php endif; ?>
  <?php if ($recaptchaActive): ?>
    <script src="https://www.google.com/recaptcha/api.js?render=<?= $e($recaptchaSiteKey) ?>" async defer></script>
  <?php endif; ?>
</body>
</html>
<?php
    exit;
}

?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <title>Gerbang Keamanan — <?= $appNameSafe ?></title>
  <style>
    :root{
      --bg:#F2F2F7;--card:#FFFFFF;--ink:#1C1C1E;--muted:#6E6E73;--blue:#007AFF;
      --green:#34C759;--red:#FF3B30;--amber:#FF9F0A;--line:rgba(60,60,67,.14);
      --input-bg:#F2F2F7;--shadow:0 6px 24px rgba(0,0,0,.05)
    }
    @media (prefers-color-scheme:dark){
      :root{
        --bg:#000000;--card:#1C1C1E;--ink:#F5F5F7;--muted:#98989D;--blue:#0A84FF;
        --green:#30D158;--red:#FF453A;--amber:#FF9F0A;--line:rgba(255,255,255,.15);
        --input-bg:#2C2C2E;--shadow:none
      }
    }
    *{box-sizing:border-box}
    body{
      margin:0;padding:0;min-height:100vh;background:var(--bg);color:var(--ink);
      font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text","Helvetica Neue",system-ui,sans-serif;
      -webkit-font-smoothing:antialiased;display:flex;flex-direction:column
    }
    .ios-nav{
      position:sticky;top:0;z-index:20;background:rgba(242,242,247,.88);backdrop-filter:blur(18px);
      border-bottom:.5px solid var(--line);padding:12px 16px;display:flex;align-items:center;justify-content:center
    }
    @media (prefers-color-scheme:dark){.ios-nav{background:rgba(28,28,30,.88)}}
    .ios-nav-in{width:100%;max-width:440px;display:flex;align-items:center;gap:10px}
    .ios-logo{width:28px;height:28px;border-radius:8px;object-fit:cover;background:var(--input-bg)}
    .ios-brand{font-size:15px;font-weight:700;letter-spacing:-.01em}
    .ios-shell{width:100%;max-width:440px;margin:20px auto;padding:0 16px 32px;flex:1}
    .ios-card{background:var(--card);border:.5px solid var(--line);border-radius:20px;padding:22px;box-shadow:var(--shadow)}
    .ios-row{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px}
    .ios-pill{display:inline-flex;align-items:center;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;background:rgba(0,122,255,.12);color:var(--blue)}
    .ios-pill-ok{background:rgba(52,199,89,.14);color:#248A3D}
    @media (prefers-color-scheme:dark){.ios-pill-ok{color:var(--green)}}
    .ios-title{margin:0 0 4px;font-size:23px;font-weight:700;letter-spacing:-.02em}
    .ios-sub{margin:0 0 18px;font-size:13.5px;color:var(--muted);line-height:1.45}
    .ios-seg{display:grid;grid-template-columns:1fr 1fr;gap:4px;padding:4px;border-radius:12px;background:var(--input-bg);margin-bottom:18px}
    .ios-seg button{border:0;background:transparent;color:var(--muted);font:inherit;font-size:13.5px;font-weight:600;height:36px;border-radius:9px;cursor:pointer}
    .ios-seg button.active{background:var(--card);color:var(--ink);box-shadow:0 1px 4px rgba(0,0,0,.08)}
    .ios-seg button:disabled{opacity:.45;cursor:not-allowed}
    .ios-field{margin-bottom:12px}
    .ios-field label{display:block;font-size:12px;font-weight:600;color:var(--muted);margin-bottom:5px;padding-left:2px}
    .ios-input{
      width:100%;height:48px;padding:0 14px;border:.5px solid var(--line);border-radius:12px;
      background:var(--input-bg);color:var(--ink);font:inherit;font-size:15px;outline:none
    }
    .ios-input:focus{border-color:var(--blue)}
    .ios-btn{
      width:100%;height:48px;border:0;border-radius:14px;background:var(--blue);color:#fff;
      font:inherit;font-size:15px;font-weight:700;cursor:pointer;margin-top:4px
    }
    .ios-btn:disabled{opacity:.55;cursor:not-allowed}
    .cf-box{
      margin:14px 0;padding:10px;border-radius:14px;border:.5px solid var(--line);background:var(--input-bg);
      display:flex;flex-direction:column;align-items:center;gap:6px
    }
    .ios-alert{margin-top:12px;padding:11px 13px;border-radius:12px;font-size:13px;line-height:1.45;font-weight:500}
    .ios-alert-err{background:rgba(255,59,48,.12);color:var(--red)}
    .ios-alert-ok{background:rgba(52,199,89,.14);color:#248A3D}
    @media (prefers-color-scheme:dark){.ios-alert-ok{color:var(--green)}}
    .ios-alert-warn{background:rgba(255,159,10,.14);color:#B25000}
    @media (prefers-color-scheme:dark){.ios-alert-warn{color:var(--amber)}}
    .ios-foot{text-align:center;font-size:12px;color:var(--muted);padding:0 16px 24px}
    .hp-trap{position:absolute;left:-9999px;width:1px;height:1px;opacity:0;pointer-events:none}
  </style>
</head>
<body>
  <header class="ios-nav">
    <div class="ios-nav-in">
      <img class="ios-logo" src="<?= $logoSafe ?>" alt="<?= $appNameSafe ?>" onerror="this.style.display='none'">
      <span class="ios-brand"><?= $appNameSafe ?></span>
    </div>
  </header>

  <main class="ios-shell">
    <section class="ios-card">
      <div class="ios-row">
        <span class="ios-pill">Cloudflare Turnstile Gate</span>
        <span class="ios-pill ios-pill-ok">Anti-Spam Aktif</span>
      </div>
      <h1 class="ios-title" id="gateTitle"><?= $mode === 'register' ? 'Buat Akun Baru' : 'Masuk ke Akun' ?></h1>
      <p class="ios-sub" id="gateSub">Verifikasi resmi <?= $appNameSafe ?> untuk mencegah spam &amp; akses bot/VPS.</p>

      <div class="ios-seg" role="tablist">
        <button type="button" id="tabLoginBtn" class="<?= $mode === 'login' ? 'active' : '' ?>" onclick="switchMode('login')">Masuk</button>
        <button type="button" id="tabRegBtn" class="<?= $mode === 'register' ? 'active' : '' ?>" onclick="switchMode('register')"<?= $registrationEnabled ? '' : ' disabled' ?>>Daftar</button>
      </div>

      <form id="gateForm" onsubmit="return submitGateAuth(event)">
        <input type="text" id="hpWebsiteUrl" name="website_url" class="hp-trap" tabindex="-1" autocomplete="off" aria-hidden="true">

        <div id="registerFields" style="display:<?= $mode === 'register' ? 'block' : 'none' ?>">
          <div class="ios-field">
            <label for="fFullName">Nama Lengkap</label>
            <input class="ios-input" id="fFullName" type="text" placeholder="Nama lengkap sesuai akun" autocomplete="name">
          </div>
          <div class="ios-field">
            <label for="fPhone">Nomor WhatsApp / HP</label>
            <input class="ios-input" id="fPhone" type="tel" placeholder="08xxxxxxxxxx" autocomplete="tel">
          </div>
        </div>

        <div class="ios-field">
          <label for="fIdentifier" id="lblIdentifier"><?= $mode === 'register' ? 'Alamat Email' : 'Email atau Nomor HP' ?></label>
          <input class="ios-input" id="fIdentifier" type="text" placeholder="nama@email.com" required autocomplete="username">
        </div>

        <div class="ios-field">
          <label for="fPassword">Kata Sandi</label>
          <input class="ios-input" id="fPassword" type="password" placeholder="Minimal 6 karakter" required autocomplete="current-password">
        </div>

        <div id="registerRefWrap" style="display:<?= $mode === 'register' ? 'block' : 'none' ?>">
          <div class="ios-field">
            <label for="fReferral">Kode Referral (Opsional)</label>
            <input class="ios-input" id="fReferral" type="text" placeholder="Contoh: SKZ123">
          </div>
        </div>

        <?php if ($turnstileActive): ?>
          <div class="cf-box">
            <div id="cfTurnstileBox"></div>
            <div id="cfTurnstileMsg" style="font-size:12px;color:var(--muted);text-align:center">Centang verifikasi Cloudflare Turnstile di atas.</div>
          </div>
        <?php else: ?>
          <div class="ios-alert ios-alert-warn" style="margin-bottom:14px">
            Cloudflare Turnstile belum aktif atau Site/Secret Key kosong di Admin Panel (menu 34. Login &amp; Registrasi). Perlindungan anti-spam &amp; waktu sesi tetap aktif.
          </div>
        <?php endif; ?>

        <button class="ios-btn" id="btnSubmitGate" type="submit">
          <span id="btnLabel"><?= $mode === 'register' ? 'Daftar Sekarang' : 'Masuk Sekarang' ?></span>
        </button>

        <div id="gateAlert"></div>
      </form>
    </section>
  </main>

  <footer class="ios-foot">&copy; <?= date('Y') ?> <?= $appNameSafe ?> &bull; Protected by Cloudflare Turnstile Gate</footer>

  <script>
    var currentMode = '<?= $mode === 'register' ? 'register' : 'login' ?>';
    var cfTokenValue = '';
    var gateWidgetId = null;
    var gateCfg = {
      turnstileActive: <?= $turnstileActive ? 'true' : 'false' ?>,
      turnstileSiteKey: <?= $siteKeyJson ?>,
      recaptchaSiteKey: <?= $rcKeyJson ?>,
      gateTs: <?= (int)$nowTs ?>,
      gateSig: <?= $dwellSigJson ?>
    };

    function postEndpoint() {
      var p = location.pathname || '/turnstile-gate/';
      if (!p.endsWith('/index.php') && !p.endsWith('.php')) {
        p = p.replace(/\/+$/, '') + '/index.php';
      }
      return p + (location.search || '');
    }

    function switchMode(mode) {
      currentMode = (mode === 'register') ? 'register' : 'login';
      document.getElementById('tabLoginBtn').classList.toggle('active', currentMode === 'login');
      document.getElementById('tabRegBtn').classList.toggle('active', currentMode === 'register');
      document.getElementById('registerFields').style.display = currentMode === 'register' ? 'block' : 'none';
      document.getElementById('registerRefWrap').style.display = currentMode === 'register' ? 'block' : 'none';
      document.getElementById('gateTitle').textContent = currentMode === 'register' ? 'Buat Akun Baru' : 'Masuk ke Akun';
      document.getElementById('lblIdentifier').textContent = currentMode === 'register' ? 'Alamat Email' : 'Email atau Nomor HP';
      document.getElementById('btnLabel').textContent = currentMode === 'register' ? 'Daftar Sekarang' : 'Masuk Sekarang';
      document.getElementById('gateAlert').innerHTML = '';
    }

    function showGateMsg(msg, isOk) {
      var el = document.getElementById('gateAlert');
      var div = document.createElement('div');
      div.className = 'ios-alert ' + (isOk ? 'ios-alert-ok' : 'ios-alert-err');
      div.textContent = String(msg || '');
      el.innerHTML = '';
      el.appendChild(div);
    }

    function initFullGateTurnstile() {
      if (!window.turnstile || !gateCfg.turnstileActive) return;
      gateWidgetId = window.turnstile.render('#cfTurnstileBox', {
        sitekey: gateCfg.turnstileSiteKey,
        action: currentMode,
        theme: '<?= $e($theme) ?>',
        callback: function(tok) {
          cfTokenValue = tok;
          var msgEl = document.getElementById('cfTurnstileMsg');
          if (msgEl) msgEl.textContent = 'Cloudflare Turnstile terverifikasi.';
        },
        'expired-callback': function() {
          cfTokenValue = '';
          var msgEl = document.getElementById('cfTurnstileMsg');
          if (msgEl) msgEl.textContent = 'Verifikasi kedaluwarsa, silakan centang ulang.';
        },
        'error-callback': function() {
          cfTokenValue = '';
          var msgEl = document.getElementById('cfTurnstileMsg');
          if (msgEl) msgEl.textContent = 'Gagal memuat Cloudflare Turnstile.';
        }
      });
    }

    async function submitGateAuth(ev) {
      ev.preventDefault();
      var btn = document.getElementById('btnSubmitGate');
      document.getElementById('gateAlert').innerHTML = '';

      if (gateCfg.turnstileActive && !cfTokenValue) {
        showGateMsg('Selesaikan verifikasi Cloudflare Turnstile terlebih dahulu.', false);
        return false;
      }

      btn.disabled = true;
      var rcToken = '';
      if (gateCfg.recaptchaSiteKey && window.grecaptcha && window.grecaptcha.execute) {
        try { rcToken = await window.grecaptcha.execute(gateCfg.recaptchaSiteKey, { action: currentMode }); } catch (_) {}
      }

      var payload = {
        action: currentMode,
        purpose: currentMode,
        website_url: document.getElementById('hpWebsiteUrl').value || '',
        _gate_ts: gateCfg.gateTs,
        _gate_sig: gateCfg.gateSig,
        cf_turnstile_response: cfTokenValue,
        recaptcha_v3_token: rcToken,
        password: document.getElementById('fPassword').value || ''
      };

      if (currentMode === 'register') {
        payload.full_name = document.getElementById('fFullName').value || '';
        payload.phone = document.getElementById('fPhone').value || '';
        payload.email = document.getElementById('fIdentifier').value || '';
        payload.referral_code = document.getElementById('fReferral').value || '';
      } else {
        payload.identifier = document.getElementById('fIdentifier').value || '';
      }

      try {
        var res = await fetch(postEndpoint(), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
        var data = await res.json();
        if (!res.ok || !data.success) {
          showGateMsg((data && data.message) ? data.message : 'Gagal memproses autentikasi.', false);
          if (window.turnstile && gateWidgetId !== null) {
            cfTokenValue = '';
            try { window.turnstile.reset(gateWidgetId); } catch (_) {}
          }
          return false;
        }

        showGateMsg(data.message || 'Berhasil! Menyinkronkan sesi aplikasi...', true);
        try {
          if (data.data && data.data.access_token) {
            localStorage.setItem('skyzz_access_token', data.data.access_token);
            if (data.data.refresh_token) localStorage.setItem('skyzz_refresh_token', data.data.refresh_token);
          }
        } catch (_) {}
        try {
          if (window.parent && window.parent !== window) {
            window.parent.postMessage({ source: 'skyzz_turnstile_gate', event: 'auth_success', mode: currentMode, data: data.data }, '*');
          }
        } catch (_) {}
        try {
          if (window.Skyzz && typeof window.Skyzz.setSession === 'function' && data.data && data.data.access_token) {
            window.Skyzz.setSession(data.data.access_token, data.data.refresh_token || '');
          }
        } catch (_) {}
      } catch (err) {
        showGateMsg('Koneksi ke server bermasalah. Periksa internet Anda.', false);
      } finally {
        btn.disabled = false;
      }
      return false;
    }

    if (gateCfg.turnstileActive && window.turnstile && gateWidgetId === null) {
      initFullGateTurnstile();
    }
  </script>
  <?php if ($turnstileActive): ?>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?onload=initFullGateTurnstile" defer></script>
  <?php endif; ?>
  <?php if ($recaptchaActive): ?>
    <script src="https://www.google.com/recaptcha/api.js?render=<?= $e($recaptchaSiteKey) ?>" async defer></script>
  <?php endif; ?>
</body>
</html>
