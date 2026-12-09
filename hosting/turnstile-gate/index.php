<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Standalone 1-File Cloudflare Turnstile Widget & Gate
 * Path   : /turnstile-gate/index.php (https://app.septianfr.web.id/turnstile-gate)
 * Drop-in: Zero modifications needed to .htaccess, index.php, or hosting/turnstile-gate.php.
 *
 * GET  -> Renders ONLY the Cloudflare Turnstile widget (centered on page when opened directly,
 *         or transparent compact embed when ?mode=widget is used in App Login/Register iframe).
 * POST -> Verifies honeypot + signed HMAC dwell-time + Cloudflare Turnstile siteverify
 *         (+ optional reCAPTCHA v3), logs bot/VPS spam to security_events, issues gate_ticket.
 */

ini_set('display_errors', '0');

$rootDir = dirname(__DIR__);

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

$jsonErr = static function (string $msg, string $code = 'ERROR', int $status = 400) use ($jsonOut): never {
    $jsonOut(['success' => false, 'error_code' => $code, 'message' => $msg], $status);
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

    $settings = [];
    foreach ($pdo->query('SELECT setting_key, setting_value FROM app_settings')->fetchAll() as $row) {
        $settings[(string)$row['setting_key']] = (string)$row['setting_value'];
    }
} catch (Throwable) {
    if ($method === 'POST') {
        $jsonErr('Database server belum terhubung atau konfigurasi DB belum lengkap.', 'SERVER_UNAVAILABLE', 503);
    }
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Cloudflare Turnstile</title></head><body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:-apple-system,BlinkMacSystemFont,sans-serif;background:#F2F2F7;color:#1C1C1E;padding:24px;text-align:center"><div style="font-size:14px;color:#6E6E73">Database server belum terhubung. Periksa <code>config/config.php</code> di cPanel.</div></body></html>';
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
    $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $devUuid = $getHeader('X-Device-Uuid');
    try {
        $pdo->prepare(
            "INSERT INTO security_events
                (user_id, device_uuid, event_type, action_taken, ip_address, endpoint, package_claimed, cert_status, integrity_verdict, risk_score, decision, meta_json)
             VALUES (NULL, :dev, :et, :act, :ip, '/turnstile-gate', 'com.skyzzpediapay.app.id', 'unchecked', 'not_configured', 85, :dec, :meta)"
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
    $expectedHost = strtolower((string)(parse_url((string)$cfg['base_url'], PHP_URL_HOST) ?: ($_SERVER['HTTP_HOST'] ?? 'app.septianfr.web.id')));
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

/* ==========================================================================
   POST RECEIVER: Verify Turnstile + reCAPTCHA v3 + Anti-Spam & Issue Gate Ticket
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

    $purpose = strtolower(trim((string)($in['purpose'] ?? 'login')));
    if (!in_array($purpose, ['login', 'register', 'auth'], true)) {
        $purpose = 'login';
    }
    $ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 180);

    if (trim((string)($in['website_url'] ?? '')) !== '') {
        $logSecurity('turnstile_gate_honeypot_spam', 'block', ['purpose' => $purpose, 'ua' => $ua]);
        $jsonErr('Aktivitas spam otomatis terdeteksi dan diblokir.', 'SPAM_HONEYPOT_DETECTED', 403);
    }

    $gateTs = (int)($in['_gate_ts'] ?? 0);
    $gateSig = trim((string)($in['_gate_sig'] ?? ''));
    if (!$verifyDwell('gate', $ip, $gateTs, $gateSig)) {
        $logSecurity('turnstile_gate_timing_spam', 'block', ['purpose' => $purpose, 'ts' => $gateTs, 'ua' => $ua]);
        $jsonErr('Permintaan tidak sah atau dikirim langsung oleh bot/VPS tanpa sesi halaman.', 'SPAM_TIMING_BLOCKED', 403);
    }

    if ($turnstileActive) {
        $cfToken = trim((string)($in['cf_turnstile_response'] ?? $in['turnstile_token'] ?? ''));
        $cfCheck = $verifyTurnstile($cfToken);
        if (empty($cfCheck['ok'])) {
            $logSecurity('turnstile_gate_verify_failed', 'block', [
                'purpose' => $purpose,
                'reason' => $cfCheck['reason'] ?? '',
                'ua' => $ua,
            ]);
            $jsonErr($cfCheck['reason'] ?: 'Verifikasi Cloudflare Turnstile gagal.', 'TURNSTILE_FAILED', 422);
        }
    }

    if ($recaptchaActive) {
        $rcToken = trim((string)($in['recaptcha_v3_token'] ?? $in['g_recaptcha_response'] ?? ''));
        $rcAction = $purpose === 'register' ? 'register' : 'login';
        $rcCheck = $verifyRecaptcha($rcToken, $rcAction, $minScore);
        if (empty($rcCheck['ok'])) {
            $logSecurity('turnstile_gate_recaptcha_failed', 'block', [
                'purpose' => $purpose,
                'reason' => $rcCheck['reason'] ?? '',
                'ua' => $ua,
            ]);
            $jsonErr($rcCheck['reason'] ?: 'Verifikasi Google reCAPTCHA v3 gagal.', 'RECAPTCHA_FAILED', 422);
        }
    }

    $ticket = $issueGateTicket($purpose, 300);
    $jsonOk([
        'verified' => true,
        'purpose' => $purpose,
        'gate_ticket' => $ticket,
        'expires_in' => 300,
    ], 'Verifikasi Cloudflare Turnstile berhasil');
}

/* ==========================================================================
   GET SENDER: Pure Cloudflare Turnstile Widget Only (Embedded or Direct Preview)
   ========================================================================== */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$rawMode = strtolower(trim((string)($_GET['mode'] ?? '')));
$isWidget = ($rawMode === 'widget');
$purposeDefault = in_array($rawMode, ['login', 'register'], true) ? $rawMode : 'login';
$purpose = strtolower(trim((string)($_GET['purpose'] ?? $purposeDefault)));
if (!in_array($purpose, ['login', 'register'], true)) {
    $purpose = 'login';
}
$theme = in_array(($_GET['theme'] ?? 'auto'), ['light', 'dark', 'auto'], true) ? (string)$_GET['theme'] : 'auto';

$nowTs = time();
$dwellSig = $signDwell('gate', $ip, $nowTs);
$siteKeyJson = json_encode($turnstileSiteKey, JSON_UNESCAPED_SLASHES);
$rcKeyJson = json_encode($recaptchaActive ? $recaptchaSiteKey : '', JSON_UNESCAPED_SLASHES);
$purposeJson = json_encode($purpose, JSON_UNESCAPED_SLASHES);
$dwellSigJson = json_encode($dwellSig, JSON_UNESCAPED_SLASHES);
?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
  <title>Cloudflare Turnstile</title>
  <style>
    html,body{
      margin:0;padding:0;
      font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text",system-ui,sans-serif;
      background:<?= $isWidget ? 'transparent' : '#F2F2F7' ?>;
      color:#1C1C1E;
      <?= $isWidget ? 'overflow:hidden;' : 'min-height:100vh;' ?>
    }
    .wrap{
      display:flex;flex-direction:column;align-items:center;justify-content:center;
      <?= $isWidget ? 'min-height:76px;padding:4px 0;' : 'min-height:100vh;padding:24px 16px;' ?>
      gap:8px;box-sizing:border-box;
    }
    .st{font-size:12px;color:#6E6E73;text-align:center;font-weight:500}
    .st:empty{display:none}
    .retry{
      display:none;border:.5px solid rgba(60,60,67,.2);background:#FFFFFF;color:#1C1C1E;
      padding:7px 14px;border-radius:10px;font-size:12px;font-weight:600;cursor:pointer
    }
    .hp-trap{position:absolute;left:-9999px;width:1px;height:1px;opacity:0;pointer-events:none}
    @media (prefers-color-scheme:dark){
      html,body{background:<?= $isWidget ? 'transparent' : '#000000' ?>;color:#F5F5F7}
      .st{color:#98989D}
      .retry{background:#1C1C1E;color:#F5F5F7;border-color:rgba(255,255,255,.16)}
    }
  </style>
</head>
<body>
  <input type="text" id="hpWebsiteUrl" class="hp-trap" tabindex="-1" autocomplete="off" aria-hidden="true">
  <main class="wrap">
    <div id="cfBox"></div>
    <div id="cfStatus" class="st"><?= $turnstileActive ? 'Memuat Cloudflare Turnstile...' : 'Cloudflare Turnstile belum aktif di Admin Panel.' ?></div>
    <button id="cfRetry" type="button" class="retry" onclick="resetWidget()">Muat Ulang</button>
  </main>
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
      try { if (window.opener && !window.opener.closed) window.opener.postMessage(payload, '*'); } catch (_) {}
      try { if (window.SkyzzTurnstile && typeof window.SkyzzTurnstile.onToken === 'function') window.SkyzzTurnstile.onToken(ev, ticket || tok || ''); } catch (_) {}
    }
    window.addEventListener('message', function(e) {
      if (e && e.data && e.data.source === 'skyzz_turnstile_cmd' && e.data.cmd === 'reset') resetWidget();
    });
    async function requestGateTicket(cfToken) {
      var st = document.getElementById('cfStatus');
      var rb = document.getElementById('cfRetry');
      if (st) st.textContent = '';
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
          throw new Error((data && data.message) ? data.message : 'Verifikasi Cloudflare Turnstile gagal.');
        }
        if (rb) rb.style.display = 'none';
        emit('success', cfToken, data.data.gate_ticket, '');
      } catch (err) {
        if (st) st.textContent = err.message || 'Gagal validasi Cloudflare Turnstile.';
        if (rb) rb.style.display = 'inline-block';
        emit('error', '', '', err.message || 'Gagal validasi');
      }
    }
    function resetWidget() {
      var st = document.getElementById('cfStatus');
      var rb = document.getElementById('cfRetry');
      if (rb) rb.style.display = 'none';
      if (st) st.textContent = 'Memuat ulang...';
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
            if (st) st.textContent = 'Gagal memuat Cloudflare Turnstile.';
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
