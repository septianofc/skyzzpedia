/* Skyzz Pedia Admin Panel - Modules 1-18: Dashboard, Statistics, Users, Memberships, Catalog, H2H, Transactions, Wallets, Topup, QRIS, Points & Referrals */
'use strict';

(() => {
  const A = window.SkyzzAdmin;
  const { el, fmtRp, pill, statusPill, toast, api, registerRenderer, fieldInput, fieldSelect, fieldCheck, formToObj, makeTable, refreshData } = A;

  function kpiCard(label, value, sub = '') {
    return el('div', { class: 'card' }, [
      el('div', { class: 'kpi-label', text: label }),
      el('div', { class: 'kpi-val', text: value }),
      sub ? el('div', { class: 'kpi-sub', text: sub }) : null,
    ]);
  }

  // 1. Dashboard + Subdomain Diagnostics & Live API Endpoint Tester
  registerRenderer('dashboard', (ws, d) => {
    const s = d.stats || {};
    const sys = d.system_info || {};
    ws.appendChild(el('div', { class: 'grid-4' }, [
      kpiCard('Total Pendapatan Sukses', fmtRp(s.total_revenue), `Profit: ${fmtRp(s.total_profit)}`),
      kpiCard('Total Transaksi', `${s.total_transactions || 0}`, `Sukses: ${s.success_transactions || 0} | Pending: ${s.pending_transactions || 0}`),
      kpiCard('Pengguna Aktif', `${s.active_users || 0}`, `Total Saldo Member: ${fmtRp(s.total_member_balance)}`),
      kpiCard('Antrean Verifikasi', `${s.pending_topups || 0} Top Up`, `Produk Aktif: ${s.active_products || 0}`),
    ]));

    // Live cPanel Subdomain Diagnostic & API Tester Card
    const probeResult = el('div', { class: 'muted', style: 'margin-top:8px;font-family:monospace;font-size:12px' });
    const testEndpoints = ['/api/v1/app/health', '/api/v1/app/config', '/api/v1/categories', '/api/v1/products', '/kustom/beranda', '/.well-known/assetlinks.json'];
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Status Server Subdomain & Uji Endpoint APK' }),
        el('div', { class: 'btn-group' }, [
          pill('PHP ' + (sys.php_version || '-'), 'ok'),
          pill(sys.uploads_writable ? 'Uploads Writable' : 'Uploads Read-Only', sys.uploads_writable ? 'ok' : 'err'),
          pill(sys.htaccess_exists ? '.htaccess Aktif' : '.htaccess Hilang', sys.htaccess_exists ? 'ok' : 'err'),
          sys.installer_exists ? pill('Hapus install.php!', 'warn') : pill('Installer Aman', 'ok'),
        ]),
      ]),
      el('div', { class: 'form-row' }, [
        el('div', { class: 'field' }, [
          el('label', { text: 'Document Root Subdomain Terdeteksi' }),
          el('input', { type: 'text', value: sys.hosting_root || '/home/caspedia/app.septianfr.web.id', readonly: 'readonly' }),
        ]),
        el('div', { class: 'field' }, [
          el('label', { text: 'Perintah Cron Job cPanel (Setiap 1 Menit)' }),
          el('input', { type: 'text', value: sys.cron_command || '/usr/local/bin/php /home/caspedia/app.septianfr.web.id/cron/runner.php >/dev/null 2>&1', readonly: 'readonly' }),
        ]),
      ]),
      el('div', { class: 'btn-group' }, testEndpoints.map((ep) => el('button', {
        type: 'button', class: 'btn btn-outline btn-sm', text: 'Tes ' + ep,
        onClick: async () => {
          probeResult.textContent = 'Menguji ' + ep + '...';
          try {
            const r = await fetch(ep);
            const t = await r.text();
            probeResult.textContent = `[HTTP ${r.status}] ${ep} => ${t.slice(0, 180)}...`;
            toast(`${ep}: HTTP ${r.status}`, r.ok ? 'ok' : 'err');
          } catch (e) {
            probeResult.textContent = `[ERROR] ${ep}: ${e.message}`;
            toast('Gagal menguji ' + ep, 'err');
          }
        },
      }))),
      probeResult,
    ]));

    const recent = (d.transactions || []).slice(0, 10);
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: '10 Transaksi Terbaru' }),
        el('button', { class: 'btn btn-outline btn-sm', text: 'Kelola Semua', onClick: () => A.selectMenu('transaksi') }),
      ]),
      makeTable(['Ref ID', 'Produk', 'Tujuan', 'Total', 'Metode', 'Status', 'Waktu'], recent.map((t) => [
        t.ref_id, t.product_name, t.destination, fmtRp(t.total_amount), t.payment_method_code, statusPill(t.status), t.created_at,
      ])),
    ]));
  });

  // 2. Statistik
  registerRenderer('statistik', (ws, d) => {
    const s = d.stats || {};
    const chart = d.daily_chart || [];
    const maxRev = Math.max(1, ...chart.map((c) => Number(c.revenue || 0)));

    ws.appendChild(el('div', { class: 'grid-3' }, [
      kpiCard('Omzet Berhasil', fmtRp(s.total_revenue)),
      kpiCard('Estimasi Laba Bersih', fmtRp(s.total_profit)),
      kpiCard('Rasio Sukses', s.total_transactions > 0 ? Math.round((s.success_transactions / s.total_transactions) * 100) + '%' : '0%'),
    ]));

    const bars = chart.length ? chart.map((c) => {
      const pct = Math.max(4, Math.round((Number(c.revenue) / maxRev) * 100));
      return el('div', { class: 'bar-row' }, [
        el('div', { style: 'width:95px;font-size:12px', text: c.day }),
        el('div', { class: 'bar-track' }, [el('div', { class: 'bar-fill', style: `width:${pct}%` })]),
        el('div', { style: 'width:155px;text-align:right;font-size:12px', text: `${c.trx_count} trx • ${fmtRp(c.revenue)}` }),
      ]);
    }) : [el('p', { class: 'muted', text: 'Belum ada transaksi dalam 7 hari terakhir.' })];

    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Grafik Pendapatan 7 Hari Terakhir' })]), ...bars]));
  });

  // 3. Pengguna
  registerRenderer('pengguna', (ws, d) => {
    const memberships = (d.memberships || []).map((m) => [m.id, m.name]);
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          await api('/admin/users/save', { method: 'POST', json: formToObj(form) });
          toast('Data pengguna disimpan');
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('input', { type: 'hidden', name: 'id', value: '' }),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Nama Lengkap', 'full_name', '', 'text', { required: true }),
        fieldInput('Email', 'email', '', 'email', { required: true }),
        fieldInput('Nomor HP', 'phone', ''),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Tier Membership', 'membership_id', memberships, 1),
        fieldSelect('Status Akun', 'status', [['active', 'Aktif'], ['pending_moderation', 'Moderasi'], ['suspended', 'Suspend / Dinonaktifkan'], ['deleted', 'Dihapus']], 'active'),
        fieldInput('Password Baru (kosongkan jika tidak ubah)', 'password', '', 'password'),
      ]),
      el('div', { class: 'form-row' }, [
        fieldSelect('Tipe Suspend (jika Suspend)', 'suspension_type', [['temporary', 'Sementara (Bisa Banding)'], ['permanent', 'Permanen']], 'temporary'),
        fieldInput('Alasan Penangguhan / Suspend', 'suspension_reason', ''),
      ]),
      el('div', { class: 'btn-group' }, [
        el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Pengguna' }),
        el('button', { type: 'button', class: 'btn btn-outline', text: 'Reset Form', onClick: () => { form.reset(); form.elements.id.value = ''; } }),
      ]),
    ]);

    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Tambah / Edit Pengguna' })]), form]));

    const userTableHost = el('div');
    const searchUser = el('input', { type: 'search', placeholder: 'Cari nama, email, atau nomor HP...', style: 'max-width:280px' });
    function renderUsersTable() {
      A.clearEl(userTableHost);
      const q = searchUser.value.trim().toLowerCase();
      const filtered = (d.users || []).filter((u) => !q || (`${u.full_name} ${u.email} ${u.phone || ''}`).toLowerCase().includes(q));
      userTableHost.appendChild(makeTable(['ID', 'Nama', 'Email / HP', 'Tier', 'Saldo', 'Poin', 'Status', 'Aksi'], filtered.map((u) => [
        u.id, u.full_name, `${u.email} / ${u.phone || '-'}`, u.membership_name, fmtRp(u.balance), u.points, statusPill(u.status),
        el('div', { class: 'btn-group' }, [
          el('button', {
            class: 'btn btn-outline btn-sm', text: 'Edit',
            onClick: () => {
              form.elements.id.value = u.id; form.elements.full_name.value = u.full_name; form.elements.email.value = u.email;
              form.elements.phone.value = u.phone || ''; form.elements.membership_id.value = u.membership_id; form.elements.status.value = u.status;
              form.elements.suspension_type.value = u.suspension_type || 'temporary';
              form.elements.suspension_reason.value = u.suspension_reason || '';
              window.scrollTo({ top: 0, behavior: 'smooth' });
            },
          }),
          el('button', {
            class: 'btn btn-danger btn-sm', text: 'Nonaktifkan',
            onClick: async () => {
              if (!confirm('Nonaktifkan akun ' + u.email + ' dan cabut semua sesi?')) return;
              try { await api('/admin/users/' + u.id, { method: 'DELETE' }); toast('Pengguna dinonaktifkan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
            },
          }),
        ]),
      ])));
    }
    searchUser.addEventListener('input', renderUsersTable);
    renderUsersTable();

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Daftar Pengguna (${(d.users || []).length})` }), searchUser]),
      userTableHost,
    ]));
  });

  // 4. Membership
  registerRenderer('membership', (ws, d) => {
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          await api('/admin/memberships/save', { method: 'POST', json: formToObj(form) });
          toast('Tier membership disimpan');
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('input', { type: 'hidden', name: 'id', value: '' }),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Nama Tier', 'name', '', 'text', { required: true }),
        fieldInput('Warna Badge Hex', 'badge_color', '#1B8EF2', 'color'),
        fieldInput('Min. Transaksi', 'min_transactions', '0', 'number'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Diskon (%)', 'discount_percent', '0', 'number', { step: '0.1' }),
        fieldInput('Cashback (%)', 'cashback_percent', '0', 'number', { step: '0.1' }),
        fieldInput('Multiplier Poin', 'points_multiplier', '1', 'number', { step: '0.1' }),
      ]),
      fieldCheck('Tier Aktif', 'enabled', true),
      el('div', { class: 'btn-group' }, [
        el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Tier' }),
        el('button', { type: 'button', class: 'btn btn-outline', text: 'Reset Form', onClick: () => { form.reset(); form.elements.id.value = ''; } }),
      ]),
    ]);

    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Kelola Tier Membership' })]), form]));
    ws.appendChild(el('div', { class: 'card' }, [
      makeTable(['Nama', 'Min Trx', 'Diskon', 'Cashback', 'Multiplier Poin', 'Status', 'Aksi'], (d.memberships || []).map((m) => [
        m.name, m.min_transactions, m.discount_percent + '%', m.cashback_percent + '%', m.points_multiplier + 'x', statusPill(m.enabled ? 'active' : 'inactive'),
        el('div', { class: 'btn-group' }, [
          el('button', {
            class: 'btn btn-outline btn-sm', text: 'Edit',
            onClick: () => {
              form.elements.id.value = m.id;
              form.elements.name.value = m.name;
              form.elements.badge_color.value = m.badge_color;
              form.elements.min_transactions.value = m.min_transactions;
              form.elements.discount_percent.value = m.discount_percent;
              form.elements.cashback_percent.value = m.cashback_percent;
              form.elements.points_multiplier.value = m.points_multiplier;
              form.elements.enabled.checked = Boolean(Number(m.enabled));
              window.scrollTo({ top: 0, behavior: 'smooth' });
            },
          }),
          Number(m.id) > 1 ? el('button', {
            class: 'btn btn-danger btn-sm', text: 'Hapus',
            onClick: async () => {
              if (!confirm('Hapus tier ' + m.name + '? Member di tier ini akan dipindahkan ke tier default.')) return;
              try { await api('/admin/memberships/' + m.id, { method: 'DELETE' }); toast('Tier dihapus'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
            },
          }) : null,
        ]),
      ])),
    ]));
  });

  // 5. Produk (with live search & category filter)
  registerRenderer('produk', (ws, d) => {
    const qInput = el('input', { type: 'search', placeholder: 'Cari kode / nama produk...', style: 'max-width:220px' });
    const catFilter = el('select', { style: 'max-width:190px' }, [
      el('option', { value: '', text: 'Semua Kategori' }),
      ...(d.categories || []).map((c) => el('option', { value: String(c.id), text: c.name })),
    ]);
    const host = el('div');
    function renderTable() {
      A.clearEl(host);
      const q = qInput.value.trim().toLowerCase();
      const cid = catFilter.value;
      const list = (d.products || []).filter((p) => {
        if (cid && String(p.category_id) !== cid) return false;
        if (q && !(`${p.code} ${p.name} ${p.provider_sku}`).toLowerCase().includes(q)) return false;
        return true;
      });
      host.appendChild(makeTable(['Kode', 'Nama Produk', 'Kategori', 'Provider / SKU', 'Modal', 'Harga Jual', 'Stok', 'Status', 'Aksi'], list.map((p) => [
        p.code, p.name, p.category_name, `${p.provider_code} / ${p.provider_sku}`, fmtRp(p.capital_price), fmtRp(p.selling_price), p.stock,
        el('div', { class: 'btn-group' }, [statusPill(p.status), Number(p.is_blocked) === 1 ? pill('Diblokir', 'err') : null]),
        el('div', { class: 'btn-group' }, [
          el('button', { class: 'btn btn-outline btn-sm', text: 'Edit', onClick: () => { A.state.editProduct = p; A.selectMenu('tambah_produk'); } }),
          el('button', {
            class: 'btn btn-danger btn-sm', text: 'Hapus',
            onClick: async () => {
              if (!confirm('Hapus produk ' + p.name + '?')) return;
              try { await api('/admin/products/' + p.id, { method: 'DELETE' }); toast('Produk dihapus'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
            },
          }),
        ]),
      ])));
    }
    qInput.addEventListener('input', renderTable);
    catFilter.addEventListener('change', renderTable);
    renderTable();

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Katalog Produk (${(d.products || []).length})` }),
        el('div', { class: 'btn-group' }, [
          qInput, catFilter,
          el('button', { class: 'btn btn-primary btn-sm', text: '+ Tambah Produk', onClick: () => { A.state.editProduct = null; A.selectMenu('tambah_produk'); } }),
          el('button', { class: 'btn btn-accent btn-sm', text: 'Bulk Add API', onClick: () => A.selectMenu('bulk_produk') }),
        ]),
      ]),
      host,
    ]));
  });

  // 6. Kategori
  registerRenderer('kategori', (ws, d) => {
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/categories/save', { method: 'POST', json: formToObj(form) }); toast('Kategori disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('input', { type: 'hidden', name: 'id', value: '' }),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Nama Kategori', 'name', '', 'text', { required: true }),
        fieldInput('Slug', 'slug', ''),
        fieldInput('Icon Font Awesome', 'icon_name', 'fa-mobile-screen'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Tipe Input', 'input_type', [['phone', 'Nomor HP'], ['pln', 'ID Pelanggan PLN'], ['game', 'User ID Game'], ['ewallet', 'Nomor E-Wallet'], ['text', 'Teks Bebas']], 'phone'),
        fieldInput('Label Input', 'input_label', 'Nomor Tujuan'),
        fieldSelect('Mode Proses Kategori', 'processing_mode', [['inherit', 'Ikuti Global/Provider'], ['manual', 'MANUAL (Verifikasi Admin)'], ['auto', 'AUTO (Kirim H2H Otomatis)']], 'inherit'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Urutan', 'sort_order', '0', 'number'),
        fieldInput('Alasan Blokir Kategori (opsional)', 'block_reason', '', 'text', { placeholder: 'Sedang gangguan dari pusat' }),
        el('div', { class: 'btn-group', style: 'align-items:center' }, [
          fieldCheck('Kategori Aktif', 'enabled', true),
          fieldCheck('Blokir Kategori', 'is_blocked', false),
        ]),
      ]),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Kategori' }),
    ]);

    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Tambah / Edit Kategori' })]), form]));
    ws.appendChild(el('div', { class: 'card' }, [
      makeTable(['Urutan', 'Nama', 'Slug', 'Input', 'Mode Proses', 'Status', 'Aksi'], (d.categories || []).map((c) => [
        c.sort_order, c.name, c.slug, `${c.input_type} (${c.input_label})`, pill((c.processing_mode || 'inherit').toUpperCase(), c.processing_mode === 'auto' ? 'ok' : 'info'),
        el('div', { class: 'btn-group' }, [statusPill(c.enabled ? 'active' : 'inactive'), Number(c.is_blocked) === 1 ? pill('Diblokir', 'err') : null]),
        el('div', { class: 'btn-group' }, [
          el('button', {
            class: 'btn btn-outline btn-sm', text: 'Edit',
            onClick: () => {
              form.elements.id.value = c.id; form.elements.name.value = c.name; form.elements.slug.value = c.slug;
              form.elements.icon_name.value = c.icon_name || ''; form.elements.input_type.value = c.input_type;
              form.elements.input_label.value = c.input_label; form.elements.processing_mode.value = c.processing_mode || 'inherit';
              form.elements.sort_order.value = c.sort_order;
              form.elements.block_reason.value = c.block_reason || '';
              form.elements.is_blocked.checked = Boolean(Number(c.is_blocked || 0));
              form.elements.enabled.checked = Boolean(Number(c.enabled));
            },
          }),
          el('button', {
            class: 'btn btn-danger btn-sm', text: 'Hapus',
            onClick: async () => {
              if (!confirm('Hapus kategori ' + c.name + '?')) return;
              try { await api('/admin/categories/' + c.id, { method: 'DELETE' }); toast('Kategori dihapus'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
            },
          }),
        ]),
      ])),
    ]));
  });

  // 7. Tambah Produk
  registerRenderer('tambah_produk', (ws, d) => {
    const p = A.state.editProduct || {};
    const cats = (d.categories || []).map((c) => [c.id, c.name]);
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          await api('/admin/products/save', { method: 'POST', json: formToObj(form) });
          A.state.editProduct = null;
          toast('Produk berhasil disimpan');
          await refreshData();
          A.selectMenu('produk');
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('input', { type: 'hidden', name: 'id', value: p.id || '' }),
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Kategori', 'category_id', cats, p.category_id || (cats[0] && cats[0][0]) || 1),
        fieldInput('Kode Produk Internal', 'code', p.code || '', 'text', { required: true }),
        fieldInput('Nama Produk', 'name', p.name || '', 'text', { required: true }),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Provider H2H', 'provider_code', [['okeconnect', 'OkeConnect'], ['digiflazz', 'Digiflazz']], p.provider_code || 'okeconnect'),
        fieldInput('SKU Provider H2H', 'provider_sku', p.provider_sku || '', 'text', { required: true }),
        fieldSelect('Status', 'status', [['active', 'Aktif'], ['inactive', 'Nonaktif'], ['empty', 'Habis']], p.status || 'active'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Harga Modal (Rp)', 'capital_price', p.capital_price || 0, 'number'),
        fieldInput('Harga Jual (Rp)', 'selling_price', p.selling_price || 0, 'number', { required: true }),
        fieldSelect('Mode Proses Produk', 'processing_mode', [['inherit', 'Ikuti Kategori/Global'], ['manual', 'MANUAL (Wajib Admin)'], ['auto', 'AUTO (Otomatis H2H)']], p.processing_mode || 'inherit'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Stok', 'stock', p.stock ?? 9999, 'number'),
        fieldInput('Alasan Blokir Produk (opsional)', 'block_reason', p.block_reason || '', 'text', { placeholder: 'Produk sedang maintenance' }),
        el('div', { class: 'btn-group', style: 'align-items:center' }, [
          fieldCheck('Produk Populer', 'is_popular', Boolean(Number(p.is_popular || 0))),
          fieldCheck('Blokir Produk', 'is_blocked', Boolean(Number(p.is_blocked || 0))),
        ]),
      ]),
      fieldInput('Deskripsi Produk', 'description', p.description || '', 'textarea'),
      el('div', { class: 'btn-group' }, [
        el('button', { type: 'submit', class: 'btn btn-primary', text: p.id ? 'Update Produk' : 'Simpan Produk Baru' }),
        el('button', { type: 'button', class: 'btn btn-outline', text: 'Batal', onClick: () => { A.state.editProduct = null; A.selectMenu('produk'); } }),
      ]),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: p.id ? `Edit Produk: ${p.name}` : 'Form Tambah Produk PPOB' })]), form]));
  });

  // 8. Bulk Add Produk API
  registerRenderer('bulk_produk', (ws, d) => {
    const selected = new Set();
    const cats = (d.categories || []).map((c) => [c.id, c.name]);
    const catSel = el('select', { name: 'category_id' }, cats.map(([v, l]) => el('option', { value: v, text: l })));
    const mkType = el('select', { name: 'markup_type' }, [el('option', { value: 'fixed', text: 'Markup Nominal (Rp)' }), el('option', { value: 'percent', text: 'Markup Persen (%)' })]);
    const mkVal = el('input', { type: 'number', value: '500', min: '0' });

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Sinkronisasi & Impor Massal Produk H2H' }),
        el('div', { class: 'btn-group' }, [
          el('button', { class: 'btn btn-outline btn-sm', text: 'Sync OkeConnect', onClick: async () => { try { const r = await api('/admin/providers/okeconnect/sync', { method: 'POST' }); toast(r.message); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
          el('button', { class: 'btn btn-outline btn-sm', text: 'Sync Digiflazz', onClick: async () => { try { const r = await api('/admin/providers/digiflazz/sync', { method: 'POST' }); toast(r.message); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
        ]),
      ]),
      el('div', { class: 'form-row-3' }, [
        el('div', { class: 'field' }, [el('label', { text: 'Kategori Tujuan' }), catSel]),
        el('div', { class: 'field' }, [el('label', { text: 'Tipe Markup' }), mkType]),
        el('div', { class: 'field' }, [el('label', { text: 'Nilai Markup' }), mkVal]),
      ]),
      el('button', {
        class: 'btn btn-accent', text: 'Impor Produk Terpilih ke Katalog',
        onClick: async () => {
          if (!selected.size) return toast('Centang minimal satu produk provider', 'err');
          try {
            const r = await api('/admin/products/bulk-add', {
              method: 'POST',
              json: { provider_product_ids: Array.from(selected), category_id: Number(catSel.value), markup_type: mkType.value, markup_value: Number(mkVal.value) },
            });
            toast(r.message);
            await refreshData();
          } catch (e) { toast(e.message, 'err'); }
        },
      }),
    ]));

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Daftar Produk Provider Tersinkron (${(d.provider_products || []).length})` })]),
      makeTable(['Pilih', 'Provider', 'SKU', 'Nama Produk', 'Kategori/Brand', 'Harga Modal', 'Status'], (d.provider_products || []).map((pp) => [
        el('input', { type: 'checkbox', onChange: (e) => { e.target.checked ? selected.add(pp.id) : selected.delete(pp.id); } }),
        pp.provider_name, pp.provider_sku, pp.product_name, `${pp.category_label} / ${pp.brand_label}`, fmtRp(pp.capital_price), statusPill(pp.seller_status),
      ])),
    ]));
  });

  // 9. Provider H2H
  registerRenderer('provider_h2h', (ws, d) => {
    (d.providers || []).forEach((pr) => {
      const form = el('form', {
        onSubmit: async (ev) => {
          ev.preventDefault();
          try { await api('/admin/providers/save', { method: 'POST', json: Object.assign({ provider_code: pr.provider_code }, formToObj(form)) }); toast(`Provider ${pr.display_name} disimpan`); await refreshData(); } catch (e) { toast(e.message, 'err'); }
        },
      }, [
        el('div', { class: 'form-row-3' }, [
          fieldInput('Nama Provider', 'display_name', pr.display_name),
          fieldInput('Base URL Resmi', 'base_url', pr.base_url),
          fieldSelect('Mode Auth', 'auth_mode', [['sign', 'Sign / API Key'], ['password', 'PIN + Password']], pr.auth_mode),
        ]),
        el('div', { class: 'form-row-3' }, [
          fieldInput('Member ID (OkeConnect)', 'member_id', pr.member_id || ''),
          fieldInput('Username (Digiflazz)', 'username', pr.username || ''),
          fieldInput('API Key / Signature (isi untuk ubah)', 'api_key_or_sign', '', 'password'),
        ]),
        el('div', { class: 'form-row-3' }, [
          fieldInput('PIN H2H (isi untuk ubah)', 'pin', '', 'password'),
          fieldInput('Password H2H (isi untuk ubah)', 'password_val', '', 'password'),
          fieldInput('Webhook Secret (isi untuk ubah)', 'webhook_secret', '', 'password'),
        ]),
        el('div', { class: 'form-row-3' }, [
          fieldSelect('Mode Proses Provider', 'processing_mode', [['inherit', 'Ikuti Global (Default Manual)'], ['manual', 'MANUAL'], ['auto', 'AUTO']], pr.processing_mode || 'inherit'),
          fieldCheck('Mode Sandbox', 'sandbox_mode', Boolean(Number(pr.sandbox_mode))),
          fieldCheck('Maintenance Provider', 'maintenance_mode', Boolean(Number(pr.maintenance_mode || 0))),
        ]),
        el('div', { class: 'btn-group' }, [
          fieldCheck('Provider Aktif', 'enabled', Boolean(Number(pr.enabled))),
        ]),
        el('div', { class: 'btn-group' }, [
          el('button', { type: 'submit', class: 'btn btn-primary btn-sm', text: 'Simpan Kredensial' }),
          el('button', { type: 'button', class: 'btn btn-ok btn-sm', text: 'Test Koneksi & Cek Saldo', onClick: async () => { try { const r = await api(`/admin/providers/${pr.provider_code}/test`, { method: 'POST' }); toast(r.message); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
          el('button', { type: 'button', class: 'btn btn-accent btn-sm', text: 'Sync Produk H2H', onClick: async () => { try { const r = await api(`/admin/providers/${pr.provider_code}/sync`, { method: 'POST' }); toast(r.message); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
        ]),
      ]);
      ws.appendChild(el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('h3', { text: `${pr.display_name} (${pr.provider_code})` }),
          el('div', { class: 'btn-group' }, [statusPill(pr.connection_status), pill('Saldo H2H: ' + (pr.last_balance !== null ? fmtRp(pr.last_balance) : '-'), 'info')]),
        ]),
        form,
      ]));
    });
  });

  // 10. Transaksi (with search, status filter, mode pill, live H2H check, success + SN, gagal + auto-refund, and refund)
  registerRenderer('transaksi', (ws, d) => {
    const qInput = el('input', { type: 'search', placeholder: 'Cari Ref ID / tujuan / produk...', style: 'max-width:220px' });
    const stFilter = el('select', { style: 'max-width:170px' }, [
      ['', 'Semua Status'], ['success', 'Success'], ['pending', 'Pending'], ['processing', 'Processing'],
      ['pending_review', 'Pending Review'], ['waiting_payment', 'Menunggu Bayar'],
      ['waiting_confirmation', 'Menunggu Verifikasi'], ['failed', 'Gagal'], ['cancelled', 'Dibatalkan'], ['refunded', 'Refunded'],
    ].map(([v, l]) => el('option', { value: v, text: l })));
    const host = el('div');

    function renderTable() {
      A.clearEl(host);
      const q = qInput.value.trim().toLowerCase();
      const st = stFilter.value;
      const list = (d.transactions || []).filter((t) => {
        if (st && t.status !== st) return false;
        if (q && !(`${t.ref_id} ${t.destination} ${t.product_name} ${t.user_name || ''}`).toLowerCase().includes(q)) return false;
        return true;
      });
      host.appendChild(makeTable(['Ref ID', 'User', 'Produk & Tujuan', 'Total', 'Bayar & Mode', 'Status', 'SN', 'Aksi'], list.map((t) => [
        t.ref_id, t.user_name || 'Guest', `${t.product_name} (${t.destination})`, fmtRp(t.total_amount),
        el('div', { class: 'btn-group' }, [
          el('span', { text: t.payment_method_code }),
          pill(String(t.processing_mode || 'manual').toUpperCase(), t.processing_mode === 'auto' ? 'ok' : 'info'),
        ]),
        statusPill(t.status), t.serial_number || '-',
        el('div', { class: 'btn-group' }, [
          el('button', {
            class: 'btn btn-outline btn-sm', text: 'Cek H2H',
            onClick: async () => {
              try { const r = await api(`/admin/transactions/${t.id}/check-h2h`, { method: 'POST' }); toast(r.message); await refreshData(); } catch (e) { toast(e.message, 'err'); }
            },
          }),
          el('button', {
            class: 'btn btn-ok btn-sm', text: 'Sukses',
            onClick: async () => {
              const sn = prompt('Masukkan Serial Number (SN) / Token (opsional):', t.serial_number || '') ?? '';
              try { await api(`/admin/transactions/${t.id}/status`, { method: 'POST', json: { status: 'success', serial_number: sn, note: 'Diselesaikan admin' } }); toast('Transaksi ditandai sukses & poin diberikan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
            },
          }),
          el('button', {
            class: 'btn btn-outline btn-sm', text: 'Gagal',
            onClick: async () => {
              const reason = prompt('Alasan transaksi gagal (saldo SALDO otomatis direfund):', 'Produk gangguan / transaksi gagal');
              if (reason === null) return;
              try { const r = await api(`/admin/transactions/${t.id}/status`, { method: 'POST', json: { status: 'failed', note: reason || 'Transaksi gagal' } }); toast(r.message); await refreshData(); } catch (e) { toast(e.message, 'err'); }
            },
          }),
          el('button', {
            class: 'btn btn-danger btn-sm', text: 'Refund',
            onClick: async () => {
              if (!confirm('Refund transaksi ' + t.ref_id + '?')) return;
              try { const r = await api(`/admin/transactions/${t.id}/status`, { method: 'POST', json: { status: 'refunded', note: 'Refund oleh admin' } }); toast(r.message); await refreshData(); } catch (e) { toast(e.message, 'err'); }
            },
          }),
        ]),
      ])));
    }
    qInput.addEventListener('input', renderTable);
    stFilter.addEventListener('change', renderTable);
    renderTable();

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Manajemen Transaksi (${(d.transactions || []).length})` }),
        el('div', { class: 'btn-group' }, [qInput, stFilter]),
      ]),
      host,
    ]));
  });

  // 11. Riwayat
  registerRenderer('riwayat', (ws, d) => {
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: 'Riwayat Mutasi Dompet (Ledger Double-Entry)' })]),
      makeTable(['ID', 'User', 'Tipe', 'Nominal', 'Saldo Awal', 'Saldo Akhir', 'Ref', 'Keterangan', 'Waktu'], (d.wallet_ledgers || []).map((l) => [
        l.id, l.user_name, pill(l.type, Number(l.amount) >= 0 ? 'ok' : 'warn'), fmtRp(l.amount), fmtRp(l.balance_before), fmtRp(l.balance_after), l.reference_id || '-', l.description, l.created_at,
      ])),
    ]));
  });

  // 12. Saldo Pengguna (Add/Deduct Form + Searchable Member Wallets + Live Recent Ledgers)
  registerRenderer('saldo', (ws, d) => {
    const users = d.users || [];
    const userOpts = users.map((u) => [u.id, `${u.full_name} (${u.email}) — ${fmtRp(u.balance)}`]);
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          const obj = formToObj(form);
          obj.user_id = Number(obj.user_id);
          obj.amount = Number(obj.amount);
          const r = await api('/admin/wallets/adjust', { method: 'POST', json: obj });
          toast(`Saldo diperbarui (Saldo akhir: ${fmtRp(r.data?.balance_after)})`);
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Pilih Pengguna', 'user_id', userOpts, userOpts[0] && userOpts[0][0]),
        fieldSelect('Aksi Mutasi', 'direction', [['credit', 'Tambah Saldo (+ Kredit)'], ['debit', 'Kurangi Saldo (- Debit)']], 'credit'),
        fieldInput('Nominal (Rp)', 'amount', '10000', 'number', { required: true, min: '1' }),
      ]),
      fieldInput('Catatan Audit', 'note', 'Penyesuaian saldo manual oleh admin', 'text', { required: true }),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Eksekusi Mutasi Saldo' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Penyesuaian Saldo Dompet Member (Tambah / Kurangi)' })]), form]));

    const qWallet = el('input', { type: 'search', placeholder: 'Cari nama, email, atau HP member...', style: 'max-width:260px' });
    const walletHost = el('div');
    function renderWallets() {
      A.clearEl(walletHost);
      const q = qWallet.value.trim().toLowerCase();
      const filtered = users.filter((u) => !q || (`${u.full_name} ${u.email} ${u.phone || ''}`).toLowerCase().includes(q));
      walletHost.appendChild(makeTable(['ID', 'Member', 'Tier', 'Saldo Aktif', 'Poin', 'Status', 'Aksi Cepat'], filtered.map((u) => [
        u.id, `${u.full_name} (${u.email})`, u.membership_name || '-', el('strong', { text: fmtRp(u.balance) }), String(u.points || 0), statusPill(u.status),
        el('div', { class: 'btn-group' }, [
          el('button', {
            class: 'btn btn-ok btn-sm', text: '+ Saldo',
            onClick: () => {
              form.elements.user_id.value = String(u.id);
              form.elements.direction.value = 'credit';
              form.elements.note.value = `Tambah saldo manual untuk ${u.full_name}`;
              form.elements.amount.focus();
              window.scrollTo({ top: 0, behavior: 'smooth' });
            },
          }),
          el('button', {
            class: 'btn btn-danger btn-sm', text: '- Saldo',
            onClick: () => {
              form.elements.user_id.value = String(u.id);
              form.elements.direction.value = 'debit';
              form.elements.note.value = `Penyesuaian debit saldo ${u.full_name}`;
              form.elements.amount.focus();
              window.scrollTo({ top: 0, behavior: 'smooth' });
            },
          }),
        ]),
      ])));
    }
    qWallet.addEventListener('input', renderWallets);
    renderWallets();

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Daftar Saldo & Poin Member (${users.length})` }),
        qWallet,
      ]),
      walletHost,
    ]));

    const recentLedgers = (d.wallet_ledgers || []).slice(0, 15);
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: '15 Mutasi Saldo Terbaru' }),
        el('button', { class: 'btn btn-outline btn-sm', text: 'Lihat Semua Mutasi', onClick: () => A.selectMenu('riwayat') }),
      ]),
      makeTable(['User', 'Tipe', 'Nominal', 'Saldo Awal', 'Saldo Akhir', 'Keterangan', 'Waktu'], recentLedgers.map((l) => [
        l.user_name, pill(l.type, Number(l.amount) >= 0 ? 'ok' : 'warn'), fmtRp(l.amount), fmtRp(l.balance_before), fmtRp(l.balance_after), l.description, l.created_at,
      ])),
    ]));
  });

  // 13. Top Up (Search, Status Filter, Manual/Auto Mode Pill, Reject Reason Prompt)
  registerRenderer('topup', (ws, d) => {
    const qTopup = el('input', { type: 'search', placeholder: 'Cari kode TOP / nama / email...', style: 'max-width:220px' });
    const stTopup = el('select', { style: 'max-width:190px' }, [
      ['', 'Semua Status'], ['pending', 'Pending'], ['waiting_confirmation', 'Menunggu Konfirmasi'],
      ['processing', 'Processing'], ['approved', 'Approved'], ['rejected', 'Rejected'], ['expired', 'Expired'],
    ].map(([v, l]) => el('option', { value: v, text: l })));
    const host = el('div');

    function renderTopups() {
      A.clearEl(host);
      const q = qTopup.value.trim().toLowerCase();
      const st = stTopup.value;
      const list = (d.topups || []).filter((tp) => {
        if (st && tp.status !== st) return false;
        if (q && !(`${tp.topup_code} ${tp.user_name || ''} ${tp.user_email || ''} ${tp.payment_method_code}`).toLowerCase().includes(q)) return false;
        return true;
      });
      host.appendChild(makeTable(['Kode', 'User', 'Metode & Mode', 'Nominal', 'Total Bayar', 'Bukti', 'Status', 'Aksi'], list.map((tp) => {
        const canProcess = ['pending', 'waiting_confirmation', 'processing'].includes(tp.status);
        return [
          tp.topup_code, `${tp.user_name || '-'}`,
          el('div', { class: 'btn-group' }, [
            el('span', { text: tp.payment_method_code }),
            pill(String(tp.processing_mode || 'manual').toUpperCase(), tp.processing_mode === 'auto' ? 'ok' : 'info'),
          ]),
          fmtRp(tp.amount), fmtRp(tp.total_pay),
          tp.proof_image_url ? el('a', { href: tp.proof_image_url, target: '_blank', rel: 'noopener', text: 'Lihat Bukti' }) : '-',
          statusPill(tp.status),
          canProcess ? el('div', { class: 'btn-group' }, [
            el('button', {
              class: 'btn btn-ok btn-sm', text: 'Setujui',
              onClick: async () => {
                if (!confirm(`Setujui Top Up ${tp.topup_code} sebesar ${fmtRp(tp.amount)} untuk ${tp.user_name}?`)) return;
                try {
                  const r = await api(`/admin/topups/${tp.id}/process`, { method: 'POST', json: { action: 'approve', admin_note: 'Disetujui admin' } });
                  toast(`Top up disetujui! Saldo member sekarang: ${fmtRp(r.data?.balance_after)}`);
                  await refreshData();
                } catch (e) { toast(e.message, 'err'); }
              },
            }),
            el('button', {
              class: 'btn btn-danger btn-sm', text: 'Tolak',
              onClick: async () => {
                const reason = prompt('Alasan penolakan top up:', 'Bukti transfer tidak ditemukan / tidak valid');
                if (reason === null) return;
                try {
                  await api(`/admin/topups/${tp.id}/process`, { method: 'POST', json: { action: 'reject', admin_note: reason || 'Ditolak admin' } });
                  toast('Top up ditolak');
                  await refreshData();
                } catch (e) { toast(e.message, 'err'); }
              },
            }),
          ]) : pill(tp.status === 'approved' ? 'Selesai' : tp.status, tp.status === 'approved' ? 'ok' : 'err'),
        ];
      })));
    }
    qTopup.addEventListener('input', renderTopups);
    stTopup.addEventListener('change', renderTopups);
    renderTopups();

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Permintaan Top Up Saldo (${(d.topups || []).length})` }),
        el('div', { class: 'btn-group' }, [qTopup, stTopup]),
      ]),
      host,
    ]));
  });

  // 14. Verifikasi Pembayaran
  registerRenderer('verifikasi_bayar', (ws, d) => {
    const waiting = (d.transactions || []).filter((t) => ['waiting_payment', 'waiting_confirmation'].includes(t.status));
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Antrean Verifikasi Pembayaran Transaksi (${waiting.length})` })]),
      makeTable(['Ref ID', 'Produk', 'Tujuan', 'Total Bayar', 'Metode', 'Bukti', 'Status', 'Aksi'], waiting.map((t) => [
        t.ref_id, t.product_name, t.destination, fmtRp(t.total_amount), t.payment_method_code,
        t.proof_image_url ? el('a', { href: t.proof_image_url, target: '_blank', rel: 'noopener', text: 'Lihat Bukti' }) : '-',
        statusPill(t.status),
        el('div', { class: 'btn-group' }, [
          el('button', { class: 'btn btn-ok btn-sm', text: 'Verifikasi & Proses H2H', onClick: async () => { try { await api(`/admin/transactions/${t.id}/status`, { method: 'POST', json: { status: 'processing', dispatch_h2h: true, note: 'Pembayaran diverifikasi admin' } }); toast('Pembayaran diverifikasi & dikirim ke H2H'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
          el('button', { class: 'btn btn-danger btn-sm', text: 'Batalkan', onClick: async () => { try { await api(`/admin/transactions/${t.id}/status`, { method: 'POST', json: { status: 'cancelled', note: 'Pembayaran tidak valid' } }); toast('Transaksi dibatalkan'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
        ]),
      ])),
    ]));
  });

  // 15. Metode Pembayaran
  registerRenderer('metode_bayar', (ws, d) => {
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/payment-methods/save', { method: 'POST', json: formToObj(form) }); toast('Metode pembayaran disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('input', { type: 'hidden', name: 'id', value: '' }),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Kode Metode', 'code', '', 'text', { required: true }),
        fieldInput('Nama Metode', 'name', '', 'text', { required: true }),
        fieldSelect('Tipe', 'method_type', [['qris_static', 'QRIS Statis'], ['qris_dynamic', 'QRIS Dinamis'], ['bank_transfer', 'Transfer Bank'], ['ewallet', 'E-Wallet'], ['virtual_account', 'Virtual Account'], ['gateway', 'Payment Gateway Otomatis'], ['wallet', 'Saldo Member']], 'qris_static'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('No. Rekening / Akun', 'account_number', ''),
        fieldInput('Atas Nama', 'account_name', ''),
        fieldInput('Biaya Admin (Rp)', 'admin_fee', '0', 'number'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Minimal (Rp)', 'min_amount', '10000', 'number'),
        fieldInput('Maksimal (Rp)', 'max_amount', '10000000', 'number'),
        fieldSelect('Mode Top Up', 'topup_mode', [['inherit', 'Ikuti Global (Default Manual)'], ['manual', 'MANUAL'], ['auto', 'AUTO']], 'inherit'),
      ]),
      fieldInput('URL Gambar QRIS', 'qris_image_url', ''),
      fieldInput('Alasan Blokir Top Up (jika Tidak Diizinkan Top Up)', 'topup_block_reason', '', 'text', { placeholder: 'Metode ini khusus checkout produk, tidak tersedia untuk Top Up' }),
      fieldInput('Instruksi Pembayaran', 'instructions', '', 'textarea'),
      el('div', { class: 'btn-group' }, [
        fieldCheck('Untuk Top Up', 'allow_topup', true),
        fieldCheck('Untuk Checkout', 'allow_checkout', true),
        fieldCheck('Wajib Upload Bukti', 'requires_proof', true),
        fieldCheck('Aktif', 'enabled', true),
      ]),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Metode' }),
    ]);

    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Tambah / Edit Metode Pembayaran' })]), form]));
    ws.appendChild(el('div', { class: 'card' }, [
      makeTable(['Kode', 'Nama', 'Tipe', 'Mode Top Up', 'Rekening', 'Biaya', 'Status', 'Aksi'], (d.payment_methods || []).map((pm) => [
        pm.code, pm.name, pm.method_type, pill((pm.topup_mode || 'inherit').toUpperCase(), pm.topup_mode === 'auto' ? 'ok' : 'info'), `${pm.account_number || '-'} (${pm.account_name || '-'})`, fmtRp(pm.admin_fee), statusPill(pm.enabled ? 'active' : 'inactive'),
        el('div', { class: 'btn-group' }, [
          el('button', {
            class: 'btn btn-outline btn-sm', text: 'Edit',
            onClick: () => {
              form.elements.id.value = pm.id; form.elements.code.value = pm.code; form.elements.name.value = pm.name;
              form.elements.method_type.value = pm.method_type; form.elements.topup_mode.value = pm.topup_mode || 'inherit';
              form.elements.account_number.value = pm.account_number || '';
              form.elements.account_name.value = pm.account_name || ''; form.elements.admin_fee.value = pm.admin_fee;
              form.elements.min_amount.value = pm.min_amount; form.elements.max_amount.value = pm.max_amount;
              form.elements.qris_image_url.value = pm.qris_image_url || '';
              form.elements.topup_block_reason.value = pm.topup_block_reason || '';
              form.elements.instructions.value = pm.instructions || '';
              form.elements.allow_topup.checked = Boolean(Number(pm.allow_topup));
              form.elements.allow_checkout.checked = Boolean(Number(pm.allow_checkout));
              form.elements.requires_proof.checked = Boolean(Number(pm.requires_proof));
              form.elements.enabled.checked = Boolean(Number(pm.enabled));
            },
          }),
          pm.code !== 'saldo' ? el('button', { class: 'btn btn-danger btn-sm', text: 'Hapus', onClick: async () => { try { await api('/admin/payment-methods/' + pm.id, { method: 'DELETE' }); toast('Metode dihapus'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }) : null,
        ]),
      ])),
    ]));
  });

  // 16. QRIS
  registerRenderer('qris', (ws, d) => {
    const qrisMethod = (d.payment_methods || []).find((m) => m.method_type === 'qris_static' || m.code.includes('qris'));
    const fileInput = el('input', { type: 'file', accept: 'image/png,image/jpeg,image/webp' });
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: 'Upload & Atur Gambar QRIS Resmi Skyzz Pedia' })]),
      el('p', { class: 'muted', text: 'Unggah gambar QRIS merchant (JPG/PNG/WEBP maks 3 MB). Gambar otomatis tersedia untuk halaman QRIS, Top Up, dan Checkout di aplikasi Android.' }),
      el('div', { class: 'field' }, [el('label', { text: 'Pilih Gambar QRIS' }), fileInput]),
      el('button', {
        class: 'btn btn-primary', text: 'Upload & Terapkan ke Metode QRIS',
        onClick: async () => {
          if (!fileInput.files || !fileInput.files[0]) return toast('Pilih file gambar QRIS dahulu', 'err');
          const fd = new FormData();
          fd.append('image', fileInput.files[0]);
          try {
            const up = await api('/admin/payment-methods/upload-qris', { method: 'POST', body: fd });
            if (qrisMethod) {
              await api('/admin/payment-methods/save', { method: 'POST', json: Object.assign({}, qrisMethod, { qris_image_url: up.data.qris_image_url }) });
            }
            toast('Gambar QRIS berhasil diunggah & diterapkan');
            await refreshData();
          } catch (e) { toast(e.message, 'err'); }
        },
      }),
      qrisMethod && qrisMethod.qris_image_url ? el('img', { src: qrisMethod.qris_image_url, alt: 'QRIS Aktif', class: 'preview-thumb' }) : null,
    ]));
  });

  // 17. Poin
  registerRenderer('poin', (ws, d) => {
    const userOpts = (d.users || []).map((u) => [u.id, `${u.full_name} (${u.email}) — ${u.points || 0} pts`]);
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          const obj = formToObj(form);
          obj.user_id = Number(obj.user_id);
          obj.points = Number(obj.points);
          const r = await api('/admin/points/adjust', { method: 'POST', json: obj });
          toast(`${r.message} (Sisa poin: ${r.data?.points_after ?? '-'})`);
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Member', 'user_id', userOpts.length ? userOpts : [['0', 'Belum ada member']], userOpts[0]?.[0] || '0'),
        fieldSelect('Tipe Mutasi Poin', 'direction', [['credit', 'Tambah Poin (+)'], ['debit', 'Kurangi Poin (-)']], 'credit'),
        fieldInput('Jumlah Poin', 'points', '100', 'number', { min: '1', required: true }),
      ]),
      fieldInput('Alasan / Keterangan Poin', 'reason', 'Bonus poin loyalitas oleh Admin', 'text', { required: true }),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Proses Mutasi Poin Member' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Tambah / Kurangi Poin Member' })]), form]));

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Riwayat Poin Loyalitas (${(d.points_logs || []).length})` })]),
      makeTable(['User', 'Perubahan', 'Sebelum', 'Sesudah', 'Alasan', 'Ref', 'Waktu'], (d.points_logs || []).map((p) => [
        p.user_name, pill((Number(p.delta) >= 0 ? '+' : '') + p.delta, Number(p.delta) >= 0 ? 'ok' : 'warn'), p.points_before, p.points_after, p.reason, p.reference_id || '-', p.created_at,
      ])),
    ]));
  });

  // 18. Referral
  registerRenderer('referral', (ws, d) => {
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Riwayat Referral Member (${(d.referrals || []).length})` })]),
      makeTable(['Pengundang', 'Diundang', 'Bonus Poin', 'Bonus Saldo', 'Status', 'Waktu'], (d.referrals || []).map((r) => [
        r.referrer_name, r.referred_name, `+${r.bonus_points} pts`, fmtRp(r.bonus_balance), statusPill(r.status), r.created_at,
      ])),
    ]));
  });

  // 20B. MotaZR Direct Payment (Config, Connection Test, Invoices & Webhook Logs)
  registerRenderer('motazr_payment', (ws, d) => {
    const st = d.app_config?.settings || {};
    const baseUrl = (d.system_info?.base_url || 'https://app.septianfr.web.id').replace(/\/$/, '');
    const callbackUrl = st.motazr_callback_url || `${baseUrl}/api/v1/callbacks/motazr`;

    const testOut = el('div', { class: 'muted', style: 'margin-top:8px;font-family:monospace;font-size:12px' });
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'payment', settings: formToObj(form) } });
          toast('Konfigurasi MotaZR Direct Payment disimpan & disinkronkan');
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'btn-group', style: 'margin-bottom:10px' }, [
        fieldCheck('Aktifkan MotaZR Direct Payment (Top Up Otomatis)', 'motazr_enabled', st.motazr_enabled === '1'),
      ]),
      el('div', { class: 'form-row' }, [
        fieldInput(
          st.has_motazr_api_key === '1'
            ? 'API Key MotaZR (Tersimpan aman — kosongkan jika tidak diubah)'
            : 'API Key MotaZR (Rahasia — hanya disimpan di server PHP)',
          'motazr_api_key',
          '',
          'password',
          { placeholder: st.has_motazr_api_key === '1' ? 'Sudah tersimpan di server (masked)' : 'Tempel API Key MotaZR...' }
        ),
        fieldInput(
          st.has_motazr_webhook_secret === '1'
            ? 'Webhook Secret MotaZR (Tersimpan — kosongkan jika pakai API Key)'
            : 'Webhook Secret MotaZR (Opsional)',
          'motazr_webhook_secret',
          '',
          'password',
          { placeholder: st.has_motazr_webhook_secret === '1' ? 'Sudah tersimpan di server (masked)' : 'Kosongkan jika sama dengan API Key' }
        ),
      ]),
      el('div', { class: 'btn-group', style: 'margin-bottom:10px' }, [
        fieldCheck('Hapus API Key MotaZR tersimpan', 'clear_motazr_api_key', false),
        fieldCheck('Hapus Webhook Secret MotaZR tersimpan', 'clear_motazr_webhook_secret', false),
      ]),
      el('div', { class: 'form-row' }, [
        fieldInput('URL Endpoint API MotaZR Direct Payment', 'motazr_api_url', st.motazr_api_url || 'https://app.motazr.com/api/payment'),
        el('div', { class: 'field' }, [
          el('label', { text: 'Callback / Webhook URL (Salin ke Dashboard MotaZR)' }),
          el('div', { class: 'btn-group' }, [
            el('input', { type: 'text', name: 'motazr_callback_url', value: callbackUrl, readonly: 'readonly' }),
            el('button', {
              type: 'button', class: 'btn btn-outline btn-sm', text: 'Salin',
              onClick: () => { navigator.clipboard?.writeText(callbackUrl); toast('Callback URL disalin'); },
            }),
          ]),
        ]),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Minimal Top Up (Rp)', 'motazr_min_amount', st.motazr_min_amount || '10000', 'number', { min: '1000', required: true }),
        fieldInput('Maksimal Top Up (Rp)', 'motazr_max_amount', st.motazr_max_amount || '5000000', 'number', { min: '1000', required: true }),
        fieldInput('Masa Berlaku Pembayaran (Menit)', 'motazr_expiry_minutes', st.motazr_expiry_minutes || '60', 'number', { min: '5', max: '1440', required: true }),
      ]),
      fieldInput(
        'Daftar IP / CIDR Callback MotaZR yang Diizinkan (Opsional — 1 IP atau CIDR per baris; kosong = izinkan semua IP ber-signature valid)',
        'motazr_allowed_ips',
        st.motazr_allowed_ips || '',
        'textarea',
        { placeholder: "Contoh:\n103.150.xxx.xxx\n103.150.xxx.0/24", style: 'min-height:84px;font-family:monospace' }
      ),
      el('div', { class: 'btn-group' }, [
        el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Konfigurasi MotaZR' }),
        el('button', {
          type: 'button', class: 'btn btn-ok', text: 'Tes Koneksi API',
          onClick: async () => {
            testOut.textContent = 'Menguji koneksi server PHP -> MotaZR Direct Payment...';
            try {
              const r = await api('/admin/motazr/test', { method: 'POST' });
              testOut.textContent = `[OK HTTP ${r.data?.http_code ?? '-'}] ${r.message}`;
              toast(r.message || 'Koneksi MotaZR berhasil');
            } catch (e) {
              testOut.textContent = '[ERROR] ' + e.message;
              toast(e.message, 'err');
            }
          },
        }),
      ]),
      testOut,
    ]);

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Konfigurasi MotaZR Direct Payment (Khusus Direct Payment)' }),
        el('div', { class: 'btn-group' }, [
          pill(st.motazr_enabled === '1' ? 'MotaZR Aktif' : 'Nonaktif', st.motazr_enabled === '1' ? 'ok' : 'warn'),
          pill(st.has_motazr_api_key === '1' ? 'API Key Tersimpan' : 'API Key Belum Diisi', st.has_motazr_api_key === '1' ? 'ok' : 'err'),
        ]),
      ]),
      el('div', { style: 'background:var(--bg);border:1px solid var(--border);border-radius:12px;padding:10px 12px;margin-bottom:12px;font-size:12.5px' }, [
        el('strong', { text: 'Catatan Verifikasi Dokumentasi Privat MotaZR (app.motazr.com/dokumentasi): ' }),
        el('span', { class: 'muted', text: 'Pastikan format input HMAC X-Motazr-Signature (rawBody vs timestamp.rawBody), nama header timestamp (X-Motazr-Timestamp), apakah webhook memakai Secret terpisah atau API Key, serta format wrapper JSON GET /api/payment/{uuid} sudah sesuai panel developer MotaZR Anda.' }),
      ]),
      form,
    ]));

    // Searchable Invoices Table
    const qInv = el('input', { type: 'search', placeholder: 'Cari UUID, client_ref, atau member...', style: 'max-width:250px' });
    const stInv = el('select', { style: 'max-width:160px' }, [
      ['', 'Semua Status'], ['pending', 'Pending'], ['paid', 'Paid'], ['expired', 'Expired'], ['cancelled', 'Cancelled'],
    ].map(([v, l]) => el('option', { value: v, text: l })));
    const invHost = el('div');

    function renderInvoices() {
      A.clearEl(invHost);
      const q = qInv.value.trim().toLowerCase();
      const sf = stInv.value;
      const list = (d.payment_invoices || []).filter((inv) => {
        if ((inv.gateway || 'motazr') !== 'motazr') return false;
        if (sf && inv.status !== sf) return false;
        if (q && !(`${inv.uuid} ${inv.client_ref} ${inv.user_name || ''} ${inv.user_email || ''}`).toLowerCase().includes(q)) return false;
        return true;
      });
      invHost.appendChild(makeTable(['UUID / Client Ref', 'Member', 'Nominal', 'Kode Unik', 'Total Bayar', 'Status', 'Kedaluwarsa', 'Waktu'], list.map((inv) => [
        `${inv.uuid} (${inv.client_ref})`,
        inv.user_name ? `${inv.user_name}` : `User #${inv.user_id}`,
        fmtRp(inv.amount),
        String(inv.unique_code || 0),
        el('strong', { text: fmtRp(inv.total) }),
        statusPill(inv.status === 'paid' ? 'success' : (inv.status === 'pending' ? 'pending' : 'failed')),
        inv.expires_at || '-',
        inv.created_at || '-',
      ])));
    }
    qInv.addEventListener('input', renderInvoices);
    stInv.addEventListener('change', renderInvoices);
    renderInvoices();

    const directInvoicesCount = (d.payment_invoices || []).filter((inv) => (inv.gateway || 'motazr') === 'motazr').length;
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Riwayat Invoice MotaZR Direct (${directInvoicesCount})` }),
        el('div', { class: 'btn-group' }, [qInv, stInv]),
      ]),
      invHost,
    ]));

    // Webhook Logs Table (Direct Payment only)
    const qLog = el('input', { type: 'search', placeholder: 'Cari UUID, event, atau status webhook...', style: 'max-width:250px' });
    const logHost = el('div');
    function renderWebhookLogs() {
      A.clearEl(logHost);
      const q = qLog.value.trim().toLowerCase();
      const list = (d.payment_webhook_logs || []).filter((lg) => (lg.gateway || 'motazr') === 'motazr' && (!q || (`${lg.event_name} ${lg.uuid} ${lg.client_ref} ${lg.process_status}`).toLowerCase().includes(q)));
      logHost.appendChild(makeTable(['Waktu', 'Event', 'UUID / Ref', 'Signature', 'Proses', 'Error'], list.map((lg) => [
        lg.created_at,
        pill(lg.event_name || '-', 'info'),
        `${lg.uuid || '-'} / ${lg.client_ref || '-'}`,
        statusPill(Number(lg.signature_valid) === 1 ? 'ok' : 'error'),
        lg.process_status || '-',
        lg.error_message || '-',
      ])));
    }
    qLog.addEventListener('input', renderWebhookLogs);
    renderWebhookLogs();

    const directLogsCount = (d.payment_webhook_logs || []).filter((lg) => (lg.gateway || 'motazr') === 'motazr').length;
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Log Webhook Direct Payment (${directLogsCount})` }),
        qLog,
      ]),
      logHost,
    ]));
  });

  // 20C. MotaZR Pay (Tagihan WebView) & Disbursement (Cek Merchant & Bayar QRIS dari Saldo)
  registerRenderer('motazr_pay', (ws, d) => {
    const st = d.app_config?.settings || {};
    const baseUrl = (d.system_info?.base_url || 'https://app.septianfr.web.id').replace(/\/$/, '');
    const payCbUrl = st.motazr_pay_callback_url || `${baseUrl}/api/v1/callbacks/motazr-pay`;
    const disbCbUrl = st.motazr_pay_transfer_callback_url || `${baseUrl}/api/v1/callbacks/motazr-pay-transfer`;
    const retUrl = st.motazr_pay_return_url || `${baseUrl}/open/motazr-pay-return`;

    const testOut = el('pre', { class: 'muted', style: 'margin-top:10px;padding:10px 12px;background:var(--bg);border:1px solid var(--border);border-radius:10px;white-space:pre-wrap;font-size:12px' }, 'Siap menguji konektivitas server ke MotaZR Pay & Disbursement.');

    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'payment', settings: formToObj(form) } });
          toast('Konfigurasi MotaZR Pay & QRIS Disbursement disimpan');
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'btn-group', style: 'margin-bottom:10px' }, [
        fieldCheck('Aktifkan MotaZR Pay (Tagihan WebView QRIS / VA / E-Wallet)', 'motazr_pay_enabled', st.motazr_pay_enabled === '1'),
        fieldCheck('Aktifkan Bayar QRIS dari Saldo (MotaZR Pay Disbursement)', 'motazr_pay_qris_enabled', (st.motazr_pay_qris_enabled ?? '1') === '1'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Gateway Pembayaran Utama / Default', 'default_payment_gateway', [
          ['motazr', 'MotaZR Direct Payment (Kode Unik)'],
          ['motazr_pay', 'MotaZR Pay (Tagihan WebView)'],
        ], st.default_payment_gateway || 'motazr'),
        fieldInput('Base URL API MotaZR Pay (HTTPS Resmi)', 'motazr_pay_api_base', st.motazr_pay_api_base || 'https://app.motazr.com/api/motazr-pay'),
        fieldSelect('Mode Detail Pembayaran di APK', 'motazr_pay_detail_mode', [
          ['native', 'Native UI iPhone Style (Disarankan)'],
          ['custom_template', 'Template Kustom 23A (HTML/Shortcode)'],
        ], st.motazr_pay_detail_mode || 'native'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput(
          st.has_motazr_pay_api_key === '1'
            ? 'API Key MotaZR Pay Tagihan (Tersimpan — kosongkan jika tetap)'
            : 'API Key MotaZR Pay Tagihan (Server Only)',
          'motazr_pay_api_key',
          '',
          'password',
          { placeholder: st.has_motazr_pay_api_key === '1' ? 'Tersimpan aman di server' : 'Tempel API Key Tagihan MotaZR Pay...' }
        ),
        fieldInput(
          st.has_motazr_pay_disbursement_key === '1'
            ? 'API Key Disbursement QRIS (Tersimpan — kosongkan jika tetap)'
            : 'API Key Disbursement QRIS Saldo (Terpisah)',
          'motazr_pay_disbursement_api_key',
          '',
          'password',
          { placeholder: st.has_motazr_pay_disbursement_key === '1' ? 'Tersimpan aman di server' : 'Tempel API Key Disbursement QRIS...' }
        ),
        fieldInput(
          st.has_motazr_pay_webhook_secret === '1'
            ? 'Webhook Secret MotaZR Pay (Tersimpan — kosongkan jika tetap)'
            : 'Webhook Secret MotaZR Pay (Opsional)',
          'motazr_pay_webhook_secret',
          '',
          'password',
          { placeholder: st.has_motazr_pay_webhook_secret === '1' ? 'Tersimpan aman di server' : 'Kosongkan jika sama dengan API Key' }
        ),
      ]),
      el('div', { class: 'btn-group', style: 'margin-bottom:10px' }, [
        fieldCheck('Hapus API Key Tagihan', 'clear_motazr_pay_api_key', false),
        fieldCheck('Hapus API Key Disbursement', 'clear_motazr_pay_disbursement_api_key', false),
        fieldCheck('Hapus Webhook Secret', 'clear_motazr_pay_webhook_secret', false),
      ]),
      el('div', { class: 'form-row-3' }, [
        el('div', { class: 'field' }, [
          el('label', { text: 'Callback URL Tagihan (MotaZR Pay)' }),
          el('div', { class: 'btn-group' }, [
            el('input', { type: 'text', name: 'motazr_pay_callback_url', value: payCbUrl, readonly: 'readonly' }),
            el('button', { type: 'button', class: 'btn btn-outline btn-sm', text: 'Salin', onClick: () => { navigator.clipboard?.writeText(payCbUrl); toast('Callback URL Tagihan disalin'); } }),
          ]),
        ]),
        el('div', { class: 'field' }, [
          el('label', { text: 'Callback URL Transfer / QRIS Disbursement' }),
          el('div', { class: 'btn-group' }, [
            el('input', { type: 'text', name: 'motazr_pay_transfer_callback_url', value: disbCbUrl, readonly: 'readonly' }),
            el('button', { type: 'button', class: 'btn btn-outline btn-sm', text: 'Salin', onClick: () => { navigator.clipboard?.writeText(disbCbUrl); toast('Callback URL Disbursement disalin'); } }),
          ]),
        ]),
        el('div', { class: 'field' }, [
          el('label', { text: 'Return URL Selesai WebView' }),
          el('div', { class: 'btn-group' }, [
            el('input', { type: 'text', name: 'motazr_pay_return_url', value: retUrl, readonly: 'readonly' }),
            el('button', { type: 'button', class: 'btn btn-outline btn-sm', text: 'Salin', onClick: () => { navigator.clipboard?.writeText(retUrl); toast('Return URL disalin'); } }),
          ]),
        ]),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Metode Diizinkan (all atau qris,va,ewallet)', 'motazr_pay_allowed_methods', st.motazr_pay_allowed_methods || 'all'),
        fieldInput('Channel Diizinkan (opsional, pisah koma)', 'motazr_pay_allowed_channels', st.motazr_pay_allowed_channels || '', 'text', { placeholder: 'QRIS,BCAVA,DANA,OVO' }),
        fieldInput('ID Template Detail Kustom (23A)', 'motazr_pay_custom_template_id', st.motazr_pay_custom_template_id || 'motazr_pay_detail'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Minimal Tagihan Top Up (Rp)', 'motazr_pay_min_amount', st.motazr_pay_min_amount || '10000', 'number', { min: '1000', required: true }),
        fieldInput('Maksimal Tagihan Top Up (Rp)', 'motazr_pay_max_amount', st.motazr_pay_max_amount || '5000000', 'number', { min: '1000', required: true }),
        fieldInput('Expiry Tagihan (Menit)', 'motazr_pay_expiry_minutes', st.motazr_pay_expiry_minutes || '60', 'number', { min: '5', max: '1440', required: true }),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Minimal Bayar QRIS Saldo (Rp)', 'motazr_pay_qris_min_amount', st.motazr_pay_qris_min_amount || '1000', 'number', { min: '1000', required: true }),
        fieldInput('Maksimal per Transaksi QRIS (Rp)', 'motazr_pay_qris_max_amount', st.motazr_pay_qris_max_amount || '2000000', 'number', { min: '1000', required: true }),
        fieldInput('Limit Harian QRIS per Member (Rp)', 'motazr_pay_qris_daily_limit', st.motazr_pay_qris_daily_limit || '5000000', 'number', { min: '1000', required: true }),
      ]),
      fieldInput(
        'IP / CIDR Webhook MotaZR Pay yang Diizinkan (Opsional — 1 IP atau CIDR per baris)',
        'motazr_pay_allowed_ips',
        st.motazr_pay_allowed_ips || '',
        'textarea',
        { placeholder: "Kosongkan = terima semua IP ber-signature HMAC valid.\nContoh:\n103.150.xxx.0/24", style: 'min-height:76px;font-family:monospace' }
      ),
      el('div', { class: 'btn-group' }, [
        el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Konfigurasi MotaZR Pay' }),
        el('button', {
          type: 'button', class: 'btn btn-ok', text: 'Tes Koneksi Tagihan',
          onClick: async () => {
            testOut.textContent = 'Menguji koneksi server PHP -> MotaZR Pay Tagihan...';
            try {
              const r = await api('/admin/motazr-pay/test', { method: 'POST' });
              testOut.textContent = `[TAGIHAN HTTP ${r.data?.http_code ?? '-'}] ${r.message}`;
              toast(r.message);
            } catch (e) {
              testOut.textContent = '[TAGIHAN ERROR] ' + e.message;
              toast(e.message, 'err');
            }
          },
        }),
        el('button', {
          type: 'button', class: 'btn btn-accent', text: 'Tes Koneksi Disbursement QRIS',
          onClick: async () => {
            testOut.textContent = 'Menguji koneksi server PHP -> MotaZR Pay Disbursement...';
            try {
              const r = await api('/admin/motazr-pay/test-disbursement', { method: 'POST' });
              testOut.textContent = `[DISBURSEMENT HTTP ${r.data?.http_code ?? '-'}] ${r.message}`;
              toast(r.message);
            } catch (e) {
              testOut.textContent = '[DISBURSEMENT ERROR] ' + e.message;
              toast(e.message, 'err');
            }
          },
        }),
        el('button', {
          type: 'button', class: 'btn btn-outline', text: 'Periksa Kelengkapan Konfigurasi',
          onClick: async () => {
            testOut.textContent = 'Memeriksa tabel, kolom, kunci API & kelengkapan endpoint...';
            try {
              const r = await api('/admin/motazr-pay/config-check');
              const checks = (r.data?.checks || []).map((c) => `${c.ok ? '[OK]' : '[BELUM]'} ${c.label}`).join('\n');
              testOut.textContent = `${r.message}\n${checks}`;
              toast(r.message);
            } catch (e) {
              testOut.textContent = '[CHECK ERROR] ' + e.message;
              toast(e.message, 'err');
            }
          },
        }),
      ]),
      testOut,
    ]);

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Pengaturan MotaZR Pay (Tagihan WebView) & Disbursement QRIS Saldo' }),
        el('div', { class: 'btn-group' }, [
          pill(st.motazr_pay_enabled === '1' ? 'MotaZR Pay Aktif' : 'Pay Nonaktif', st.motazr_pay_enabled === '1' ? 'ok' : 'warn'),
          pill(st.has_motazr_pay_api_key === '1' ? 'Key Tagihan OK' : 'Key Tagihan Kosong', st.has_motazr_pay_api_key === '1' ? 'ok' : 'err'),
          pill(st.has_motazr_pay_disbursement_key === '1' ? 'Key QRIS OK' : 'Key QRIS Kosong', st.has_motazr_pay_disbursement_key === '1' ? 'ok' : 'warn'),
        ]),
      ]),
      form,
    ]));

    // MotaZR Pay Invoices Table
    const payInvoices = (d.payment_invoices || []).filter((inv) => inv.gateway === 'motazr_pay');
    const qPay = el('input', { type: 'search', placeholder: 'Cari UUID, client_ref, atau member...', style: 'max-width:250px' });
    const payHost = el('div');
    function renderPayInvoices() {
      A.clearEl(payHost);
      const q = qPay.value.trim().toLowerCase();
      const rows = payInvoices.filter((inv) => !q || (`${inv.uuid} ${inv.client_ref} ${inv.user_name || ''} ${inv.payment_method || ''} ${inv.payment_channel || ''}`).toLowerCase().includes(q));
      payHost.appendChild(makeTable(['UUID / Client Ref', 'Member', 'Metode / Channel', 'Nominal', 'Biaya Gateway', 'Total', 'Status', 'Waktu'], rows.map((inv) => [
        `${inv.uuid} (${inv.client_ref})`,
        inv.user_name || `User #${inv.user_id}`,
        `${inv.payment_method || '-'} / ${inv.payment_channel || '-'}`,
        fmtRp(inv.amount),
        fmtRp(inv.gateway_fee || 0),
        el('strong', { text: fmtRp(inv.total) }),
        statusPill(inv.status === 'paid' ? 'success' : (inv.status === 'pending' ? 'pending' : 'failed')),
        inv.created_at || '-',
      ])));
    }
    qPay.addEventListener('input', renderPayInvoices);
    renderPayInvoices();
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Riwayat Tagihan MotaZR Pay WebView (${payInvoices.length})` }),
        qPay,
      ]),
      payHost,
    ]));

    // QRIS Disbursement History Table
    const disbList = d.qris_disbursements || [];
    const qDisb = el('input', { type: 'search', placeholder: 'Cari client_ref, merchant, NMID, atau RRN...', style: 'max-width:260px' });
    const disbHost = el('div');
    function renderDisbursements() {
      A.clearEl(disbHost);
      const q = qDisb.value.trim().toLowerCase();
      const rows = disbList.filter((qd) => !q || (`${qd.client_ref} ${qd.uuid || ''} ${qd.merchant_name || ''} ${qd.merchant_nmid || ''} ${qd.rrn || ''} ${qd.user_name || ''}`).toLowerCase().includes(q));
      disbHost.appendChild(makeTable(['Client Ref', 'Member', 'Merchant QRIS', 'Nominal', 'Biaya', 'Total Saldo', 'RRN / Ref', 'Status', 'Waktu'], rows.map((qd) => [
        `${qd.client_ref}${qd.uuid ? ' (' + qd.uuid + ')' : ''}`,
        qd.user_name || `User #${qd.user_id}`,
        `${qd.merchant_name || '-'} (${qd.merchant_city || '-'})`,
        fmtRp(qd.amount),
        fmtRp(qd.fee || 0),
        el('strong', { text: fmtRp(qd.total_deducted || 0) }),
        qd.rrn || qd.reference_number || '-',
        statusPill(qd.status === 'success' ? 'success' : (qd.status === 'processing' ? 'pending' : 'failed')),
        qd.created_at || '-',
      ])));
    }
    qDisb.addEventListener('input', renderDisbursements);
    renderDisbursements();
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Riwayat Pembayaran QRIS dari Saldo (${disbList.length})` }),
        qDisb,
      ]),
      disbHost,
    ]));

    // MotaZR Pay & Transfer Webhook Logs
    const payLogs = (d.payment_webhook_logs || []).filter((lg) => lg.gateway === 'motazr_pay' || lg.gateway === 'motazr_pay_transfer');
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Log Webhook MotaZR Pay & Disbursement (${payLogs.length})` })]),
      makeTable(['Waktu', 'Gateway', 'Event', 'UUID / Ref', 'Signature', 'Proses', 'Error'], payLogs.map((lg) => [
        lg.created_at,
        pill(lg.gateway, 'info'),
        lg.event_name || '-',
        `${lg.uuid || '-'} / ${lg.client_ref || '-'}`,
        statusPill(Number(lg.signature_valid) === 1 ? 'ok' : 'error'),
        lg.process_status || '-',
        lg.error_message || '-',
      ])),
    ]));
  });
})();
