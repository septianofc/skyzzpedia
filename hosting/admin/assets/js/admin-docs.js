/* Skyzz Pedia Admin Panel - BukaOlshop v1.1 Interactive Docs Preview */
'use strict';

(() => {
  const A = window.SkyzzAdmin;
  const { el, pill, registerRenderer } = A;

  registerRenderer('docs_v11', (ws, d) => {
    const baseUrl = (d.system_info?.base_url || 'https://app.septianfr.web.id').replace(/\/$/, '');
    const docsUrl = `${baseUrl}/docs`;

    ws.appendChild(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Portal Dokumentasi Resmi BukaOlshop v1.1' }),
        el('div', { class: 'btn-group' }, [
          pill('v1.1 Aktif', 'ok'),
          el('a', { class: 'btn btn-primary btn-sm', href: docsUrl, target: '_blank', rel: 'noopener', text: 'Buka Portal /docs Tab Baru' }),
        ]),
      ]),
      el('p', { class: 'muted', text: 'Portal dokumentasi publik lengkap dengan contoh kode cURL, JavaScript, PHP, Python, dan Kotlin untuk seluruh endpoint API v1.' }),
      el('iframe', {
        src: '/docs',
        style: 'width:100%;height:680px;border:1px solid var(--border);border-radius:16px;background:#fff;',
      }),
    ]));
  });
})();
