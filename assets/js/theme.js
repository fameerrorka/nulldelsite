(function () {
  var busy = false;
  var TRANSITION_MS = 380;

  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') || '' : '';
  }

  function apply(theme, animate) {
    var root = document.documentElement;
    if (animate) {
      root.classList.add('theme-animating');
    }
    root.setAttribute('data-theme', theme);
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
      btn.setAttribute(
        'aria-label',
        theme === 'dark' ? 'Включить светлую тему' : 'Включить тёмную тему'
      );
    });
    if (animate) {
      window.setTimeout(function () {
        root.classList.remove('theme-animating');
        busy = false;
      }, TRANSITION_MS);
    } else {
      busy = false;
    }
  }

  function persist(theme) {
    try {
      document.cookie = 'nm_theme=' + theme + ';path=/;max-age=31536000;SameSite=Lax';
    } catch (e) {}
    fetch('/api/theme', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({ theme: theme, csrf: csrf() }),
    }).catch(function () {});
  }

  function toggle(e) {
    if (e) {
      e.preventDefault();
      e.stopPropagation();
    }
    if (busy) return;
    busy = true;
    var cur = document.documentElement.getAttribute('data-theme') || 'dark';
    var next = cur === 'dark' ? 'light' : 'dark';
    apply(next, true);
    persist(next);
  }

  document.addEventListener(
    'click',
    function (e) {
      var t = e.target.closest('[data-theme-toggle]');
      if (!t) return;
      toggle(e);
    },
    true
  );

  window.nmTheme = { apply: apply, toggle: toggle };
})();
