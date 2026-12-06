/* Skyzz Pedia Admin Panel - Modules 19-33: Custom Pages + Rollback, Custom Nav, Theme, App/API/Firebase/Login/Security/Privacy Settings, Announcements, Notifications, Account Deletion, Admins & Logs */
'use strict';

(() => {
  const A = window.SkyzzAdmin;
  const { el, clearEl, pill, statusPill, toast, api, registerRenderer, fieldInput, fieldSelect, fieldCheck, formToObj, makeTable, refreshData } = A;

  // 19. Custom Pages (1-Form Unified HTML/CSS/JS/Shortcode Editor + Version Rollback)
  registerRenderer('custom_pages', (ws, d) => {
    const pages = d.custom_pages || [];
    const cur = A.state.editPage || pages[0] || {};

    const codeArea = el('textarea', { name: 'unified_code', class: 'code', required: true });
    codeArea.value = cur.unified_code || '';

    const versionBox = el('div', { class: 'btn-group', style: 'margin-top:8px' });
    async function loadVersions(pid) {
      clearEl(versionBox);
      if (!pid) return;
      try {
        const r = await api('/admin/pages/' + encodeURIComponent(pid) + '/versions');
        (r.data.versions || []).slice(0, 6).forEach((v) => {
          versionBox.appendChild(el('button', {
            type: 'button', class: 'btn btn-outline btn-sm', text: `Rollback v${v.version}`,
            onClick: async () => {
              if (!confirm(`Kembalikan halaman ${pid} ke versi ${v.version}?`)) return;
              try { await api(`/admin/pages/${encodeURIComponent(pid)}/rollback`, { method: 'POST', json: { version: v.version } }); toast(`Rollback v${v.version} berhasil`); await refreshData(); } catch (e) { toast(e.message, 'err'); }
            },
          }));
        });
      } catch (_) {}
    }

    const chipBar = el('div', { class: 'chip-bar' });
    Object.values(d.shortcodes || {}).flat().forEach((sc) => {
      chipBar.appendChild(el('button', {
        type: 'button', class: 'chip', text: sc,
        onClick: () => {
          const s = codeArea.selectionStart || 0;
          const e = codeArea.selectionEnd || 0;
          codeArea.value = codeArea.value.slice(0, s) + sc + codeArea.value.slice(e);
          codeArea.focus();
        },
      }));
    });

    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          const obj = formToObj(form);
          await api('/admin/pages/save', { method: 'POST', json: obj });
          toast('Halaman kustom dipublikasikan & Cache-ID diperbarui');
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row-3' }, [
        fieldInput('ID Halaman (contoh: beranda, promo)', 'page_id', cur.page_id || '', 'text', { required: true }),
        fieldInput('Nama Halaman', 'name', cur.name || '', 'text', { required: true }),
        fieldInput('Tipe Halaman', 'page_type', cur.page_type || 'unified_code'),
      ]),
      el('div', { class: 'btn-group' }, [
        fieldCheck('Wajib Login Member', 'requires_login', Boolean(Number(cur.requires_login || 0))),
        fieldCheck('Aktifkan Cache', 'cache_enabled', cur.cache_enabled === undefined ? true : Boolean(Number(cur.cache_enabled))),
        fieldCheck('Halaman Aktif', 'enabled', cur.enabled === undefined ? true : Boolean(Number(cur.enabled))),
      ]),
      el('div', { class: 'field' }, [
        el('label', { text: 'Klik Shortcode untuk menyisipkan ke editor:' }),
        chipBar,
      ]),
      el('div', { class: 'field' }, [
        el('label', { text: 'Kode Halaman Terpadu (HTML + CSS + JavaScript + Shortcode dalam 1 Form)' }),
        codeArea,
      ]),
      el('div', { class: 'btn-group' }, [
        el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan & Publikasikan ke APK' }),
        el('button', {
          type: 'button', class: 'btn btn-ok', text: 'Preview Langsung',
          onClick: () => {
            previewFrame.classList.remove('hidden');
            previewFrame.srcdoc = codeArea.value;
          },
        }),
        el('button', { type: 'button', class: 'btn btn-outline', text: 'Buat Halaman Baru', onClick: () => { A.state.editPage = { page_id: '', name: '', unified_code: '<style>\nbody{font-family:system-ui;padding:16px}\n</style>\n<h2>Halaman Baru {{nama_aplikasi}}</h2>' }; A.selectMenu('custom_pages'); } }),
        cur.page_id ? el('a', { class: 'btn btn-accent', href: '/kustom/' + encodeURIComponent(cur.page_id), target: '_blank', rel: 'noopener', text: 'Buka /kustom/' + cur.page_id }) : null,
      ]),
      versionBox,
    ]);

    const previewFrame = el('iframe', {
      sandbox: 'allow-scripts',
      class: 'hidden',
      style: 'width:100%;max-width:410px;height:520px;border:2px solid var(--border);border-radius:20px;margin-top:14px;background:#fff;display:block',
    });

    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Editor Custom Page (1-Form Unified Engine)' })]), form, previewFrame]));
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Daftar Halaman Kustom (${pages.length})` })]),
      makeTable(['Page ID', 'Nama', 'Versi', 'Login', 'Status', 'Aksi'], pages.map((pg) => [
        pg.page_id, pg.name, 'v' + pg.version, pg.requires_login ? 'Ya' : 'Tidak', statusPill(pg.enabled ? 'active' : 'inactive'),
        el('div', { class: 'btn-group' }, [
          el('button', { class: 'btn btn-outline btn-sm', text: 'Edit', onClick: () => { A.state.editPage = pg; A.selectMenu('custom_pages'); } }),
          el('button', { class: 'btn btn-danger btn-sm', text: 'Hapus', onClick: async () => { if (!confirm('Hapus halaman ' + pg.page_id + '?')) return; try { await api('/admin/pages/' + pg.id, { method: 'DELETE' }); A.state.editPage = null; toast('Halaman dihapus'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
        ]),
      ])),
    ]));
    if (cur.page_id) loadVersions(cur.page_id);
  });

  // 20. Custom Navigation (Bottom Bar + Floating Circle Center Button, ZERO Deeplinks)
  registerRenderer('custom_nav', (ws, d) => {
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/navigation/save', { method: 'POST', json: formToObj(form) }); toast('Navigasi diperbarui & disinkronkan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('input', { type: 'hidden', name: 'id', value: '' }),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Key Navigasi', 'nav_key', '', 'text', { required: true }),
        fieldInput('Label Tab', 'label', '', 'text', { required: true }),
        fieldInput('Urutan', 'sort_order', '1', 'number'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Icon Font Awesome (mis. fa-house, fa-qrcode)', 'icon_name', 'fa-house'),
        fieldInput('URL Icon Kustom (opsional)', 'icon_url', ''),
        fieldSelect('Tipe Tujuan', 'page_type', [['custom_page', 'Custom Page Internal'], ['url', 'URL Web HTTPS']], 'custom_page'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Target (ID Halaman / URL)', 'target', 'beranda', 'text', { required: true }),
        fieldSelect('Posisi', 'position', [['normal', 'Normal'], ['center', 'Tengah Menonjol']], 'normal'),
        fieldSelect('Bentuk Tombol', 'shape', [['default', 'Standar'], ['circle_elevated', 'Bulat Menonjol (QRIS)']], 'default'),
      ]),
      el('div', { class: 'form-row' }, [
        fieldInput('Warna Aktif', 'active_color', '#1B8EF2', 'color'),
        fieldInput('Warna Nonaktif', 'inactive_color', '#7A869A', 'color'),
      ]),
      el('div', { class: 'btn-group' }, [
        fieldCheck('Wajib Login', 'requires_login', false),
        fieldCheck('Aktif', 'enabled', true),
      ]),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Item Navigasi' }),
    ]);

    const activeNavs = (d.custom_navigation || []).filter((n) => Number(n.enabled) === 1);
    const navPreview = el('div', {
      style: 'max-width:420px;margin:10px auto 0;background:var(--card);border:1px solid var(--border);border-radius:18px;padding:10px 8px;display:flex;justify-content:space-around;align-items:center;box-shadow:0 8px 24px rgba(0,0,0,.08)',
    }, activeNavs.map((n) => {
      const isCenter = n.position === 'center' || n.shape === 'circle_elevated';
      return el('div', { style: 'text-align:center;flex:1' }, [
        isCenter
          ? el('div', {
              style: `width:48px;height:48px;border-radius:50%;margin:-22px auto 4px;background:linear-gradient(135deg,${n.active_color || '#1B8EF2'},#FF6B00);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:12px;box-shadow:0 6px 14px rgba(27,142,242,.35)`,
              text: 'QR',
            })
          : el('div', { style: `font-size:11px;font-weight:700;color:${n.active_color || '#1B8EF2'}`, text: '●' }),
        el('div', { style: 'font-size:11px;font-weight:600', text: n.label }),
      ]);
    }));

    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Preview Live Bottom Navigation APK' })]), navPreview]));
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Atur Bottom Navigation Bar Aplikasi' })]), form]));
    ws.appendChild(el('div', { class: 'card' }, [
      makeTable(['Urutan', 'Key', 'Label', 'Icon', 'Posisi / Bentuk', 'Target', 'Status', 'Aksi'], (d.custom_navigation || []).map((n) => [
        n.sort_order, n.nav_key, n.label, n.icon_name, `${n.position} / ${n.shape}`, `${n.page_type}: ${n.target}`, statusPill(n.enabled ? 'active' : 'inactive'),
        el('div', { class: 'btn-group' }, [
          el('button', {
            class: 'btn btn-outline btn-sm', text: 'Edit',
            onClick: () => {
              form.elements.id.value = n.id; form.elements.nav_key.value = n.nav_key; form.elements.label.value = n.label;
              form.elements.sort_order.value = n.sort_order; form.elements.icon_name.value = n.icon_name; form.elements.icon_url.value = n.icon_url || '';
              form.elements.page_type.value = n.page_type; form.elements.target.value = n.target; form.elements.position.value = n.position;
              form.elements.shape.value = n.shape; form.elements.active_color.value = n.active_color; form.elements.inactive_color.value = n.inactive_color;
              form.elements.requires_login.checked = Boolean(Number(n.requires_login)); form.elements.enabled.checked = Boolean(Number(n.enabled));
            },
          }),
          el('button', { class: 'btn btn-danger btn-sm', text: 'Hapus', onClick: async () => { if (!confirm('Hapus navigasi ' + n.label + '?')) return; try { await api('/admin/navigation/' + n.id, { method: 'DELETE' }); toast('Navigasi dihapus'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
        ]),
      ])),
    ]));
  });

  // 21. Custom Theme
  registerRenderer('custom_theme', (ws, d) => {
    const ac = d.app_config || {};
    const st = ac.settings || {};
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        const o = formToObj(form);
        try {
          await api('/admin/settings/save', {
            method: 'POST',
            json: {
              setting_group: 'theme',
              app_config: { theme_primary: o.theme_primary, theme_dark: o.theme_dark, theme_light: o.theme_light, theme_accent: o.theme_accent, logo_url: o.logo_url, icon_url: o.icon_url },
              settings: { theme_mode: o.theme_mode },
            },
          });
          toast('Tema aplikasi disimpan & Cache-ID diperbarui');
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row' }, [
        fieldInput('Warna Utama (Primary)', 'theme_primary', ac.theme_primary || '#1B8EF2', 'color'),
        fieldInput('Warna Gelap (Dark)', 'theme_dark', ac.theme_dark || '#0B4D8C', 'color'),
        fieldInput('Warna Terang (Light)', 'theme_light', ac.theme_light || '#E8F4FE', 'color'),
        fieldInput('Warna Aksen (Accent)', 'theme_accent', ac.theme_accent || '#FF6B00', 'color'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Mode Gelap / Terang Default', 'theme_mode', [['system', 'Ikuti Sistem Perangkat (Disarankan)'], ['light', 'Selalu Terang'], ['dark', 'Selalu Gelap']], st.theme_mode || 'system'),
        fieldInput('URL Logo Aplikasi', 'logo_url', ac.logo_url || '/assets/img/logo.png'),
        fieldInput('URL Icon Aplikasi', 'icon_url', ac.icon_url || '/assets/img/logo.png'),
      ]),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Tema Dinamis' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Pengaturan Tema Visual Aplikasi' })]), form]));
  });

  // 22. Pengaturan Aplikasi & Version Control
  registerRenderer('pengaturan_app', (ws, d) => {
    const ac = d.app_config || {};
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/settings/save', { method: 'POST', json: { app_config: formToObj(form) } }); toast('Pengaturan aplikasi disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row-3' }, [
        fieldInput('Nama Aplikasi', 'app_name', ac.app_name || 'Skyzz Pedia'),
        fieldInput('Nama Toko', 'store_name', ac.store_name || 'Skyzz Pedia'),
        fieldInput('URL Website Utama', 'website_url', ac.website_url || 'https://app.septianfr.web.id'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('WhatsApp Admin (628...)', 'admin_whatsapp', ac.admin_whatsapp || ''),
        fieldInput('Email Support', 'admin_email', ac.admin_email || ''),
        fieldInput('Versi Tampilan', 'app_version', ac.app_version || 'v1.0.0.0'),
      ]),
      fieldCheck('Aktifkan Maintenance Mode (Hentikan Akses Member Sementara)', 'maintenance_mode', Boolean(Number(ac.maintenance_mode || 0))),
      fieldInput('Pesan Maintenance Mode', 'maintenance_message', ac.maintenance_message || '', 'textarea'),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Pengaturan Aplikasi' }),
    ]);

    const verForm = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        const o = formToObj(verForm);
        o.version_code = Number(o.version_code);
        o.min_version_code = Number(o.min_version_code);
        o.changelog = String(o.changelog || '').split('\n').filter(Boolean);
        try { await api('/admin/versions/save', { method: 'POST', json: o }); toast('Versi baru diterbitkan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row-3' }, [
        fieldInput('Version Name (mis. v1.0.1.0)', 'version_name', 'v1.0.0.0'),
        fieldInput('Version Code', 'version_code', '1', 'number'),
        fieldInput('Minimum Version Code (Force Update)', 'min_version_code', '1', 'number'),
      ]),
      el('div', { class: 'form-row' }, [
        fieldInput('URL Download APK', 'download_url', ac.website_url || ''),
        fieldInput('URL Google Play Store', 'play_store_url', 'https://play.google.com/store/apps/details?id=com.skyzzpediapay.app.id'),
      ]),
      fieldInput('Pesan Pembaruan', 'message', 'Pembaruan performa dan fitur Skyzz Pedia tersedia.'),
      fieldInput('Changelog (1 baris per poin)', 'changelog', 'Perbaikan stabilitas\nPeningkatan kecepatan transaksi', 'textarea'),
      fieldCheck('Wajibkan Force Update', 'force_update', false),
      el('button', { type: 'submit', class: 'btn btn-accent', text: 'Terbitkan Rilis Versi' }),
    ]);

    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Identitas Aplikasi & Maintenance Mode' })]), form]));
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'App Version Control & Force Update' })]), verForm]));
  });

  // 23. Pengaturan API
  registerRenderer('pengaturan_api', (ws, d) => {
    const st = d.app_config?.settings || {};
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'api', settings: formToObj(form) } }); toast('Pengaturan API & Cache disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row-3' }, [
        fieldInput('Halaman Utama Default (page_id)', 'home_page_id', st.home_page_id || 'beranda'),
        fieldInput('Nama Poin Reward', 'point_name', st.point_name || 'Skyzz Coin'),
        fieldInput('Nilai Tukar 1 Poin ke Rp', 'point_to_idr_rate', st.point_to_idr_rate || '10', 'number'),
      ]),
      el('div', { class: 'form-row' }, [
        fieldInput('Bonus Poin Referral', 'referral_bonus_points', st.referral_bonus_points || '25', 'number'),
        fieldInput('Jam Operasional Toko', 'store_open_hours', st.store_open_hours || '00:00 - 23:59 WIB'),
      ]),
      fieldCheck('Aktifkan Optimasi Cache-ID Server (tetap wajib online)', 'cache_enabled', (st.cache_enabled ?? '1') === '1'),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Pengaturan API & Bump Cache-ID' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Pengaturan REST API, Cache & Operasional' })]), form]));
  });

  // 24. Firebase
  registerRenderer('firebase', (ws, d) => {
    const st = d.app_config?.settings || {};
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'firebase', settings: formToObj(form) } }); toast('Konfigurasi Firebase disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      fieldCheck('Aktifkan Firebase Cloud Messaging (FCM HTTP v1)', 'firebase_enabled', st.firebase_enabled === '1'),
      fieldInput('Firebase Project ID', 'fcm_project_id', st.fcm_project_id || ''),
      fieldInput('Service Account JSON (Firebase Console -> Project Settings -> Service Accounts)', 'fcm_service_account_json', st.fcm_service_account_json || '', 'textarea', { class: 'code' }),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Konfigurasi Firebase' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Integrasi Firebase Cloud Messaging HTTP v1' })]), form]));
  });

  // 25. Pengumuman
  registerRenderer('pengumuman', (ws, d) => {
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/announcements/save', { method: 'POST', json: formToObj(form) }); toast('Pengumuman disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('input', { type: 'hidden', name: 'id', value: '' }),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Judul Pengumuman', 'title', '', 'text', { required: true }),
        fieldInput('Badge (INFO/PROMO/PENTING)', 'badge', 'INFO'),
        fieldInput('Target Page ID', 'target_page_id', 'beranda'),
      ]),
      fieldInput('Isi Pengumuman', 'body', '', 'textarea', { required: true }),
      fieldCheck('Tampilkan di Aplikasi', 'is_active', true),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Publikasikan Pengumuman' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Buat Pengumuman Aplikasi' })]), form]));
    ws.appendChild(el('div', { class: 'card' }, [
      makeTable(['Badge', 'Judul', 'Isi', 'Target', 'Status', 'Aksi'], (d.announcements || []).map((a) => [
        pill(a.badge, 'info'), a.title, a.body, a.target_page_id, statusPill(a.is_active ? 'active' : 'inactive'),
        el('button', { class: 'btn btn-danger btn-sm', text: 'Hapus', onClick: async () => { try { await api('/admin/announcements/' + a.id, { method: 'DELETE' }); toast('Pengumuman dihapus'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
      ])),
    ]));
  });

  // 26. Notifikasi
  registerRenderer('notifikasi', (ws, d) => {
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { const r = await api('/admin/notifications/send', { method: 'POST', json: formToObj(form) }); toast(r.message); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Target Penerima', 'target_type', [['all', 'Semua Pengguna'], ['user', 'User Tertentu (ID)'], ['membership', 'Tier Membership (ID)']], 'all'),
        fieldInput('Target ID (jika bukan Semua)', 'target_id', '', 'number'),
        fieldSelect('Channel', 'channel_id', [['transactions', 'Transaksi'], ['promos', 'Promo & Info'], ['system', 'Sistem']], 'promos'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Judul Notifikasi', 'title', '', 'text', { required: true }),
        fieldInput('Target Halaman Internal (page_id)', 'target_page_id', 'beranda'),
        fieldSelect('Prioritas', 'importance', [['high', 'High'], ['default', 'Default'], ['low', 'Low']], 'high'),
      ]),
      fieldInput('Isi Pesan', 'body', '', 'textarea', { required: true }),
      fieldInput('URL Gambar Banner (opsional)', 'image_url', ''),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Kirim Push Notification & In-App' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Kirim Notifikasi Push & In-App' })]), form]));
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: 'Riwayat Notifikasi Terkirim' })]),
      makeTable(['Target', 'Judul', 'Pesan', 'Halaman Tujuan', 'Status FCM', 'Waktu'], (d.notifications || []).map((n) => [
        `${n.target_type} ${n.target_id || ''}`, n.title, n.body, n.target_page_id, statusPill(n.fcm_status), n.created_at,
      ])),
    ]));
  });

  // 27. Login & Guest
  registerRenderer('login_guest', (ws, d) => {
    const st = d.app_config?.settings || {};
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'auth', settings: formToObj(form) } }); toast('Pengaturan Login & Guest disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      fieldCheck('Izinkan Mode Tamu (Guest Mode)', 'guest_mode_enabled', (st.guest_mode_enabled ?? '1') === '1'),
      fieldCheck('Izinkan Checkout Tamu (Non-Saldo: QRIS / Transfer)', 'guest_checkout_enabled', (st.guest_checkout_enabled ?? '1') === '1'),
      fieldCheck('Moderasi Pendaftaran Baru (Admin harus menyetujui akun baru)', 'registration_moderation', st.registration_moderation === '1'),
      fieldCheck('Aktifkan Login dengan Google', 'google_login_enabled', (st.google_login_enabled ?? '1') === '1'),
      fieldInput('Google OAuth Web Client ID (untuk verifikasi audience ID Token)', 'google_web_client_id', st.google_web_client_id || ''),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Pengaturan Autentikasi' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Pengaturan Login, Registrasi & Guest Mode' })]), form]));
  });

  // 28. Keamanan
  registerRenderer('keamanan', (ws, d) => {
    const st = d.app_config?.settings || {};
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'security', settings: formToObj(form) } }); toast('Pengaturan keamanan disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      fieldCheck('Aktifkan Fitur PIN Kunci Aplikasi', 'pin_app_enabled', (st.pin_app_enabled ?? '1') === '1'),
      fieldCheck('Aktifkan Fitur PIN Transaksi Saldo', 'pin_trx_enabled', (st.pin_trx_enabled ?? '1') === '1'),
      fieldCheck('Aktifkan Kunci Biometrik (Sidik Jari / Face Unlock)', 'biometric_enabled', (st.biometric_enabled ?? '1') === '1'),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Kebijakan Keamanan' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Keamanan Aplikasi & Transaksi' })]), form]));
  });

  // 29. Privacy Policy & Terms
  registerRenderer('privacy_policy', (ws, d) => {
    const ac = d.app_config || {};
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/settings/save', { method: 'POST', json: { app_config: formToObj(form) } }); toast('URL Kebijakan Privasi & Layanan disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      fieldInput('URL Privacy Policy (Google Play)', 'privacy_policy_url', ac.privacy_policy_url || ''),
      fieldInput('URL Kebijakan Layanan (Terms)', 'terms_url', ac.terms_url || ''),
      fieldInput('URL Web Penghapusan Akun (Google Play)', 'account_deletion_url', ac.account_deletion_url || ''),
      el('div', { class: 'btn-group' }, [
        el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan URL Legal' }),
        el('a', { class: 'btn btn-outline', href: '/privacy-policy', target: '_blank', rel: 'noopener', text: 'Buka /privacy-policy' }),
        el('a', { class: 'btn btn-outline', href: '/kebijakan-layanan', target: '_blank', rel: 'noopener', text: 'Buka /kebijakan-layanan' }),
        el('a', { class: 'btn btn-outline', href: '/akun/account-deletion', target: '_blank', rel: 'noopener', text: 'Buka /akun/account-deletion' }),
      ]),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Kebijakan Privasi, Layanan & Kepatuhan Google Play' })]), form]));
  });

  // 30. Penghapusan Akun
  registerRenderer('hapus_akun', (ws, d) => {
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Permintaan Penghapusan Akun (${(d.account_deletions || []).length})` })]),
      makeTable(['ID', 'Email', 'Alasan', 'Status', 'Diajukan', 'Aksi'], (d.account_deletions || []).map((r) => [
        r.id, r.email, r.reason || '-', statusPill(r.status), r.requested_at,
        r.status === 'pending' ? el('div', { class: 'btn-group' }, [
          el('button', { class: 'btn btn-danger btn-sm', text: 'Selesaikan Hapus Akun', onClick: async () => { if (!confirm('Nonaktifkan & hapus akun ' + r.email + '?')) return; try { await api(`/admin/account-deletions/${r.id}/process`, { method: 'POST', json: { status: 'completed' } }); toast('Akun telah dihapus & sesi dicabut'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
          el('button', { class: 'btn btn-outline btn-sm', text: 'Tolak', onClick: async () => { try { await api(`/admin/account-deletions/${r.id}/process`, { method: 'POST', json: { status: 'rejected' } }); toast('Permintaan ditolak'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
        ]) : pill('Diproses', 'info'),
      ])),
    ]));
  });

  // 31. Admin & Hak Akses
  registerRenderer('admin_rbac', (ws, d) => {
    const roles = (d.admin_roles || []).map((r) => [r.id, `${r.display_name} (${r.role_key})`]);
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/admins/save', { method: 'POST', json: formToObj(form) }); toast('Akun admin disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('input', { type: 'hidden', name: 'id', value: '' }),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Username', 'username', '', 'text', { required: true }),
        fieldInput('Email', 'email', '', 'email', { required: true }),
        fieldInput('Nama Lengkap', 'full_name', '', 'text', { required: true }),
      ]),
      el('div', { class: 'form-row' }, [
        fieldSelect('Hak Akses (Role)', 'role_id', roles, 2),
        fieldInput('Password (min 8 karakter untuk baru)', 'password', '', 'password'),
      ]),
      fieldCheck('Admin Aktif', 'is_active', true),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Akun Admin' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Kelola Administrator & Hak Akses (Super Admin)' })]), form]));
    ws.appendChild(el('div', { class: 'card' }, [
      makeTable(['Username', 'Nama', 'Email', 'Role', 'Status', 'Login Terakhir', 'Aksi'], (d.admins || []).map((ad) => [
        ad.username, ad.full_name, ad.email, pill(ad.role_name, 'info'), statusPill(ad.is_active ? 'active' : 'inactive'), ad.last_login_at || '-',
        el('button', { class: 'btn btn-danger btn-sm', text: 'Hapus', onClick: async () => { if (!confirm('Hapus admin ' + ad.username + '?')) return; try { await api('/admin/admins/' + ad.id, { method: 'DELETE' }); toast('Admin dihapus'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
      ])),
    ]));
  });

  // 32. Log Aktivitas (Admin + API + Cron)
  registerRenderer('log_aktivitas', (ws, d) => {
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: 'Log Audit Admin' })]),
      makeTable(['Waktu', 'Admin', 'Aksi', 'Detail', 'IP'], (d.admin_logs || []).map((l) => [l.created_at, l.username || '-', pill(l.action, 'info'), l.details, l.ip_address])),
    ]));
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Log Trafik API Terbaru' }),
        el('button', { class: 'btn btn-outline btn-sm', text: 'Bersihkan Log API (>7 Hari)', onClick: async () => { try { await api('/admin/logs/clear', { method: 'POST', json: { target: 'api_logs' } }); toast('Log API lama dibersihkan'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
      ]),
      makeTable(['Waktu', 'Method', 'Route', 'HTTP', 'Durasi', 'IP'], (d.api_logs || []).slice(0, 40).map((a) => [a.created_at, a.method, a.route, statusPill(a.http_code < 400 ? 'ok' : 'error'), a.duration_ms + ' ms', a.ip_address])),
    ]));
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: 'Log Cron Job' })]),
      makeTable(['Waktu', 'Job', 'Status', 'Durasi', 'Ringkasan'], (d.cron_logs || []).map((c) => [c.executed_at, c.job_name, statusPill(c.status), c.duration_ms + ' ms', c.summary])),
    ]));
  });

  // 33. Log Error
  registerRenderer('log_error', (ws, d) => {
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Log Error Sistem (${(d.error_logs || []).length})` }),
        el('button', { class: 'btn btn-danger btn-sm', text: 'Bersihkan Semua Log Error', onClick: async () => { if (!confirm('Hapus semua log error?')) return; try { await api('/admin/logs/clear', { method: 'POST', json: { target: 'error_logs' } }); toast('Log error dibersihkan'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
      ]),
      makeTable(['Waktu', 'Sumber', 'Level', 'Pesan Error', 'Konteks'], (d.error_logs || []).map((e) => [
        e.created_at, pill(e.source, 'err'), e.level, e.message, e.context_json || '-',
      ])),
    ]));
  });
})();
