'use strict';
(() => {
  let activeLang = 'curl';
  let activeTopic = 'auth';

  const codeEl = document.getElementById('codePreview');
  const copyBtn = document.getElementById('copyCodeBtn');
  const langBar = document.getElementById('langBar');
  const topicBar = document.getElementById('topicBar');

  async function loadExample() {
    if (!codeEl) return;
    codeEl.textContent = 'Memuat contoh ' + activeLang + ' / ' + activeTopic + '...';
    try {
      const resp = await fetch('/docs/examples/' + encodeURIComponent(activeLang) + '/' + encodeURIComponent(activeTopic) + '.txt');
      if (!resp.ok) throw new Error('HTTP ' + resp.status);
      codeEl.textContent = await resp.text();
    } catch (err) {
      codeEl.textContent = '// Contoh tidak tersedia (' + err.message + ')';
    }
  }

  if (langBar) {
    langBar.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-lang]');
      if (!btn) return;
      langBar.querySelectorAll('.docs-chip').forEach((c) => c.classList.remove('active'));
      btn.classList.add('active');
      activeLang = btn.getAttribute('data-lang') || 'curl';
      loadExample();
    });
  }

  if (topicBar) {
    topicBar.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-topic]');
      if (!btn) return;
      topicBar.querySelectorAll('.docs-chip').forEach((c) => c.classList.remove('active'));
      btn.classList.add('active');
      activeTopic = btn.getAttribute('data-topic') || 'auth';
      loadExample();
    });
  }

  if (copyBtn && codeEl) {
    copyBtn.addEventListener('click', () => {
      navigator.clipboard?.writeText(codeEl.textContent || '');
      copyBtn.textContent = 'Disalin!';
      setTimeout(() => { copyBtn.textContent = 'Salin Kode'; }, 1600);
    });
  }

  loadExample();
})();
