(function () {
  function enhance(select) {
    if (!select || select.dataset.nmEnhanced === '1') return;
    select.dataset.nmEnhanced = '1';
    var wrap = select.closest('.nm-select') || document.createElement('div');
    if (!select.closest('.nm-select')) {
      wrap.className = 'nm-select';
      select.parentNode.insertBefore(wrap, select);
      wrap.appendChild(select);
    }
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'nm-select__btn';
    var menu = document.createElement('div');
    menu.className = 'nm-select__menu';
    menu.setAttribute('role', 'listbox');

    function labelOf() {
      var opt = select.options[select.selectedIndex];
      return opt ? opt.textContent : 'Выбрать';
    }
    function rebuild() {
      menu.innerHTML = '';
      Array.prototype.forEach.call(select.options, function (opt, i) {
        var el = document.createElement('div');
        el.className = 'nm-select__opt' + (i === select.selectedIndex ? ' is-active' : '');
        el.textContent = opt.textContent;
        el.addEventListener('click', function () {
          select.selectedIndex = i;
          select.dispatchEvent(new Event('change', { bubbles: true }));
          btn.textContent = labelOf();
          wrap.classList.remove('is-open');
          rebuild();
        });
        menu.appendChild(el);
      });
      btn.textContent = labelOf();
    }
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      document.querySelectorAll('.nm-select.is-open').forEach(function (w) {
        if (w !== wrap) w.classList.remove('is-open');
      });
      wrap.classList.toggle('is-open');
    });
    wrap.appendChild(btn);
    wrap.appendChild(menu);
    rebuild();
  }
  function boot() {
    document.querySelectorAll('select[data-nm-select], .nm-select select, select.nm-select-native').forEach(enhance);
  }
  document.addEventListener('click', function (e) {
    if (!e.target.closest('.nm-select')) {
      document.querySelectorAll('.nm-select.is-open').forEach(function (w) { w.classList.remove('is-open'); });
    }
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
  window.nmEnhanceSelects = boot;
})();
