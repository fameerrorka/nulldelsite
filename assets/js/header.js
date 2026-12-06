(function () {
  var header = document.getElementById('nmHeader');
  var burger = document.getElementById('nmBurger');
  var nav = document.getElementById('nmHeaderNav');
  var userBtn = document.getElementById('nmUserBtn');
  var userMenu = document.getElementById('nmUserMenu');

  function onScroll() {
    if (!header) return;
    header.classList.toggle('is-scrolled', window.scrollY > 24);
  }
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  function closeNav() {
    if (!nav || !burger) return;
    nav.classList.remove('is-open');
    burger.setAttribute('aria-expanded', 'false');
    document.body.classList.remove('nm-nav-open');
  }

  if (burger && nav) {
    burger.addEventListener('click', function () {
      var open = !nav.classList.contains('is-open');
      nav.classList.toggle('is-open', open);
      burger.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.body.classList.toggle('nm-nav-open', open);
      if (open && userMenu) {
        userMenu.hidden = true;
        if (userBtn) userBtn.setAttribute('aria-expanded', 'false');
      }
    });
  }

  if (userBtn && userMenu) {
    userBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      var willOpen = userMenu.hidden;
      userMenu.hidden = !willOpen;
      userBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      if (willOpen) closeNav();
    });
    document.addEventListener('click', function (e) {
      if (!e.target.closest('[data-user-menu]')) {
        userMenu.hidden = true;
        userBtn.setAttribute('aria-expanded', 'false');
      }
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeNav();
      if (userMenu) {
        userMenu.hidden = true;
        if (userBtn) userBtn.setAttribute('aria-expanded', 'false');
      }
    }
  });
})();
