/* Marketing & Growth page (templates/marketing-growth-body.php), after home10.js.
   home10.js already runs the scroll reveals (adding .is-in, which draws the
   dashboard line, fills the audit score and raises the funnel steps), the
   heading word reveal, the logo marquee and the progress bar. This adds two
   things; each is optional, and the page reads in full without it. */
(function () {
  'use strict';
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ---------- 03 the 3D cards lean toward the pointer, like the home page's ---------- */
  if (!reduce && matchMedia('(hover: hover) and (pointer: fine)').matches) {
    $$('[data-mg-tilt]').forEach(function (card) {
      var tilt = function (x, y) {
        card.style.setProperty('--ry', (x * 5).toFixed(2) + 'deg');
        card.style.setProperty('--rx', (-y * 4).toFixed(2) + 'deg');
        card.style.setProperty('--gx', (50 + x * 60).toFixed(1) + '%');
      };
      card.addEventListener('pointermove', function (e) {
        var r = card.getBoundingClientRect();
        tilt((e.clientX - r.left) / r.width - 0.5, (e.clientY - r.top) / r.height - 0.5);
      });
      card.addEventListener('pointerleave', function () { tilt(0, 0); });
    });
  }

  /* ---------- 06 the industry cards: the button turns a card over (touch and keyboard) ---------- */
  $$('[data-mg-flip]').forEach(function (card) {
    var btn = card.querySelector('.mg-flip__btn');
    if (!btn) return;
    btn.addEventListener('click', function () {
      var on = !card.classList.contains('is-flipped');
      $$('[data-mg-flip].is-flipped').forEach(function (c) {
        c.classList.remove('is-flipped');
        c.querySelector('.mg-flip__btn').setAttribute('aria-expanded', 'false');
      });
      card.classList.toggle('is-flipped', on);
      btn.setAttribute('aria-expanded', on ? 'true' : 'false');
      if (on) {
        var cta = card.querySelector('.mg-flip__cta');
        if (cta) setTimeout(function () { cta.focus({ preventScroll: true }); }, reduce ? 0 : 400);
      }
    });
  });
  // tapping anywhere else turns an open card back
  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('[data-mg-flip]')) return;
    $$('[data-mg-flip].is-flipped').forEach(function (c) {
      c.classList.remove('is-flipped');
      c.querySelector('.mg-flip__btn').setAttribute('aria-expanded', 'false');
    });
  });
})();
