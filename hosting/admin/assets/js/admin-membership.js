/* Skyzz Pedia Admin Panel - Membership Plans & Active Subscriptions */
'use strict';

(() => {
  const A = window.SkyzzAdmin;
  const { el, fmtRp, pill, statusPill, toast, api, registerRenderer, fieldInput, fieldSelect, fieldCheck, formToObj, makeTable, refreshData } = A;

  registerRenderer('membership', (ws, d) => {
    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          await api('/admin/memberships/save', { method: 'POST', json: formToObj(form) });
          toast('Paket membership berhasil disimpan');
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('input', { type: 'hidden', name: 'id', value: '' }),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Nama Tier / Paket', 'name', '', 'text', { required: true }),
        fieldInput('Warna Badge Hex', 'badge_color', '#1B8EF2', 'color'),
        fieldInput('Harga Upgrade (Rp)', 'upgrade_price', '0', 'number', { min: '0' }),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldSelect('Siklus Langganan', 'billing_cycle', [
          ['lifetime', 'Seumur Hidup (Lifetime)'],
          ['daily', 'Harian'],
          ['weekly', 'Mingguan'],
          ['monthly', 'Bulanan'],
          ['yearly', 'Tahunan'],
        ], 'monthly'),
        fieldInput('Durasi Aktif (Hari, 0 = Lifetime)', 'duration_days', '30', 'number', { min: '0' }),
        fieldInput('Kode Voucher Promo (Opsional)', 'voucher_code', ''),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Min. Transaksi Otomatis', 'min_transactions', '0', 'number'),
        fieldInput('Diskon (%)', 'discount_percent', '0', 'number', { step: '0.1' }),
        fieldInput('Cashback (%)', 'cashback_percent', '0', 'number', { step: '0.1' }),
      ]),
      el('div', { class: 'form-row' }, [
        fieldInput('Multiplier Poin', 'points_multiplier', '1', 'number', { step: '0.1' }),
        fieldInput('Daftar Keuntungan JSON (contoh: ["Diskon 2%","Prioritas CS"])', 'benefits_json', '[]', 'text'),
      ]),
      fieldCheck('Tier Aktif', 'enabled', true),
      el('div', { class: 'btn-group' }, [
        el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Paket Membership' }),
        el('button', { type: 'button', class: 'btn btn-outline', text: 'Reset Form', onClick: () => { form.reset(); form.elements.id.value = ''; } }),
      ]),
    ]);

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: 'Kelola Paket & Langganan Membership' })]),
      form,
    ]));

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Daftar Tier Membership (${(d.memberships || []).length})` })]),
      makeTable(['Nama', 'Harga Upgrade', 'Siklus / Durasi', 'Diskon & Cashback', 'Voucher', 'Status', 'Aksi'], (d.memberships || []).map((m) => [
        m.name,
        fmtRp(m.upgrade_price || 0),
        `${m.billing_cycle || 'lifetime'} (${m.duration_days || 0} hari)`,
        `${m.discount_percent}% / ${m.cashback_percent}% (${m.points_multiplier}x pts)`,
        m.voucher_code ? pill(m.voucher_code, 'info') : '-',
        statusPill(m.enabled ? 'active' : 'inactive'),
        el('div', { class: 'btn-group' }, [
          el('button', {
            class: 'btn btn-outline btn-sm', text: 'Edit',
            onClick: () => {
              form.elements.id.value = m.id;
              form.elements.name.value = m.name || '';
              form.elements.badge_color.value = m.badge_color || '#1B8EF2';
              form.elements.upgrade_price.value = m.upgrade_price || 0;
              form.elements.billing_cycle.value = m.billing_cycle || 'lifetime';
              form.elements.duration_days.value = m.duration_days || 0;
              form.elements.voucher_code.value = m.voucher_code || '';
              form.elements.min_transactions.value = m.min_transactions || 0;
              form.elements.discount_percent.value = m.discount_percent || 0;
              form.elements.cashback_percent.value = m.cashback_percent || 0;
              form.elements.points_multiplier.value = m.points_multiplier || 1;
              form.elements.benefits_json.value = m.benefits_json || '[]';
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

    const subs = d.membership_subscriptions || [];
    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: `Riwayat Langganan Member (${subs.length})` })]),
      makeTable(['Ref', 'Member', 'Paket Tier', 'Nominal', 'Metode', 'Status', 'Berlaku Hingga'], subs.map((s) => [
        s.subscription_ref || ('#' + s.id),
        s.user_name ? `${s.user_name} (${s.user_email})` : `User #${s.user_id}`,
        s.membership_name || '-',
        fmtRp(s.amount_paid || 0),
        pill(s.payment_method || 'saldo', 'info'),
        statusPill(s.status),
        s.expires_at || 'Lifetime',
      ])),
    ]));
  });
})();
