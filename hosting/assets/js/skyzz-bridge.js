/**
 * Skyzz Pedia — Safe Promise Wrapper for Native Skyzz JS Bridge
 */
(function (global) {
  'use strict';

  var seq = 0;

  function hasNative() {
    return Boolean(global.Skyzz && typeof global.Skyzz.api === 'function');
  }

  function nextCallbackName(prefix) {
    seq += 1;
    return '__skyzzCb_' + (prefix || 'api') + '_' + Date.now() + '_' + seq;
  }

  function callApi(method, path, bodyObj) {
    if (!hasNative()) {
      return Promise.resolve({
        success: false,
        message: 'Bridge aplikasi belum siap.',
        error_code: 'BRIDGE_UNAVAILABLE'
      });
    }
    return new Promise(function (resolve) {
      var cbName = nextCallbackName('api');
      global[cbName] = function (raw) {
        try {
          delete global[cbName];
        } catch (_) {
          global[cbName] = undefined;
        }
        try {
          resolve(typeof raw === 'string' ? JSON.parse(raw) : raw);
        } catch (_) {
          resolve({ success: false, message: 'Respons server tidak valid.' });
        }
      };
      var payload = bodyObj ? (typeof bodyObj === 'string' ? bodyObj : JSON.stringify(bodyObj)) : '{}';
      global.Skyzz.api((method || 'GET').toUpperCase(), path, payload, cbName);
    });
  }

  function signInWithGoogle() {
    if (!global.Skyzz || typeof global.Skyzz.signInWithGoogle !== 'function') {
      return Promise.resolve({ success: false, message: 'Masuk dengan Google belum tersedia.' });
    }
    return new Promise(function (resolve) {
      var cbName = nextCallbackName('google');
      global[cbName] = function (raw) {
        try {
          delete global[cbName];
        } catch (_) {
          global[cbName] = undefined;
        }
        try {
          resolve(typeof raw === 'string' ? JSON.parse(raw) : raw);
        } catch (_) {
          resolve({ success: false, message: 'Gagal membaca respons Google Sign-In.' });
        }
      };
      global.Skyzz.signInWithGoogle(cbName);
    });
  }

  global.SkyzzBridge = {
    isAvailable: hasNative,
    get: function (path) { return callApi('GET', path, null); },
    post: function (path, body) { return callApi('POST', path, body || {}); },
    del: function (path, body) { return callApi('DELETE', path, body || {}); },
    signInWithGoogle: signInWithGoogle,
    openPage: function (pageId, params) {
      if (global.Skyzz && typeof global.Skyzz.openPage === 'function') {
        global.Skyzz.openPage(pageId, JSON.stringify(params || {}));
      }
    },
    switchTab: function (tabKey) {
      if (global.Skyzz && typeof global.Skyzz.switchTab === 'function') {
        global.Skyzz.switchTab(tabKey);
      }
    },
    toast: function (msg) {
      if (global.Skyzz && typeof global.Skyzz.showToast === 'function') {
        global.Skyzz.showToast(String(msg || ''));
      }
    }
  };
})(window);
