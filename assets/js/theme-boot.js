(function () {
  try {
    var el = document.documentElement;
    if (el.getAttribute('data-theme') === 'dark' || el.getAttribute('data-theme') === 'light') {
      return; // already set by PHP from DB/session
    }
    var m = document.cookie.match(/(?:^|; )nm_theme=(dark|light)/);
    if (m) el.setAttribute('data-theme', m[1]);
  } catch (e) {}
})();
