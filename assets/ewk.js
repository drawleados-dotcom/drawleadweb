/* 8-Week Program page (templates/eight-week-program-body.php), after home10.js.
   home10.js already runs the scroll reveals (adding .is-in, which ticks the
   hero calendar through to go-live), the heading word reveal and the progress
   bar. This adds four things; each is optional, and the page reads in full
   without it. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  var ticking = false;
  var jobs = [];
  var run = function () { ticking = false; jobs.forEach(function (f) { f(); }); };
  var queue = function () { if (!ticking) { ticking = true; requestAnimationFrame(run); } };
  window.addEventListener('scroll', queue, { passive: true });
  window.addEventListener('resize', queue);

  /* ---------- 04 the week navigator follows the reader: current week lit, past weeks ticked ---------- */
  var journey = $('[data-ew-journey]');
  if (journey) {
    var weeks = $$('[data-ew-week]', journey);
    var links = $$('[data-ew-link]', journey);
    var fill = $('[data-ew-fill]', journey);
    jobs.push(function () {
      var mark = window.innerHeight * 0.4;
      var on = -1;
      weeks.forEach(function (w, i) { if (w.getBoundingClientRect().top <= mark) on = i; });
      weeks.forEach(function (w, i) { w.classList.toggle('is-on', i === on); });
      links.forEach(function (a, i) {
        a.classList.toggle('is-on', i === on);
        a.classList.toggle('is-done', i < on);
        if (i === on) a.setAttribute('aria-current', 'step'); else a.removeAttribute('aria-current');
      });
      if (fill) fill.style.setProperty('--p', on < 0 ? 0 : (on / (weeks.length - 1)).toFixed(3));
      // on phones the navigator is a row of chips: keep the current one in view
      var row = links[0] && links[0].parentNode;
      if (on >= 0 && row && row.scrollWidth > row.clientWidth + 2) {
        var a = links[on];
        var want = a.offsetLeft - row.clientWidth / 2 + a.offsetWidth / 2;
        if (Math.abs(row.scrollLeft - want) > 8) row.scrollTo({ left: want, behavior: reduce ? 'auto' : 'smooth' });
      }
    });
  }

  /* ---------- 07 the readiness check scores itself and the button follows ---------- */
  var ready = $('[data-ew-ready]');
  if (ready) {
    var boxes = $$('input[type="checkbox"]', ready);
    var meter = $('[data-ew-meter]', ready);
    var score = $('[data-ew-score]', ready);
    var cta = $('[data-ew-cta]', ready);
    var first = cta ? cta.textContent : '';
    var update = function () {
      var n = boxes.filter(function (b) { return b.checked; }).length;
      if (meter) meter.style.width = (n / boxes.length * 100) + '%';
      if (score) {
        score.textContent = n === 0 ? 'Tick what sounds like your business'
          : n + ' of ' + boxes.length + ' — ' + (n >= 3 ? 'the program looks like a strong fit.' : n === 2 ? 'the program could help.' : 'worth a conversation.');
      }
      if (cta) cta.textContent = n >= 3 ? 'Book Your Strategy Call' : first;
    };
    boxes.forEach(function (b) { b.addEventListener('change', update); });
    update();
  }

  /* ---------- the call bar: shown once the hero is passed, hidden again over the close ---------- */
  var bar = $('[data-ew-bar]');
  var hero = $('.ew-hero');
  var close = $('.ew .final');
  if (bar && hero) {
    jobs.push(function () {
      var past = hero.getBoundingClientRect().bottom < 0;
      var atEnd = close && close.getBoundingClientRect().top < window.innerHeight;
      bar.classList.toggle('is-on', past && !atEnd);
    });
  }

  /* ---------- 06 the module cards lean toward the pointer, like the home page's ---------- */
  if (!reduce && matchMedia('(hover: hover) and (pointer: fine)').matches) {
    $$('[data-ew-tilt]').forEach(function (card) {
      var tilt = function (x, y) {
        card.style.setProperty('--ry', (x * 6).toFixed(2) + 'deg');
        card.style.setProperty('--rx', (-y * 5).toFixed(2) + 'deg');
        card.style.setProperty('--gx', (50 + x * 60).toFixed(1) + '%');
      };
      card.addEventListener('pointermove', function (e) {
        var r = card.getBoundingClientRect();
        tilt((e.clientX - r.left) / r.width - 0.5, (e.clientY - r.top) / r.height - 0.5);
      });
      card.addEventListener('pointerleave', function () { tilt(0, 0); });
    });
  }

  run();
})();
