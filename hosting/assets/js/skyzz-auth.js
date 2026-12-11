/**
 * Skyzz Pedia — Auth Turnstile Gate & Google Sign-In Event Coordinator
 */
(function (global) {
  'use strict';

  function bindAuthGate(opts) {
    var cfg = opts || {};
    var purpose = cfg.purpose || 'login';
    var state = { cfToken: '', gateTicket: '' };

    global.addEventListener('message', function (ev) {
      var d = ev && ev.data;
      if (!d) return;
      if (d.source === 'skyzz_turnstile_gate' && d.event === 'auth_success' && d.data && d.data.access_token) {
        if (typeof cfg.onAuthSuccess === 'function') cfg.onAuthSuccess(d.data);
        return;
      }
      if (d.source !== 'skyzz_turnstile' || (d.purpose && d.purpose !== purpose)) return;
      if (d.event === 'success' && (d.gate_ticket || d.token)) {
        state.cfToken = d.token || '';
        state.gateTicket = d.gate_ticket || '';
        if (typeof cfg.onVerified === 'function') cfg.onVerified(state);
      } else if (d.event === 'disabled') {
        if (typeof cfg.onDisabled === 'function') cfg.onDisabled();
      } else {
        state.cfToken = '';
        state.gateTicket = '';
        if (typeof cfg.onReset === 'function') cfg.onReset();
      }
    });

    return {
      getState: function () { return state; },
      reset: function (frameEl) {
        state.cfToken = '';
        state.gateTicket = '';
        if (frameEl && frameEl.contentWindow) {
          try {
            frameEl.contentWindow.postMessage({ source: 'skyzz_turnstile_cmd', cmd: 'reset' }, '*');
          } catch (_) {}
        }
      }
    };
  }

  global.SkyzzAuthGate = { bind: bindAuthGate };
})(window);
