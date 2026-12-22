/* Strategy-call page (templates/private-booking-body.php): the case study carousel.
   Moves on by itself, slowly (one case study every DELAY ms), and pauses while the
   visitor points at it, tabs into it or has the page in the background. With
   reduced motion asked for, it only moves when the arrows or dots are used. */
(function () {
  var root = document.querySelector('[data-pbk-cases]');
  if (!root) return;
  var slides = root.querySelectorAll('.pbk-case');
  var pips = root.querySelectorAll('[data-pbk-go]');
  var cur = root.querySelector('[data-pbk-cur]');
  var n = slides.length;
  if (n < 2) return;

  var DELAY = 7000;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var index = 0;
  var timer = null;
  var hovered = false;
  var focused = false;

  root.style.setProperty('--pbk-delay', DELAY + 'ms');

  function show(next) {
    index = (next + n) % n;
    slides.forEach(function (slide, i) {
      var on = i === index;
      slide.classList.toggle('is-active', on);
      if (on) slide.removeAttribute('aria-hidden');
      else slide.setAttribute('aria-hidden', 'true');
      slide.querySelectorAll('a').forEach(function (a) {
        if (on) a.removeAttribute('tabindex');
        else a.setAttribute('tabindex', '-1');
      });
    });
    pips.forEach(function (pip, i) {
      if (i === index) pip.setAttribute('aria-current', 'true');
      else pip.removeAttribute('aria-current');
    });
    if (cur) cur.textContent = (index < 9 ? '0' : '') + (index + 1);
    restart();
  }

  function stop() {
    clearTimeout(timer);
    timer = null;
    root.classList.remove('is-playing');
  }

  // Restart the countdown (and the progress line in the active dot) from zero.
  function restart() {
    stop();
    if (reduce || hovered || focused || document.hidden) return;
    void root.offsetWidth; // let the progress animation start again
    root.classList.add('is-playing');
    timer = setTimeout(function () { show(index + 1); }, DELAY);
  }

  root.addEventListener('click', function (e) {
    var t = e.target.closest('button');
    if (!t) return;
    if (t.hasAttribute('data-pbk-prev')) show(index - 1);
    else if (t.hasAttribute('data-pbk-next')) show(index + 1);
    else if (t.hasAttribute('data-pbk-go')) show(parseInt(t.getAttribute('data-pbk-go'), 10) || 0);
  });

  root.addEventListener('mouseenter', function () { hovered = true; stop(); });
  root.addEventListener('mouseleave', function () { hovered = false; restart(); });
  root.addEventListener('focusin', function () { focused = true; stop(); });
  root.addEventListener('focusout', function (e) {
    if (root.contains(e.relatedTarget)) return;
    focused = false;
    restart();
  });
  document.addEventListener('visibilitychange', restart);

  // Swipe on touch screens.
  var x0 = null;
  root.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
  root.addEventListener('touchend', function (e) {
    if (x0 === null) return;
    var dx = e.changedTouches[0].clientX - x0;
    x0 = null;
    if (Math.abs(dx) > 40) show(index + (dx < 0 ? 1 : -1));
  });

  restart();
})();
