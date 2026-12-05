package com.example.core

import org.json.JSONObject

/**
 * Built-in Full Custom HTML+CSS+JS unified fallback templates (bukaOlshop-style).
 * Used instantaneously when offline or before the user uploads /hosting to cPanel.
 * Once the hosting server responds on GET /api/v1/pages/{page_id}, the server's
 * 1-form unified HTML+CSS+JS completely replaces these automatically!
 */
object DefaultCustomPages {

    private const val SHARED_CSS = """
      :root{--blue:#1B8EF2;--cobalt:#0B4D8C;--orange:#FF6B00;--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--muted:#5E7288;--line:#E3ECF5}
      *{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
      body{margin:0;padding:14px 14px 28px;font-family:system-ui,-apple-system,sans-serif;background:var(--bg);color:var(--ink)}
      .hero{background:linear-gradient(135deg,var(--blue),var(--cobalt));color:#fff;border-radius:20px;padding:18px;box-shadow:0 12px 26px rgba(27,142,242,.24)}
      .row{display:flex;align-items:center;justify-content:space-between;gap:10px}
      .pill{display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,.18);padding:4px 10px;border-radius:99px;font-size:11.5px;font-weight:700}
      .pill.orange{background:var(--orange);color:#fff}
      .saldo{font-size:26px;font-weight:800;margin:6px 0 2px;letter-spacing:-.4px}
      .sub{font-size:12.5px;opacity:.88}
      .qa{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:14px;background:rgba(255,255,255,.13);padding:10px;border-radius:14px}
      .qa button{background:none;border:none;color:#fff;font:inherit;font-size:11px;font-weight:700;display:flex;flex-direction:column;align-items:center;gap:5px;padding:4px 0}
      .qa .ic{width:34px;height:34px;border-radius:11px;background:rgba(255,255,255,.22);display:grid;place-items:center;font-size:15px}
      .sec{font-size:14.5px;font-weight:800;margin:18px 0 10px;display:flex;justify-content:space-between;align-items:center}
      .sec a{color:var(--blue);font-size:12px;text-decoration:none;font-weight:700}
      .grid4{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}
      .cat{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:12px 6px;text-align:center;font-size:11.5px;font-weight:700}
      .cat .ci{width:40px;height:40px;margin:0 auto 6px;border-radius:13px;background:#E8F4FE;color:var(--blue);display:grid;place-items:center;font-size:18px}
      .card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:14px;margin-bottom:10px}
      .btn{width:100%;border:none;border-radius:13px;padding:13px;font:inherit;font-weight:800;font-size:14px;background:var(--blue);color:#fff}
      .btn.orange{background:var(--orange)}
      .btn.outline{background:#fff;color:var(--ink);border:1px solid #CBD5E1}
      .inp{width:100%;padding:12px 13px;border:1px solid #CBD5E1;border-radius:12px;font:inherit;font-size:14px;margin:6px 0 12px;background:#fff}
      .badge{padding:3px 9px;border-radius:99px;font-size:11px;font-weight:700;background:#E8F4FE;color:var(--cobalt)}
      .badge.ok{background:#DCFCE7;color:#166534}.badge.warn{background:#FEF3C7;color:#92400E}
      .muted{color:var(--muted);font-size:12.5px}
      .menu-row{display:flex;align-items:center;justify-content:space-between;padding:13px 14px;background:#fff;border:1px solid var(--line);border-radius:14px;margin-bottom:8px;font-weight:700;font-size:13.5px}
    """

    fun renderLocal(pageId: String, engine: SkyzzEngine): CustomPageDoc {
        val member = runCatching {
            if (engine.cachedMemberJson.isNotBlank()) JSONObject(engine.cachedMemberJson) else null
        }.getOrNull()
        val userName = member?.optString("full_name", "Tamu Skyzz Pedia") ?: "Tamu Skyzz Pedia"
        val saldo = member?.optLong("balance", 0L)?.let { "%,d".format(it).replace(',', '.') } ?: "0"
        val poin = member?.optInt("points", 0)?.toString() ?: "0"
        val tier = member?.optString("membership_name", "Tamu") ?: "Tamu"
        val logged = engine.isLoggedIn

        val body = when (pageId) {
            "riwayat" -> """
                <style>$SHARED_CSS</style>
                <div class="sec" style="margin-top:4px"><span>Riwayat Transaksi</span><span class="badge">Live JSON</span></div>
                <div id="trxList"><div class="card muted">Memuat riwayat transaksi dari server...</div></div>
                <script>
                  window.onTrxLoaded = function(raw){
                    var box = document.getElementById('trxList');
                    try {
                      var res = JSON.parse(raw);
                      var list = (res.success && Array.isArray(res.data)) ? res.data : [];
                      if (!list.length) {
                        box.innerHTML = '<div class="card" style="text-align:center;padding:28px"><b>Belum Ada Transaksi</b><p class="muted">Transaksi pulsa, kuota, PLN, dan game Anda tampil otomatis di sini.</p><button class="btn" onclick="Skyzz.switchTab(\'beranda\')">Mulai Transaksi</button></div>';
                        return;
                      }
                      box.innerHTML = list.map(function(t){
                        var cls = t.status==='success'?'ok':'warn';
                        return '<div class="card"><div class="row"><b>'+t.product_name+'</b><span class="badge '+cls+'">'+t.status+'</span></div><div class="row" style="margin-top:6px"><span class="muted">'+t.destination+' • '+t.payment_method_code+'</span><b>Rp '+Number(t.total_amount||0).toLocaleString('id-ID')+'</b></div>'+(t.serial_number?'<div style="margin-top:6px;font-size:12px;color:#059669;font-family:monospace">SN: '+t.serial_number+'</div>':'')+'</div>';
                      }).join('');
                    } catch(e){ box.innerHTML = '<div class="card muted">Riwayat lokal kosong.</div>'; }
                  };
                  if (window.Skyzz) Skyzz.api('GET', '/transactions', '', 'onTrxLoaded');
                </script>
            """
            "qris" -> """
                <style>$SHARED_CSS .qrbox{width:200px;height:200px;margin:14px auto;border:2px solid var(--blue);border-radius:20px;display:grid;place-items:center;background:#fff;font-size:13px;font-weight:800;color:var(--cobalt);text-align:center;padding:12px}</style>
                <div class="hero" style="text-align:center">
                  <div class="pill orange">QRIS NASIONAL • SKYZZ PEDIA</div>
                  <div style="font-size:19px;font-weight:800;margin-top:8px">Bayar &amp; Top Up Instan</div>
                  <div class="sub">Scan QRIS lalu unggah bukti bayar lewat Photo Picker</div>
                </div>
                <div class="card" style="margin-top:14px;text-align:center">
                  <div style="font-weight:800;font-size:15px">SKYZZ PEDIA MERCHANT</div>
                  <div class="qrbox"><div>[ QRIS DINAMIS ]<br><span class="muted" style="font-weight:600">NMID: ID102600001234</span><br><span style="font-size:11px;color:#1B8EF2">Atur gambar QRIS di Web Admin</span></div></div>
                  <div class="row" style="gap:8px">
                    <button class="btn orange" onclick="Skyzz.openPage('topup','{}')">Top Up via QRIS</button>
                    <button class="btn outline" onclick="Skyzz.copy('ID102600001234')">Salin NMID</button>
                  </div>
                </div>
            """
            "rekap" -> """
                <style>$SHARED_CSS .g3{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:12px}.st{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px;text-align:center}.st b{font-size:22px;display:block}</style>
                <div class="hero">
                  <div class="pill">Rekap Bulanan • $tier</div>
                  <div class="saldo" id="recapTotal">Rp 0</div>
                  <div class="sub">Saldo Aktif: Rp $saldo • Skyzz Coin: $poin</div>
                </div>
                <div class="g3">
                  <div class="st"><b id="rcOk" style="color:#10B981">0</b><span class="muted">Sukses</span></div>
                  <div class="st"><b id="rcPend" style="color:#F59E0B">0</b><span class="muted">Proses</span></div>
                  <div class="st"><b id="rcFail" style="color:#EF4444">0</b><span class="muted">Gagal</span></div>
                </div>
                <div class="card" style="margin-top:14px">
                  <b>Ringkasan Penjualan &amp; Transaksi</b>
                  <p class="muted">Data rekap ditarik langsung dalam format JSON dari <code>/api/v1/transactions/recap</code>.</p>
                  <button class="btn" onclick="Skyzz.switchTab('riwayat')">Buka Detail Riwayat</button>
                </div>
                <script>
                  window.onRecap = function(raw){
                    try{
                      var r = JSON.parse(raw);
                      if(r.success && r.data){
                        document.getElementById('recapTotal').textContent = 'Rp '+Number(r.data.total_spent||0).toLocaleString('id-ID');
                        document.getElementById('rcOk').textContent = r.data.success_count||0;
                        document.getElementById('rcPend').textContent = r.data.pending_count||0;
                        document.getElementById('rcFail').textContent = r.data.failed_count||0;
                      }
                    }catch(e){}
                  };
                  if(window.Skyzz) Skyzz.api('GET','/transactions/recap?period=month','','onRecap');
                </script>
            """
            "profil" -> """
                <style>$SHARED_CSS</style>
                <div class="hero">
                  <div class="row">
                    <div>
                      <div class="pill orange">$tier</div>
                      <div style="font-size:19px;font-weight:800;margin-top:6px">$userName</div>
                      <div class="sub">Saldo: Rp $saldo • Skyzz Coin: $poin</div>
                    </div>
                  </div>
                  ${if (!logged) """<div style="margin-top:12px"><button class="btn orange" onclick="Skyzz.openPage('login','{}')">Masuk / Daftar Member</button></div>""" else ""}
                </div>
                <div class="sec"><span>Pengaturan &amp; Integrasi</span></div>
                <div class="menu-row" onclick="Skyzz.openServerConfig()"><span>URL Server Hosting JSON API</span><span class="badge">Atur</span></div>
                <div class="menu-row" onclick="Skyzz.openPinSetup()"><span>Keamanan PIN &amp; Biometrik</span><span>›</span></div>
                <div class="menu-row" onclick="Skyzz.refreshConfig()"><span>Sinkron Ulang &amp; Bersihkan Cache</span><span>↻</span></div>
                <div class="menu-row" onclick="Skyzz.openPage('privacy-policy','{}')"><span>Kebijakan Privasi</span><span>›</span></div>
                <div class="menu-row" onclick="Skyzz.openPage('kebijakan-layanan','{}')"><span>Kebijakan Layanan</span><span>›</span></div>
                ${if (logged) """<button class="btn outline" style="margin-top:8px;color:#DC2626;border-color:#FCA5A5" onclick="Skyzz.logout()">Keluar Akun</button>""" else ""}
                <p class="muted" style="text-align:center;margin-top:14px">Skyzz Pedia v1.0.0.0 • com.skyzzpediapay.app.id<br>100% Full Custom Shell Engine</p>
            """
            "login" -> """
                <style>$SHARED_CSS</style>
                <div class="card">
                  <h3 style="margin:0 0 6px">Masuk Member Skyzz Pedia</h3>
                  <p class="muted">Akses saldo, poin, referral, dan transaksi otomatis H2H.</p>
                  <label class="muted">Email / Nomor HP</label>
                  <input id="idn" class="inp" placeholder="nama@email.com atau 0812...">
                  <label class="muted">Kata Sandi</label>
                  <input id="pwd" type="password" class="inp" placeholder="Minimal 6 karakter">
                  <button class="btn" onclick="doLogin()">Masuk Sekarang</button>
                  <div id="msg" class="muted" style="margin-top:10px;color:#DC2626"></div>
                  <p style="text-align:center;margin-top:14px"><a href="#" onclick="Skyzz.openPage('register','{}');return false" style="color:#1B8EF2;font-weight:700">Belum punya akun? Daftar Member</a></p>
                </div>
                <script>
                  function doLogin(){
                    var body = JSON.stringify({identifier:document.getElementById('idn').value, password:document.getElementById('pwd').value});
                    Skyzz.api('POST','/auth/login',body,'onLoginRes');
                  }
                  window.onLoginRes = function(raw){
                    var r = JSON.parse(raw);
                    if(r.success){ Skyzz.showToast('Login berhasil!'); Skyzz.switchTab('beranda'); }
                    else { document.getElementById('msg').textContent = r.message || 'Login gagal'; }
                  };
                </script>
            """
            "register" -> """
                <style>$SHARED_CSS</style>
                <div class="card">
                  <h3 style="margin:0 0 6px">Daftar Member Baru</h3>
                  <input id="fn" class="inp" placeholder="Nama Lengkap">
                  <input id="em" class="inp" placeholder="Email Aktif">
                  <input id="ph" class="inp" placeholder="Nomor WhatsApp">
                  <input id="pw" type="password" class="inp" placeholder="Kata Sandi (min. 6 karakter)">
                  <input id="rf" class="inp" placeholder="Kode Referral (Opsional)">
                  <button class="btn orange" onclick="doReg()">Buat Akun Member</button>
                  <div id="msg" class="muted" style="margin-top:10px;color:#DC2626"></div>
                </div>
                <script>
                  function doReg(){
                    var body = JSON.stringify({full_name:fn.value,email:em.value,phone:ph.value,password:pw.value,referral_code:rf.value});
                    Skyzz.api('POST','/auth/register',body,'onRegRes');
                  }
                  window.onRegRes = function(raw){
                    var r = JSON.parse(raw);
                    if(r.success){ Skyzz.showToast('Registrasi berhasil!'); Skyzz.switchTab('beranda'); }
                    else { document.getElementById('msg').textContent = r.message || 'Registrasi gagal'; }
                  };
                </script>
            """
            "topup" -> """
                <style>$SHARED_CSS .chips{display:flex;gap:8px;margin:8px 0 12px}.ch{flex:1;padding:9px;border-radius:10px;border:1px solid #CBD5E1;background:#fff;font-weight:700;font-size:12.5px}</style>
                <div class="card">
                  <h3 style="margin:0 0 6px">Top Up Saldo Skyzz Pedia</h3>
                  <input id="amt" type="number" class="inp" value="50000" placeholder="Nominal Top Up">
                  <div class="chips">
                    <button class="ch" onclick="amt.value=25000">25rb</button>
                    <button class="ch" onclick="amt.value=50000">50rb</button>
                    <button class="ch" onclick="amt.value=100000">100rb</button>
                  </div>
                  <select id="pm" class="inp"><option value="QRIS">QRIS Skyzz Pedia</option><option value="BCA">Transfer Bank BCA</option><option value="DANA_MAN">Transfer DANA</option></select>
                  <button class="btn orange" onclick="createTopup()">Buat Invoice Top Up</button>
                </div>
                <div id="invBox"></div>
                <script>
                  var activeTopupId = 0;
                  function createTopup(){
                    var params = window.SKYZZ_PARAMS || {};
                    var body = JSON.stringify({amount:Number(amt.value), payment_method_code:pm.value, linked_transaction_ref: params.linked_ref || ''});
                    Skyzz.api('POST','/wallet/topup',body,'onTopupRes');
                  }
                  window.onTopupRes = function(raw){
                    var r = JSON.parse(raw);
                    if(!r.success){ Skyzz.showToast(r.message||'Silakan login terlebih dahulu'); return; }
                    var t = r.data; activeTopupId = t.id;
                    invBox.innerHTML = '<div class="card"><b>Invoice '+t.topup_code+'</b><div class="saldo" style="color:#1B8EF2;font-size:22px">Rp '+Number(t.total_pay).toLocaleString('id-ID')+'</div><p class="muted">Termasuk kode unik '+t.unique_code+'. Unggah bukti transfer lewat Photo Picker:</p><button class="btn" onclick="Skyzz.pickProof('+t.id+',\'onProofUploaded\')">Unggah Bukti Transfer</button></div>';
                  };
                  window.onProofUploaded = function(raw){
                    var r = JSON.parse(raw);
                    Skyzz.showToast(r.message || 'Bukti terkirim');
                  };
                </script>
            """
            "produk" -> """
                <style>$SHARED_CSS</style>
                <div class="card">
                  <label class="muted">Nomor Tujuan / ID Pelanggan</label>
                  <input id="dest" class="inp" placeholder="Contoh: 081234567890">
                  <select id="pay" class="inp"><option value="SALDO">Saldo Skyzz Pedia</option><option value="QRIS">QRIS Skyzz Pedia</option><option value="BCA">Transfer BCA</option></select>
                </div>
                <div class="sec"><span>Pilih Produk</span><span class="badge">Live JSON</span></div>
                <div id="plist"></div>
                <div id="resBox"></div>
                <script>
                  var fallbackProds = [
                    {id:1,code:'T5',name:'Pulsa Telkomsel 5.000',selling_price:6200,description:'Proses cepat 24 jam'},
                    {id:2,code:'T10',name:'Pulsa Telkomsel 10.000',selling_price:11200,description:'Pulsa reguler nasional'},
                    {id:5,code:'DT3GB',name:'Data Telkomsel 3GB 30H',selling_price:18500,description:'Kuota utama 24 jam'},
                    {id:7,code:'PLN20',name:'Token PLN 20.000',selling_price:21500,description:'SN otomatis detik'},
                    {id:11,code:'ML86',name:'Mobile Legends 86 Diamond',selling_price:23500,description:'78 + 8 Bonus Diamond'}
                  ];
                  function renderProds(list){
                    plist.innerHTML = list.map(function(p){
                      return '<div class="card" onclick="buy('+p.id+')"><div class="row"><b>'+p.name+'</b><b style="color:#1B8EF2">Rp '+Number(p.selling_price).toLocaleString('id-ID')+'</b></div><div class="muted" style="margin-top:4px">'+(p.description||p.code)+'</div></div>';
                    }).join('');
                  }
                  window.onProds = function(raw){
                    try{ var r = JSON.parse(raw); renderProds((r.success && r.data && r.data.length)?r.data:fallbackProds); }catch(e){ renderProds(fallbackProds); }
                  };
                  function buy(pid){
                    if(!dest.value.trim()){ Skyzz.showToast('Masukkan nomor tujuan terlebih dahulu'); return; }
                    Skyzz.api('POST','/transactions',JSON.stringify({product_id:pid,destination:dest.value.trim(),payment_method_code:pay.value}),'onBuyRes');
                  }
                  window.onBuyRes = function(raw){
                    var r = JSON.parse(raw);
                    if(r.success && r.data && r.data.insufficient_balance){
                      resBox.innerHTML = '<div class="card" style="background:#FFFBEB"><b>Saldo Kurang Rp '+Number(r.data.shortfall).toLocaleString('id-ID')+'</b><p class="muted">Top up sekarang agar transaksi diproses otomatis saat ACC.</p><button class="btn orange" onclick="Skyzz.openPage(\'topup\',JSON.stringify({linked_ref:\''+r.data.linked_transaction_ref+'\'}))">Top Up &amp; Proses Otomatis</button></div>';
                      return;
                    }
                    Skyzz.showToast(r.message || 'Transaksi diproses');
                    if(r.success) Skyzz.switchTab('riwayat');
                  };
                  var cid = (window.SKYZZ_PARAMS && window.SKYZZ_PARAMS.category_id) ? window.SKYZZ_PARAMS.category_id : 0;
                  if(window.Skyzz) Skyzz.api('GET', cid ? ('/categories/'+cid+'/products') : '/products', '', 'onProds');
                  else renderProds(fallbackProds);
                </script>
            """
            "privacy-policy" -> """
                <style>$SHARED_CSS</style>
                <div class="card">
                  <h2 style="margin-top:0;color:#0B4D8C">Kebijakan Privasi Skyzz Pedia</h2>
                  <p>Skyzz Pedia (<strong>com.skyzzpediapay.app.id</strong>) melindungi seluruh data akun dan transaksi Anda melalui HTTPS dan token sesi terenkripsi.</p>
                  <p>Anda dapat mengajukan penghapusan akun kapan saja melalui formulir resmi penghapusan akun di situs web Skyzz Pedia.</p>
                </div>
            """
            "kebijakan-layanan" -> """
                <style>$SHARED_CSS</style>
                <div class="card">
                  <h2 style="margin-top:0;color:#0B4D8C">Kebijakan Layanan Skyzz Pedia</h2>
                  <p>Pastikan nomor tujuan dan nominal produk sudah benar sebelum pembayaran. Transaksi gagal dari provider H2H akan dikembalikan otomatis ke saldo member.</p>
                </div>
            """
            else -> """
                <style>$SHARED_CSS</style>
                <div class="hero">
                  <div class="row">
                    <div>
                      <div class="pill">Skyzz Pedia • Full Custom</div>
                      <div class="saldo">Rp $saldo</div>
                      <div class="sub">Halo, $userName • Skyzz Coin: $poin</div>
                    </div>
                    <span class="pill orange">$tier</span>
                  </div>
                  <div class="qa">
                    <button onclick="Skyzz.openPage('topup','{}')"><span class="ic">＋</span>Top Up</button>
                    <button onclick="Skyzz.switchTab('qris')"><span class="ic">⊞</span>QRIS</button>
                    <button onclick="Skyzz.switchTab('riwayat')"><span class="ic">≡</span>Riwayat</button>
                    <button onclick="Skyzz.openPage('${if (logged) "profil" else "login"}','{}')"><span class="ic">★</span>${if (logged) "Akun" else "Masuk"}</button>
                  </div>
                </div>

                <div class="sec"><span>Layanan Pulsa &amp; PPOB</span><a href="#" onclick="Skyzz.openPage('produk','{}');return false">Semua ›</a></div>
                <div class="grid4">
                  <div class="cat" onclick="Skyzz.openPage('produk','{\"category_id\":1}')"><div class="ci">📱</div>Pulsa</div>
                  <div class="cat" onclick="Skyzz.openPage('produk','{\"category_id\":2}')"><div class="ci">📶</div>Data</div>
                  <div class="cat" onclick="Skyzz.openPage('produk','{\"category_id\":3}')"><div class="ci">⚡</div>PLN</div>
                  <div class="cat" onclick="Skyzz.openPage('produk','{\"category_id\":4}')"><div class="ci">💳</div>E-Wallet</div>
                  <div class="cat" onclick="Skyzz.openPage('produk','{\"category_id\":5}')"><div class="ci">🎮</div>Game</div>
                  <div class="cat" onclick="Skyzz.openPage('produk','{\"category_id\":6}')"><div class="ci">🧾</div>PPOB</div>
                  <div class="cat" onclick="Skyzz.switchTab('qris')"><div class="ci">🔳</div>QRIS</div>
                  <div class="cat" onclick="Skyzz.openServerConfig()"><div class="ci">⚙</div>Server</div>
                </div>

                <div class="sec"><span>Produk Populer</span><span class="badge">100% Custom Web Admin</span></div>
                <div class="card" onclick="Skyzz.openPage('produk','{\"category_id\":1}')"><div class="row"><b>Pulsa Telkomsel 10.000</b><b style="color:#1B8EF2">Rp 11.200</b></div><div class="muted">Otomatis 24 Jam • Edit tampilan ini di Web Admin → Custom Halaman</div></div>
                <div class="card" onclick="Skyzz.openPage('produk','{\"category_id\":3}')"><div class="row"><b>Token PLN 20.000</b><b style="color:#1B8EF2">Rp 21.500</b></div><div class="muted">SN Token Instan • OkeConnect &amp; Digiflazz H2H</div></div>
                <div class="card" onclick="Skyzz.openPage('produk','{\"category_id\":5}')"><div class="row"><b>Mobile Legends 86 Diamond</b><b style="color:#1B8EF2">Rp 23.500</b></div><div class="muted">Proses Detik • 78 + 8 Bonus Diamond</div></div>
            """
        }

        return CustomPageDoc(
            pageId = pageId,
            name = pageId.replaceFirstChar { it.uppercase() },
            version = 1,
            cacheId = "local-$pageId-v1",
            unifiedCode = body.trimIndent(),
            fromServer = false
        )
    }
}
