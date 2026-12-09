-- ============================================================================
-- Skyzz Pedia — Incremental Migration v4:
--   1. Unified Cloudflare Turnstile Gate URL & Strict Gate Ticket Settings
--   2. Google reCAPTCHA v3 All-Forms GET/POST & APK-Only Protection Settings
--   3. MotaZR Callback IP Allowlist Setting
--   4. Minimalist iPhone Login & Register Custom Pages (Turnstile Gate + Ticket + reCAPTCHA v3)
-- Safe & idempotent on cPanel MySQL 5.7/8.0 & MariaDB.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. New security, captcha & payment IP settings
INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('turnstile_gate_slug', 'turnstile-gate', 'auth'),
('turnstile_gate_strict', '1', 'auth'),
('recaptcha_v3_all_forms', '0', 'auth'),
('recaptcha_v3_min_score', '0.5', 'auth'),
('recaptcha_v3_require_apk', '0', 'auth'),
('motazr_allowed_ips', '', 'payment');

-- 2. Upgrade Custom Page: login (Minimalist iPhone UI + Turnstile Gate Ticket + reCAPTCHA v3)
INSERT INTO `custom_pages` (`page_id`, `name`, `page_type`, `unified_code`, `version`, `cache_id`, `requires_login`, `api_permissions_json`)
VALUES (
  'login', 'Masuk Member', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--a:{{warna_aksen}};--bg:#F2F2F7;--card:#FFFFFF;--ink:#1C1C1E;--mut:#6E6E73;--bd:rgba(60,60,67,.14)}
    @media(prefers-color-scheme:dark){:root{--bg:#000000;--card:#1C1C1E;--ink:#F5F5F7;--mut:#98989D;--bd:rgba(255,255,255,.16)}}
    *{box-sizing:border-box}body{margin:0;padding:18px;font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text",system-ui,sans-serif;background:var(--bg);color:var(--ink);-webkit-font-smoothing:antialiased}
    .wrap{max-width:440px;margin:0 auto}
    .card{background:var(--card);border:0.5px solid var(--bd);border-radius:20px;padding:22px;box-shadow:0 4px 20px rgba(0,0,0,.04)}
    .pill{display:inline-block;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;background:rgba(0,122,255,.12);color:#007AFF;margin-bottom:10px}
    h2{margin:0 0 4px;font-size:22px;letter-spacing:-.02em}
    .sub{margin:0 0 18px;font-size:13px;color:var(--mut)}
    .inp{width:100%;height:48px;padding:0 14px;border:0.5px solid var(--bd);border-radius:12px;background:var(--bg);color:var(--ink);font:inherit;font-size:15px;margin:0 0 12px;outline:none}
    .inp:focus{border-color:#007AFF}
    .btn{width:100%;height:48px;border:none;border-radius:14px;background:#007AFF;color:#fff;font-weight:700;font-size:15px;cursor:pointer}
    .btn:disabled{opacity:.55;cursor:not-allowed}
    .btn-alt{width:100%;height:44px;margin-top:8px;border:0.5px solid var(--bd);border-radius:12px;background:transparent;color:#007AFF;font-weight:600;font-size:13px;cursor:pointer}
    .cf-box{display:none;border:0.5px solid var(--bd);border-radius:14px;padding:10px;margin:2px 0 14px;background:var(--bg)}
    .cf-lbl{font-size:11.5px;font-weight:600;color:var(--mut);margin-bottom:4px;display:flex;justify-content:space-between;align-items:center}
    iframe#cfFrame{width:100%;height:82px;border:0;display:block;background:transparent}
  </style>
  <div class="wrap"><div class="card">
    <span class="pill">Akses Aman</span>
    <h2>Masuk {{nama_aplikasi}}</h2>
    <p class="sub">Gunakan email atau nomor HP terdaftar.</p>
    <input id="idn" class="inp" placeholder="Email atau Nomor HP" autocomplete="username">
    <input id="pwd" type="password" class="inp" placeholder="Kata Sandi" autocomplete="current-password">
    <div id="cfWrap" class="cf-box">
      <div class="cf-lbl"><span>Cloudflare Turnstile Gate</span><span id="cfState" style="color:#007AFF">Menunggu</span></div>
      <iframe id="cfFrame" title="Verifikasi Cloudflare Turnstile"></iframe>
      <button type="button" class="btn-alt" onclick="openStandaloneGate()">Buka Gerbang Turnstile Alternatif</button>
    </div>
    <button id="btnLog" class="btn" onclick="doLogin()">Masuk</button>
    <div id="err" style="color:#FF3B30;font-size:13px;margin-top:10px;min-height:18px"></div>
    <p style="text-align:center;margin:14px 0 0;font-size:13px;color:var(--mut)">Belum punya akun? <a href="#" onclick="Skyzz.openPage(\'register\',\'{}\');return false" style="color:#007AFF;font-weight:700;text-decoration:none">Daftar sekarang</a></p>
  </div></div>
  <script>
    var feat=window.SKYZZ_FEATURES||{};
    var gateBase=feat.turnstile_gate_url||"{{url_website}}/turnstile-gate";
    var cfEnabled=Boolean(feat.turnstile_enabled),cfToken="",gateTicket="";
    if(cfEnabled){cfWrap.style.display="block";cfFrame.src=gateBase+(gateBase.indexOf("?")>-1?"&":"?")+"mode=widget&purpose=login";}
    window.addEventListener("message",function(ev){
      var d=ev&&ev.data;if(!d)return;
      if(d.source==="skyzz_turnstile_gate"&&d.event==="auth_success"&&d.data&&d.data.access_token){
        Skyzz.showToast("Login berhasil!");Skyzz.refreshConfig();Skyzz.switchTab("beranda");return;
      }
      if(d.source!=="skyzz_turnstile"||d.purpose!=="login")return;
      if(d.event==="success"&&(d.gate_ticket||d.token)){
        cfToken=d.token||"";gateTicket=d.gate_ticket||"";
        cfState.textContent="Terverifikasi ✓";cfState.style.color="#34C759";err.textContent="";
      }else if(d.event==="disabled"){cfEnabled=false;cfWrap.style.display="none";}
      else{cfToken="";gateTicket="";cfState.textContent="Perlu Verifikasi";cfState.style.color="#FF3B30";}
    });
    function openStandaloneGate(){Skyzz.openExternalUrl(gateBase+(gateBase.indexOf("?")>-1?"&":"?")+"mode=login");}
    function resetCf(){cfToken="";gateTicket="";if(cfEnabled&&cfFrame.contentWindow){try{cfFrame.contentWindow.postMessage({source:"skyzz_turnstile_cmd",cmd:"reset"},"*");}catch(_){}}}
    async function doLogin(){
      err.textContent="";
      if(cfEnabled&&!gateTicket&&!cfToken){err.textContent="Selesaikan verifikasi Cloudflare Turnstile terlebih dahulu.";return;}
      btnLog.disabled=true;
      var rcToken="";
      if(feat.recaptcha_v3_enabled&&window.SkyzzRecaptcha&&typeof window.SkyzzRecaptcha.execute==="function"){
        try{rcToken=await window.SkyzzRecaptcha.execute("login");}catch(_){}
      }
      Skyzz.api("POST","/auth/login",JSON.stringify({
        identifier:idn.value.trim(),
        password:pwd.value,
        cf_turnstile_response:cfToken,
        gate_ticket:gateTicket,
        recaptcha_v3_token:rcToken
      }),"onLog");
    }
    window.onLog=function(raw){
      btnLog.disabled=false;
      var r=JSON.parse(raw);
      if(r.success){Skyzz.showToast("Login berhasil!");Skyzz.switchTab("beranda");}
      else{err.textContent=r.message||"Login gagal";resetCf();}
    };
  </script>',
  4, 'page-login-v4', 0, '["auth.login"]'
)
ON DUPLICATE KEY UPDATE
  `unified_code` = IF(`cache_id` IN ('page-login-v1','page-login-v2','page-login-v3') OR `cache_id` LIKE 'page-login-v1%' OR `cache_id` LIKE 'page-login-v2%', VALUES(`unified_code`), `unified_code`),
  `version` = IF(`cache_id` <> 'page-login-v4', `version` + 1, `version`),
  `cache_id` = IF(`cache_id` IN ('page-login-v1','page-login-v2','page-login-v3') OR `cache_id` LIKE 'page-login-v1%' OR `cache_id` LIKE 'page-login-v2%', 'page-login-v4', `cache_id`);

-- 3. Upgrade Custom Page: register (Minimalist iPhone UI + Turnstile Gate Ticket + reCAPTCHA v3)
INSERT INTO `custom_pages` (`page_id`, `name`, `page_type`, `unified_code`, `version`, `cache_id`, `requires_login`, `api_permissions_json`)
VALUES (
  'register', 'Daftar Member', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--a:{{warna_aksen}};--bg:#F2F2F7;--card:#FFFFFF;--ink:#1C1C1E;--mut:#6E6E73;--bd:rgba(60,60,67,.14)}
    @media(prefers-color-scheme:dark){:root{--bg:#000000;--card:#1C1C1E;--ink:#F5F5F7;--mut:#98989D;--bd:rgba(255,255,255,.16)}}
    *{box-sizing:border-box}body{margin:0;padding:18px;font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text",system-ui,sans-serif;background:var(--bg);color:var(--ink);-webkit-font-smoothing:antialiased}
    .wrap{max-width:440px;margin:0 auto}
    .card{background:var(--card);border:0.5px solid var(--bd);border-radius:20px;padding:22px;box-shadow:0 4px 20px rgba(0,0,0,.04)}
    .pill{display:inline-block;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;background:rgba(52,199,89,.12);color:#248A3D;margin-bottom:10px}
    h2{margin:0 0 4px;font-size:22px;letter-spacing:-.02em}
    .sub{margin:0 0 18px;font-size:13px;color:var(--mut)}
    .inp{width:100%;height:48px;padding:0 14px;border:0.5px solid var(--bd);border-radius:12px;background:var(--bg);color:var(--ink);font:inherit;font-size:15px;margin:0 0 10px;outline:none}
    .inp:focus{border-color:#007AFF}
    .btn{width:100%;height:48px;border:none;border-radius:14px;background:#007AFF;color:#fff;font-weight:700;font-size:15px;cursor:pointer}
    .btn:disabled{opacity:.55;cursor:not-allowed}
    .btn-alt{width:100%;height:44px;margin-top:8px;border:0.5px solid var(--bd);border-radius:12px;background:transparent;color:#007AFF;font-weight:600;font-size:13px;cursor:pointer}
    .cf-box{display:none;border:0.5px solid var(--bd);border-radius:14px;padding:10px;margin:4px 0 14px;background:var(--bg)}
    .cf-lbl{font-size:11.5px;font-weight:600;color:var(--mut);margin-bottom:4px;display:flex;justify-content:space-between;align-items:center}
    iframe#cfFrame{width:100%;height:82px;border:0;display:block;background:transparent}
  </style>
  <div class="wrap"><div class="card">
    <span class="pill">Akun Resmi</span>
    <h2>Daftar Member Baru</h2>
    <p class="sub">Lengkapi data akun {{nama_aplikasi}} dengan aman.</p>
    <input id="fn" class="inp" placeholder="Nama Lengkap" autocomplete="name">
    <input id="em" class="inp" placeholder="Email Aktif" autocomplete="email">
    <input id="ph" class="inp" placeholder="Nomor WhatsApp" autocomplete="tel">
    <input id="pw" type="password" class="inp" placeholder="Kata Sandi (min. 6 karakter)" autocomplete="new-password">
    <input id="rf" class="inp" placeholder="Kode Referral (Opsional)">
    <div id="cfWrap" class="cf-box">
      <div class="cf-lbl"><span>Cloudflare Turnstile Gate</span><span id="cfState" style="color:#007AFF">Menunggu</span></div>
      <iframe id="cfFrame" title="Verifikasi Cloudflare Turnstile"></iframe>
      <button type="button" class="btn-alt" onclick="openStandaloneGate()">Buka Gerbang Turnstile Alternatif</button>
    </div>
    <button id="btnReg" class="btn" onclick="doReg()">Daftar Sekarang</button>
    <div id="err" style="color:#FF3B30;font-size:13px;margin-top:10px;min-height:18px"></div>
    <p style="text-align:center;margin:14px 0 0;font-size:13px;color:var(--mut)">Sudah punya akun? <a href="#" onclick="Skyzz.openPage(\'login\',\'{}\');return false" style="color:#007AFF;font-weight:700;text-decoration:none">Masuk di sini</a></p>
  </div></div>
  <script>
    var feat=window.SKYZZ_FEATURES||{};
    var gateBase=feat.turnstile_gate_url||"{{url_website}}/turnstile-gate";
    var cfEnabled=Boolean(feat.turnstile_enabled),cfToken="",gateTicket="";
    if(cfEnabled){cfWrap.style.display="block";cfFrame.src=gateBase+(gateBase.indexOf("?")>-1?"&":"?")+"mode=widget&purpose=register";}
    window.addEventListener("message",function(ev){
      var d=ev&&ev.data;if(!d)return;
      if(d.source==="skyzz_turnstile_gate"&&d.event==="auth_success"&&d.data&&d.data.access_token){
        Skyzz.showToast("Pendaftaran berhasil!");Skyzz.refreshConfig();Skyzz.switchTab("beranda");return;
      }
      if(d.source!=="skyzz_turnstile"||d.purpose!=="register")return;
      if(d.event==="success"&&(d.gate_ticket||d.token)){
        cfToken=d.token||"";gateTicket=d.gate_ticket||"";
        cfState.textContent="Terverifikasi ✓";cfState.style.color="#34C759";err.textContent="";
      }else if(d.event==="disabled"){cfEnabled=false;cfWrap.style.display="none";}
      else{cfToken="";gateTicket="";cfState.textContent="Perlu Verifikasi";cfState.style.color="#FF3B30";}
    });
    function openStandaloneGate(){Skyzz.openExternalUrl(gateBase+(gateBase.indexOf("?")>-1?"&":"?")+"mode=register");}
    function resetCf(){cfToken="";gateTicket="";if(cfEnabled&&cfFrame.contentWindow){try{cfFrame.contentWindow.postMessage({source:"skyzz_turnstile_cmd",cmd:"reset"},"*");}catch(_){}}}
    async function doReg(){
      err.textContent="";
      if(cfEnabled&&!gateTicket&&!cfToken){err.textContent="Selesaikan verifikasi Cloudflare Turnstile terlebih dahulu.";return;}
      btnReg.disabled=true;
      var rcToken="";
      if(feat.recaptcha_v3_enabled&&window.SkyzzRecaptcha&&typeof window.SkyzzRecaptcha.execute==="function"){
        try{rcToken=await window.SkyzzRecaptcha.execute("register");}catch(_){}
      }
      Skyzz.api("POST","/auth/register",JSON.stringify({
        full_name:fn.value,
        email:em.value,
        phone:ph.value,
        password:pw.value,
        referral_code:rf.value,
        cf_turnstile_response:cfToken,
        gate_ticket:gateTicket,
        recaptcha_v3_token:rcToken
      }),"onReg");
    }
    window.onReg=function(raw){
      btnReg.disabled=false;
      var r=JSON.parse(raw);
      if(r.success){Skyzz.showToast(r.message||"Akun berhasil dibuat!");Skyzz.switchTab("beranda");}
      else{err.textContent=r.message||"Registrasi gagal";resetCf();}
    };
  </script>',
  4, 'page-register-v4', 0, '["auth.register"]'
)
ON DUPLICATE KEY UPDATE
  `unified_code` = IF(`cache_id` IN ('page-register-v1','page-register-v2','page-register-v3') OR `cache_id` LIKE 'page-register-v1%' OR `cache_id` LIKE 'page-register-v2%', VALUES(`unified_code`), `unified_code`),
  `version` = IF(`cache_id` <> 'page-register-v4', `version` + 1, `version`),
  `cache_id` = IF(`cache_id` IN ('page-register-v1','page-register-v2','page-register-v3') OR `cache_id` LIKE 'page-register-v1%' OR `cache_id` LIKE 'page-register-v2%', 'page-register-v4', `cache_id`);

-- 4. Bump bootstrap cache_id so connected APKs refresh settings immediately
UPDATE `app_configs`
SET `cache_id` = CONCAT('skyzz-v4-', UNIX_TIMESTAMP())
WHERE `app_id` = 'APP-SKYZZ-001';
