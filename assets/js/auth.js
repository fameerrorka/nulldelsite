(function () {
  document.querySelectorAll('[data-pass-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var wrap = btn.closest('.auth__pass');
      if (!wrap) return;
      var input = wrap.querySelector('[data-pass-input]');
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.classList.toggle('is-on', show);
      btn.setAttribute('aria-label', show ? 'Скрыть пароль' : 'Показать пароль');
      btn.setAttribute('title', show ? 'Скрыть пароль' : 'Показать пароль');
    });
  });
})();
