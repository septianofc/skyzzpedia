/**
 * Skyzz Pedia — iOS Pull-to-Refresh Touch Gesture Helper
 */
(function (global) {
  'use strict';

  function attachPullToRefresh(onRefresh) {
    var startY = 0;
    var pulling = false;

    document.addEventListener('touchstart', function (ev) {
      if (window.scrollY <= 0 && ev.touches && ev.touches.length === 1) {
        startY = ev.touches[0].clientY;
        pulling = true;
      } else {
        pulling = false;
      }
    }, { passive: true });

    document.addEventListener('touchend', function (ev) {
      if (!pulling || !ev.changedTouches || ev.changedTouches.length === 0) return;
      var delta = ev.changedTouches[0].clientY - startY;
      pulling = false;
      if (delta > 110 && window.scrollY <= 0 && typeof onRefresh === 'function') {
        onRefresh();
      }
    }, { passive: true });
  }

  global.SkyzzPullRefresh = { attach: attachPullToRefresh };
})(window);
