/* Skyzz Pedia Admin Panel - Modules 19-33: Custom Pages + Rollback, Custom Nav, Theme, App/API/Firebase/Login/Security/Privacy Settings, Announcements, Notifications, Account Deletion, Admins & Logs */
'use strict';

(() => {
  const A = window.SkyzzAdmin;
  const { el, clearEl, pill, statusPill, toast, api, registerRenderer, fieldInput, fieldSelect, fieldCheck, formToObj, makeTable, refreshData } = A;

  // 23A & 23B. Template Fitur Inti vs Custom Pages Khusus
  const CORE_PAGE_IDS = new Set([
    'beranda', 'riwayat', 'mutasi', 'qris', 'rekap', 'profil', 'produk',
    'checkout', 'topup', 'login', 'register', 'notifikasi', 'privacy-policy',
    'kebijakan-layanan', 'motazr_pay_detail',
  ]);

  function isCoreTemplatePage(pg) {
    if (!pg) return false;
    if (pg.page_category) return pg.page_category === 'core_template';
    return CORE_PAGE_IDS.has(String(pg.page_id || '').toLowerCase());
  }

  function renderPageEditor(ws, d, categoryMode) {
    const isCoreMode = categoryMode === 'core_template';
    const menuKey = isCoreMode ? 'core_templates' : 'custom_pages';
    const allPages = d.custom_pages || [];
    const pages = allPages.filter((pg) => (isCoreMode ? isCoreTemplatePage(pg) : !isCoreTemplatePage(pg)));
    const stateKey = isCoreMode ? 'editCorePage' : 'editCustomPage';
    const cur = A.state[stateKey] || pages[0] || { page_category: categoryMode };

    const codeArea = el('textarea', { name: 'unified_code', class: 'code' });
    codeArea.value = cur.unified_code || '';
    const footerArea = el('textarea', { name: 'footer_html', class: 'code', style: 'min-height:110px', placeholder: '<div style="text-align:center;padding:12px;font-size:12px;color:#64748B">© {{tahun_sekarang}} {{nama_aplikasi}}</div>' });
    footerArea.value = cur.footer_html || '';
    const ktArea = el('textarea', { name: 'kotlin_spec', class: 'code', style: 'min-height:110px', placeholder: '{"title":"Layar Native","sections":[{"type":"card","title":"Info","body":"Konten native"}]}' });
    ktArea.value = cur.kotlin_spec || '';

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
    Object.values(d.shortcodes || {}).forEach((groupObj) => {
      Object.entries(groupObj || {}).forEach(([sc, desc]) => {
        chipBar.appendChild(el('button', {
          type: 'button', class: 'chip', text: sc, title: desc,
          onClick: () => {
            const s = codeArea.selectionStart || 0;
            const e = codeArea.selectionEnd || 0;
            codeArea.value = codeArea.value.slice(0, s) + sc + codeArea.value.slice(e);
            codeArea.focus();
          },
        }));
      });
    });

    const baseUrl = (d.system_info?.base_url || 'https://app.septianfr.web.id').replace(/\/$/, '');
    const pagePublicUrl = cur.page_id ? `${baseUrl}/kustom/${encodeURIComponent(cur.page_id)}` : '';
    const pageJsonApiUrl = cur.page_id ? `${baseUrl}/api/v1/pages/${encodeURIComponent(cur.page_id)}` : '';

    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          const obj = formToObj(form);
          await api('/admin/pages/save', { method: 'POST', json: obj });
          toast((isCoreMode ? 'Template Fitur Inti' : 'Custom Page') + ' dipublikasikan & Cache-ID diperbarui');
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row-3' }, [
        fieldInput(isCoreMode ? 'ID Template Inti' : 'ID Custom Page (contoh: promo, cs_vip)', 'page_id', cur.page_id || '', 'text', { required: true }),
        fieldInput('Nama Halaman', 'name', cur.name || '', 'text', { required: true }),
        fieldSelect('Tipe Halaman', 'page_type', [['unified_code', 'HTML/CSS/JS Terpadu'], ['json', 'JSON Data Terstruktur (Dirender APK)']], cur.page_type || 'unified_code'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Mode Render Halaman', 'page_mode', [
          ['unified_code', 'HTML / CSS / JS Terpadu'],
          ['webview_url', 'URL Eksternal Tertanda HMAC'],
          ['kotlin_spec', 'JSON Native Compose Spec'],
        ], cur.page_mode || 'unified_code'),
        fieldInput('URL Eksternal (jika mode URL Eksternal)', 'external_url', cur.external_url || '', 'url', { placeholder: 'https://...' }),
        el('div'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Kategori Halaman (Pemisah 23A / 23B)', 'page_category', [
          ['core_template', '23A. Template Fitur Inti'],
          ['custom_feature', '23B. Custom Page Khusus (Fitur Tambahan)'],
        ], cur.page_category || categoryMode),
        el('div', { class: 'btn-group', style: 'align-items:center' }, [
          fieldCheck('Wajib Login Member', 'requires_login', Boolean(Number(cur.requires_login || 0))),
          fieldCheck('Aktifkan Cache', 'cache_enabled', cur.cache_enabled === undefined ? true : Boolean(Number(cur.cache_enabled))),
        ]),
        el('div', { class: 'btn-group', style: 'align-items:center' }, [
          fieldCheck('Halaman Aktif', 'enabled', cur.enabled === undefined ? true : Boolean(Number(cur.enabled))),
        ]),
      ]),
      cur.page_id ? el('div', { style: 'background:var(--bg);border:1px solid var(--border);border-radius:12px;padding:10px 12px;margin:10px 0;font-size:12.5px' }, [
        el('div', { text: 'Link Halaman (buka otomatis di dalam APK): ' + pagePublicUrl }),
        el('div', { class: 'muted', text: 'Endpoint JSON REST API: ' + pageJsonApiUrl }),
      ]) : null,
      el('div', { class: 'field' }, [
        el('label', { text: 'Klik Shortcode untuk menyisipkan ke editor:' }),
        chipBar,
      ]),
      el('div', { class: 'field' }, [
        el('label', { text: 'Kode Halaman Terpadu (HTML + CSS + JavaScript + Shortcode atau JSON jika tipe JSON)' }),
        codeArea,
      ]),
      el('div', { class: 'field' }, [
        el('label', { text: 'Spesifikasi Native Compose JSON (jika Mode Render = JSON Native Compose Spec)' }),
        ktArea,
      ]),
      el('div', { class: 'field' }, [
        el('label', { text: 'Footer HTML Kustom Halaman (Opsional — mendukung {{footer_custom}} & shortcode)' }),
        footerArea,
      ]),
      el('div', { class: 'btn-group' }, [
        el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan & Publikasikan ke APK' }),
        el('button', {
          type: 'button', class: 'btn btn-outline', text: 'Sisipkan Tombol Link',
          onClick: () => {
            const snippet = `\n<a href="${baseUrl}/kustom/produk?category_id=1" style="display:inline-block;padding:12px 16px;background:var(--p,#1B8EF2);color:#fff;border-radius:12px;text-decoration:none;font-weight:700">Buka Layanan</a>\n`;
            const s = codeArea.selectionStart || 0;
            const e = codeArea.selectionEnd || 0;
            codeArea.value = codeArea.value.slice(0, s) + snippet + codeArea.value.slice(e);
            codeArea.focus();
          },
        }),
        el('button', {
          type: 'button', class: 'btn btn-ok', text: 'Preview Langsung',
          onClick: () => {
            previewFrame.classList.remove('hidden');
            const fHtml = footerArea.value || (d.app_config?.settings?.custom_page_default_footer || '');
            let src = codeArea.value;
            if (src.includes('{{footer_custom}}')) src = src.replace(/\{\{footer_custom\}\}/g, fHtml);
            else if (fHtml) src = src + '\n' + fHtml;
            previewFrame.srcdoc = src;
          },
        }),
        el('button', {
          type: 'button', class: 'btn btn-outline', text: isCoreMode ? 'Buat Template Inti Baru' : 'Buat Custom Page Baru',
          onClick: () => {
            A.state[stateKey] = {
              page_id: '', name: '', page_type: 'unified_code', page_category: categoryMode, footer_html: '',
              unified_code: '<style>\nbody{font-family:system-ui;padding:16px}\n</style>\n<h2>Halaman Baru {{nama_aplikasi}}</h2>\n<p><a href="' + baseUrl + '/kustom/beranda">Kembali ke Beranda</a></p>\n{{footer_custom}}',
            };
            A.selectMenu(menuKey);
          },
        }),
        cur.page_id ? el('button', { type: 'button', class: 'btn btn-outline', text: 'Salin Link Halaman', onClick: () => { navigator.clipboard?.writeText(pagePublicUrl); toast('Link /kustom/' + cur.page_id + ' disalin'); } }) : null,
        cur.page_id ? el('a', { class: 'btn btn-accent', href: '/kustom/' + encodeURIComponent(cur.page_id), target: '_blank', rel: 'noopener', text: 'Buka /kustom/' + cur.page_id }) : null,
      ]),
      versionBox,
    ]);

    const previewFrame = el('iframe', {
      sandbox: 'allow-scripts',
      class: 'hidden',
      style: 'width:100%;max-width:410px;height:520px;border:2px solid var(--border);border-radius:20px;margin-top:14px;background:#fff;display:block',
    });

    if (isCoreMode) {
      const quickBar = el('div', { class: 'chip-bar', style: 'margin-bottom:10px' }, pages.map((pg) => el('button', {
        type: 'button',
        class: 'chip',
        style: pg.page_id === cur.page_id ? 'background:var(--primary,#1B8EF2);color:#fff;border-color:var(--primary,#1B8EF2)' : '',
        text: `${pg.name} (${pg.page_id})`,
        onClick: () => { A.state[stateKey] = pg; A.selectMenu(menuKey); },
      })));
      ws.appendChild(el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('h3', { text: '23A. Template Fitur Inti Aplikasi' }),
          pill('Hanya Template Bawaan Inti', 'info'),
        ]),
        el('p', { class: 'muted', text: 'Menu ini khusus menampung template layar inti aplikasi (Beranda, Mutasi Saldo, Riwayat, Rekap, QRIS, Profil, Detail Pembayaran). Halaman tambahan buatan Anda dipisahkan di menu 23B.' }),
        quickBar,
      ]));
    } else {
      ws.appendChild(el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('h3', { text: '23B. Custom Pages (Fitur Tambahan Khusus)' }),
          pill('Terpisah dari Template Inti', 'ok'),
        ]),
        el('p', { class: 'muted', text: 'Buat halaman fitur kustom bebas (promo, pengumuman interaktif, kalkulator reseller, bantuan, dll) tanpa bercampur dengan template inti aplikasi di 23A.' }),
      ]));
    }

    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: isCoreMode ? 'Editor Template Fitur Inti' : 'Editor Custom Page Khusus' })]), form, previewFrame]));
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `${isCoreMode ? 'Daftar Template Inti' : 'Daftar Custom Pages Tambahan'} (${pages.length})` })]),
      makeTable(['Page ID', 'Nama', 'Tipe / Versi', 'Link APK', 'Login', 'Status', 'Aksi'], pages.map((pg) => {
        const pgLink = `${baseUrl}/kustom/${pg.page_id}`;
        return [
          pg.page_id, pg.name, `${pg.page_type || 'unified_code'} • v${pg.version}`,
          el('button', { type: 'button', class: 'btn btn-outline btn-sm', text: 'Salin Link', onClick: () => { navigator.clipboard?.writeText(pgLink); toast('Link disalin: ' + pgLink); } }),
          pg.requires_login ? 'Ya' : 'Tidak', statusPill(pg.enabled ? 'active' : 'inactive'),
          el('div', { class: 'btn-group' }, [
            el('button', { class: 'btn btn-outline btn-sm', text: 'Edit', onClick: () => { A.state[stateKey] = pg; A.selectMenu(menuKey); } }),
            el('button', { class: 'btn btn-danger btn-sm', text: 'Hapus', onClick: async () => { if (!confirm('Hapus halaman ' + pg.page_id + '?')) return; try { await api('/admin/pages/' + pg.id, { method: 'DELETE' }); A.state[stateKey] = null; toast('Halaman dihapus'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
          ]),
        ];
      })),
    ]));
    if (cur.page_id) loadVersions(cur.page_id);
  }

  registerRenderer('core_templates', (ws, d) => renderPageEditor(ws, d, 'core_template'));
  registerRenderer('custom_pages', (ws, d) => renderPageEditor(ws, d, 'custom_feature'));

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
    const st = ac.settings || {};
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        const o = formToObj(form);
        const settingsPayload = {
          custom_page_default_footer: o.custom_page_default_footer ?? '',
          app_loading_type: o.app_loading_type || 'default',
          app_loading_media_url: o.app_loading_media_url ?? '',
          app_loading_text: o.app_loading_text ?? 'Memuat...',
          apk_download_url: o.apk_download_url ?? '',
        };
        delete o.custom_page_default_footer;
        delete o.app_loading_type;
        delete o.app_loading_media_url;
        delete o.app_loading_text;
        delete o.apk_download_url;
        try {
          await api('/admin/settings/save', {
            method: 'POST',
            json: { setting_group: 'general', app_config: o, settings: settingsPayload },
          });
          toast('Pengaturan aplikasi disimpan');
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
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
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Gaya Global Loading Overlay APK', 'app_loading_type', [
          ['default', 'Default Spinner Material'],
          ['logo', 'Logo Aplikasi Beranimasi'],
          ['gif', 'Animasi GIF URL'],
          ['video', 'Video Pendek MP4 URL'],
        ], st.app_loading_type || 'default'),
        fieldInput('URL Media Loading Overlay (Logo/GIF/MP4)', 'app_loading_media_url', st.app_loading_media_url || ''),
        fieldInput('Teks Global Loading Overlay', 'app_loading_text', st.app_loading_text || 'Memuat...'),
      ]),
      fieldInput('URL Download APK Resmi (Fallback Landing Web / Daget)', 'apk_download_url', st.apk_download_url || '', 'url', { placeholder: 'https://app.septianfr.web.id/downloads/skyzz-pedia.apk' }),
      fieldCheck('Aktifkan Maintenance Mode (Hentikan Akses Member Sementara)', 'maintenance_mode', Boolean(Number(ac.maintenance_mode || 0))),
      fieldInput('Pesan Maintenance Mode', 'maintenance_message', ac.maintenance_message || '', 'textarea'),
      fieldInput('Footer Default Semua Custom Page (HTML/Shortcode, aktif jika halaman tidak punya footer_html sendiri)', 'custom_page_default_footer', st.custom_page_default_footer || '', 'textarea', { class: 'code' }),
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

  // 23. Pengaturan & Dokumentasi REST API (Open vs Closed/Forbidden API + Cara Hit)
  registerRenderer('pengaturan_api', (ws, d) => {
    const st = d.app_config?.settings || {};
    const baseUrl = (d.system_info?.base_url || 'https://app.septianfr.web.id').replace(/\/$/, '');
    const apiBase = `${baseUrl}/api/v1`;

    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'api', settings: formToObj(form) } }); toast('Pengaturan API, Webhook & Cache disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row-3' }, [
        fieldInput('Halaman Utama Default (page_id)', 'home_page_id', st.home_page_id || 'beranda'),
        fieldInput('Nama Poin Reward', 'point_name', st.point_name || 'Skyzz Coin'),
        fieldInput('Nilai Tukar 1 Poin ke Rp', 'point_to_idr_rate', st.point_to_idr_rate || '10', 'number'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Bonus Poin Referral', 'referral_bonus_points', st.referral_bonus_points || '25', 'number'),
        fieldInput('Jam Operasional Toko', 'store_open_hours', st.store_open_hours || '00:00 - 23:59 WIB'),
        fieldInput(
          st.has_payment_gateway_secret === '1'
            ? 'Payment Gateway Webhook Secret (Tersimpan — kosongkan jika tetap)'
            : 'Payment Gateway Webhook Secret (HMAC)',
          'payment_gateway_webhook_secret',
          '',
          'password',
          { placeholder: st.has_payment_gateway_secret === '1' ? 'Sudah tersimpan di server' : 'Masukkan secret HMAC webhook' }
        ),
      ]),
      fieldCheck('Aktifkan Optimasi Cache-ID Server (tetap wajib online)', 'cache_enabled', (st.cache_enabled ?? '1') === '1'),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Pengaturan API & Bump Cache-ID' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Pengaturan REST API, Webhook & Cache' })]), form]));

    // Token Manager Card (Open API Token + Closed API Token)
    const tokenOutOpen = el('input', { type: 'text', readonly: 'readonly', placeholder: 'Klik Generate untuk melihat Open API Token baru sekali...' });
    const tokenOutClosed = el('input', { type: 'text', readonly: 'readonly', placeholder: 'Klik Generate untuk melihat Closed API Token baru sekali...' });
    const requireOpenChk = el('input', { type: 'checkbox', checked: st.open_api_require_token === '1' });

    const rotateToken = async (target) => {
      try {
        const r = await api('/admin/tokens/rotate', {
          method: 'POST',
          json: { target, open_api_require_token: requireOpenChk.checked },
        });
        if (r.data?.open_api_token) tokenOutOpen.value = r.data.open_api_token;
        if (r.data?.closed_api_token) tokenOutClosed.value = r.data.closed_api_token;
        toast(r.message || 'Token API diterbitkan');
        await refreshData();
      } catch (e) { toast(e.message, 'err'); }
    };

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Manajemen Token Open API & Closed API (Otorisasi Server)' }),
        pill(st.closed_api_token_prefix ? 'Closed Token Aktif' : 'Belum Ada Closed Token', st.closed_api_token_prefix ? 'ok' : 'warn'),
      ]),
      el('p', { class: 'muted', text: 'Admin wajib menerbitkan Closed API Token (header X-Closed-Api-Token) untuk mengizinkan server eksternal/bot mengakses rute /api/v1/closed/*. Open API Token (header X-Open-Api-Token) mengamankan akses klien eksternal ke Open API tanpa mengganggu APK resmi.' }),
      el('div', { class: 'form-row', style: 'margin-bottom:10px' }, [
        el('div', { class: 'field' }, [
          el('label', { text: `Open API Token (${st.open_api_token_prefix || 'Belum dibuat'})` }),
          el('div', { class: 'btn-group' }, [
            tokenOutOpen,
            el('button', { type: 'button', class: 'btn btn-outline btn-sm', text: 'Salin', onClick: () => { if (!tokenOutOpen.value) return toast('Generate Open Token dulu', 'err'); navigator.clipboard?.writeText(tokenOutOpen.value); toast('Open API Token disalin'); } }),
            el('button', { type: 'button', class: 'btn btn-primary btn-sm', text: 'Generate / Putar Open Token', onClick: () => rotateToken('open') }),
          ]),
        ]),
        el('div', { class: 'field' }, [
          el('label', { text: `Closed API Token (${st.closed_api_token_prefix || 'Belum dibuat — WAJIB untuk /closed/*'})` }),
          el('div', { class: 'btn-group' }, [
            tokenOutClosed,
            el('button', { type: 'button', class: 'btn btn-outline btn-sm', text: 'Salin', onClick: () => { if (!tokenOutClosed.value) return toast('Generate Closed Token dulu', 'err'); navigator.clipboard?.writeText(tokenOutClosed.value); toast('Closed API Token disalin'); } }),
            el('button', { type: 'button', class: 'btn btn-accent btn-sm', text: 'Generate / Putar Closed Token', onClick: () => rotateToken('closed') }),
          ]),
        ]),
      ]),
      el('div', { class: 'btn-group' }, [
        el('label', { class: 'check-wrap' }, [requireOpenChk, el('span', { text: 'Wajibkan X-Open-Api-Token untuk klien eksternal di luar APK resmi' })]),
        el('button', {
          type: 'button', class: 'btn btn-outline btn-sm', text: 'Simpan Mode Open Token',
          onClick: async () => {
            try {
              await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'api_tokens', settings: { open_api_require_token: requireOpenChk.checked ? '1' : '0' } } });
              toast('Kebijakan Open API Token disimpan');
              await refreshData();
            } catch (e) { toast(e.message, 'err'); }
          },
        }),
        el('button', { type: 'button', class: 'btn btn-danger btn-sm', text: 'Putar Keduanya Sekaligus', onClick: () => rotateToken('both') }),
      ]),
    ]));

    const sampleCurl = `curl -s "${apiBase}/products?category_id=1" \\\n  -H "X-App-Id: APP-SKYZZ-001" \\\n  -H "X-App-Package: com.skyzzpediapay.app.id" \\\n  -H "X-Open-Api-Token: skz_open_TOKEN_ANDA" \\\n  -H "X-Device-Uuid: AND-DEVICE-UUID"`;
    const sampleClosedCurl = `curl -X POST "${apiBase}/closed/wallets/adjust" \\\n  -H "Content-Type: application/json" \\\n  -H "X-Closed-Api-Token: skz_closed_TOKEN_RAHASIA" \\\n  -d '{"user_id":1,"direction":"credit","amount":50000,"note":"Topup via Bot WA"}'`;
    const sampleJs = `// Di dalam Custom Page (HTML/CSS/JS di Halaman Aplikasi):\nwindow.onTrxReady = function(raw) {\n  var res = JSON.parse(raw);\n  if (res.success) console.log(res.data);\n};\nSkyzz.api("GET", "/transactions?status=all", "", "onTrxReady");\n\n// Buka Detail & Cetak Struk Reseller:\n// Skyzz.openNative("trx_detail", "TRX261208ABCDEF");\n// Buka Halaman Mutasi Saldo:\n// Skyzz.openPage("mutasi", "{}");`;

    const curlArea = el('textarea', { class: 'code', readonly: 'readonly', style: 'min-height:115px' });
    curlArea.value = sampleCurl;
    const closedCurlArea = el('textarea', { class: 'code', readonly: 'readonly', style: 'min-height:115px' });
    closedCurlArea.value = sampleClosedCurl;
    const jsArea = el('textarea', { class: 'code', readonly: 'readonly', style: 'min-height:115px' });
    jsArea.value = sampleJs;

    const testPathInput = el('input', { type: 'text', value: '/categories', placeholder: '/categories atau /closed/ping' });
    const testClosedTokInput = el('input', { type: 'password', placeholder: 'X-Closed-Api-Token (jika uji /closed/*)' });
    const testOut = el('textarea', { class: 'code', readonly: 'readonly', style: 'min-height:130px' });
    testOut.value = 'Klik "Uji GET Endpoint" untuk melihat respons JSON langsung dari server.';

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Cara Hit REST API, Header Wajib & Tester Interaktif' }),
        pill('Base URL: ' + apiBase, 'info'),
      ]),
      el('p', { class: 'muted', text: 'Setiap request wajib mengirimkan Content-Type: application/json serta header sesuai jenis API (Open API vs Closed API).' }),
      makeTable(['Header HTTP', 'Nilai Contoh', 'Wajib Pada'], [
        ['X-Open-Api-Token', 'skz_open_xxxx...', 'Open API klien eksternal (opsional jika toggle nonaktif; APK resmi terverifikasi otomatis)'],
        ['X-Closed-Api-Token', 'skz_closed_xxxx...', 'WAJIB untuk semua endpoint server-to-server /api/v1/closed/*'],
        ['X-App-Id / X-App-Package', 'APP-SKYZZ-001 / com.skyzzpediapay.app.id', 'Semua request APK & Custom Page'],
        ['X-App-Signature / X-Cert-Zip-Sha256', 'SHA256 cert APK (PackageManager & ZIP)', 'Validasi integritas APK anti-clone/repack oleh backend Risk Engine'],
        ['X-Play-Integrity-Token / X-Integrity-Challenge', 'Token & nonce /security/challenge', 'Validasi Play Integrity & anti-replay mutasi sensitif APK'],
        ['X-Request-Timestamp / X-Request-Nonce', 'Unix seconds + nonce acak', 'Proteksi anti-replay request POST/DELETE sensitif'],
        ['X-Device-Uuid', 'AND-XXXXXXXX', 'Device/FCM registration, session device binding & risk scoring'],
        ['Authorization', 'Bearer <access_token>', 'Endpoint member (/transactions, /wallet/history, /auth/me) & admin web (/admin/*)'],
        ['X-Idempotency-Key', '<uuid-unik-request>', 'POST /transactions, /daget/*/claim, /closed/wallets/adjust (cegah double debit)'],
        ['X-CSRF-Token', '<csrf_token_admin>', 'Semua mutasi POST/DELETE pada Dashboard Admin (/admin/*)'],
      ]),
      el('div', { class: 'form-row-3', style: 'margin-top:12px' }, [
        el('div', { class: 'field' }, [
          el('label', { text: 'Contoh cURL Open API' }),
          curlArea,
          el('button', { type: 'button', class: 'btn btn-outline btn-sm', text: 'Salin Open cURL', onClick: () => { navigator.clipboard?.writeText(sampleCurl); toast('Open cURL disalin'); } }),
        ]),
        el('div', { class: 'field' }, [
          el('label', { text: 'Contoh cURL Closed API' }),
          closedCurlArea,
          el('button', { type: 'button', class: 'btn btn-outline btn-sm', text: 'Salin Closed cURL', onClick: () => { navigator.clipboard?.writeText(sampleClosedCurl); toast('Closed cURL disalin'); } }),
        ]),
        el('div', { class: 'field' }, [
          el('label', { text: 'Contoh Custom Page (Skyzz JS Bridge)' }),
          jsArea,
          el('button', { type: 'button', class: 'btn btn-outline btn-sm', text: 'Salin JS Bridge', onClick: () => { navigator.clipboard?.writeText(sampleJs); toast('Snippet JS Bridge disalin'); } }),
        ]),
      ]),
      el('div', { class: 'form-row-3', style: 'margin-top:12px;align-items:end' }, [
        el('div', { class: 'field' }, [el('label', { text: 'Path GET (/categories atau /closed/ping)' }), testPathInput]),
        el('div', { class: 'field' }, [el('label', { text: 'Token (jika menguji /closed/*)' }), testClosedTokInput]),
        el('div', { class: 'btn-group', style: 'margin-bottom:10px' }, [
          el('button', {
            type: 'button', class: 'btn btn-primary btn-sm', text: 'Uji GET Endpoint',
            onClick: async () => {
              const p = testPathInput.value.trim();
              if (!p.startsWith('/')) return toast('Path harus diawali /', 'err');
              if (p.startsWith('/admin')) return toast('Gunakan menu dashboard untuk rute /admin/*', 'err');
              testOut.value = 'Memanggil ' + apiBase + p + '...';
              try {
                const headers = { 'X-App-Id': 'APP-SKYZZ-001' };
                if (testClosedTokInput.value.trim()) headers['X-Closed-Api-Token'] = testClosedTokInput.value.trim();
                if (tokenOutOpen.value.trim()) headers['X-Open-Api-Token'] = tokenOutOpen.value.trim();
                const resp = await fetch('/api/v1' + p, { headers });
                const txt = await resp.text();
                testOut.value = `HTTP ${resp.status}\n` + txt.slice(0, 2000);
              } catch (e) {
                testOut.value = 'Error: ' + e.message;
              }
            },
          }),
        ]),
      ]),
      testOut,
    ]));

    // Complete Open API Documentation Table with Request/Response specs
    const openApiSpecs = [
      ['GET /app/health & GET /app/config', 'Publik / App', '-', 'Cek status server, tema, navigasi bawah, version control, risk policy, OneSignal, loading_config & profil user.'],
      ['GET /security/challenge?purpose=integrity', 'App / Device', 'Header X-Device-Uuid', 'Terbitkan nonce challenge 1x pakai (TTL 300s) untuk Play Integrity requestHash binding.'],
      ['GET /pages/{page_id}', 'Publik / Member', 'Query params opsional (?category_id=1)', 'Ambil rendered_html Custom Page + query_params + shortcodes dari server.'],
      ['POST /device/fcm-token', 'Publik / Member', '{"device_uuid","fcm_token","device_name","os_version"}', 'Simpan ID Device (wajib tersimpan meski FCM kosong) & Token FCM ke tabel firebase_devices.'],
      ['GET /notifications & /notifications/pending?since_id=0', 'Publik / Member', 'Header X-Device-Uuid', 'Ambil daftar notifikasi built-in berdasarkan user_id / membership / device_uuid / all.'],
      ['POST /auth/otp/send & /auth/otp/verify', 'Publik', '{"email","purpose":"login|register|appeal","otp_code"}', 'Kirim kode OTP Email 6-digit (cooldown 45d) & verifikasi kode OTP.'],
      ['POST /auth/login, /auth/register, /auth/google, /auth/refresh', 'Auth', '{"identifier","password","otp_code"} / {"id_token"}', 'Login member mengembalikan access_token, refresh_token, user, wallet.'],
      ['POST /auth/appeal & /auth/device-appeal', 'Publik / Device', '{"email","message","password|otp_code"}', 'Ajukan banding akun tersuspend sementara atau banding pembukaan blokir perangkat.'],
      ['GET /auth/me & POST /auth/profile', 'Bearer Member', '{"full_name","phone"}', 'Ambil profil + saldo + poin terbaru atau ubah nama/HP member.'],
      ['POST /auth/pin & POST /auth/verify-pin', 'Bearer Member', '{"pin_type":"app|trx","pin":"123456"}', 'Atur atau verifikasi PIN 6-digit aplikasi / PIN transaksi.'],
      ['GET /categories & GET /products?category_id=&q=&popular=1', 'Publik', 'Query filter opsional', 'Katalog kategori & daftar produk PPOB beserta harga jual resmi server.'],
      ['POST /transactions', 'Bearer Member', '{"product_id":1,"destination":"0812...","payment_method_code":"SALDO"}', 'Buat transaksi PPOB baru (harga/diskon dihitung server, butuh X-Idempotency-Key).'],
      ['GET /transactions?status=all|success|pending|failed', 'Bearer Member', 'Query status', 'Riwayat transaksi member lengkap dengan ref_id, sn, total_amount, destination, status.'],
      ['GET /transactions/{refId} & /transactions/{refId}/receipt', 'Bearer Member', 'Path param refId / ID', 'Detail transaksi lengkap + log status + payload struk cetak Reseller.'],
      ['GET /transactions/recap?period=today|month|all', 'Bearer Member', 'Query period', 'Rekap jumlah sukses/proses/gagal, total belanja, total penghematan.'],
      ['POST /transactions/{refId}/proof & /cancel', 'Bearer Member', 'Multipart image / JSON', 'Upload bukti transfer transaksi manual atau batalkan transaksi waiting_payment.'],
      ['GET /wallet/history?type=all|credit|debit|topup|debit_trx|refund&q=', 'Bearer Member', 'Query type, q, limit', 'Mutasi saldo dompet lengkap (balance_before -> balance_after) & riwayat top up terbaru.'],
      ['POST /wallet/topup & /payments/motazr & /payments/motazr-pay', 'Bearer Member', '{"amount":50000,"payment_method_code":"QRIS"}', 'Buat top up manual atau tagihan gateway otomatis; cek status di GET /payments.'],
      ['POST /qris/inquiry & POST /qris/pay', 'Bearer Member', '{"qr_content","amount"}', 'Cek detail merchant QRIS & bayar QRIS langsung dari saldo member.'],
      ['GET /membership/plans & POST /membership/subscribe', 'Bearer Member', '{"membership_id":2,"payment_method":"saldo"}', 'Lihat paket membership & langganan/upgrade tier.'],
      ['POST /points/convert', 'Bearer Member', '{"points":100}', 'Tukar Poin Loyalitas member menjadi saldo dompet utama.'],
      ['GET /daget/public, /daget/{code}, POST /daget/create & /{code}/claim', 'Bearer Member', '{"pin":""} / {"title","total_amount","max_recipients"}', 'Feed publik, cek detail, buat, atau klaim tautan saldo Skyzz Daget.'],
    ];

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'DOKUMENTASI LENGKAP OPEN API (APK & Custom Page)' }),
        pill('Prefix: ' + apiBase, 'ok'),
      ]),
      el('p', { class: 'muted', text: 'Gunakan endpoint berikut di Kotlin maupun Custom Page via Skyzz.api(method, path, bodyJson, callbackName). Seluruh respons berbentuk {"success":bool,"message":string,"data":...}.' }),
      makeTable(['Method & Path', 'Akses', 'Parameter / Request JSON', 'Kegunaan & Respons'], openApiSpecs),
    ]));

    // Complete Closed API Documentation Table
    const closedApiSpecs = [
      ['GET /closed/ping', 'X-Closed-Api-Token', '-', 'Verifikasi konektivitas dan keabsahan token Closed API.'],
      ['GET /closed/users?status=&q=&limit=', 'X-Closed-Api-Token', 'Query filter opsional', 'Daftar seluruh member beserta tier, saldo, poin, dan status akun.'],
      ['GET /closed/users/{id}', 'X-Closed-Api-Token', 'Path {id} = user_id', 'Ambil detail 1 member beserta saldo dan poin dompetnya.'],
      ['POST /closed/users/{id}/status', 'X-Closed-Api-Token', '{"status":"suspended|active|deleted","suspension_reason":"Pelanggaran","suspension_type":"temporary|permanent"}', 'Nonaktifkan/suspend/aktifkan kembali user dan otomatis cabut sesi login.'],
      ['DELETE /closed/users/{id}', 'X-Closed-Api-Token', '{"reason":"Permintaan admin"}', 'Hapus user (anonimasi PII aman menjaga integritas ledger) & cabut semua sesi/FCM.'],
      ['POST /closed/wallets/adjust', 'X-Closed-Api-Token', '{"user_id":1,"direction":"credit|debit","amount":50000,"note":"Topup Bot","idempotency_key":"BOT-123"}', 'Tambah (+) atau kurangi (-) saldo member secara atomik ke wallet_ledgers.'],
      ['POST /closed/points/adjust', 'X-Closed-Api-Token', '{"user_id":1,"direction":"credit|debit","points":100,"reason":"Bonus Event"}', 'Tambah (+) atau kurangi (-) poin member & catat riwayat di tabel points.'],
      ['GET /closed/wallet/history?user_id=&type=&q=', 'X-Closed-Api-Token', 'Query filter', 'Audit mutasi saldo member maupun seluruh ledger transaksi sistem.'],
      ['GET /closed/transactions?status=&user_id=&q=', 'X-Closed-Api-Token', 'Query filter', 'Tarik data transaksi PPOB member untuk sinkronisasi bot/ERP.'],
      ['POST /closed/transactions/{id}/status', 'X-Closed-Api-Token', '{"status":"success|failed|refunded","serial_number":"SN123","note":"Selesai"}', 'Update status transaksi, isi SN, & refund otomatis jika failed/refunded.'],
      ['POST /closed/topups/{id}/process', 'X-Closed-Api-Token', '{"action":"approve|reject","admin_note":"Dana diterima"}', 'ACC atau tolak pengajuan top up saldo member & kirim notifikasi otomatis.'],
      ['POST /closed/notifications/send', 'X-Closed-Api-Token', '{"target_type":"all|user|membership|device","target_id":1,"target_device_uuid":"","title":"Info","body":"Pesan"}', 'Kirim notifikasi push via FCM / OneSignal + antrean Device-ID bawaan langsung dari server luar.'],
      ['POST /callbacks/motazr', 'HMAC + IP Allowlist', 'Unified Gateway Webhook JSON', 'Endpoint webhook terpadu (Direct Payment, Tagihan Pay, dan QRIS Disbursement).'],
    ];

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'DOKUMENTASI LENGKAP CLOSED API (Server-to-Server / Admin Bot)' }),
        pill('WAJIB X-Closed-Api-Token', 'err'),
      ]),
      el('p', { class: 'muted', text: 'DILARANG memanggil endpoint Closed API dari APK member atau browser publik! Gunakan hanya dari server tepercaya Anda, bot WhatsApp/Telegram, atau panel eksternal menggunakan header X-Closed-Api-Token.' }),
      makeTable(['Method & Path', 'Header Wajib', 'Contoh Body JSON / Query', 'Fungsi & Efek Server'], closedApiSpecs),
    ]));

    // Complete Custom Page Developer Guide & Bridge API
    const bridgeDocs = [
      ['Skyzz.api(method, path, bodyJson, callbackName)', 'Panggil Open API secara aman via OkHttp APK (JWT + proteksi VPN/MITM otomatis). Callback menerima string JSON mentah.'],
      ['Skyzz.openPage(pageId, paramsJson)', 'Buka halaman Custom Page lain di dalam aplikasi, misal Skyzz.openPage("mutasi","{}") atau Skyzz.openPage("produk","{\\"category_id\\":1}").'],
      ['Skyzz.openLink(url)', 'Buka link internal /kustom/{pageId}?param=val yang secara otomatis mem-parse query ke window.SKYZZ_PARAMS.'],
      ['Skyzz.switchTab(tabKey)', 'Pindah tab navigasi bawah (misal "beranda", "riwayat", "qris", "rekap", "profil").'],
      ['Skyzz.openNative(target, param)', 'Buka layar Native Compose APK: "trx_detail" (param ref_id), "trx_history", "wallet_history", "topup", "daget", "pin_setup", "notif".'],
      ['Skyzz.openReceipt(refId)', 'Langsung buka layar Pratinjau & Cetak Struk Reseller (ubah harga jual, nama toko, logo, PDF, PNG, printer Bluetooth).'],
      ['Skyzz.verifyTrxPinAndRun(callbackName)', 'Memunculkan dialog verifikasi PIN Transaksi / Biometrik native sebelum mengeksekusi window[callbackName]().'],
      ['Skyzz.pickProof(id, callbackName)', 'Buka Android Photo Picker untuk mengunggah bukti bayar topup/transaksi ke server.'],
      ['Skyzz.openPinSetup() / Skyzz.openAccountDeletion() / Skyzz.logout()', 'Buka pengaturan PIN/Biometrik, ajukan hapus akun, atau logout sesi.'],
      ['Skyzz.showToast(msg) / Skyzz.copy(text) / Skyzz.share(title, text)', 'Tampilkan toast native, salin teks ke clipboard, atau buka Android Share Sheet.'],
      ['window.SKYZZ_PARAMS & window.SKYZZ_PAGE_JSON', 'Variabel JS otomatis terisi parameter navigasi dan metadata JSON halaman kustom saat WebView dimuat.'],
    ];

    const templateCustomPage = `<style>
  :root{--p:{{warna_utama}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
  @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
  body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
  .card{background:var(--card);border:1px solid var(--bd);border-radius:14px;padding:14px;margin-bottom:10px}
</style>
<div class="card">
  <b>Halo, {{nama_user}} ({{nama_membership}})</b><br>
  <span style="color:var(--mut);font-size:12px">Saldo: Rp {{saldo_user}} • {{nama_poin}}: {{poin_member}}</span>
</div>
<div id="listBox"><div class="card">Memuat data...</div></div>
<script>
  window.onDataReady = function(raw) {
    var r = JSON.parse(raw);
    if (!r.success) { listBox.textContent = r.message || "Gagal memuat"; return; }
    listBox.innerHTML = (r.data || []).map(function(t) {
      return "<div class=card onclick=Skyzz.openNative('trx_detail','" + t.ref_id + "')><b>" +
             t.product_name + "</b> — Rp " + Number(t.total_amount).toLocaleString("id-ID") + "</div>";
    }).join("");
  };
  Skyzz.api("GET", "/transactions?status=all", "", "onDataReady");
</script>`;
    const tplArea = el('textarea', { class: 'code', readonly: 'readonly', style: 'min-height:175px' });
    tplArea.value = templateCustomPage;

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'PANDUAN CUSTOM PAGE (HTML / CSS / JS Bridge + Shortcode)' }),
        pill('100% Dinamis dari Admin', 'info'),
      ]),
      el('p', { class: 'muted', text: 'Anda dapat membuat halaman PPOB, mutasi, promo, form order, atau dashboard reseller di menu Halaman Kustom memakai HTML5 + CSS3 + ES6 JS + Shortcode ({{saldo_user}}, {{nama_user}}, {{warna_utama}}, dll).' }),
      makeTable(['Method Bridge / Variabel Global', 'Fungsi & Cara Pakai di Halaman Kustom'], bridgeDocs),
      el('div', { class: 'field', style: 'margin-top:12px' }, [
        el('label', { text: 'Template Siap Pakai Custom Page (Klik Salin lalu Tempel di Editor Halaman Kustom)' }),
        tplArea,
        el('button', { type: 'button', class: 'btn btn-primary btn-sm', text: 'Salin Template Custom Page', onClick: () => { navigator.clipboard?.writeText(templateCustomPage); toast('Template Custom Page disalin'); } }),
      ]),
    ]));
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
      fieldInput(
        'Service Account JSON Baru (kosongkan jika tidak ingin mengubah kunci tersimpan)',
        'fcm_service_account_json',
        '',
        'textarea',
        { class: 'code', placeholder: st.has_fcm_sa === '1' ? 'Service Account JSON sudah tersimpan aman di server' : 'Tempel JSON Service Account Firebase...' }
      ),
      fieldCheck('Hapus Service Account JSON FCM tersimpan', 'clear_fcm_sa', false),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Konfigurasi Firebase' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Integrasi Firebase Cloud Messaging HTTP v1' }),
        pill(st.has_fcm_sa === '1' ? 'SA JSON Tersimpan (Terproteksi)' : 'Belum Dikonfigurasi', st.has_fcm_sa === '1' ? 'ok' : 'warn'),
      ]),
      form,
    ]));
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

  // 26. Notifikasi (FCM + Built-In Device-ID Delivery)
  registerRenderer('notifikasi', (ws, d) => {
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { const r = await api('/admin/notifications/send', { method: 'POST', json: formToObj(form) }); toast(r.message); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Target Penerima', 'target_type', [['all', 'Semua Pengguna'], ['device', 'Perangkat Tertentu (Device UUID)'], ['user', 'User Tertentu (ID)'], ['membership', 'Tier Membership (ID)']], 'all'),
        fieldInput('Target User/Membership ID (opsional)', 'target_id', '', 'number'),
        fieldInput('Target Device UUID (jika target Perangkat)', 'target_device_uuid', ''),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Channel', 'channel_id', [['transactions', 'Transaksi'], ['promos', 'Promo & Info'], ['system', 'Sistem']], 'promos'),
        fieldInput('Judul Notifikasi', 'title', '', 'text', { required: true }),
        fieldInput('Target Halaman Internal (page_id)', 'target_page_id', 'beranda'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Prioritas', 'importance', [['high', 'High'], ['default', 'Default'], ['low', 'Low']], 'high'),
        fieldInput('URL Gambar Banner (opsional)', 'image_url', ''),
        el('div'),
      ]),
      fieldInput('Isi Pesan', 'body', '', 'textarea', { required: true }),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Kirim Notifikasi (FCM + Device-ID Otomatis)' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Kirim Notifikasi Push & Built-In Device-ID' })]), form]));
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: 'Riwayat Notifikasi Terkirim' })]),
      makeTable(['Target', 'Judul', 'Pesan', 'Halaman Tujuan', 'Status Pengiriman', 'Waktu'], (d.notifications || []).map((n) => [
        n.target_type === 'device' ? `device:${n.target_device_uuid || '-'}` : `${n.target_type} ${n.target_id || ''}`,
        n.title, n.body, n.target_page_id, statusPill(n.fcm_status), n.created_at,
      ])),
    ]));
  });

  // 34. Login & Registrasi (No Guest Transactions + 1-File Turnstile Gate URL + reCAPTCHA v3 All Forms)
  registerRenderer('login_guest', (ws, d) => {
    const st = d.app_config?.settings || {};
    const baseUrl = (d.system_info?.base_url || 'https://app.septianfr.web.id').replace(/\/$/, '');
    const gateSlug = (st.turnstile_gate_slug || 'turnstile-gate').replace(/[^a-z0-9_-]/gi, '').toLowerCase() || 'turnstile-gate';
    const liveGateUrl = `${baseUrl}/${gateSlug}`;

    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'auth', settings: formToObj(form) } }); toast('Pengaturan Login, Registrasi & Bot Protection disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('p', { class: 'muted', text: 'Skyzz Pedia menerapkan sistem tanpa Akun Tamu (Guest Account). Semua transaksi, top up, saldo, Daget, dan profil wajib login.' }),
      el('div', { class: 'btn-group' }, [
        fieldCheck('Buka Pendaftaran Member Baru', 'registration_enabled', (st.registration_enabled ?? '1') === '1'),
        fieldCheck('Moderasi Pendaftaran Baru (Admin menyetujui akun baru)', 'registration_moderation', st.registration_moderation === '1'),
        fieldCheck('Aktifkan Login dengan Google', 'google_login_enabled', (st.google_login_enabled ?? '1') === '1'),
      ]),
      fieldInput('Google OAuth Web Client ID (verifikasi ID Token)', 'google_web_client_id', st.google_web_client_id || ''),
      el('hr', { style: 'border:none;border-top:0.5px solid var(--border);margin:14px 0' }),
      el('div', { class: 'card-head', style: 'margin-bottom:8px' }, [
        el('h4', { text: 'Cloudflare Turnstile Gate (1-File Pengirim + Penerima Anti-Spam Login/Daftar)', style: 'margin:0' }),
        pill(st.turnstile_enabled === '1' && st.has_turnstile_secret === '1' ? 'Turnstile Gate Siap' : 'Turnstile Nonaktif / Belum Lengkap', st.turnstile_enabled === '1' && st.has_turnstile_secret === '1' ? 'ok' : 'warn'),
      ]),
      el('div', { class: 'btn-group' }, [
        fieldCheck('Wajibkan Cloudflare Turnstile saat Login & Daftar', 'turnstile_enabled', st.turnstile_enabled === '1'),
        fieldCheck('Mode Ketat Gerbang URL (Blokir & Log langsung ke Log Keamanan jika bypass dari VPS/script)', 'turnstile_gate_strict', (st.turnstile_gate_strict ?? '1') === '1'),
      ]),
      el('div', { class: 'form-row' }, [
        fieldInput('Slug URL Rahasia Gerbang Turnstile (1 file turnstile-gate.php)', 'turnstile_gate_slug', gateSlug, 'text', { placeholder: 'turnstile-gate' }),
        el('div', { class: 'field' }, [
          el('label', { text: 'URL Gerbang Turnstile Aktif (Anti-Spam Sender & Receiver)' }),
          el('div', { class: 'btn-group' }, [
            el('input', { type: 'text', value: liveGateUrl, readonly: 'readonly' }),
            el('button', {
              type: 'button', class: 'btn btn-outline btn-sm', text: 'Salin',
              onClick: () => { navigator.clipboard?.writeText(liveGateUrl); toast('URL Gerbang Turnstile disalin'); },
            }),
            el('a', { class: 'btn btn-outline btn-sm', href: liveGateUrl, target: '_blank', rel: 'noopener', text: 'Buka' }),
          ]),
        ]),
      ]),
      el('div', { class: 'form-row' }, [
        fieldInput('Turnstile Site Key (Publik)', 'turnstile_site_key', st.turnstile_site_key || '', 'text', { placeholder: '0x4AAAAAAA...' }),
        fieldInput('Turnstile Secret Key Baru (kosong = pertahankan)', 'turnstile_secret_key', '', 'password', { placeholder: st.has_turnstile_secret === '1' ? 'Secret Turnstile sudah tersimpan aman di server' : 'Tempel Secret Key Cloudflare Turnstile...' }),
      ]),
      fieldCheck('Hapus Turnstile Secret Key tersimpan', 'clear_turnstile_secret', false),
      el('hr', { style: 'border:none;border-top:0.5px solid var(--border);margin:14px 0' }),
      el('div', { class: 'card-head', style: 'margin-bottom:8px' }, [
        el('h4', { text: 'Google reCAPTCHA v3 (Proteksi Semua Form & Route GET / POST Lainnya)', style: 'margin:0' }),
        pill(st.has_recaptcha_v3_secret === '1' ? 'Secret Tersimpan' : 'Belum Diisi', st.has_recaptcha_v3_secret === '1' ? 'ok' : 'info'),
      ]),
      el('div', { class: 'btn-group' }, [
        fieldCheck('Aktifkan reCAPTCHA v3 saat Login & Daftar', 'recaptcha_v3_enabled', st.recaptcha_v3_enabled === '1'),
        fieldCheck('Wajibkan reCAPTCHA v3 pada SEMUA form & route GET/POST lainnya', 'recaptcha_v3_all_forms', st.recaptcha_v3_all_forms === '1'),
        fieldCheck('Paksa juga untuk APK Native (nonaktif = APK resmi bertanda tangan lolos otomatis)', 'recaptcha_v3_require_apk', st.recaptcha_v3_require_apk === '1'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('reCAPTCHA v3 Site Key', 'recaptcha_v3_site_key', st.recaptcha_v3_site_key || ''),
        fieldInput('reCAPTCHA v3 Secret Key Baru (kosong = pertahankan)', 'recaptcha_v3_secret_key', '', 'password', { placeholder: st.has_recaptcha_v3_secret === '1' ? 'Secret reCAPTCHA v3 sudah tersimpan aman' : 'Tempel Secret Key reCAPTCHA v3...' }),
        fieldSelect('Skor Minimum reCAPTCHA v3', 'recaptcha_v3_min_score', [['0.3', '0.3 (Longgar)'], ['0.5', '0.5 (Seimbang - Default)'], ['0.7', '0.7 (Ketat)'], ['0.8', '0.8 (Sangat Ketat)']], st.recaptcha_v3_min_score || '0.5'),
      ]),
      fieldCheck('Hapus reCAPTCHA v3 Secret Key tersimpan', 'clear_recaptcha_v3_secret', false),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Pengaturan Autentikasi & Bot Protection' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Pengaturan Login, Registrasi, Turnstile Gate & Google reCAPTCHA v3' }),
        pill(st.has_turnstile_secret === '1' ? 'Turnstile Secret Tersimpan' : 'Turnstile Belum Diset', st.has_turnstile_secret === '1' ? 'ok' : 'info'),
      ]),
      form,
    ]));
  });

  // 35. Keamanan, Google Play Integrity & Risk Policy Engine
  registerRenderer('keamanan', (ws, d) => {
    const st = d.app_config?.settings || {};
    const policyOpts = [['allow', 'Allow (Izinkan)'], ['warn', 'Warn (Peringatan)'], ['limit_trx', 'Limit Trx (Batasi Transaksi)'], ['extra_verify', 'Extra Verify (Wajib Verifikasi)'], ['block_login', 'Block / Tolak Akses APK']];
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'security', settings: formToObj(form) } }); toast('Kebijakan keamanan & Google Play Integrity disimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'btn-group' }, [
        fieldCheck('PIN Kunci Aplikasi', 'pin_app_enabled', (st.pin_app_enabled ?? '1') === '1'),
        fieldCheck('PIN Transaksi Saldo', 'pin_trx_enabled', (st.pin_trx_enabled ?? '1') === '1'),
        fieldCheck('Kunci Biometrik (Sidik Jari/Face)', 'biometric_enabled', (st.biometric_enabled ?? '1') === '1'),
        fieldCheck('Wajib Instalasi Google Play Store (Tolak Sideload APK)', 'require_play_store_install', st.require_play_store_install === '1'),
        fieldCheck('Kunci Sesi ke Device UUID (Session Device Binding)', 'enforce_device_session_binding', (st.enforce_device_session_binding ?? '1') !== '0'),
        fieldCheck('Wajib Header Anti-Replay pada Mutasi Sensitif', 'strict_anti_replay', (st.strict_anti_replay ?? '1') !== '0'),
        fieldCheck('Wajibkan Play Integrity Valid & Challenge Bind Saat Daftar Akun', 'strict_register_play_integrity', st.strict_register_play_integrity === '1'),
        fieldCheck('Wajibkan Proxy Cloudflare (Tolak Direct IP Origin Bypass — hanya aktifkan jika domain sudah di belakang Cloudflare!)', 'enforce_cloudflare', st.enforce_cloudflare === '1'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Maksimal Perangkat / Akun', 'max_devices_per_user', st.max_devices_per_user || '3', 'number'),
        fieldInput('Maksimal Gagal Login (per 15m)', 'max_login_attempts', st.max_login_attempts || '5', 'number'),
        fieldInput('Google Cloud Project Number (Play Integrity)', 'play_integrity_project_number', st.play_integrity_project_number || '', 'number'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('APK Signing SHA-256 Resmi (multi cert pisah koma)', 'apk_expected_sha256', st.apk_expected_sha256 || '', 'text', { placeholder: 'SHA256 Upload & Google Play App Signing pisah koma' }),
        fieldInput('Ambang Risk Score Limit Transaksi (0-100)', 'risk_score_limit_threshold', st.risk_score_limit_threshold || '50', 'number'),
        fieldInput('Ambang Risk Score Blokir Total (0-100)', 'risk_score_block_threshold', st.risk_score_block_threshold || '80', 'number'),
      ]),
      el('div', { class: 'form-row' }, [
        fieldSelect('Kebijakan Google Play Integrity Fail', 'risk_policy_play_integrity', policyOpts, st.risk_policy_play_integrity || 'warn'),
        fieldSelect('Kebijakan Emulator', 'risk_policy_emulator', policyOpts, st.risk_policy_emulator || 'warn'),
      ]),
      el('div', { class: 'form-row' }, [
        fieldSelect('Kebijakan Mode Pengembangan / USB Debugging', 'risk_policy_dev_mode', policyOpts, st.risk_policy_dev_mode || 'block_login'),
        fieldSelect('Kebijakan Perangkat Rooted / Magisk', 'risk_policy_root', policyOpts, st.risk_policy_root || 'block_login'),
      ]),
      el('div', { class: 'form-row' }, [
        fieldSelect('Kebijakan Debugger', 'risk_policy_debugger', policyOpts, st.risk_policy_debugger || 'block_login'),
        fieldSelect('Kebijakan Modifikasi HP / Hooking (Xposed/Frida) & Tamper APK', 'risk_policy_tamper', policyOpts, st.risk_policy_tamper || 'block_login'),
      ]),
      el('div', { class: 'form-row' }, [
        fieldSelect('Kebijakan VPN / Proxy Jaringan', 'risk_policy_vpn', policyOpts, st.risk_policy_vpn || 'block_login'),
        fieldSelect('Kebijakan Sertifikat CA Pengguna / Sniffer (HttpCanary/MITM)', 'risk_policy_mitm_cert', policyOpts, st.risk_policy_mitm_cert || 'block_login'),
      ]),
      fieldInput(
        'Google Play Integrity Service Account JSON Baru (kosongkan jika tidak ingin mengubah)',
        'play_integrity_service_account_json',
        '',
        'textarea',
        { class: 'code', placeholder: st.has_play_integrity_sa === '1' ? 'Service Account Play Integrity sudah tersimpan aman di server (private key tersembunyi)' : 'Tempel JSON Service Account Google Cloud yang memiliki izin Play Integrity API...' }
      ),
      fieldCheck('Hapus Play Integrity Service Account JSON tersimpan', 'clear_play_integrity_sa', false),
      el('p', { class: 'muted', text: 'Proteksi Ketat Berlapis: APK memverifikasi sertifikat PackageManager + pembacaan ZIP langsung, TracerPid/Frida/Xposed, clone/virtual space, VPN, MITM CA, serta challenge Play Integrity. Server menolak seluruh transaksi/login jika identity_mismatch, signature_mismatch, signature_spoofed, hooking, MITM, atau skor risiko melampaui ambang batas.' }),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Kebijakan Keamanan & Play Integrity' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Keamanan Aplikasi, Google Play Integrity & Risk Policy Engine' }),
        pill(st.has_play_integrity_sa === '1' ? 'Play Integrity SA Tersimpan' : 'Play Integrity SA Belum Diisi', st.has_play_integrity_sa === '1' ? 'ok' : 'warn'),
      ]),
      form,
    ]));
  });

  // 36. Privacy Policy & Terms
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

  // 37. Penghapusan Akun (Otomatis + Audit Log)
  registerRenderer('hapus_akun', (ws, d) => {
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Log Penghapusan Akun Otomatis (${(d.deletion_logs || []).length})` })]),
      el('p', { class: 'muted', text: 'Penghapusan akun member melalui APK maupun web /akun/account-deletion berjalan otomatis setelah re-autentikasi: seluruh sesi dicabut, data pribadi dianonimkan, dan catatan keuangan tetap aman untuk audit.' }),
      makeTable(['ID', 'User ID', 'Email (Hash/Anonym)', 'Alasan', 'Sumber', 'IP', 'Waktu'], (d.deletion_logs || []).map((r) => [
        r.id, r.original_user_id || r.user_id || '-', r.email_hash ? String(r.email_hash).slice(0, 16) + '...' : '-', r.reason || '-', pill(r.source || r.channel || 'app_auto', 'info'), r.ip_address || '-', r.deleted_at,
      ])),
    ]));
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Permintaan Penghapusan Akun Manual (${(d.account_deletions || []).length})` })]),
      makeTable(['ID', 'Email', 'Alasan', 'Status', 'Diajukan', 'Aksi'], (d.account_deletions || []).map((r) => [
        r.id, r.email, r.reason || '-', statusPill(r.status), r.requested_at,
        r.status === 'pending' ? el('div', { class: 'btn-group' }, [
          el('button', { class: 'btn btn-danger btn-sm', text: 'Selesaikan Hapus Akun', onClick: async () => { if (!confirm('Nonaktifkan & hapus akun ' + r.email + '?')) return; try { await api(`/admin/account-deletions/${r.id}/process`, { method: 'POST', json: { status: 'completed' } }); toast('Akun telah dihapus & sesi dicabut'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
          el('button', { class: 'btn btn-outline btn-sm', text: 'Tolak', onClick: async () => { try { await api(`/admin/account-deletions/${r.id}/process`, { method: 'POST', json: { status: 'rejected' } }); toast('Permintaan ditolak'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
        ]) : pill('Diproses', 'info'),
      ])),
    ]));
  });

  // 38. Admin & Hak Akses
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

  // 40. Log Aktivitas (Admin + API + Cron)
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

  // 41. Log Error & Anomali Keamanan
  registerRenderer('log_error', (ws, d) => {
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Log Event Keamanan & Risk Policy (${(d.security_events || []).length})` }),
        el('button', { class: 'btn btn-outline btn-sm', text: 'Bersihkan (>30 Hari)', onClick: async () => { try { await api('/admin/logs/clear', { method: 'POST', json: { target: 'security_events' } }); toast('Log keamanan lama dibersihkan'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
      ]),
      makeTable(['Waktu', 'Event / Endpoint', 'Skor / Keputusan', 'Cert / Play Integrity', 'Device / Package', 'IP & Metadata'], (d.security_events || []).map((se) => [
        se.created_at,
        `${se.event_type || '-'} (${se.endpoint || '-'})`,
        el('div', {}, [
          pill(`Skor: ${se.risk_score ?? 0}`, Number(se.risk_score || 0) >= 80 ? 'err' : Number(se.risk_score || 0) >= 50 ? 'warn' : 'info'),
          ' ',
          statusPill(se.decision === 'block' || se.action_taken === 'block_login' ? 'error' : (se.decision || se.action_taken || 'warn')),
        ]),
        `Cert: ${se.cert_status || '-'} • PI: ${se.integrity_verdict || '-'}`,
        `${se.device_uuid || '-'} (${se.package_claimed || '-'})`,
        `${se.ip_address || '-'} • ${se.meta_json || se.details_json || '-'}`,
      ])),
    ]));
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

  // 4. Akun Dinonaktifkan / Suspended
  registerRenderer('akun_suspend', (ws, d) => {
    const list = (d.users || []).filter((u) => u.status === 'suspended');
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Akun Dinonaktifkan / Tersuspend (${list.length})` })]),
      makeTable(['ID', 'Nama', 'Email', 'Tipe', 'Alasan Suspend', 'Tanggal', 'Aksi'], list.map((u) => [
        u.id, u.full_name, u.email, pill(u.suspension_type || 'temporary', u.suspension_type === 'permanent' ? 'err' : 'warn'),
        u.suspension_reason || '-', u.suspended_at || '-',
        el('button', {
          class: 'btn btn-ok btn-sm', text: 'Aktifkan Kembali',
          onClick: async () => {
            if (!confirm('Aktifkan kembali akun ' + u.email + '?')) return;
            try {
              await api('/admin/users/save', { method: 'POST', json: { id: u.id, full_name: u.full_name, email: u.email, phone: u.phone || '', membership_id: u.membership_id, status: 'active' } });
              toast('Akun diaktifkan kembali');
              await refreshData();
            } catch (e) { toast(e.message, 'err'); }
          },
        }),
      ])),
    ]));
  });

  // 5. Permintaan Banding
  registerRenderer('banding', (ws, d) => {
    const list = d.appeals || [];
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Permintaan Banding Akun (${list.length})` })]),
      makeTable(['ID', 'Email / Nama', 'Pesan Banding', 'Status', 'Balasan Admin', 'Waktu', 'Aksi'], list.map((ap) => [
        ap.id, `${ap.email} (${ap.user_name || '-'})`, ap.message, statusPill(ap.status), ap.admin_note || ap.admin_response || '-', ap.created_at,
        ap.status === 'pending' ? el('div', { class: 'btn-group' }, [
          el('button', {
            class: 'btn btn-ok btn-sm', text: 'Setujui & Aktifkan',
            onClick: async () => {
              const rep = prompt('Catatan balasan untuk member:', 'Banding disetujui, akun Anda telah diaktifkan kembali.');
              if (rep === null) return;
              try { await api(`/admin/appeals/${ap.id}/process`, { method: 'POST', json: { status: 'approved', admin_note: rep } }); toast('Banding disetujui'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
            },
          }),
          el('button', {
            class: 'btn btn-danger btn-sm', text: 'Tolak',
            onClick: async () => {
              const rep = prompt('Alasan penolakan banding:', 'Banding belum dapat disetujui.');
              if (rep === null) return;
              try { await api(`/admin/appeals/${ap.id}/process`, { method: 'POST', json: { status: 'rejected', admin_note: rep } }); toast('Banding ditolak'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
            },
          }),
        ]) : pill('Selesai', 'info'),
      ])),
    ]));
  });

  // 21. Skyzz Daget
  registerRenderer('daget', (ws, d) => {
    const baseUrl = (d.system_info?.base_url || 'https://app.septianfr.web.id').replace(/\/$/, '');
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          const obj = formToObj(form);
          obj.total_amount = Number(obj.total_amount);
          obj.max_recipients = Number(obj.max_recipients);
          obj.is_active = Boolean(obj.is_active);
          const r = await api('/admin/dagets/save', { method: 'POST', json: obj });
          toast(r.message + (r.data?.share_url ? ' — ' + r.data.share_url : ''));
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('input', { type: 'hidden', name: 'id', value: '' }),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Judul Skyzz Daget', 'title', 'Daget Promo Skyzz Pedia', 'text', { required: true }),
        fieldInput('Kode Kustom (kosong = otomatis)', 'code', ''),
        fieldSelect('Mode Pembagian', 'split_mode', [['random', 'Acak (Random)'], ['equal', 'Rata (Equal)']], 'random'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Total Saldo Dibagikan (Rp)', 'total_amount', '50000', 'number', { required: true, min: '1000' }),
        fieldInput('Maksimal Penerima (Kuota)', 'max_recipients', '10', 'number', { required: true, min: '1' }),
        fieldInput('PIN Klaim Opsional (4-6 digit)', 'pin', '', 'password'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Catatan / Ucapan', 'description', 'Selamat mendapatkan saldo gratis dari Skyzz Pedia!'),
        fieldSelect('Gaya Kartu & Hero Tautan Daget', 'custom_style', [['ocean', 'Ocean Blue'], ['sunset', 'Sunset Orange'], ['emerald', 'Emerald Green'], ['royal', 'Royal Indigo'], ['gold', 'Gold Luxury']], 'ocean'),
        fieldSelect('Visibilitas Daget', 'visibility', [['public', 'Publik (Tampil di Feed APK)'], ['private', 'Privat (Khusus Link/Kode)']], 'private'),
      ]),
      el('div', { class: 'form-row' }, [
        fieldInput('Kedaluwarsa (YYYY-MM-DD HH:MM:SS)', 'expires_at', ''),
        el('div', { class: 'btn-group', style: 'align-items:center' }, [
          fieldCheck('Status Daget Aktif', 'is_active', true),
        ]),
      ]),
      el('div', { class: 'btn-group' }, [
        el('button', { type: 'submit', class: 'btn btn-primary', text: 'Buat / Simpan Skyzz Daget' }),
        el('button', { type: 'button', class: 'btn btn-outline', text: 'Reset Form', onClick: () => { form.reset(); form.elements.id.value = ''; } }),
      ]),
    ]);

    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Buat Tautan Saldo SKYZZ DAGET' })]), form]));
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Daftar Skyzz Daget (${(d.dagets || []).length})` })]),
      makeTable(['Kode & Tautan', 'Judul', 'Total / Sisa', 'Klaim', 'Mode, Gaya & Visibilitas', 'Status', 'Aksi'], (d.dagets || []).map((dg) => [
        el('a', { href: `${baseUrl}/daget/${dg.code}`, target: '_blank', rel: 'noopener', text: dg.code }),
        dg.title, `${A.fmtRp(dg.total_amount)} / ${A.fmtRp(dg.remaining_amount)}`, `${dg.claimed_count} / ${dg.max_recipients}`,
        el('div', { class: 'btn-group' }, [pill(dg.split_mode || 'random', 'info'), pill(dg.custom_style || 'ocean', 'ok'), pill((dg.visibility || 'private').toUpperCase(), dg.visibility === 'public' ? 'ok' : 'warn')]),
        statusPill(Number(dg.is_active) === 1 ? 'active' : 'inactive'),
        el('div', { class: 'btn-group' }, [
          el('button', { class: 'btn btn-outline btn-sm', text: 'Salin Link', onClick: () => { navigator.clipboard?.writeText(`${baseUrl}/daget/${dg.code}`); toast('Tautan Daget disalin'); } }),
          el('button', {
            class: 'btn btn-outline btn-sm', text: 'Edit',
            onClick: () => {
              form.elements.id.value = dg.id;
              form.elements.title.value = dg.title || '';
              form.elements.code.value = dg.code || '';
              form.elements.split_mode.value = dg.split_mode || 'random';
              form.elements.custom_style.value = dg.custom_style || 'ocean';
              form.elements.visibility.value = dg.visibility || 'private';
              form.elements.total_amount.value = dg.total_amount || 1000;
              form.elements.max_recipients.value = dg.max_recipients || 1;
              form.elements.description.value = dg.description || '';
              form.elements.expires_at.value = dg.expires_at || '';
              form.elements.is_active.checked = Number(dg.is_active) === 1;
              window.scrollTo({ top: 0, behavior: 'smooth' });
            },
          }),
          el('button', { class: 'btn btn-danger btn-sm', text: 'Nonaktifkan', onClick: async () => { try { await api('/admin/dagets/' + dg.id, { method: 'DELETE' }); toast('Daget dinonaktifkan'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
        ]),
      ])),
    ]));
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Riwayat Klaim Daget Terbaru (${(d.daget_claims || []).length})` })]),
      makeTable(['Kode Daget', 'Penerima', 'Nominal', 'Waktu'], (d.daget_claims || []).map((c) => [c.daget_code, c.user_name, A.fmtRp(c.amount), c.claimed_at])),
    ]));
  });

  // 22. Struk & Mode Proses Default (Manual/Auto)
  registerRenderer('struk_mode', (ws, d) => {
    const st = d.app_config?.settings || {};
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'operations', settings: formToObj(form) } }); toast('Mode proses & template struk tersimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row' }, [
        fieldSelect('Mode Default Top Up Saldo', 'default_topup_mode', [['manual', 'MANUAL (Default — Wajib Verifikasi Admin)'], ['auto', 'AUTO (Gateway Otomatis)']], st.default_topup_mode || 'manual'),
        fieldSelect('Mode Default Transaksi PPOB', 'default_transaction_mode', [['manual', 'MANUAL (Default — Verifikasi Admin)'], ['auto', 'AUTO (Kirim H2H Otomatis)']], st.default_transaction_mode || 'manual'),
      ]),
      el('p', { class: 'muted', text: 'Prioritas resolusi mode PPOB: Produk -> Kategori -> Provider -> Default Global di atas. Prioritas Top Up: Metode Pembayaran -> Default Global di atas.' }),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Header Struk', 'receipt_header', st.receipt_header || 'SKYZZ PEDIA — STRUK RESMI'),
        fieldInput('Teks Support Struk', 'receipt_support_text', st.receipt_support_text || 'Bantuan: https://app.septianfr.web.id'),
        fieldSelect('Ukuran Kertas Thermal Default', 'receipt_paper_size', [['58mm', 'Thermal 58mm'], ['80mm', 'Thermal 80mm']], st.receipt_paper_size || '58mm'),
      ]),
      fieldInput('Footer Struk', 'receipt_footer', st.receipt_footer || 'Terima kasih telah bertransaksi di Skyzz Pedia. Simpan struk ini sebagai bukti pembayaran sah.'),
      fieldCheck('Tampilkan QR Verifikasi pada Struk PDF/Gambar', 'receipt_show_qr', (st.receipt_show_qr ?? '1') === '1'),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Pengaturan Mode & Struk' }),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Pengaturan Default Manual/Auto & Template Struk' })]), form]));
  });

  // 24. Dokumentasi Shortcode
  registerRenderer('shortcode_docs', (ws, d) => {
    const catalog = d.shortcodes || {};
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: 'Referensi Lengkap Shortcode Custom Page Engine' })]),
      el('p', { class: 'muted', text: 'Gunakan shortcode di bawah ini pada editor Custom Pages. Klik chip shortcode untuk menyalinnya ke clipboard.' }),
      ...Object.entries(catalog).map(([group, groupObj]) => el('div', { style: 'margin-bottom:18px' }, [
        el('h4', { text: group, style: 'margin:0 0 8px;color:var(--primary)' }),
        makeTable(['Shortcode (Klik untuk Salin)', 'Fungsi / Output'], Object.entries(groupObj || {}).map(([sc, desc]) => [
          el('button', {
            type: 'button', class: 'chip', text: sc,
            onClick: () => { navigator.clipboard?.writeText(sc); toast('Disalin: ' + sc); },
          }),
          desc,
        ])),
      ])),
    ]));
  });

  // 27. Deep Link & Verified Android App Links Builder
  registerRenderer('deeplink', (ws, d) => {
    const baseUrl = (d.system_info?.base_url || 'https://app.septianfr.web.id').replace(/\/$/, '');
    const st = d.app_config?.settings || {};

    const alForm = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try { await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'applinks', settings: formToObj(alForm) } }); toast('SHA-256 AssetLinks tersimpan'); await refreshData(); } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      fieldInput('SHA-256 Cert Fingerprints untuk /.well-known/assetlinks.json (pisahkan koma jika >1)', 'assetlinks_sha256_fingerprints', st.assetlinks_sha256_fingerprints || ''),
      el('div', { class: 'btn-group' }, [
        el('button', { type: 'submit', class: 'btn btn-primary btn-sm', text: 'Simpan Fingerprints App Links' }),
        el('a', { class: 'btn btn-outline btn-sm', href: '/.well-known/assetlinks.json', target: '_blank', rel: 'noopener', text: 'Buka /.well-known/assetlinks.json' }),
      ]),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Verifikasi Android App Links (assetlinks.json)' })]), alForm]));

    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          const r = await api('/admin/deeplinks/save', { method: 'POST', json: formToObj(form) });
          toast('App Link tersimpan: ' + (r.data?.url || ''));
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('input', { type: 'hidden', name: 'id', value: '' }),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Alias (/open/<alias>)', 'alias_code', ''),
        fieldSelect('Tipe Target Internal', 'target_type', [['custom_page', 'Custom Page'], ['product', 'Produk (ID)'], ['category', 'Kategori (ID)'], ['daget', 'Skyzz Daget (Kode)'], ['topup', 'Halaman Top Up'], ['transaction', 'Riwayat Transaksi'], ['profile', 'Profil Member'], ['home', 'Beranda Utama']], 'custom_page'),
        fieldInput('Target Value (page_id / ID / kode)', 'target_value', 'beranda', 'text', { required: true }),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Judul / Label', 'title', ''),
        fieldSelect('Jenis Tautan', 'link_type', [['dynamic', 'Dynamic Link'], ['one_time', 'One-Time (Sekali Pakai)'], ['expiring', 'Expiring (Batas Waktu)'], ['campaign', 'Campaign Promo'], ['referral', 'Referral'], ['claim', 'Klaim Hadiah'], ['custom_page', 'Custom Page'], ['static', 'Static Link']], 'dynamic'),
        fieldInput('Maksimal Klik (kosong = tak terbatas)', 'max_uses', '', 'number'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('UTM Source (opsional)', 'utm_source', ''),
        fieldInput('Kedaluwarsa (YYYY-MM-DD HH:MM:SS)', 'expires_at', ''),
        fieldCheck('Aktif', 'is_active', true),
      ]),
      el('div', { class: 'btn-group' }, [
        el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan App Link' }),
        el('button', { type: 'button', class: 'btn btn-outline', text: 'Reset Form', onClick: () => { form.reset(); form.elements.id.value = ''; } }),
      ]),
    ]);
    ws.appendChild(el('div', { class: 'card' }, [el('div', { class: 'card-head' }, [el('h3', { text: 'Verified App Links Builder (Anti Open-Redirect)' })]), form]));
    ws.appendChild(el('div', { class: 'card' }, [
      makeTable(['Tautan /open/', 'Jenis', 'Target', 'Klik', 'Status', 'Aksi'], (d.deeplinks || []).map((dl) => {
        const alias = dl.alias_code || dl.alias || '';
        return [
          el('a', { href: `${baseUrl}/open/${alias}`, target: '_blank', rel: 'noopener', text: `/open/${alias}` }),
          pill(dl.link_type || 'dynamic', 'info'),
          `${dl.target_type}: ${dl.target_value}`, `${dl.use_count || 0}${dl.max_uses ? ' / ' + dl.max_uses : ''}`,
          statusPill(Number(dl.is_active) === 1 ? 'active' : 'inactive'),
          el('div', { class: 'btn-group' }, [
            el('button', { class: 'btn btn-outline btn-sm', text: 'Salin', onClick: () => { navigator.clipboard?.writeText(`${baseUrl}/open/${alias}`); toast('Link disalin'); } }),
            el('button', {
              class: 'btn btn-outline btn-sm', text: 'Edit',
              onClick: () => {
                let parsedParams = {};
                try { parsedParams = JSON.parse(dl.params_json || '{}') || {}; } catch (_) {}
                form.elements.id.value = dl.id;
                form.elements.alias_code.value = alias;
                form.elements.target_type.value = dl.target_type || 'custom_page';
                form.elements.target_value.value = dl.target_value || '';
                form.elements.title.value = dl.title || '';
                form.elements.link_type.value = dl.link_type || 'dynamic';
                form.elements.max_uses.value = dl.max_uses || '';
                form.elements.utm_source.value = parsedParams.utm_source || '';
                form.elements.expires_at.value = dl.expires_at || '';
                form.elements.is_active.checked = Number(dl.is_active) === 1;
                window.scrollTo({ top: 0, behavior: 'smooth' });
              },
            }),
            el('button', { class: 'btn btn-danger btn-sm', text: 'Hapus', onClick: async () => { try { await api('/admin/deeplinks/' + dl.id, { method: 'DELETE' }); toast('App Link dihapus'); await refreshData(); } catch (e) { toast(e.message, 'err'); } } }),
          ]),
        ];
      })),
    ]));
  });

  // 30. Perangkat & FCM Device ID Management
  registerRenderer('devices', (ws, d) => {
    const fcmList = d.firebase_devices || [];
    const devList = d.user_devices || [];
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Perangkat Terdaftar & Token FCM (${fcmList.length})` }),
        pill('Siap Push: ' + (d.stats?.fcm_ready_devices || 0), 'ok'),
      ]),
      makeTable(['Device UUID', 'Member', 'Model & OS', 'Versi APK', 'Token FCM / Channel', 'IP', 'Aksi'], fcmList.map((fd) => [
        fd.device_uuid, fd.user_name ? `${fd.user_name} (${fd.user_email})` : 'Pengunjung (Belum Login)',
        `${fd.device_name || '-'} (${fd.os_version || 'Android'})`, fd.app_version || '-',
        fd.fcm_token ? pill(String(fd.fcm_token).slice(0, 18) + '...', 'ok') : pill('Built-In Device-ID Aktif', 'info'),
        fd.last_ip || '-',
        el('button', {
          class: 'btn btn-primary btn-sm', text: 'Kirim Notif',
          onClick: async () => {
            const title = prompt('Judul notifikasi ke ' + fd.device_uuid + ':', 'Info Skyzz Pedia');
            if (!title) return;
            const body = prompt('Isi pesan notifikasi:', 'Halo! Ada pembaruan untuk perangkat Anda.');
            if (!body) return;
            try {
              const r = await api('/admin/notifications/send', { method: 'POST', json: { target_type: 'device', target_device_uuid: fd.device_uuid, title, body, channel_id: 'promos', target_page_id: 'beranda' } });
              toast(r.message);
              await refreshData();
            } catch (e) { toast(e.message, 'err'); }
          },
        }),
      ])),
    ]));
    const activeSessions = d.active_sessions || [];
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Sesi Login Aktif Pengguna (${activeSessions.length})` }),
        pill('Terikat Device UUID', 'info'),
      ]),
      makeTable(['ID Sesi', 'Member', 'Device UUID', 'Perangkat & OS', 'IP Terakhir', 'Kedaluwarsa', 'Aksi'], activeSessions.map((ss) => [
        '#' + ss.id,
        ss.user_name ? `${ss.user_name} (${ss.user_email})` : `User #${ss.user_id}`,
        ss.device_uuid || '-',
        `${ss.device_name || '-'} ${ss.os_version ? '(' + ss.os_version + ')' : ''}`,
        ss.last_ip || '-',
        ss.access_expires_at || '-',
        el('button', {
          class: 'btn btn-danger btn-sm', text: 'Cabut Sesi',
          onClick: async () => {
            if (!confirm('Cabut sesi login #' + ss.id + ' untuk ' + (ss.user_name || ss.device_uuid) + '?')) return;
            try { const r = await api(`/admin/sessions/${ss.id}/revoke`, { method: 'POST' }); toast(r.message); await refreshData(); } catch (e) { toast(e.message, 'err'); }
          },
        }),
      ])),
    ]));
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Manajemen Perangkat Member & Blokir (${devList.length})` })]),
      makeTable(['Device UUID', 'Member', 'Model', 'OS', 'IP Terakhir', 'Status', 'Aksi'], devList.map((dv) => [
        dv.device_uuid, dv.user_name || '-', dv.device_name || '-', dv.os_version || '-', dv.last_ip || '-',
        statusPill(dv.is_blocked ? 'suspended' : 'active'),
        el('button', {
          class: dv.is_blocked ? 'btn btn-ok btn-sm' : 'btn btn-danger btn-sm',
          text: dv.is_blocked ? 'Buka Blokir' : 'Blokir Device',
          onClick: async () => {
            try { const r = await api(`/admin/devices/${dv.id}/toggle`, { method: 'POST' }); toast(r.message); await refreshData(); } catch (e) { toast(e.message, 'err'); }
          },
        }),
      ])),
    ]));
  });

  // 39. Diagnostik Sistem, Tabel Database & Backup SQL
  registerRenderer('diagnostik', (ws, d) => {
    const diagHost = el('div');
    const runDiag = async () => {
      clearEl(diagHost);
      diagHost.appendChild(el('p', { class: 'muted', text: 'Memeriksa sistem...' }));
      try {
        const r = await api('/admin/system-diagnostics');
        clearEl(diagHost);
        diagHost.appendChild(makeTable(['Pemeriksaan', 'Status'], (r.data.checks || []).map((c) => [c.name, statusPill(c.ok ? 'ok' : 'error')])));
      } catch (e) { diagHost.textContent = e.message; }
    };
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Diagnostik Server & Backup SQL Konfigurasi' }),
        el('div', { class: 'btn-group' }, [
          el('button', { class: 'btn btn-outline btn-sm', text: 'Jalankan Diagnostik', onClick: runDiag }),
          el('button', {
            class: 'btn btn-primary btn-sm', text: 'Download Backup SQL',
            onClick: async () => {
              try {
                const resp = await fetch('/api/v1/admin/backup/export', { headers: { Authorization: 'Bearer ' + A.state.token } });
                if (!resp.ok) throw new Error('Gagal mengunduh backup SQL');
                const blob = await resp.blob();
                const url = URL.createObjectURL(blob);
                const a = el('a', { href: url, download: 'skyzz_pedia_backup.sql' });
                document.body.appendChild(a); a.click(); a.remove(); URL.revokeObjectURL(url);
                toast('Backup SQL berhasil diunduh');
              } catch (e) { toast(e.message, 'err'); }
            },
          }),
        ]),
      ]),
      diagHost,
    ]));
    runDiag();

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Diagnostik Tabel Database (${(d.database_tables || []).length} Tabel)` })]),
      makeTable(['Nama Tabel', 'Engine', 'Jumlah Baris', 'Ukuran Data', 'Collation'], (d.database_tables || []).map((t) => [
        t.Name, t.Engine || '-', String(t.Rows || 0), Math.round(Number(t.Data_length || 0) / 1024) + ' KB', t.Collation || '-',
      ])),
    ]));
  });
})();
