/**
 * Skyzz Pedia — Dynamic Brand Theme Variable Sync
 */
(function (global) {
  'use strict';

  function applyTheme(theme) {
    var t = theme || {};
    var root = document.documentElement;
    if (t.primary) root.style.setProperty('--p', t.primary);
    if (t.dark) root.style.setProperty('--p-dark', t.dark);
    if (t.light) root.style.setProperty('--p-light', t.light);
    if (t.accent) root.style.setProperty('--a', t.accent);
  }

  global.SkyzzTheme = {
    apply: applyTheme,
    initFromBootstrap: function () {
      var env = global.SKYZZ_PAGE_JSON || {};
      if (env.theme) applyTheme(env.theme);
    }
  };
})(window);
