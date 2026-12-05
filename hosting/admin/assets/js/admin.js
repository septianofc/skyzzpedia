/* Skyzz Pedia Web Admin Controller (Pure ES6 JS — Zero TypeScript / Zero localStorage tokens) */
(() => {
  'use strict';

  const API_BASE = '/api/v1';
  let adminToken = null; // Kept strictly in memory for session security
  let adminProfile = null;
  let cachedPages = [];

  const $ = (id) => document.getElementById(id);
  const fmtRp = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID');

  function showToast(msg) {
    const t = $('toast');
    t.textContent = msg;
    t.classList.remove('hidden');
    clearTimeout(showToast._timer);
    showToast._timer = setTimeout(() => t.classList.add('hidden'), 3500);
  }

  async function api(path, options = {}) {
    const headers = { 'Content-Type': 'application/json', ...(options.headers || {}) };
    if (adminToken) headers.Authorization = 'Bearer ' + adminToken;
    const res = await fetch(API_BASE + path, { ...options, headers });
    const json = await res.json().catch(() => ({ success: false, message: 'Respon server bukan JSON valid.' }));
    if (!res.ok || !json.success) {
      throw new Error(json.message || 'Permintaan gagal (' + res.status + ')');
    }
    return json;
  }

  function td(text, badgeClass = '') {
    const cell = document.createElement('td');
    if (badgeClass) {
      const span = document.createElement('span');
      span.className = 'badge ' + badgeClass;
      span.textContent = String(text ?? '-');
      cell.appendChild(span);
    } else {
      cell.textContent = String(text ?? '-');
    }
    return cell;
  }

  function statusClass(st) {
    const s = String(st || '').toLowerCase();
    if (['success', 'approved', 'active', 'connected'].includes(s)) return 'ok';
    if (['failed', 'rejected', 'cancelled', 'suspended'].includes(s)) return 'bad';
    return 'warn';
  }

  // --- Initialization & First-Run Setup ---
  async function initAuth() {
    try {
      const res = await api('/admin/bootstrap/status');
      if (res.data.needs_setup) {
        $('setupBanner').classList.remove('hidden');
        $('bootstrapForm').classList.remove('hidden');
        $('loginForm').classList.add('hidden');
      } else {
        $('setupBanner').classList.add('hidden');
        $('bootstrapForm').classList.add('hidden');
        $('loginForm').classList.remove('hidden');
      }
    } catch (e) {
      $('authMsg').textContent = 'Gagal terhubung ke API database: ' + e.message;
      $('authMsg').classList.remove('hidden');
    }
  }

  function enterAdmin(token, admin) {
    adminToken = token;
    adminProfile = admin;
    $('authView').classList.add('hidden');
    $('appShell').classList.remove('hidden');
    $('adminBadge').textContent = `${admin.full_name} (${admin.role})`;
    loadDashboard();
  }

  $('bootstrapForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    $('authMsg').classList.add('hidden');
    try {
      const res = await api('/admin/bootstrap/create', {
        method: 'POST',
        body: JSON.stringify({
          full_name: $('bsFullName').value.trim(),
          username: $('bsUsername').value.trim(),
          email: $('bsEmail').value.trim(),
          password: $('bsPassword').value,
        }),
      });
      enterAdmin(res.data.token, res.data.admin);
      showToast('Akun Super Admin pertama berhasil dibuat!');
    } catch (err) {
      $('authMsg').textContent = err.message;
      $('authMsg').classList.remove('hidden');
    }
  });

  $('loginForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    $('authMsg').classList.add('hidden');
    try {
      const res = await api('/admin/login', {
        method: 'POST',
        body: JSON.stringify({ username: $('loginUser').value.trim(), password: $('loginPass').value }),
      });
      enterAdmin(res.data.token, res.data.admin);
      showToast('Selamat datang di Skyzz Pedia Admin');
    } catch (err) {
      $('authMsg').textContent = err.message;
      $('authMsg').classList.remove('hidden');
    }
  });

  $('logoutBtn').addEventListener('click', () => {
    adminToken = null;
    adminProfile = null;
    $('appShell').classList.add('hidden');
    $('authView').classList.remove('hidden');
    initAuth();
  });

  // --- Navigation Tabs ---
  let currentTab = 'dashboard';
  document.querySelectorAll('#sidebarNav .nav-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      currentTab = btn.dataset.tab;
      document.querySelectorAll('#sidebarNav .nav-btn').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      document.querySelectorAll('.tab-panel').forEach((p) => p.classList.add('hidden'));
      $('tab-' + currentTab).classList.remove('hidden');
      $('pageTitle').textContent = btn.textContent;
      $('sidebar').classList.remove('open');
      loadTab(currentTab);
    });
  });

  $('menuToggle').addEventListener('click', () => $('sidebar').classList.toggle('open'));
  $('refreshBtn').addEventListener('click', () => loadTab(currentTab));

  function loadTab(tab) {
    if (tab === 'dashboard') loadDashboard();
    else if (tab === 'pages') loadPages();
    else if (tab === 'navigation') loadNavigation();
    else if (tab === 'products') loadProducts();
    else if (tab === 'topups') loadTopups();
    else if (tab === 'transactions') loadTransactions();
    else if (tab === 'members') loadMembers();
  }

  // --- Dashboard ---
  async function loadDashboard() {
    try {
      const { data } = await api('/admin/dashboard');
      const cards = [
        ['Total Member', data.total_members],
        ['Total Saldo Member', fmtRp(data.total_member_balance)],
        ['Transaksi Hari Ini', data.today_transactions],
        ['Omzet Sukses Hari Ini', fmtRp(data.today_revenue)],
        ['Antrean Top Up', data.pending_topups],
        ['Custom Halaman', data.total_custom_pages],
      ];
      const grid = $('dashboardStats');
      grid.replaceChildren();
      cards.forEach(([label, val]) => {
        const c = document.createElement('div');
        c.className = 'stat-card';
        const l = document.createElement('div'); l.className = 'stat-label'; l.textContent = label;
        const v = document.createElement('div'); v.className = 'stat-val'; v.textContent = String(val);
        c.append(l, v);
        grid.appendChild(c);
      });

      const provBox = $('dashboardProviders');
      provBox.replaceChildren();
      (data.providers || []).forEach((p) => {
        const div = document.createElement('div');
        div.className = 'item-row';
        const left = document.createElement('div');
        const title = document.createElement('strong'); title.textContent = p.display_name;
        const sub = document.createElement('div'); sub.className = 'small muted';
        sub.textContent = `Saldo: ${p.last_balance !== null ? fmtRp(p.last_balance) : 'Belum dicek'} • Mode: ${Number(p.sandbox_mode) ? 'Sandbox' : 'Live'}`;
        left.append(title, sub);
        const badge = document.createElement('span');
        badge.className = 'badge ' + statusClass(p.connection_status);
        badge.textContent = p.connection_status || 'untested';
        div.append(left, badge);
        provBox.appendChild(div);
      });

      const tbody = $('dashboardTrxTable').querySelector('tbody');
      tbody.replaceChildren();
      (data.recent_transactions || []).forEach((t) => {
        const tr = document.createElement('tr');
        tr.append(td(t.ref_id), td(t.product_name), td(t.destination), td(fmtRp(t.total_amount)), td(t.payment_method_code), td(t.status, statusClass(t.status)));
        tbody.appendChild(tr);
      });

      renderShortcodeChips(data.shortcodes || {});
    } catch (e) { showToast(e.message); }
  }

  function renderShortcodeChips(catalog) {
    const box = $('shortcodeChips');
    if (box.childElementCount > 0) return;
    Object.values(catalog).flat().forEach((code) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'chip';
      btn.textContent = code;
      btn.addEventListener('click', () => {
        const ta = $('pgUnifiedCode');
        const pos = ta.selectionStart || ta.value.length;
        ta.value = ta.value.slice(0, pos) + code + ta.value.slice(pos);
        ta.focus();
      });
      box.appendChild(btn);
    });
  }

  // --- App Settings ---
  $('settingsForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await api('/admin/settings', {
        method: 'POST',
        body: JSON.stringify({
          app_name: $('setAppName').value,
          store_name: $('setStoreName').value,
          app_version: $('setVersion').value,
          version_code: Number($('setVersionCode').value),
          theme_primary: $('setPrimary').value,
          theme_dark: $('setDark').value,
          theme_light: $('setLight').value,
          theme_accent: $('setAccent').value,
          website_url: $('setWebsite').value,
          admin_whatsapp: $('setWa').value,
          admin_email: $('setEmail').value,
          maintenance_mode: $('setMaintenance').checked,
          settings: {
            guest_mode: $('setGuestMode').checked,
            guest_can_transact: $('setGuestTrx').checked,
            require_login: $('setRequireLogin').checked,
            require_token_for_custom_pages: $('setRequireTokenPages').checked,
            point_name: $('setPointName').value,
          },
        }),
      });
      showToast(res.message);
    } catch (err) { showToast(err.message); }
  });

  // --- Unified Custom Pages ---
  async function loadPages() {
    try {
      const { data } = await api('/admin/pages');
      cachedPages = data || [];
      const list = $('pagesList');
      list.replaceChildren();
      cachedPages.forEach((p) => {
        const row = document.createElement('div');
        row.className = 'item-row';
        const info = document.createElement('div');
        const b = document.createElement('strong'); b.textContent = `${p.name} (${p.page_id})`;
        const s = document.createElement('div'); s.className = 'small muted'; s.textContent = `v${p.version} • ${p.cache_id}`;
        info.append(b, s);
        const editBtn = document.createElement('button');
        editBtn.className = 'btn outline sm';
        editBtn.textContent = 'Edit';
        editBtn.addEventListener('click', () => {
          $('pgId').value = p.page_id;
          $('pgName').value = p.name;
          $('pgUnifiedCode').value = p.unified_code || '';
          $('pgRequireLogin').checked = Number(p.requires_login) === 1;
          $('pgCache').checked = Number(p.cache_enabled) === 1;
          $('pgEnabled').checked = Number(p.enabled) === 1;
          previewUnifiedCode();
        });
        row.append(info, editBtn);
        list.appendChild(row);
      });
      if (cachedPages.length && !$('pgUnifiedCode').value) {
        $('pgId').value = cachedPages[0].page_id;
        $('pgName').value = cachedPages[0].name;
        $('pgUnifiedCode').value = cachedPages[0].unified_code;
        previewUnifiedCode();
      }
    } catch (e) { showToast(e.message); }
  }

  function previewUnifiedCode() {
    const raw = $('pgUnifiedCode').value
      .replaceAll('{{nama_aplikasi}}', 'Skyzz Pedia')
      .replaceAll('{{nama_user}}', 'Budi Santoso')
      .replaceAll('{{saldo_user}}', '150.000')
      .replaceAll('{{poin_member}}', '250')
      .replaceAll('{{nama_poin}}', 'Skyzz Coin')
      .replaceAll('{{nama_membership}}', 'Gold')
      .replaceAll('{{warna_utama}}', '#1B8EF2')
      .replaceAll('{{warna_gelap}}', '#0B4D8C');
    $('pagePreviewFrame').srcdoc = raw;
  }

  $('previewPageBtn').addEventListener('click', previewUnifiedCode);
  $('pageForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await api('/admin/pages', {
        method: 'POST',
        body: JSON.stringify({
          page_id: $('pgId').value.trim(),
          name: $('pgName').value.trim(),
          unified_code: $('pgUnifiedCode').value,
          requires_login: $('pgRequireLogin').checked,
          cache_enabled: $('pgCache').checked,
          enabled: $('pgEnabled').checked,
        }),
      });
      showToast(res.message);
      previewUnifiedCode();
      loadPages();
    } catch (err) { showToast(err.message); }
  });

  // --- Navigation ---
  async function loadNavigation() {
    try {
      const { data } = await api('/admin/navigation');
      const box = $('navList');
      box.replaceChildren();
      (data || []).forEach((n) => {
        const row = document.createElement('div'); row.className = 'item-row';
        const info = document.createElement('div');
        const b = document.createElement('strong'); b.textContent = `#${n.sort_order} ${n.label} (${n.nav_key})`;
        const s = document.createElement('div'); s.className = 'small muted'; s.textContent = `${n.position} • ${n.shape} → ${n.nav_type}:${n.target}`;
        info.append(b, s);
        const btn = document.createElement('button'); btn.className = 'btn outline sm'; btn.textContent = 'Edit';
        btn.addEventListener('click', () => {
          $('navKey').value = n.nav_key; $('navLabel').value = n.label; $('navIcon').value = n.icon_name;
          $('navPosition').value = n.position; $('navShape').value = n.shape; $('navType').value = n.nav_type;
          $('navTarget').value = n.target; $('navOrder').value = n.sort_order;
        });
        row.append(info, btn);
        box.appendChild(row);
      });
    } catch (e) { showToast(e.message); }
  }

  $('navForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await api('/admin/navigation', {
        method: 'POST',
        body: JSON.stringify({
          nav_key: $('navKey').value, label: $('navLabel').value, icon_name: $('navIcon').value,
          position: $('navPosition').value, shape: $('navShape').value, nav_type: $('navType').value,
          target: $('navTarget').value, sort_order: Number($('navOrder').value),
        }),
      });
      showToast(res.message);
      loadNavigation();
    } catch (err) { showToast(err.message); }
  });

  // --- Deeplinks ---
  $('deeplinkForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await api('/admin/deeplinks', {
        method: 'POST',
        body: JSON.stringify({
          name: $('dlName').value, path_pattern: $('dlPattern').value, scheme_url: $('dlScheme').value,
          web_url: $('dlWeb').value, target_type: $('dlType').value, target_value: $('dlTarget').value,
        }),
      });
      showToast(res.message);
    } catch (err) { showToast(err.message); }
  });

  // --- Products & Bulk Import ---
  async function loadProducts() {
    try {
      const { data } = await api('/admin/products');
      const tbody = $('productsTable').querySelector('tbody');
      tbody.innerHTML = '';
      (data.products || []).forEach((p) => {
        const tr = document.createElement('tr');
        tr.append(td(p.code), td(p.name), td(p.category_name), td(p.provider), td(fmtRp(p.capital_price)), td(fmtRp(p.selling_price)), td(p.status, statusClass(p.status)));
        tbody.appendChild(tr);
      });
    } catch (e) { showToast(e.message); }
  }

  $('productForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await api('/admin/products', {
        method: 'POST',
        body: JSON.stringify({
          code: $('prCode').value, category_id: Number($('prCatId').value), name: $('prName').value,
          provider: $('prProvider').value, provider_product_code: $('prProvCode').value,
          capital_price: Number($('prCapital').value), selling_price: Number($('prSell').value),
          commission: Number($('prComm').value), description: $('prDesc').value,
        }),
      });
      showToast(res.message);
      loadProducts();
    } catch (err) { showToast(err.message); }
  });

  $('bulkImportForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const items = JSON.parse($('bulkJson').value);
      const res = await api('/admin/products/bulk-import', { method: 'POST', body: JSON.stringify({ items }) });
      showToast(res.message);
      loadProducts();
    } catch (err) { showToast('Bulk import gagal: ' + err.message); }
  });

  // --- Topups ---
  async function loadTopups() {
    try {
      const { data } = await api('/admin/topups');
      const tbody = $('topupsTable').querySelector('tbody');
      tbody.innerHTML = '';
      (data || []).forEach((t) => {
        const tr = document.createElement('tr');
        const proofCell = document.createElement('td');
        if (t.proof_image_url) {
          const a = document.createElement('a'); a.href = t.proof_image_url; a.target = '_blank'; a.rel = 'noopener'; a.textContent = 'Lihat Bukti';
          proofCell.appendChild(a);
        } else {
          proofCell.textContent = '-';
        }
        const actCell = document.createElement('td');
        if (['pending', 'waiting_confirmation'].includes(t.status)) {
          const okBtn = document.createElement('button'); okBtn.className = 'btn primary sm'; okBtn.textContent = 'ACC';
          okBtn.addEventListener('click', () => decideTopup(t.id, 'approve'));
          const noBtn = document.createElement('button'); noBtn.className = 'btn danger sm'; noBtn.textContent = 'Tolak'; noBtn.style.marginLeft = '6px';
          noBtn.addEventListener('click', () => decideTopup(t.id, 'reject'));
          actCell.append(okBtn, noBtn);
        } else {
          actCell.textContent = 'Selesai';
        }
        tr.append(td(t.topup_code), td(t.full_name), td(t.payment_method_code), td(fmtRp(t.amount)), td(fmtRp(t.total_pay)), proofCell, td(t.status, statusClass(t.status)), actCell);
        tbody.appendChild(tr);
      });
    } catch (e) { showToast(e.message); }
  }

  async function decideTopup(id, action) {
    try {
      const res = await api(`/admin/topups/${id}/decide`, { method: 'POST', body: JSON.stringify({ action }) });
      showToast(res.message);
      loadTopups();
    } catch (e) { showToast(e.message); }
  }

  // --- Transactions & Members ---
  async function loadTransactions() {
    try {
      const { data } = await api('/admin/transactions');
      const tbody = $('trxTable').querySelector('tbody');
      tbody.innerHTML = '';
      (data || []).forEach((t) => {
        const tr = document.createElement('tr');
        tr.append(td(t.ref_id), td(t.product_name), td(t.destination), td(fmtRp(t.total_amount)), td(t.payment_method_code), td(t.provider), td(t.serial_number || '-'), td(t.status, statusClass(t.status)));
        tbody.appendChild(tr);
      });
    } catch (e) { showToast(e.message); }
  }

  async function loadMembers() {
    try {
      const { data } = await api('/admin/members');
      const tbody = $('membersTable').querySelector('tbody');
      tbody.innerHTML = '';
      (data || []).forEach((m) => {
        const tr = document.createElement('tr');
        const act = document.createElement('td');
        const addBtn = document.createElement('button'); addBtn.className = 'btn primary sm'; addBtn.textContent = '+ Saldo';
        addBtn.addEventListener('click', async () => {
          const val = prompt(`Tambah/Kurangi saldo untuk ${m.full_name} (contoh: 50000 atau -10000):`, '50000');
          if (!val || isNaN(Number(val))) return;
          try {
            const res = await api(`/admin/members/${m.id}/wallet`, { method: 'POST', body: JSON.stringify({ amount: Number(val), note: 'Penyesuaian saldo via Web Admin' }) });
            showToast(res.message);
            loadMembers();
          } catch (e) { showToast(e.message); }
        });
        act.appendChild(addBtn);
        tr.append(td(m.id), td(m.full_name), td(m.email), td(m.membership_name), td(fmtRp(m.balance)), td(m.points), td(m.status, statusClass(m.status)), act);
        tbody.appendChild(tr);
      });
    } catch (e) { showToast(e.message); }
  }

  // --- Providers ---
  $('okeForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await api('/admin/providers', {
        method: 'POST',
        body: JSON.stringify({
          provider_code: 'okeconnect', base_url: $('okeUrl').value, auth_mode: $('okeMode').value,
          member_id: $('okeMemberId').value, api_key_or_sign: $('okeSign').value,
          pin: $('okePin').value, password_val: $('okePass').value, sandbox_mode: $('okeSandbox').checked,
        }),
      });
      showToast(res.message);
    } catch (err) { showToast(err.message); }
  });

  $('testOkeBtn').addEventListener('click', async () => {
    try {
      const res = await api('/admin/providers/okeconnect/test', { method: 'POST' });
      $('okeTestOut').textContent = JSON.stringify(res.data, null, 2);
      $('okeTestOut').classList.remove('hidden');
      showToast(res.data.message || res.message);
    } catch (err) { showToast(err.message); }
  });

  $('digiForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await api('/admin/providers', {
        method: 'POST',
        body: JSON.stringify({
          provider_code: 'digiflazz', base_url: $('digiUrl').value, auth_mode: 'api_key',
          username: $('digiUser').value, api_key_or_sign: $('digiKey').value,
          webhook_secret: $('digiWebhook').value, sandbox_mode: $('digiSandbox').checked,
        }),
      });
      showToast(res.message);
    } catch (err) { showToast(err.message); }
  });

  $('testDigiBtn').addEventListener('click', async () => {
    try {
      const res = await api('/admin/providers/digiflazz/test', { method: 'POST' });
      $('digiTestOut').textContent = JSON.stringify(res.data, null, 2);
      $('digiTestOut').classList.remove('hidden');
      showToast(res.data.message || res.message);
    } catch (err) { showToast(err.message); }
  });

  // --- Notifications ---
  $('notifForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await api('/admin/notifications', {
        method: 'POST',
        body: JSON.stringify({
          target_type: $('ntTarget').value, target_id: $('ntTargetId').value ? Number($('ntTargetId').value) : null,
          title: $('ntTitle').value, body: $('ntBody').value, image_url: $('ntImage').value,
          deeplink: $('ntDeeplink').value, importance: $('ntImportance').value,
        }),
      });
      showToast(res.message);
    } catch (err) { showToast(err.message); }
  });

  initAuth();
})();
