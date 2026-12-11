/* Skyzz Pedia Admin Panel - Notifications, FCM + OneSignal & Queue Monitor */
'use strict';

(() => {
  const A = window.SkyzzAdmin;
  const { el, pill, statusPill, toast, api, registerRenderer, fieldInput, fieldSelect, fieldCheck, formToObj, makeTable, refreshData } = A;

  const NOTIF_EVENTS = [
    ['notif_event_topup_created', 'Top Up Dibuat'],
    ['notif_event_topup_pending', 'Top Up Menunggu Verifikasi'],
    ['notif_event_topup_success', 'Top Up Berhasil Masuk Saldo'],
    ['notif_event_topup_failed', 'Top Up Gagal / Dibatalkan'],
    ['notif_event_trx_pending', 'Transaksi PPOB Diproses / Pending'],
    ['notif_event_trx_success', 'Transaksi PPOB Sukses'],
    ['notif_event_trx_failed', 'Transaksi PPOB Gagal / Refund'],
    ['notif_event_qris_transfer', 'Bayar QRIS dari Saldo (Sukses / Gagal)'],
    ['notif_event_membership', 'Aktivasi / Upgrade Membership'],
    ['notif_event_daget', 'Skyzz Daget Publik Baru'],
    ['notif_event_admin', 'Pengumuman & Keputusan Banding Admin'],
  ];

  // 33. Firebase FCM + OneSignal + Event Toggles
  registerRenderer('firebase', (ws, d) => {
    const st = d.app_config?.settings || {};
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'firebase', settings: formToObj(form) } });
          toast('Konfigurasi Push Notification (FCM & OneSignal) disimpan');
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row' }, [
        fieldSelect('Provider Push Utama', 'notification_provider', [
          ['fcm', 'Firebase Cloud Messaging (FCM HTTP v1)'],
          ['onesignal', 'OneSignal Push API'],
        ], st.notification_provider || 'fcm'),
        fieldInput('Firebase Project ID', 'fcm_project_id', st.fcm_project_id || ''),
      ]),
      el('div', { class: 'btn-group', style: 'margin-bottom:10px' }, [
        fieldCheck('Aktifkan Firebase Cloud Messaging (FCM HTTP v1)', 'firebase_enabled', st.firebase_enabled === '1'),
        fieldCheck('Aktifkan OneSignal Push Notification', 'onesignal_enabled', st.onesignal_enabled === '1'),
      ]),
      fieldInput(
        'Path File Service Account FCM di Server (Opsional, contoh: /home/user/secrets/fcm-sa.json)',
        'fcm_service_account_path',
        st.fcm_service_account_path || '',
        'text',
        { placeholder: '/home/.../firebase-service-account.json' }
      ),
      fieldInput(
        'Atau Tempel Service Account JSON Baru (kosongkan jika sudah tersimpan atau memakai Path)',
        'fcm_service_account_json',
        '',
        'textarea',
        { class: 'code', placeholder: st.has_fcm_sa === '1' ? 'Service Account JSON sudah tersimpan aman di server' : 'Tempel JSON Service Account Firebase...' }
      ),
      fieldCheck('Hapus Service Account JSON FCM tersimpan', 'clear_fcm_sa', false),
      el('hr', { style: 'border:none;border-top:0.5px solid var(--border);margin:14px 0' }),
      el('div', { class: 'form-row' }, [
        fieldInput('OneSignal App ID', 'onesignal_app_id', st.onesignal_app_id || '69b537e3-dfd6-48d3-a677-19331c3f6f89'),
        fieldInput(
          st.has_onesignal_rest_key === '1'
            ? 'OneSignal REST API Key (Tersimpan — kosongkan jika tetap)'
            : 'OneSignal REST API Key (Rahasia Server)',
          'onesignal_rest_api_key',
          '',
          'password',
          { placeholder: st.has_onesignal_rest_key === '1' ? 'REST Key sudah tersimpan aman' : 'Tempel OneSignal REST API Key...' }
        ),
      ]),
      fieldCheck('Hapus OneSignal REST API Key tersimpan', 'clear_onesignal_rest_key', false),
      el('hr', { style: 'border:none;border-top:0.5px solid var(--border);margin:14px 0' }),
      el('h4', { text: 'Filter Event Notifikasi Otomatis (Centang untuk Mengaktifkan)', style: 'margin:0 0 8px' }),
      el('div', { class: 'form-row' }, NOTIF_EVENTS.map(([k, lbl]) => fieldCheck(lbl, k, st[k] !== '0'))),
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Pengaturan Push Notification' }),
    ]);

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Integrasi Push Notification (FCM HTTP v1 & OneSignal)' }),
        el('div', { class: 'btn-group' }, [
          pill(st.has_fcm_sa === '1' || st.fcm_service_account_path ? 'FCM Siap' : 'FCM Belum Lengkap', (st.has_fcm_sa === '1' || st.fcm_service_account_path) ? 'ok' : 'warn'),
          pill(st.onesignal_enabled === '1' && st.has_onesignal_rest_key === '1' ? 'OneSignal Siap' : 'OneSignal Opsional', (st.onesignal_enabled === '1' && st.has_onesignal_rest_key === '1') ? 'ok' : 'info'),
        ]),
      ]),
      form,
    ]));
  });

  // 29. Notifikasi Push & Queue Monitor
  registerRenderer('notifikasi', (ws, d) => {
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          const r = await api('/admin/notifications/send', { method: 'POST', json: formToObj(form) });
          toast(r.message);
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Target Penerima', 'target_type', [
          ['all', 'Semua Pengguna'],
          ['device', 'Perangkat Tertentu (Device UUID)'],
          ['user', 'User Tertentu (ID)'],
          ['membership', 'Tier Membership (ID)'],
        ], 'all'),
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
      el('button', { type: 'submit', class: 'btn btn-primary', text: 'Kirim Notifikasi (FCM / OneSignal + Device-ID)' }),
    ]);

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: 'Kirim Notifikasi Push & Built-In Device-ID' })]),
      form,
    ]));

    const queue = d.notification_queue || [];
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Antrean Pengiriman Notifikasi (${queue.length})` }),
        el('button', {
          type: 'button',
          class: 'btn btn-accent btn-sm',
          text: 'Proses Antrean Sekarang',
          onClick: async () => {
            try {
              const r = await api('/admin/notifications/process-queue', { method: 'POST' });
              toast(r.message || 'Antrean diproses');
              await refreshData();
            } catch (e) { toast(e.message, 'err'); }
          },
        }),
      ]),
      makeTable(['ID', 'Notifikasi', 'User', 'Device UUID', 'Status', 'Percobaan', 'Waktu'], queue.map((q) => [
        '#' + q.id,
        q.notif_title || ('Notif #' + q.notification_id),
        q.user_name || (q.target_user_id ? 'User #' + q.target_user_id : 'Broadcast'),
        q.device_uuid || '-',
        statusPill(q.status),
        String(q.attempts || 0),
        q.created_at || '-',
      ])),
    ]));

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: 'Riwayat Notifikasi Terkirim' })]),
      makeTable(['Target', 'Judul', 'Pesan', 'Halaman Tujuan', 'Status Pengiriman', 'Waktu'], (d.notifications || []).map((n) => [
        n.target_type === 'device' ? `device:${n.target_device_uuid || '-'}` : `${n.target_type} ${n.target_id || ''}`,
        n.title, n.body, n.target_page_id, statusPill(n.fcm_status), n.created_at,
      ])),
    ]));
  });
})();
