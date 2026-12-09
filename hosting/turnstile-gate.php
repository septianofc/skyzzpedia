<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Unified Single-File Cloudflare Turnstile Gate (Sender + Receiver + Auth UI)
 * URL: /{turnstile_gate_slug} or /turnstile-gate or /auth-gate
 *
 * Handles:
 *   GET  (?mode=login|register|widget&purpose=login|register) -> Minimalist iPhone UI + Turnstile + Honeypot + Signed Dwell Token
 *   POST (action=ticket|login|register)                     -> Anti-spam detection (honeypot + timing + Turnstile + reCAPTCHA v3),
 *                                                              logs bots/VPS spam to security_events, issues single-use gate_ticket
 *                                                              or executes login/register directly inside this 1 file.
 */

ini_set('display_errors', '0');

require_once __DIR__ . '/core/Database.php';
require_once __DIR__ . '/core/Response.php';
require_once __DIR__ . '/core/Security.php';
require_once __DIR__ . '/core/RiskScoringEngine.php';
require_once __DIR__ . '/core/PlayIntegrityVerifier.php';
require_once __DIR__ . '/core/AuthMiddleware.php';
require_once __DIR__ . '/core/WalletService.php';
require_once __DIR__ . '/core/CaptchaChallengeStore.php';
require_once __DIR__ . '/api/v1/controllers/AppController.php';
require_once __DIR__ . '/api/v1/controllers/AuthController.php';

try {
    $pdo = Database::pdo();
    $app = AuthMiddleware::getAppConfig($pdo);
    $settings = $app['settings'] ?? [];
} catch (Throwable $e) {
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        Response::sendCorsHeaders();
        Response::error('Database server belum siap.', 'SERVER_UNAVAILABLE', 503);
    }
    require __DIR__ . '/views/errors/500.php';
    exit;
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$turnstileSiteKey = trim((string)($settings['turnstile_site_key'] ?? ''));
$turnstileActive = ($settings['turnstile_enabled'] ?? '0') === '1'
    && $turnstileSiteKey !== ''
    && ($settings['has_turnstile_secret'] ?? '0') === '1';

$recaptchaSiteKey = trim((string)($settings['recaptcha_v3_site_key'] ?? ''));
$recaptchaActive = ($settings['recaptcha_v3_enabled'] ?? '0') === '1'
    && $recaptchaSiteKey !== ''
    && ($settings['has_recaptcha_v3_secret'] ?? '0') === '1';

$minScoreRaw = trim((string)($settings['recaptcha_v3_min_score'] ?? '0.5'));
$minScore = is_numeric($minScoreRaw) ? max(0.1, min(0.9, (float)$minScoreRaw)) : 0.5;
$registrationEnabled = ($settings['registration_enabled'] ?? '1') === '1';
$clientIp = Security::clientIp();

if ($method === 'OPTIONS') {
    Response::sendCorsHeaders(Database::config()['security']['cors_origins'] ?? []);
    http_response_code(204);
    exit;
}

/* ==========================================================================
   POST RECEIVER (Same Single File): Anti-Spam + Turnstile + Auth / Ticket
   ========================================================================== */
if ($method === 'POST') {
    Response::sendCorsHeaders(Database::config()['security']['cors_origins'] ?? []);
    header('Cache-Control: no-store, max-age=0');

    Security::enforceRateLimit($pdo, 'turnstile_gate_post', 20);
    AuthMiddleware::enforceCloudflareIfEnabled($pdo, '/turnstile-gate');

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
    $devUuid = AuthMiddleware::getHeader('X-Device-Uuid');

    // 1. Honeypot anti-bot trap check
    if (trim((string)($in['website_url'] ?? '')) !== '') {
        Security::logSecurityEvent($pdo, null, $devUuid, 'turnstile_gate_honeypot_spam', 'block', [
            'action' => $action,
            'purpose' => $purpose,
            'user_agent' => $ua,
            'endpoint' => '/turnstile-gate',
        ]);
        Response::error('Aktivitas spam otomatis terdeteksi dan diblokir.', 'SPAM_HONEYPOT_DETECTED', 403);
    }

    // 2. Signed dwell-time check (detects bots/VPS hitting POST directly without rendering page or submitting in <1s)
    $gateTs = (int)($in['_gate_ts'] ?? 0);
    $gateSig = trim((string)($in['_gate_sig'] ?? ''));
    if (!CaptchaChallengeStore::verifyDwellToken('gate', $clientIp, $gateTs, $gateSig, 1, 1800)) {
        Security::logSecurityEvent($pdo, null, $devUuid, 'turnstile_gate_timing_spam', 'block', [
            'action' => $action,
            'purpose' => $purpose,
            'ts' => $gateTs,
            'user_agent' => $ua,
            'endpoint' => '/turnstile-gate',
        ]);
        Response::error('Permintaan tidak sah atau dikirim langsung dari bot/VPS tanpa sesi halaman.', 'SPAM_TIMING_BLOCKED', 403);
    }

    // 3. Server-side Cloudflare Turnstile check
    if ($turnstileActive) {
        $cfToken = trim((string)($in['cf_turnstile_response'] ?? $in['turnstile_token'] ?? ''));
        $cfCheck = Security::verifyCloudflareTurnstile($pdo, $cfToken, $clientIp);
        if (empty($cfCheck['ok'])) {
            Security::logSecurityEvent($pdo, null, $devUuid, 'turnstile_gate_verify_failed', 'block', [
                'action' => $action,
                'purpose' => $purpose,
                'reason' => $cfCheck['reason'] ?? '',
                'user_agent' => $ua,
            ]);
            Response::error($cfCheck['reason'] ?: 'Verifikasi Cloudflare Turnstile gagal.', 'TURNSTILE_FAILED', 422);
        }
    }

    // 4. Optional Google reCAPTCHA v3 verification
    if ($recaptchaActive) {
        $rcToken = trim((string)($in['recaptcha_v3_token'] ?? $in['g_recaptcha_response'] ?? ''));
        $rcCheck = Security::verifyRecaptchaV3($pdo, $rcToken, $action === 'register' ? 'register' : 'login', $minScore);
        if (empty($rcCheck['ok'])) {
            Security::logSecurityEvent($pdo, null, $devUuid, 'turnstile_gate_recaptcha_failed', 'block', [
                'action' => $action,
                'purpose' => $purpose,
                'reason' => $rcCheck['reason'] ?? '',
                'user_agent' => $ua,
            ]);
            Response::error($rcCheck['reason'] ?: 'Verifikasi reCAPTCHA v3 gagal.', 'RECAPTCHA_FAILED', 422);
        }
    }

    // 5. Execute requested gate action inside this single file
    if ($action === 'ticket') {
        $ticket = CaptchaChallengeStore::issueGateTicket($pdo, $purpose, $clientIp, 300);
        Response::ok([
            'verified' => true,
            'purpose' => $purpose,
            'gate_ticket' => $ticket,
            'expires_in' => 300,
        ], 'Verifikasi Cloudflare Turnstile berhasil');
    }

    if ($action === 'login') {
        $maxLogin = max(5, (int)($settings['max_login_attempts'] ?? 10));
        Security::enforceRateLimit($pdo, 'auth_login', $maxLogin);
        $res = AuthController::executeLogin($pdo, $in, $app);
        if (empty($res['ok'])) {
            Response::error($res['message'], $res['code'], (int)($res['http_status'] ?? 401), $res['details'] ?? null);
        }
        Response::ok($res['data'], $res['message'], (int)($res['http_status'] ?? 200));
    }

    // $action === 'register'
    $res = AuthController::executeRegister($pdo, $in, $app);
    if (empty($res['ok'])) {
        Response::error($res['message'], $res['code'], (int)($res['http_status'] ?? 422), $res['details'] ?? null);
    }
    Response::ok($res['data'], $res['message'], (int)($res['http_status'] ?? 201));
}

/* ==========================================================================
   GET SENDER UI: Embedded Widget (?mode=widget) OR Full iPhone Login/Daftar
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
$theme = in_array(($_GET['theme'] ?? 'auto'), ['light', 'dark', 'auto'], true) ? $_GET['theme'] : 'auto';

$nowTs = time();
$dwellSig = CaptchaChallengeStore::signDwellToken('gate', $clientIp, $nowTs);

$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$appNameSafe = $e($app['app_name'] ?? 'Skyzz Pedia');
$logoSafe = $e($app['logo_url'] ?? '/assets/img/logo.png');
$cssVer = @filemtime(__DIR__ . '/assets/css/ios-ui.css') ?: 1;
$siteKeyJson = json_encode($turnstileSiteKey, JSON_UNESCAPED_SLASHES);
$rcKeyJson = json_encode($recaptchaActive ? $recaptchaSiteKey : '', JSON_UNESCAPED_SLASHES);
$purposeJson = json_encode($purpose, JSON_UNESCAPED_SLASHES);
$dwellSigJson = json_encode($dwellSig, JSON_UNESCAPED_SLASHES);

// Compact embedded Turnstile widget mode for login/register WebView frames
if ($mode === 'widget') {
    ?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
  <title>Turnstile Gate — <?= $appNameSafe ?></title>
  <?php if ($turnstileActive): ?>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?onload=onGateTurnstileLoad" async defer></script>
  <?php endif; ?>
  <?php if ($recaptchaActive): ?>
    <script src="https://www.google.com/recaptcha/api.js?render=<?= $e($recaptchaSiteKey) ?>" async defer></script>
  <?php endif; ?>
  <style>
    html,body{margin:0;padding:0;background:transparent;font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text",system-ui,sans-serif;overflow:hidden}
    .wrap{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:78px;padding:4px 0;gap:6px}
    .st{font-size:12px;color:#6E6E73;text-align:center;font-weight:500}
    .retry{display:none;border:0.5px solid rgba(60,60,67,.2);background:#F2F2F7;color:#111827;padding:7px 14px;border-radius:10px;font-size:12px;font-weight:600;cursor:pointer}
    .hp-trap{position:absolute;left:-9999px;width:1px;height:1px;opacity:0;pointer-events:none}
    @media (prefers-color-scheme:dark){.st{color:#98989D}.retry{background:#2C2C2E;color:#F5F5F7;border-color:rgba(255,255,255,.16)}}
  </style>
</head>
<body>
  <input type="text" id="hpWebsiteUrl" class="hp-trap" tabindex="-1" autocomplete="off" aria-hidden="true">
  <div class="wrap">
    <div id="cfBox"></div>
    <div id="cfStatus" class="st"><?= $turnstileActive ? 'Memuat Gerbang Cloudflare Turnstile...' : 'Gerbang Turnstile tidak aktif.' ?></div>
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
        var res = await fetch(location.pathname + location.search, {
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
    }
  </script>
</body>
</html>
    <?php
    exit;
}

$pageTitle = 'Gerbang Keamanan — ' . ($app['app_name'] ?? 'Skyzz Pedia');
$showTopBar = true;
require __DIR__ . '/views/layouts/iphone-head.php';
?>
  <main class="ios-shell">
    <section class="ios-card">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:8px">
        <span class="ios-pill">Cloudflare Turnstile Gate</span>
        <span class="ios-pill ios-pill-ok">Anti-Spam Aktif</span>
      </div>
      <h1 class="ios-title" id="gateTitle"><?= $mode === 'register' ? 'Buat Akun Baru' : 'Masuk ke Akun' ?></h1>
      <p class="ios-sub" id="gateSub">Autentikasi aman melalui gerbang resmi <?= $appNameSafe ?>.</p>

      <div class="ios-segment" role="tablist">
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
          <div style="margin:14px 0;display:flex;flex-direction:column;align-items:center;gap:6px">
            <div id="cfTurnstileBox"></div>
            <div id="cfTurnstileMsg" style="font-size:12px;color:var(--ios-muted)">Selesaikan verifikasi Cloudflare Turnstile di atas.</div>
          </div>
        <?php else: ?>
          <div class="ios-alert ios-alert-warn" style="margin-bottom:14px">
            Cloudflare Turnstile belum diaktifkan di Admin Panel, tetapi perlindungan anti-spam &amp; waktu sesi tetap aktif.
          </div>
        <?php endif; ?>

        <button class="ios-btn" id="btnSubmitGate" type="submit">
          <span id="btnLabel"><?= $mode === 'register' ? 'Daftar Sekarang' : 'Masuk Sekarang' ?></span>
        </button>

        <div id="gateAlert"></div>
      </form>
    </section>
  </main>

  <?php if ($turnstileActive): ?>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?onload=initFullGateTurnstile" async defer></script>
  <?php endif; ?>
  <?php if ($recaptchaActive): ?>
    <script src="https://www.google.com/recaptcha/api.js?render=<?= $e($recaptchaSiteKey) ?>" async defer></script>
  <?php endif; ?>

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
      el.innerHTML = '<div class="ios-alert ' + (isOk ? 'ios-alert-ok' : 'ios-alert-err') + '">' + String(msg || '') + '</div>';
    }

    function initFullGateTurnstile() {
      if (!window.turnstile || !gateCfg.turnstileActive) return;
      gateWidgetId = window.turnstile.render('#cfTurnstileBox', {
        sitekey: gateCfg.turnstileSiteKey,
        action: currentMode,
        theme: '<?= $e($theme) ?>',
        callback: function(tok) {
          cfTokenValue = tok;
          document.getElementById('cfTurnstileMsg').textContent = 'Cloudflare Turnstile terverifikasi.';
        },
        'expired-callback': function() {
          cfTokenValue = '';
          document.getElementById('cfTurnstileMsg').textContent = 'Verifikasi kedaluwarsa, silakan centang ulang.';
        },
        'error-callback': function() {
          cfTokenValue = '';
          document.getElementById('cfTurnstileMsg').textContent = 'Gagal memuat Cloudflare Turnstile.';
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
        var res = await fetch(location.pathname + location.search, {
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
  </script>
<?php require __DIR__ . '/views/layouts/iphone-footer.php'; ?>
