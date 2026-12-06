(function () {
  // Home-only interactions (marquee pause on hover, etc.)
  document.querySelectorAll('.marquee-wrap').forEach(function (el) {
    el.addEventListener('mouseenter', function () {
      var track = el.querySelector('.marquee-track');
      if (track) track.style.animationPlayState = 'paused';
    });
    el.addEventListener('mouseleave', function () {
      var track = el.querySelector('.marquee-track');
      if (track) track.style.animationPlayState = 'running';
    });
  });
})();
