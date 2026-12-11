/**
 * Skyzz Pedia — Google reCAPTCHA v3 Dynamic Loader & Form Helper
 */
(function (global) {
  'use strict';

  var loadPromise = null;

  function getFeatures() {
    return global.SKYZZ_FEATURES || {};
  }

  function ensureLoaded() {
    var feat = getFeatures();
    var siteKey = String(feat.recaptcha_v3_site_key || '').trim();
    if (!siteKey || (!feat.recaptcha_v3_enabled && !feat.recaptcha_v3_all_forms)) {
      return Promise.resolve('');
    }
    if (global.grecaptcha && typeof global.grecaptcha.ready === 'function') {
      return Promise.resolve(siteKey);
    }
    if (loadPromise) return loadPromise;

    loadPromise = new Promise(function (resolve) {
      var script = document.createElement('script');
      script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(siteKey);
      script.async = true;
      script.defer = true;
      script.onload = function () { resolve(siteKey); };
      script.onerror = function () { resolve(''); };
      (document.head || document.documentElement).appendChild(script);
    });
    return loadPromise;
  }

  function execute(action) {
    return ensureLoaded().then(function (siteKey) {
      if (!siteKey || !global.grecaptcha || typeof global.grecaptcha.ready !== 'function') {
        return '';
      }
      return new Promise(function (resolve) {
        try {
          global.grecaptcha.ready(function () {
            global.grecaptcha.execute(siteKey, { action: action || 'submit' })
              .then(resolve, function () { resolve(''); });
          });
        } catch (_) {
          resolve('');
        }
      });
    });
  }

  global.SkyzzRecaptchaHelper = {
    ensureLoaded: ensureLoaded,
    execute: execute
  };
})(window);
