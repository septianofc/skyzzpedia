/* Skyzz Pedia Admin Panel - Core Engine (Pure ES6, In-Memory Token + CSRF, Safe DOM Builders) */
'use strict';

window.SkyzzAdmin = (() => {
  const state = {
    token: null,
    csrfToken: null,
    admin: null,
    data: null,
    activeMenu: 'dashboard',
    renderers: {},
  };

  // Full Control Admin Panel Modules (41 modules grouped cleanly)
  const MENU_GROUPS = [
    {
      title: 'Ringkasan',
      items: [
        { key: 'dashboard', label: '1. Dashboard', sub: 'Ringkasan utama sistem, transaksi & server' },
        { key: 'statistik', label: '2. Statistik', sub: 'Grafik harian, profit & performa produk' },
      ],
    },
    {
      title: 'Pengguna, Akun & Loyalitas',
      items: [
        { key: 'pengguna', label: '3. Pengguna', sub: 'Kelola member, status & moderasi' },
        { key: 'akun_suspend', label: '4. Akun Dinonaktifkan', sub: 'Daftar akun tersuspend & alasan penangguhan' },
        { key: 'banding', label: '5. Permintaan Banding', sub: 'Tinjau & proses banding akun dinonaktifkan' },
        { key: 'device_appeals', label: '5B. Banding Perangkat', sub: 'Tinjau banding perangkat terblokir (Device UUID)' },
        { key: 'membership', label: '6. Membership', sub: 'Tier diskon, cashback & multiplier poin' },
        { key: 'poin', label: '7. Poin', sub: 'Riwayat poin reward member' },
        { key: 'referral', label: '8. Referral', sub: 'Jaringan undangan & bonus referral' },
      ],
    },
    {
      title: 'Katalog & Provider H2H',
      items: [
        { key: 'produk', label: '9. Produk', sub: 'Daftar semua produk PPOB & mode proses' },
        { key: 'kategori', label: '10. Kategori', sub: 'Kelola kategori, tipe input & mode manual/auto' },
        { key: 'tambah_produk', label: '11. Tambah Produk', sub: 'Tambah atau edit produk manual' },
        { key: 'bulk_produk', label: '12. Bulk Add Produk API', sub: 'Impor massal produk dari OkeConnect & Digiflazz' },
        { key: 'provider_h2h', label: '13. Provider H2H', sub: 'Kredensial, mode proses, test & sinkronisasi H2H' },
      ],
    },
    {
      title: 'Transaksi, Keuangan & Daget',
      items: [
        { key: 'transaksi', label: '14. Transaksi', sub: 'Pantau, ubah status, SN, refund & cek H2H' },
        { key: 'riwayat', label: '15. Riwayat Mutasi', sub: 'Arsip ledger double-entry saldo member' },
        { key: 'saldo', label: '16. Saldo Pengguna', sub: 'Kredit / debit manual dompet member' },
        { key: 'topup', label: '17. Top Up', sub: 'Setujui atau tolak permintaan top up saldo' },
        { key: 'verifikasi_bayar', label: '18. Verifikasi Pembayaran', sub: 'Verifikasi bukti bayar transfer & QRIS' },
        { key: 'metode_bayar', label: '19. Metode Pembayaran', sub: 'Kelola metode pembayaran & mode topup' },
        { key: 'qris', label: '20. QRIS', sub: 'Upload & atur gambar QRIS resmi toko' },
        { key: 'motazr_payment', label: '20B. MotaZR Direct Payment', sub: 'Konfigurasi Direct Payment, Webhook & Log Invoice' },
        { key: 'motazr_pay', label: '20C. MotaZR Pay & QRIS Saldo', sub: 'Tagihan WebView, Disbursement QRIS Saldo & Log' },
        { key: 'daget', label: '21. Skyzz Daget', sub: 'Buat, kelola & pantau klaim tautan saldo bagi-bagi' },
        { key: 'struk_mode', label: '22. Struk & Mode Proses', sub: 'Pengaturan default Manual/Auto & template struk' },
      ],
    },
    {
      title: 'Dynamic App, Deep Link & Konten',
      items: [
        { key: 'core_templates', label: '23A. Template Fitur Inti', sub: 'Editor template bawaan (Beranda, Mutasi, Profil, Pay)' },
        { key: 'custom_pages', label: '23B. Custom Pages (Tambahan)', sub: 'Buat halaman custom khusus tanpa campur template inti' },
        { key: 'shortcode_docs', label: '24. Dokumentasi Shortcode', sub: 'Panduan lengkap variabel & komponen dinamis' },
        { key: 'custom_nav', label: '25. Custom Navigation', sub: 'Atur bottom navigation & tombol bulat tengah QRIS' },
        { key: 'custom_theme', label: '26. Custom Theme', sub: 'Warna utama, gelap, terang, aksen & mode tema' },
        { key: 'deeplink', label: '27. Deep Link & App Links', sub: 'Builder link /open/, UTM tracking & assetlinks.json' },
        { key: 'pengumuman', label: '28. Pengumuman', sub: 'Banner pengumuman dinamis di aplikasi' },
        { key: 'notifikasi', label: '29. Notifikasi Push', sub: 'Kirim push notification FCM & log pengiriman' },
      ],
    },
    {
      title: 'Sistem, Perangkat, Keamanan & Audit',
      items: [
        { key: 'devices', label: '30. Perangkat & FCM Device', sub: 'Pantau Device ID, Token FCM & blokir perangkat' },
        { key: 'pengaturan_app', label: '31. Pengaturan Aplikasi', sub: 'Identitas toko, maintenance & versi APK' },
        { key: 'pengaturan_api', label: '32. Pengaturan & Docs API', sub: 'Endpoint, cara hit REST API, Open vs Closed API & webhook' },
        { key: 'docs_v11', label: '32B. Portal Docs v1.1', sub: 'Dokumentasi BukaOlshop v1.1 multi-bahasa interaktif' },
        { key: 'firebase', label: '33. Push Notification', sub: 'Konfigurasi Firebase FCM v1, OneSignal & Filter Event' },
        { key: 'login_guest', label: '34. Login & Registrasi', sub: 'Kebijakan login wajib transaksi, moderasi & Google' },
        { key: 'smtp_otp', label: '34B. Email OTP & SMTP', sub: 'Aktivasi OTP Login/Daftar & Gmail SMTP App Password' },
        { key: 'keamanan', label: '35. Keamanan & Risk Policy', sub: 'PIN, Biometrik, Root/Tamper Policy & SHA-256' },
        { key: 'privacy_policy', label: '36. Privacy Policy & Legal', sub: 'URL & konten Kebijakan Privasi dan Layanan' },
        { key: 'hapus_akun', label: '37. Penghapusan Akun', sub: 'Log penghapusan otomatis & permintaan Play Store' },
        { key: 'admin_rbac', label: '38. Admin & Hak Akses', sub: 'Kelola akun admin & pembagian role' },
        { key: 'diagnostik', label: '39. Diagnostik & Backup', sub: 'Cek kesehatan server, tabel DB & export SQL' },
        { key: 'log_aktivitas', label: '40. Log Aktivitas', sub: 'Audit aksi admin, trafik API & cron job' },
        { key: 'log_error', label: '41. Log Error & Keamanan', sub: 'Pemantauan error server, H2H, FCM & anomali' },
      ],
    },
  ];

  // Safe DOM element builder (never uses innerHTML on untrusted text)
  function el(tag, attrs = {}, children = []) {
    const node = document.createElement(tag);
    Object.entries(attrs).forEach(([k, v]) => {
      if (v === null || v === undefined || v === false) return;
      if (k === 'class') node.className = v;
      else if (k === 'text') node.textContent = String(v);
      else if (k.startsWith('on') && typeof v === 'function') node.addEventListener(k.slice(2).toLowerCase(), v);
      else if (k === 'checked' || k === 'disabled' || k === 'required' || k === 'selected') node[k] = Boolean(v);
      else if (k === 'value') node.value = String(v);
      else node.setAttribute(k, String(v));
    });
    (Array.isArray(children) ? children : [children]).forEach((c) => {
      if (c === null || c === undefined || c === false) return;
      node.appendChild(typeof c === 'string' || typeof c === 'number' ? document.createTextNode(String(c)) : c);
    });
    return node;
  }

  function clearEl(node) {
    while (node.firstChild) node.removeChild(node.firstChild);
  }

  function fmtRp(n) {
    return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
  }

  function pill(text, tone = 'info') {
    return el('span', { class: 'pill pill-' + tone, text });
  }

  function statusPill(st) {
    const s = String(st || '').toLowerCase();
    if (['success', 'approved', 'active', 'connected', 'completed', 'sent', 'ok'].includes(s)) return pill(s, 'ok');
    if (['failed', 'rejected', 'cancelled', 'suspended', 'deleted', 'error'].includes(s)) return pill(s, 'err');
    return pill(s || '-', 'warn');
  }

  function toast(msg, type = 'ok') {
    const host = document.getElementById('toastHost');
    const t = el('div', { class: 'toast ' + type, text: msg });
    host.appendChild(t);
    setTimeout(() => t.remove(), 3600);
  }

  async function api(path, opts = {}) {
    const headers = Object.assign({}, opts.headers || {});
    if (state.token) headers['Authorization'] = 'Bearer ' + state.token;
    if (state.csrfToken && ['POST', 'PUT', 'PATCH', 'DELETE'].includes((opts.method || 'GET').toUpperCase())) {
      headers['X-CSRF-Token'] = state.csrfToken;
    }
    if (opts.json !== undefined) {
      headers['Content-Type'] = 'application/json';
    }
    const resp = await fetch('/api/v1' + path, {
      method: opts.method || 'GET',
      headers,
      body: opts.json !== undefined ? JSON.stringify(opts.json) : opts.body,
    });
    const parsed = await resp.json().catch(() => null);
    if (!resp.ok || !parsed || !parsed.success) {
      const msg = (parsed && parsed.message) || ('HTTP Error ' + resp.status);
      if (resp.status === 401 && state.token) {
        state.token = null;
        showLogin();
      }
      throw new Error(msg);
    }
    return parsed;
  }

  function registerRenderer(key, fn) {
    state.renderers[key] = fn;
  }

  function fieldInput(label, name, val = '', type = 'text', attrs = {}) {
    const inp = type === 'textarea'
      ? el('textarea', Object.assign({ name, value: val }, attrs))
      : el('input', Object.assign({ name, type, value: val }, attrs));
    if (type === 'textarea') inp.value = String(val ?? '');
    return el('div', { class: 'field' }, [el('label', { text: label }), inp]);
  }

  function fieldSelect(label, name, options, selectedVal) {
    const sel = el('select', { name }, options.map(([v, lbl]) =>
      el('option', { value: v, text: lbl, selected: String(v) === String(selectedVal) })
    ));
    return el('div', { class: 'field' }, [el('label', { text: label }), sel]);
  }

  function fieldCheck(label, name, checked) {
    return el('label', { class: 'check-row' }, [
      el('input', { type: 'checkbox', name, checked: Boolean(checked) }),
      el('span', { text: label }),
    ]);
  }

  function formToObj(form) {
    const out = {};
    Array.from(form.elements).forEach((elItem) => {
      if (!elItem.name) return;
      if (elItem.type === 'checkbox') out[elItem.name] = elItem.checked;
      else out[elItem.name] = elItem.value;
    });
    return out;
  }

  function makeTable(headers, rows) {
    const thead = el('thead', {}, [el('tr', {}, headers.map((h) => el('th', { text: h })))]);
    const tbody = el('tbody', {}, rows.length
      ? rows.map((cols) => el('tr', {}, cols.map((c) => el('td', {}, [c]))))
      : [el('tr', {}, [el('td', { colspan: headers.length, class: 'muted', text: 'Belum ada data.' })])]
    );
    return el('div', { class: 'table-wrap' }, [el('table', {}, [thead, tbody])]);
  }

  function buildSidebar(filterText = '') {
    const nav = document.getElementById('sidebarNav');
    clearEl(nav);
    const q = filterText.trim().toLowerCase();
    const d = state.data || {};
    const badges = {
      topup: Number(d.stats?.pending_topups || 0),
      verifikasi_bayar: (d.transactions || []).filter((t) => ['waiting_confirmation', 'waiting_payment'].includes(t.status)).length,
      hapus_akun: Number(d.stats?.pending_deletions || 0),
      banding: Number(d.stats?.pending_appeals || 0),
      device_appeals: (d.device_appeals || []).filter((a) => a.status === 'pending').length,
      akun_suspend: Number(d.stats?.suspended_users || 0),
    };

    MENU_GROUPS.forEach((g) => {
      const matched = g.items.filter((it) => !q || it.label.toLowerCase().includes(q) || it.sub.toLowerCase().includes(q));
      if (!matched.length) return;
      nav.appendChild(el('div', { class: 'nav-group', text: g.title }));
      matched.forEach((it) => {
        const btn = el('button', {
          type: 'button',
          class: 'nav-item' + (state.activeMenu === it.key ? ' active' : ''),
          onClick: () => selectMenu(it.key),
        }, [
          el('span', { text: it.label }),
          badges[it.key] > 0 ? el('span', { class: 'nav-badge', text: String(badges[it.key]) }) : null,
        ]);
        nav.appendChild(btn);
      });
    });
  }

  function selectMenu(key) {
    state.activeMenu = key;
    closeMobileSidebar();
    let meta = { label: 'Dashboard', sub: '' };
    MENU_GROUPS.forEach((g) => g.items.forEach((i) => { if (i.key === key) meta = i; }));
    document.getElementById('pageTitle').textContent = meta.label;
    document.getElementById('pageSubtitle').textContent = meta.sub;
    buildSidebar(document.getElementById('menuSearch').value);
    renderActive();
  }

  function renderActive() {
    const ws = document.getElementById('workspace');
    clearEl(ws);
    if (!state.data) {
      ws.appendChild(el('div', { class: 'card', text: 'Memuat data dari server...' }));
      return;
    }
    const fn = state.renderers[state.activeMenu];
    if (fn) fn(ws, state.data);
    else ws.appendChild(el('div', { class: 'card', text: 'Modul tidak ditemukan.' }));
  }

  async function refreshData() {
    const res = await api('/admin/bootstrap');
    state.data = res.data;
    state.csrfToken = res.data.csrf_token || state.csrfToken;
    document.getElementById('cacheBadge').textContent = 'Cache: ' + (res.data.app_config?.cache_id || '-');
    document.getElementById('adminIdentity').textContent = `${res.data.admin.full_name} (${res.data.admin.role_name})`;
    buildSidebar(document.getElementById('menuSearch').value);
    renderActive();
  }

  function showLogin() {
    document.getElementById('appShell').classList.add('hidden');
    document.getElementById('loginView').classList.remove('hidden');
  }

  function openMobileSidebar() {
    document.getElementById('sidebar').classList.add('open');
    document.getElementById('sidebarBackdrop').classList.remove('hidden');
  }

  function closeMobileSidebar() {
    document.getElementById('sidebar').classList.remove('open');
    document.getElementById('sidebarBackdrop').classList.add('hidden');
  }

  async function checkServerHealth() {
    const txt = document.getElementById('apiHealthText');
    if (!txt) return;
    txt.textContent = 'Memeriksa /api/v1/app/health...';
    try {
      const r = await fetch('/api/v1/app/health');
      const j = await r.json().catch(() => null);
      if (r.ok && j && j.success) {
        txt.textContent = 'API Server Online (HTTP 200 • DB Aktif)';
        txt.style.color = 'var(--ok)';
      } else {
        txt.textContent = (j && j.message) ? j.message : ('API Error HTTP ' + r.status);
        txt.style.color = 'var(--err)';
      }
    } catch (_) {
      txt.textContent = 'Gagal menghubungi /api/v1/app/health';
      txt.style.color = 'var(--err)';
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    checkServerHealth();
    const checkBtn = document.getElementById('checkApiBtn');
    if (checkBtn) checkBtn.addEventListener('click', checkServerHealth);

    const bumpBtn = document.getElementById('bumpCacheBtn');
    if (bumpBtn) {
      bumpBtn.addEventListener('click', async () => {
        try {
          const r = await api('/admin/cache/bump', { method: 'POST' });
          toast(r.message);
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      });
    }

    document.getElementById('loginForm').addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const errBox = document.getElementById('loginError');
      errBox.classList.add('hidden');
      const btn = document.getElementById('loginBtn');
      btn.disabled = true;
      btn.textContent = 'Memverifikasi...';
      try {
        const res = await api('/admin/login', {
          method: 'POST',
          json: {
            username: document.getElementById('admUser').value.trim(),
            password: document.getElementById('admPass').value,
          },
        });
        state.token = res.data.token;
        state.csrfToken = res.data.csrf_token;
        state.admin = res.data.admin;
        document.getElementById('admPass').value = '';
        document.getElementById('loginView').classList.add('hidden');
        document.getElementById('appShell').classList.remove('hidden');
        await refreshData();
        selectMenu('dashboard');
        toast('Selamat datang, ' + res.data.admin.full_name);
      } catch (e) {
        errBox.textContent = e.message;
        errBox.classList.remove('hidden');
      } finally {
        btn.disabled = false;
        btn.textContent = 'Masuk Dashboard';
      }
    });

    document.getElementById('logoutBtn').addEventListener('click', async () => {
      try { await api('/admin/logout', { method: 'POST' }); } catch (_) {}
      state.token = null;
      state.csrfToken = null;
      state.data = null;
      showLogin();
    });
    document.getElementById('refreshBtn').addEventListener('click', () => refreshData().then(() => toast('Data diperbarui')).catch((e) => toast(e.message, 'err')));
    document.getElementById('menuSearch').addEventListener('input', (e) => buildSidebar(e.target.value));
    document.getElementById('openSidebarBtn').addEventListener('click', openMobileSidebar);
    document.getElementById('closeSidebarBtn').addEventListener('click', closeMobileSidebar);
    document.getElementById('sidebarBackdrop').addEventListener('click', closeMobileSidebar);
  });

  return { state, el, clearEl, fmtRp, pill, statusPill, toast, api, registerRenderer, fieldInput, fieldSelect, fieldCheck, formToObj, makeTable, refreshData, selectMenu };
})();
