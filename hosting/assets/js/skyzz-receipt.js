/**
 * Skyzz Pedia — Receipt Formatter, Copy & Share Utility
 */
(function (global) {
  'use strict';

  function formatIdr(value) {
    return 'Rp ' + Number(value || 0).toLocaleString('id-ID');
  }

  function buildShareText(receipt) {
    if (!receipt) return '';
    var lines = [
      '=== ' + (receipt.header || 'STRUK SKYZZ PEDIA') + ' ===',
      'Referensi : ' + (receipt.ref_id || '-'),
      'Status    : ' + (receipt.status || 'BERHASIL'),
      'Total     : ' + (receipt.amount_formatted || formatIdr(receipt.amount)),
      'Tanggal   : ' + (receipt.created_at || '-')
    ];
    if (Array.isArray(receipt.rows)) {
      receipt.rows.forEach(function (r) {
        if (r && r.label) lines.push(r.label + ' : ' + (r.value || '-'));
      });
    }
    lines.push(receipt.footer || 'Terima kasih.');
    return lines.join('\n');
  }

  global.SkyzzReceipt = {
    formatIdr: formatIdr,
    buildShareText: buildShareText,
    share: function (receipt) {
      var text = buildShareText(receipt);
      if (global.Skyzz && typeof global.Skyzz.share === 'function') {
        global.Skyzz.share(receipt.title || 'Struk Skyzz Pedia', text);
      } else if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text);
      }
    }
  };
})(window);
