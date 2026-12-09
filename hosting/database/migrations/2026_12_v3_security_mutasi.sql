-- ============================================================================
-- Skyzz Pedia — Incremental Migration v3:
--   1. MotaZR Webhook Delivery Deduplication Index
--   2. Cloudflare Turnstile, reCAPTCHA v3 & Strict Play Integrity Settings
--   3. Turnstile-Integrated Login & Register Custom Pages + Upgraded Mutasi Saldo Page
-- Safe & idempotent on cPanel MySQL 5.7/8.0 & MariaDB.
-- ============================================================================

SET NAMES utf8mb4;
SET @skyzz_db = DATABASE();

-- 1. payment_webhook_logs delivery index
SET @idx = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='payment_webhook_logs' AND INDEX_NAME='idx_pwl_gateway_delivery');
SET @q = IF(@idx=0, 'ALTER TABLE `payment_webhook_logs` ADD INDEX `idx_pwl_gateway_delivery` (`gateway`, `delivery_id`)', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 2. New security & bot-protection settings
INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('strict_register_play_integrity', '0', 'security'),
('turnstile_enabled', '0', 'auth'),
('turnstile_site_key', '', 'auth'),
('turnstile_secret_key', '', 'auth'),
('recaptcha_v3_enabled', '0', 'auth'),
('recaptcha_v3_site_key', '', 'auth'),
('recaptcha_v3_secret_key', '', 'auth');

-- 3. Upgrade Custom Page: login (adds embedded Cloudflare Turnstile WebView widget when enabled)
INSERT INTO `custom_pages` (`page_id`, `name`, `page_type`, `unified_code`, `version`, `cache_id`, `requires_login`, `api_permissions_json`)
VALUES (
  'login', 'Masuk Member', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--a:{{warna_aksen}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    *{box-sizing:border-box}body{margin:0;padding:16px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
    .card{background:var(--card);border:1px solid var(--bd);border-radius:18px;padding:20px}
    .inp{width:100%;padding:12px;border:1px solid var(--bd);border-radius:12px;background:var(--card);color:var(--ink);font:inherit;margin:6px 0 12px}
    .btn{width:100%;padding:13px;border:none;border-radius:12px;background:var(--p);color:#fff;font-weight:800;font-size:14px;cursor:pointer}
    .btn:disabled{opacity:.65;cursor:not-allowed}
    .cf-box{display:none;border:1px solid var(--bd);border-radius:12px;padding:8px;margin:4px 0 12px;background:var(--bg)}
    .cf-lbl{font-size:11.5px;font-weight:700;color:var(--mut);margin-bottom:4px;display:flex;justify-content:space-between;align-items:center}
    iframe#cfFrame{width:100%;height:78px;border:0;display:block;background:transparent}
  </style>
  <div class="card">
    <h2 style="margin:0 0 6px">Masuk {{nama_aplikasi}}</h2>
    <input id="idn" class="inp" placeholder="Email atau Nomor HP">
    <input id="pwd" type="password" class="inp" placeholder="Kata Sandi">
    <div id="cfWrap" class="cf-box">
      <div class="cf-lbl"><span>Verifikasi Keamanan</span><span id="cfState" style="color:var(--p)">Menunggu</span></div>
      <iframe id="cfFrame" title="Verifikasi Cloudflare Turnstile"></iframe>
    </div>
    <button id="btnLog" class="btn" onclick="doLogin()">Masuk Member</button>
    <div id="err" style="color:#EF4444;font-size:13px;margin-top:10px"></div>
    <p style="text-align:center;margin-top:14px"><a href="#" onclick="Skyzz.openPage(\'register\',\'{}\');return false" style="color:var(--p);font-weight:700">Belum punya akun? Daftar sekarang</a></p>
  </div>
  <script>
    var cfEnabled=Boolean((window.SKYZZ_FEATURES||{}).turnstile_enabled),cfToken="";
    if(cfEnabled){cfWrap.style.display="block";cfFrame.src="{{url_website}}/turnstile-widget?purpose=login";}
    window.addEventListener("message",function(ev){
      var d=ev&&ev.data;if(!d||d.source!=="skyzz_turnstile"||d.purpose!=="login")return;
      if(d.event==="success"&&d.token){cfToken=d.token;cfState.textContent="Terverifikasi ✓";cfState.style.color="#10B981";err.textContent="";}
      else if(d.event==="disabled"){cfEnabled=false;cfWrap.style.display="none";}
      else{cfToken="";cfState.textContent="Perlu Verifikasi";cfState.style.color="#EF4444";}
    });
    function resetCf(){cfToken="";if(cfEnabled&&cfFrame.contentWindow){try{cfFrame.contentWindow.postMessage({source:"skyzz_turnstile_cmd",cmd:"reset"},"*");}catch(_){}}}
    function doLogin(){
      err.textContent="";
      if(cfEnabled&&!cfToken){err.textContent="Selesaikan verifikasi Cloudflare Turnstile terlebih dahulu.";return;}
      btnLog.disabled=true;
      Skyzz.api("POST","/auth/login",JSON.stringify({identifier:idn.value.trim(),password:pwd.value,cf_turnstile_response:cfToken}),"onLog");
    }
    window.onLog=function(raw){
      btnLog.disabled=false;
      var r=JSON.parse(raw);
      if(r.success){Skyzz.showToast("Login berhasil!");Skyzz.switchTab("beranda");}
      else{err.textContent=r.message||"Login gagal";resetCf();}
    };
  </script>',
  2, 'page-login-v2', 0, '["auth.login"]'
)
ON DUPLICATE KEY UPDATE
  `unified_code` = IF(`cache_id` LIKE 'page-login-v1%', VALUES(`unified_code`), `unified_code`),
  `version` = IF(`cache_id` LIKE 'page-login-v1%', `version` + 1, `version`),
  `cache_id` = IF(`cache_id` LIKE 'page-login-v1%', 'page-login-v2', `cache_id`);

-- 4. Upgrade Custom Page: register (adds embedded Cloudflare Turnstile WebView widget when enabled)
INSERT INTO `custom_pages` (`page_id`, `name`, `page_type`, `unified_code`, `version`, `cache_id`, `requires_login`, `api_permissions_json`)
VALUES (
  'register', 'Daftar Member', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--a:{{warna_aksen}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    *{box-sizing:border-box}body{margin:0;padding:16px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
    .card{background:var(--card);border:1px solid var(--bd);border-radius:18px;padding:20px}
    .inp{width:100%;padding:12px;border:1px solid var(--bd);border-radius:12px;background:var(--card);color:var(--ink);font:inherit;margin:6px 0 10px}
    .btn{width:100%;padding:13px;border:none;border-radius:12px;background:var(--a);color:#fff;font-weight:800;font-size:14px;cursor:pointer}
    .btn:disabled{opacity:.65;cursor:not-allowed}
    .cf-box{display:none;border:1px solid var(--bd);border-radius:12px;padding:8px;margin:4px 0 12px;background:var(--bg)}
    .cf-lbl{font-size:11.5px;font-weight:700;color:var(--mut);margin-bottom:4px;display:flex;justify-content:space-between;align-items:center}
    iframe#cfFrame{width:100%;height:78px;border:0;display:block;background:transparent}
  </style>
  <div class="card">
    <h2 style="margin:0 0 8px">Daftar Member Baru</h2>
    <input id="fn" class="inp" placeholder="Nama Lengkap">
    <input id="em" class="inp" placeholder="Email Aktif">
    <input id="ph" class="inp" placeholder="Nomor WhatsApp">
    <input id="pw" type="password" class="inp" placeholder="Kata Sandi (min. 6 karakter)">
    <input id="rf" class="inp" placeholder="Kode Referral (Opsional)">
    <div id="cfWrap" class="cf-box">
      <div class="cf-lbl"><span>Verifikasi Keamanan</span><span id="cfState" style="color:var(--p)">Menunggu</span></div>
      <iframe id="cfFrame" title="Verifikasi Cloudflare Turnstile"></iframe>
    </div>
    <button id="btnReg" class="btn" onclick="doReg()">Daftar Sekarang</button>
    <div id="err" style="color:#EF4444;font-size:13px;margin-top:10px"></div>
    <p style="text-align:center;margin-top:12px"><a href="#" onclick="Skyzz.openPage(\'login\',\'{}\');return false" style="color:var(--p);font-weight:700">Sudah punya akun? Masuk di sini</a></p>
  </div>
  <script>
    var cfEnabled=Boolean((window.SKYZZ_FEATURES||{}).turnstile_enabled),cfToken="";
    if(cfEnabled){cfWrap.style.display="block";cfFrame.src="{{url_website}}/turnstile-widget?purpose=register";}
    window.addEventListener("message",function(ev){
      var d=ev&&ev.data;if(!d||d.source!=="skyzz_turnstile"||d.purpose!=="register")return;
      if(d.event==="success"&&d.token){cfToken=d.token;cfState.textContent="Terverifikasi ✓";cfState.style.color="#10B981";err.textContent="";}
      else if(d.event==="disabled"){cfEnabled=false;cfWrap.style.display="none";}
      else{cfToken="";cfState.textContent="Perlu Verifikasi";cfState.style.color="#EF4444";}
    });
    function resetCf(){cfToken="";if(cfEnabled&&cfFrame.contentWindow){try{cfFrame.contentWindow.postMessage({source:"skyzz_turnstile_cmd",cmd:"reset"},"*");}catch(_){}}}
    function doReg(){
      err.textContent="";
      if(cfEnabled&&!cfToken){err.textContent="Selesaikan verifikasi Cloudflare Turnstile terlebih dahulu.";return;}
      btnReg.disabled=true;
      Skyzz.api("POST","/auth/register",JSON.stringify({full_name:fn.value,email:em.value,phone:ph.value,password:pw.value,referral_code:rf.value,cf_turnstile_response:cfToken}),"onReg");
    }
    window.onReg=function(raw){
      btnReg.disabled=false;
      var r=JSON.parse(raw);
      if(r.success){Skyzz.showToast(r.message||"Akun berhasil dibuat!");Skyzz.switchTab("beranda");}
      else{err.textContent=r.message||"Registrasi gagal";resetCf();}
    };
  </script>',
  2, 'page-register-v2', 0, '["auth.register"]'
)
ON DUPLICATE KEY UPDATE
  `unified_code` = IF(`cache_id` LIKE 'page-register-v1%', VALUES(`unified_code`), `unified_code`),
  `version` = IF(`cache_id` LIKE 'page-register-v1%', `version` + 1, `version`),
  `cache_id` = IF(`cache_id` LIKE 'page-register-v1%', 'page-register-v2', `cache_id`);

-- 5. Upgrade Custom Page: mutasi (date filter, search, pagination, detail sheet, CSV share)
INSERT INTO `custom_pages` (`page_id`, `name`, `page_type`, `unified_code`, `version`, `cache_id`, `requires_login`, `api_permissions_json`)
VALUES (
  'mutasi', 'Mutasi Saldo', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--pd:{{warna_gelap}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    *{box-sizing:border-box}body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
    .hero{background:linear-gradient(135deg,var(--p),var(--pd));color:#fff;border-radius:18px;padding:16px;margin-bottom:12px}
    .sum{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px}
    .sbox{background:rgba(255,255,255,.14);border-radius:12px;padding:8px 10px;font-size:11.5px}
    .card{background:var(--card);border:1px solid var(--bd);border-radius:14px;padding:13px;margin-bottom:9px}
    .row{display:flex;justify-content:space-between;align-items:center;gap:8px}.mut{color:var(--mut);font-size:12px}
    .fgrid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:8px}
    .inp{width:100%;padding:9px 11px;border:1px solid var(--bd);border-radius:11px;background:var(--card);color:var(--ink);font:inherit;font-size:12.5px}
    .chips{display:flex;gap:6px;overflow-x:auto;margin-bottom:10px;padding-bottom:2px}
    .ch{padding:6px 12px;border-radius:99px;border:1px solid var(--bd);background:var(--card);color:var(--ink);font-size:12px;font-weight:700;white-space:nowrap;cursor:pointer}
    .ch.on{background:var(--p);color:#fff;border-color:var(--p)}
    .btn{padding:9px 12px;border-radius:11px;border:1px solid var(--bd);background:var(--card);color:var(--ink);font-weight:700;font-size:12px;cursor:pointer}
    .btnp{padding:9px 12px;border-radius:11px;border:1px solid var(--p);background:var(--p);color:#fff;font-weight:700;font-size:12px;cursor:pointer}
    .pg{display:flex;justify-content:space-between;align-items:center;margin:10px 0 4px}
    .mdl{position:fixed;inset:0;background:rgba(0,0,0,.55);display:none;align-items:flex-end;justify-content:center;z-index:99;padding:12px}
    .mdl.on{display:flex}.sheet{background:var(--card);color:var(--ink);width:100%;max-width:520px;border-radius:20px;padding:18px;border:1px solid var(--bd)}
    .kv{display:flex;justify-content:space-between;padding:7px 0;border-bottom:1px dashed var(--bd);font-size:13px}
  </style>
  <div class="hero">
    <div class="row"><div style="font-size:12px;opacity:.88">Saldo Aktif Dompet</div><button class="btn" style="padding:5px 10px;background:rgba(255,255,255,.18);color:#fff;border-color:rgba(255,255,255,.25)" onclick="exportCsv()">Bagikan CSV</button></div>
    <h2 id="bal" style="margin:4px 0">Rp {{saldo_user}}</h2>
    <div id="pts" style="font-size:12px;opacity:.9">{{nama_poin}}: {{poin_member}}</div>
    <div class="sum">
      <div class="sbox"><div style="opacity:.8">Masuk (Filter)</div><b id="sumIn">Rp 0</b></div>
      <div class="sbox"><div style="opacity:.8">Keluar (Filter)</div><b id="sumOut">Rp 0</b></div>
    </div>
  </div>
  <div class="card" style="padding:10px">
    <div class="fgrid">
      <input id="df" type="date" class="inp" onchange="loadMut(curType,1)">
      <input id="dt" type="date" class="inp" onchange="loadMut(curType,1)">
    </div>
    <div class="row">
      <input id="sq" class="inp" placeholder="Cari referensi / keterangan..." onkeydown="if(event.key===\'Enter\')loadMut(curType,1)">
      <button class="btnp" onclick="loadMut(curType,1)">Cari</button>
    </div>
  </div>
  <div id="chipBar" class="chips">
    <button class="ch on" data-t="all" onclick="loadMut(\'all\',1)">Semua</button>
    <button class="ch" data-t="credit" onclick="loadMut(\'credit\',1)">Masuk (+)</button>
    <button class="ch" data-t="debit" onclick="loadMut(\'debit\',1)">Keluar (-)</button>
    <button class="ch" data-t="topup" onclick="loadMut(\'topup\',1)">Top Up</button>
    <button class="ch" data-t="debit_trx" onclick="loadMut(\'debit_trx\',1)">Transaksi</button>
    <button class="ch" data-t="refund" onclick="loadMut(\'refund\',1)">Refund</button>
    <button class="ch" data-t="daget_claim" onclick="loadMut(\'daget_claim\',1)">Daget</button>
  </div>
  <div id="mlist"><div class="card mut">Memuat mutasi saldo...</div></div>
  <div id="pgBar" class="pg" style="display:none">
    <button id="btnPrev" class="btn" onclick="loadMut(curType,curPage-1)">‹ Sebelumnya</button>
    <span id="pgInfo" class="mut">Hal 1 / 1</span>
    <button id="btnNext" class="btn" onclick="loadMut(curType,curPage+1)">Berikutnya ›</button>
  </div>
  <div id="mdl" class="mdl" onclick="if(event.target===this)this.classList.remove(\'on\')">
    <div class="sheet">
      <div class="row" style="margin-bottom:10px"><h3 style="margin:0">Detail Mutasi Saldo</h3><button class="btn" onclick="mdl.classList.remove(\'on\')">Tutup</button></div>
      <div id="mdlBody"></div>
    </div>
  </div>
  <script>
    var curType="all",curPage=1,lastRows=[],curDetIdx=-1;
    function esc(s){return String(s||"").replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").split(String.fromCharCode(34)).join("&quot;").split(String.fromCharCode(39)).join("&#39;");}
    function loadMut(tp,pg){
      curType=tp||"all";curPage=Math.max(1,pg||1);
      Array.prototype.forEach.call(chipBar.querySelectorAll(".ch"),function(b){b.classList.toggle("on",b.getAttribute("data-t")===curType);});
      var qs="/wallet/history?type="+encodeURIComponent(curType)+"&page="+curPage+"&limit=25";
      if(df.value)qs+="&date_from="+encodeURIComponent(df.value);
      if(dt.value)qs+="&date_to="+encodeURIComponent(dt.value);
      if(sq.value.trim())qs+="&q="+encodeURIComponent(sq.value.trim());
      mlist.innerHTML="<div class=\'card mut\'>Memuat mutasi saldo...</div>";
      Skyzz.api("GET",qs,"","onMut");
    }
    window.onMut=function(raw){
      var r=JSON.parse(raw);
      if(!r.success||!r.data){mlist.innerHTML="<div class=\'card mut\'>"+esc(r.message||"Silakan login untuk melihat mutasi saldo.")+"</div>";pgBar.style.display="none";return;}
      bal.textContent="Rp "+Number(r.data.balance||0).toLocaleString("id-ID");
      pts.textContent="{{nama_poin}}: "+Number(r.data.points||0).toLocaleString("id-ID");
      var sm=r.data.summary||{};
      sumIn.textContent="+Rp "+Number(sm.total_credit||0).toLocaleString("id-ID");
      sumOut.textContent="-Rp "+Number(sm.total_debit||0).toLocaleString("id-ID");
      var l=r.data.ledgers||[];lastRows=l;
      mlist.innerHTML=l.length?l.map(function(x,idx){
        var plus=Number(x.amount)>=0;
        return "<div class=\'card\' style=\'cursor:pointer\' onclick=\'showDet("+idx+")\'><div class=\'row\'><b>"+esc(x.description||x.type)+"</b><b style=\'color:"+(plus?"#10B981":"#EF4444")+"\'>"+(plus?"+":"-")+"Rp "+Math.abs(Number(x.amount)).toLocaleString("id-ID")+"</b></div><div class=\'row\' style=\'margin-top:5px\'><span class=\'mut\'>"+esc(x.reference_id||x.type)+" • "+esc(x.created_at)+"</span><span class=\'mut\'>Rp "+Number(x.balance_before).toLocaleString("id-ID")+" → Rp "+Number(x.balance_after).toLocaleString("id-ID")+"</span></div></div>";
      }).join(""):"<div class=\'card\' style=\'text-align:center;padding:24px\'><b>Tidak ada mutasi</b><p class=\'mut\'>Coba ubah filter tanggal, tipe, atau kata kunci pencarian.</p></div>";
      var pg=r.data.pagination||{page:1,total_pages:1,total:l.length};
      curPage=Number(pg.page||1);var tp=Number(pg.total_pages||1);
      pgBar.style.display=tp>1?"flex":"none";
      pgInfo.textContent="Hal "+curPage+" / "+tp+" ("+(pg.total||0)+" data)";
      btnPrev.disabled=curPage<=1;btnNext.disabled=curPage>=tp;
    };
    window.copyCurRef=function(){var x=lastRows[curDetIdx];if(x)Skyzz.copy(String(x.reference_id||x.id||""));};
    window.openCurTrx=function(){var x=lastRows[curDetIdx];if(x&&x.reference_id)Skyzz.openNative("trx_detail",String(x.reference_id));};
    window.showDet=function(i){
      var x=lastRows[i];if(!x)return;curDetIdx=i;var plus=Number(x.amount)>=0;
      var h="<div class=\'kv\'><span class=\'mut\'>Referensi</span><b>"+esc(x.reference_id||"-")+"</b></div>"
        +"<div class=\'kv\'><span class=\'mut\'>Tipe Mutasi</span><b>"+esc(x.type)+"</b></div>"
        +"<div class=\'kv\'><span class=\'mut\'>Nominal</span><b style=\'color:"+(plus?"#10B981":"#EF4444")+"\'>"+(plus?"+":"-")+"Rp "+Math.abs(Number(x.amount)).toLocaleString("id-ID")+"</b></div>"
        +"<div class=\'kv\'><span class=\'mut\'>Saldo Sebelum</span><span>Rp "+Number(x.balance_before).toLocaleString("id-ID")+"</span></div>"
        +"<div class=\'kv\'><span class=\'mut\'>Saldo Sesudah</span><b>Rp "+Number(x.balance_after).toLocaleString("id-ID")+"</b></div>"
        +"<div class=\'kv\'><span class=\'mut\'>Keterangan</span><span style=\'text-align:right;max-width:60%\'>"+esc(x.description||"-")+"</span></div>"
        +"<div class=\'kv\' style=\'border:0\'><span class=\'mut\'>Waktu</span><span>"+esc(x.created_at)+"</span></div>"
        +"<div class=\'row\' style=\'margin-top:14px\'><button class=\'btn\' onclick=\'copyCurRef()\'>Salin Ref</button>"
        +((x.reference_id&&String(x.reference_id).indexOf("TRX")===0)?"<button class=\'btnp\' onclick=\'openCurTrx()\'>Buka Detail Transaksi</button>":"")
        +"</div>";
      mdlBody.innerHTML=h;mdl.classList.add("on");
    };
    window.exportCsv=function(){
      if(!lastRows.length){Skyzz.showToast("Belum ada data mutasi untuk dibagikan.");return;}
      var lines=["Waktu,Tipe,Referensi,Nominal,Saldo Sebelum,Saldo Sesudah,Keterangan"];
      lastRows.forEach(function(x){lines.push([x.created_at,x.type,x.reference_id||"",x.amount,x.balance_before,x.balance_after,String(x.description||"").replace(/,/g," ")].join(","));});
      Skyzz.share("Laporan Mutasi Saldo {{nama_aplikasi}}\\n"+lines.join("\\n"));
    };
    loadMut("all",1);
  </script>',
  2, 'page-mutasi-v2', 1, '["wallet.topup"]'
)
ON DUPLICATE KEY UPDATE
  `unified_code` = IF(`cache_id` LIKE 'page-mutasi-v1%', VALUES(`unified_code`), `unified_code`),
  `version` = IF(`cache_id` LIKE 'page-mutasi-v1%', `version` + 1, `version`),
  `cache_id` = IF(`cache_id` LIKE 'page-mutasi-v1%', 'page-mutasi-v2', `cache_id`);
