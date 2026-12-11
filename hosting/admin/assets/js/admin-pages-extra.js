/* Skyzz Pedia Admin Panel - Device Appeals Review Module */
'use strict';

(() => {
  const A = window.SkyzzAdmin;
  const { el, pill, statusPill, toast, api, registerRenderer, makeTable, refreshData } = A;

  registerRenderer('device_appeals', (ws, d) => {
    const list = d.device_appeals || [];
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: `Permintaan Banding Perangkat (${list.length})` }),
        pill('Blokir Device UUID', 'warn'),
      ]),
      makeTable(['ID', 'Device UUID', 'Perangkat & User', 'Alasan Banding', 'Status', 'Catatan Admin', 'Waktu', 'Aksi'], list.map((ap) => [
        ap.id,
        ap.device_uuid || '-',
        `${ap.device_name || 'Android'} (${ap.user_name || ap.email || '-'})`,
        ap.message || '-',
        statusPill(ap.status),
        ap.admin_note || '-',
        ap.created_at || '-',
        ap.status === 'pending' ? el('div', { class: 'btn-group' }, [
          el('button', {
            class: 'btn btn-ok btn-sm', text: 'Setujui & Buka Blokir',
            onClick: async () => {
              const note = prompt('Catatan balasan untuk pengguna:', 'Banding perangkat disetujui, akses perangkat Anda telah dipulihkan.');
              if (note === null) return;
              try {
                await api(`/admin/device-appeals/${ap.id}/process`, { method: 'POST', json: { status: 'approved', admin_note: note } });
                toast('Banding perangkat disetujui');
                await refreshData();
              } catch (e) { toast(e.message, 'err'); }
            },
          }),
          el('button', {
            class: 'btn btn-danger btn-sm', text: 'Tolak',
            onClick: async () => {
              const note = prompt('Alasan penolakan banding perangkat:', 'Banding perangkat belum dapat disetujui.');
              if (note === null) return;
              try {
                await api(`/admin/device-appeals/${ap.id}/process`, { method: 'POST', json: { status: 'rejected', admin_note: note } });
                toast('Banding perangkat ditolak');
                await refreshData();
              } catch (e) { toast(e.message, 'err'); }
            },
          }),
        ]) : pill('Selesai', 'info'),
      ])),
    ]));
  });
})();
