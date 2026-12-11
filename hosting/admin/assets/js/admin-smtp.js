/* Skyzz Pedia Admin Panel - Email OTP & Gmail SMTP Settings */
'use strict';

(() => {
  const A = window.SkyzzAdmin;
  const { el, pill, toast, api, registerRenderer, fieldInput, fieldSelect, fieldCheck, formToObj, refreshData } = A;

  registerRenderer('smtp_otp', (ws, d) => {
    const st = d.app_config?.settings || {};
    const testEmailInp = el('input', { type: 'email', value: d.admin?.email || '', placeholder: 'email-tujuan@gmail.com', style: 'max-width:260px' });
    const testOut = el('div', { class: 'muted', style: 'margin-top:8px;font-size:12.5px' });

    const form = el('form', {
      onSubmit: async (ev) => {
        ev.preventDefault();
        try {
          await api('/admin/settings/save', { method: 'POST', json: { setting_group: 'smtp', settings: formToObj(form) } });
          toast('Pengaturan Email OTP & SMTP berhasil disimpan');
          await refreshData();
        } catch (e) { toast(e.message, 'err'); }
      },
    }, [
      el('div', { class: 'btn-group', style: 'margin-bottom:12px' }, [
        fieldCheck('Wajibkan Verifikasi Email OTP saat Login', 'otp_login_enabled', st.otp_login_enabled === '1'),
        fieldCheck('Wajibkan Verifikasi Email OTP saat Pendaftaran Akun', 'otp_register_enabled', st.otp_register_enabled === '1'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Host SMTP', 'smtp_host', st.smtp_host || 'smtp.gmail.com', 'text', { required: true }),
        fieldInput('Port SMTP', 'smtp_port', st.smtp_port || '587', 'number', { required: true }),
        fieldSelect('Enkripsi SMTP', 'smtp_encryption', [['tls', 'STARTTLS (Port 587 - Gmail)'], ['ssl', 'SSL/TLS (Port 465)']], st.smtp_encryption || 'tls'),
      ]),
      el('div', { class: 'form-row-3' }, [
        fieldInput('Email / Username SMTP', 'smtp_username', st.smtp_username || st.smtp_user || '', 'email'),
        fieldInput('Nama Pengirim Email', 'smtp_from_name', st.smtp_from_name || 'Skyzz Pedia'),
        fieldInput('Alamat Email Pengirim (From)', 'smtp_from_email', st.smtp_from_email || ''),
      ]),
      fieldInput(
        st.has_smtp_app_password === '1'
          ? 'Gmail App Password (Tersimpan aman — kosongkan jika tidak diubah)'
          : 'Gmail App Password (16 digit tanpa spasi)',
        'smtp_app_password',
        '',
        'password',
        { placeholder: st.has_smtp_app_password === '1' ? 'App Password sudah tersimpan di server' : 'Tempel App Password Google Anda...' }
      ),
      fieldCheck('Hapus App Password SMTP tersimpan', 'clear_smtp_app_password', false),
      el('div', { class: 'btn-group', style: 'margin-top:10px' }, [
        el('button', { type: 'submit', class: 'btn btn-primary', text: 'Simpan Pengaturan SMTP & OTP' }),
      ]),
    ]);

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Email OTP (Login & Daftar) + Pengaturan Gmail SMTP' }),
        el('div', { class: 'btn-group' }, [
          pill(st.has_smtp_app_password === '1' ? 'SMTP Terkonfigurasi' : 'App Password Kosong', st.has_smtp_app_password === '1' ? 'ok' : 'warn'),
          pill(st.otp_login_enabled === '1' || st.otp_register_enabled === '1' ? 'Email OTP Aktif' : 'OTP Opsional', st.otp_login_enabled === '1' || st.otp_register_enabled === '1' ? 'ok' : 'info'),
        ]),
      ]),
      form,
    ]));

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [el('h3', { text: 'Uji Kirim Email SMTP' })]),
      el('p', { class: 'muted', text: 'Kirim email uji coba untuk memastikan koneksi server hosting ke SMTP Gmail berjalan lancar.' }),
      el('div', { class: 'btn-group' }, [
        testEmailInp,
        el('button', {
          type: 'button',
          class: 'btn btn-ok',
          text: 'Kirim Email Uji Coba',
          onClick: async () => {
            testOut.textContent = 'Mengirim email uji coba melalui SMTP...';
            try {
              const r = await api('/admin/smtp/test', { method: 'POST', json: { to_email: testEmailInp.value.trim() } });
              testOut.textContent = r.message || 'Email berhasil dikirim!';
              toast(r.message || 'Email uji coba terkirim');
            } catch (e) {
              testOut.textContent = 'Gagal: ' + e.message;
              toast(e.message, 'err');
            }
          },
        }),
      ]),
      testOut,
    ]));
  });
})();
