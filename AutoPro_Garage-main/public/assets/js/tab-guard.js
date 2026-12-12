(function () {
  'use strict';
  try {
    var s = document.currentScript;
    if (!s) {
      return;
    }
    if (s.getAttribute('data-tab-clear') === '1') {
      sessionStorage.removeItem('gms_tab_auth');
      return;
    }
    if (s.getAttribute('data-tab-grant') === '1') {
      sessionStorage.setItem('gms_tab_auth', '1');
      return;
    }
    if (s.getAttribute('data-tab-guard') === '1' && !sessionStorage.getItem('gms_tab_auth')) {
      var base = s.getAttribute('data-base') || '/';
      var loginUrl = s.getAttribute('data-login-url') || 'login.php';
      var p = decodeURIComponent(window.location.pathname || '/');
      var rel = p.indexOf(base) === 0 ? p.slice(base.length) : p.replace(/^\/+/, '');
      var dest = (rel || 'dashboard.php') + (window.location.search || '');
      window.location.replace(loginUrl + '?tab_auth=1&redirect=' + encodeURIComponent(dest));
    }
  } catch (e) {
    // Ignore storage access errors in restricted contexts
  }
})();
