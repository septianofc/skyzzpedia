<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Unified Single-File Cloudflare Turnstile Gate (Preview/Widget Sender + Receiver)
 * URL: /{turnstile_gate_slug} or /turnstile-gate or /auth-gate
 *
 * Handles:
 *   GET  (default / ?mode=preview|login|register|widget&purpose=login|register|preview)
 *        -> Minimalist iPhone Preview / Verification UI (or compact ?mode=widget iframe)
 *           with Cloudflare Turnstile + optional reCAPTCHA v3 + Honeypot + Signed Dwell Token.
 *           (Does NOT render duplicate Login/Daftar forms.)
 *   POST (action=ticket)
 *        -> Anti-spam detection (honeypot + timing + Turnstile + reCAPTCHA v3),
 *           logs bots/VPS spam to security_events, issues single-use gate_ticket.
 */

ini_set('display_errors', '0');

require_once __DIR__ . '/core/Database.php';
require_once __DIR__ . '/core/Response.php';
require_once __DIR__ . '/core/Security.php';
require_once __DIR__ . '/core/RiskScoringEngine.php';
require_once __DIR__ . '/core/PlayIntegrityVerifier.php';
require_once __DIR__ . '/core/AuthMiddleware.php';
require_once __DIR__ . '/core/CaptchaChallengeStore.php';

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
$clientIp = Security::clientIp();

if ($method === 'OPTIONS') {
    Response::sendCorsHeaders(Database::config()['security']['cors_origins'] ?? []);
    http_response_code(204);
    exit;
}

/* ==========================================================================
   POST RECEIVER (Same Single File): Anti-Spam + Turnstile Siteverify + Ticket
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

    $purpose = strtolower(trim((string)($in['purpose'] ?? 'login')));
    if (!in_array($purpose, ['login', 'register', 'auth', 'preview'], true)) {
        $purpose = 'login';
    }

    $ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 180);
    $devUuid = AuthMiddleware::getHeader('X-Device-Uuid');

    // 1. Honeypot anti-bot trap check
    if (trim((string)($in['website_url'] ?? '')) !== '') {
        Security::logSecurityEvent($pdo, null, $devUuid, 'turnstile_gate_honeypot_spam', 'block', [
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
        $rcAction = $purpose === 'register' ? 'register' : 'login';
        $rcCheck = Security::verifyRecaptchaV3($pdo, $rcToken, $rcAction, $minScore);
        if (empty($rcCheck['ok'])) {
            Security::logSecurityEvent($pdo, null, $devUuid, 'turnstile_gate_recaptcha_failed', 'block', [
                'purpose' => $purpose,
                'reason' => $rcCheck['reason'] ?? '',
                'user_agent' => $ua,
            ]);
            Response::error($rcCheck['reason'] ?: 'Verifikasi reCAPTCHA v3 gagal.', 'RECAPTCHA_FAILED', 422);
        }
    }

    // 5. Issue single-use gate_ticket
    $ticket = CaptchaChallengeStore::issueGateTicket($pdo, $purpose, $clientIp, 300);
    Response::ok([
        'verified' => true,
        'purpose' => $purpose,
        'gate_ticket' => $ticket,
        'expires_in' => 300,
    ], 'Verifikasi Cloudflare Turnstile berhasil');
}

/* ==========================================================================
   GET SENDER UI: Embedded Widget (?mode=widget) OR Standalone Turnstile Preview
   ========================================================================== */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$rawMode = strtolower(trim((string)($_GET['mode'] ?? 'preview')));
$isWidget = ($rawMode === 'widget');
$purposeDefault = in_array($rawMode, ['login', 'register'], true) ? $rawMode : 'login';
$purpose = strtolower(trim((string)($_GET['purpose'] ?? $purposeDefault)));
if (!in_array($purpose, ['login', 'register', 'preview'], true)) {
    $purpose = 'login';
}
$themeRaw = strtolower(trim((string)($_GET['theme'] ?? 'auto')));
$theme = in_array($themeRaw, ['light', 'dark', 'auto'], true) ? $themeRaw : 'auto';
$themeJson = json_encode($theme, JSON_UNESCAPED_SLASHES);

$nowTs = time();
$dwellSig = CaptchaChallengeStore::signDwellToken('gate', $clientIp, $nowTs);

$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$appNameSafe = $e($app['app_name'] ?? 'Skyzz Pedia');
$siteKeyJson = json_encode($turnstileSiteKey, JSON_UNESCAPED_SLASHES);
$rcKeyJson = json_encode($recaptchaActive ? $recaptchaSiteKey : '', JSON_UNESCAPED_SLASHES);
$purposeJson = json_encode($purpose, JSON_UNESCAPED_SLASHES);
$dwellSigJson = json_encode($dwellSig, JSON_UNESCAPED_SLASHES);

if ($isWidget) {
    ?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
  <title>Verifikasi Keamanan — <?= $appNameSafe ?></title>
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
    <div id="cfStatus" class="st"><?= $turnstileActive ? 'Memuat Verifikasi Keamanan...' : 'Verifikasi keamanan belum aktif.' ?></div>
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
      try { if (window.opener && !window.opener.closed) window.opener.postMessage(payload, '*'); } catch (_) {}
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
        try { rcToken = await window.grecaptcha.execute(gateConfig.recaptchaSiteKey, { action: gateConfig.purpose === 'register' ? 'register' : 'login' }); } catch (_) {}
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
        if (st) st.textContent = 'Terverifikasi oleh sistem keamanan.';
        if (rb) rb.style.display = 'none';
        emit('success', cfToken, data.data.gate_ticket, '');
      } catch (err) {
        if (st) st.textContent = err.message || 'Gagal validasi Verifikasi Keamanan.';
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
        var safeTheme = ['light', 'dark', 'auto'].includes(<?= $themeJson ?>) ? <?= $themeJson ?> : 'auto';
        widgetId = window.turnstile.render('#cfBox', {
          sitekey: gateConfig.turnstileSiteKey,
          action: gateConfig.purpose,
          theme: safeTheme,
          callback: function(token) { requestGateTicket(token); },
          'expired-callback': function() {
            if (st) st.textContent = 'Verifikasi kedaluwarsa, silakan centang ulang.';
            if (rb) rb.style.display = 'inline-block';
            emit('expired', '', '', '');
          },
          'error-callback': function() {
            if (st) st.textContent = 'Gagal memuat widget keamanan. Ketuk Muat Ulang.';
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

$pageTitle = 'Verifikasi Keamanan — ' . ($app['app_name'] ?? 'Skyzz Pedia');
$showTopBar = true;
require __DIR__ . '/views/layouts/iphone-head.php';
?>
  <style>
    .cf-panel{padding:18px 14px;border-radius:16px;border:.5px solid var(--ios-border);background:var(--ios-bg);display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;min-height:112px}
    .ticket-box{display:none;margin-top:14px;padding:12px;border-radius:14px;border:.5px solid rgba(52,199,89,.35);background:rgba(52,199,89,.10)}
    .ticket-head{display:flex;align-items:center;justify-content:space-between;font-size:12px;font-weight:700;color:#248A3D;margin-bottom:6px}
    @media (prefers-color-scheme:dark){.ticket-head{color:#30D158}}
    .ticket-val{width:100%;padding:8px 10px;border-radius:10px;border:.5px solid var(--ios-border);background:var(--ios-card);color:var(--ios-ink);font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11.5px;word-break:break-all}
    .ios-actions{display:flex;gap:8px;margin-top:14px}
    .ios-meta{margin-top:16px;padding-top:14px;border-top:.5px solid var(--ios-border);display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:12px;color:var(--ios-muted)}
    .ios-meta strong{display:block;color:var(--ios-ink);font-size:12.5px;margin-top:2px}
    .hp-trap{position:absolute;left:-9999px;width:1px;height:1px;opacity:0;pointer-events:none}
  </style>
  <main class="ios-shell">
    <section class="ios-card">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px;flex-wrap:wrap">
        <span class="ios-pill">Verifikasi Keamanan</span>
        <span id="statusBadge" class="ios-pill <?= $turnstileActive ? 'ios-pill-ok' : 'ios-pill-warn' ?>"><?= $turnstileActive ? 'Siap Verifikasi' : 'Belum Aktif' ?></span>
      </div>
      <h1 class="ios-title">Verifikasi Keamanan</h1>
      <p class="ios-sub">Verifikasi keamanan manusia untuk proteksi halaman Login &amp; Pendaftaran dari spam bot/VPS.</p>

      <input type="text" id="hpWebsiteUrl" name="website_url" class="hp-trap" tabindex="-1" autocomplete="off" aria-hidden="true">

      <div class="ios-segment" role="tablist" aria-label="Konteks Verifikasi">
        <button type="button" id="ctxLogin" class="<?= $purpose !== 'register' ? 'active' : '' ?>" onclick="setPurpose('login')">Konteks Login</button>
        <button type="button" id="ctxReg" class="<?= $purpose === 'register' ? 'active' : '' ?>" onclick="setPurpose('register')">Konteks Daftar</button>
      </div>

      <?php if ($turnstileActive): ?>
        <div class="cf-panel">
          <div id="cfTurnstileBox"></div>
          <div id="cfTurnstileMsg" style="font-size:12.5px;color:var(--ios-muted);text-align:center">Memuat widget Verifikasi Keamanan...</div>
        </div>
      <?php else: ?>
        <div class="ios-alert ios-alert-warn">
          Verifikasi Keamanan belum aktif atau kunci widget belum diisi di Admin Panel (menu <strong>Login &amp; Registrasi</strong>).
        </div>
      <?php endif; ?>

      <div id="gateAlert"></div>

      <div id="ticketBox" class="ticket-box">
        <div class="ticket-head">
          <span>Terverifikasi Keamanan</span>
          <span id="ticketExp">Aktif 300 dtk</span>
        </div>
        <div id="ticketVal" class="ticket-val"></div>
        <div class="ios-actions">
          <button type="button" class="ios-btn" style="flex:1;height:44px" onclick="copyTicket()">Salin Tiket</button>
          <button type="button" class="ios-btn-outline" style="flex:1;height:44px" onclick="resetGate()">Uji Ulang</button>
        </div>
      </div>

      <?php if ($turnstileActive): ?>
        <div id="reloadRow" class="ios-actions">
          <button type="button" class="ios-btn-outline" style="flex:1;height:44px" onclick="resetGate()">Muat Ulang Verifikasi</button>
        </div>
      <?php endif; ?>

      <div class="ios-meta">
        <div>Gerbang Keamanan<strong><?= $turnstileActive ? 'Aktif (Siteverify)' : 'Nonaktif' ?></strong></div>
        <div>Skor Keamanan<strong><?= $recaptchaActive ? 'Aktif (Min ' . $e((string)$minScore) . ')' : 'Opsional' ?></strong></div>
      </div>
    </section>
  </main>

  <script>
    var currentPurpose = <?= $purposeJson ?> === 'register' ? 'register' : 'login';
    var gateWidgetId = null;
    var latestTicket = '';
    var expTimer = null;
    var gateCfg = {
      turnstileActive: <?= $turnstileActive ? 'true' : 'false' ?>,
      turnstileSiteKey: <?= $siteKeyJson ?>,
      recaptchaSiteKey: <?= $rcKeyJson ?>,
      gateTs: <?= (int)$nowTs ?>,
      gateSig: <?= $dwellSigJson ?>
    };

    function emitGate(ev, tok, ticket, msgText) {
      var payload = {
        source: 'skyzz_turnstile',
        event: ev,
        purpose: currentPurpose,
        token: tok || '',
        gate_ticket: ticket || '',
        message: msgText || ''
      };
      try { if (window.parent && window.parent !== window) window.parent.postMessage(payload, '*'); } catch (_) {}
      try { if (window.opener && !window.opener.closed) window.opener.postMessage(payload, '*'); } catch (_) {}
      try { if (window.SkyzzTurnstile && typeof window.SkyzzTurnstile.onToken === 'function') window.SkyzzTurnstile.onToken(ev, ticket || tok || ''); } catch (_) {}
    }

    function setPurpose(p) {
      currentPurpose = (p === 'register') ? 'register' : 'login';
      document.getElementById('ctxLogin').classList.toggle('active', currentPurpose === 'login');
      document.getElementById('ctxReg').classList.toggle('active', currentPurpose === 'register');
      if (gateCfg.turnstileActive && window.turnstile) resetGate();
    }

    function showErr(msg) {
      var el = document.getElementById('gateAlert');
      if (!msg) { el.innerHTML = ''; return; }
      var d = document.createElement('div');
      d.className = 'ios-alert ios-alert-err';
      d.textContent = String(msg);
      el.innerHTML = '';
      el.appendChild(d);
    }

    function startCountdown(sec) {
      if (expTimer) clearInterval(expTimer);
      var rem = sec || 300;
      var expEl = document.getElementById('ticketExp');
      if (expEl) expEl.textContent = 'Aktif ' + rem + ' dtk';
      expTimer = setInterval(function() {
        rem -= 1;
        if (rem <= 0) {
          clearInterval(expTimer);
          if (expEl) expEl.textContent = 'Kedaluwarsa';
        } else if (expEl) {
          expEl.textContent = 'Aktif ' + rem + ' dtk';
        }
      }, 1000);
    }

    async function verifyWithGate(cfToken) {
      var msgEl = document.getElementById('cfTurnstileMsg');
      var badge = document.getElementById('statusBadge');
      showErr('');
      if (msgEl) msgEl.textContent = 'Memvalidasi token keamanan...';

      var rcToken = '';
      if (gateCfg.recaptchaSiteKey && window.grecaptcha && window.grecaptcha.execute) {
        try { rcToken = await window.grecaptcha.execute(gateCfg.recaptchaSiteKey, { action: currentPurpose }); } catch (_) {}
      }

      try {
        var res = await fetch(location.pathname + location.search, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            action: 'ticket',
            purpose: currentPurpose,
            cf_turnstile_response: cfToken,
            recaptcha_v3_token: rcToken,
            website_url: document.getElementById('hpWebsiteUrl').value || '',
            _gate_ts: gateCfg.gateTs,
            _gate_sig: gateCfg.gateSig
          })
        });
        var data = await res.json();
        if (!res.ok || !data.success || !data.data || !data.data.gate_ticket) {
          throw new Error((data && data.message) ? data.message : 'Verifikasi keamanan gagal.');
        }
        latestTicket = data.data.gate_ticket;
        if (msgEl) msgEl.textContent = 'Verifikasi keamanan berhasil.';
        if (badge) { badge.textContent = 'Terverifikasi ✓'; badge.className = 'ios-pill ios-pill-ok'; }
        document.getElementById('ticketVal').textContent = latestTicket;
        document.getElementById('ticketBox').style.display = 'block';
        var reloadRow = document.getElementById('reloadRow');
        if (reloadRow) reloadRow.style.display = 'none';
        startCountdown(data.data.expires_in || 300);
        emitGate('success', cfToken, latestTicket, '');
      } catch (err) {
        if (msgEl) msgEl.textContent = 'Verifikasi gagal.';
        if (badge) { badge.textContent = 'Gagal'; badge.className = 'ios-pill ios-pill-warn'; }
        showErr(err.message || 'Gagal validasi keamanan.');
        emitGate('error', '', '', err.message || 'Gagal validasi');
      }
    }

    function copyTicket() {
      if (!latestTicket) return;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(latestTicket);
      }
    }

    function resetGate() {
      latestTicket = '';
      if (expTimer) clearInterval(expTimer);
      showErr('');
      document.getElementById('ticketBox').style.display = 'none';
      var reloadRow = document.getElementById('reloadRow');
      if (reloadRow) reloadRow.style.display = 'flex';
      var msgEl = document.getElementById('cfTurnstileMsg');
      if (msgEl) msgEl.textContent = 'Centang verifikasi keamanan di atas.';
      emitGate('expired', '', '', '');
      try {
        if (window.turnstile && gateWidgetId !== null) {
          window.turnstile.remove(gateWidgetId);
          gateWidgetId = null;
          initFullGateTurnstile();
        } else {
          location.reload();
        }
      } catch (_) { location.reload(); }
    }

    function initFullGateTurnstile() {
      if (!window.turnstile || !gateCfg.turnstileActive) return;
      var msgEl = document.getElementById('cfTurnstileMsg');
      if (msgEl) msgEl.textContent = 'Centang verifikasi keamanan di atas.';
      var safeTheme = ['light', 'dark', 'auto'].includes(<?= $themeJson ?>) ? <?= $themeJson ?> : 'auto';
      gateWidgetId = window.turnstile.render('#cfTurnstileBox', {
        sitekey: gateCfg.turnstileSiteKey,
        action: currentPurpose,
        theme: safeTheme,
        callback: function(tok) { verifyWithGate(tok); },
        'expired-callback': function() {
          if (msgEl) msgEl.textContent = 'Verifikasi kedaluwarsa, silakan centang ulang.';
          emitGate('expired', '', '', '');
        },
        'error-callback': function() {
          if (msgEl) msgEl.textContent = 'Gagal memuat widget keamanan. Ketuk Muat Ulang.';
          emitGate('error', '', '', '');
        }
      });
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
<?php require __DIR__ . '/views/layouts/iphone-footer.php'; ?>
