/* The call bar (templates/partials/cta-bar.php). Shown once the page's first
   section, its hero, has scrolled away; hidden again while the closing call
   to action (.final) or the footer is on screen, so it never covers either.
   Two IntersectionObservers and no scroll handler: nothing here reads layout
   while the page scrolls. On touch screens it also steps aside while a form
   field has focus, so it can't sit over the field above the keyboard. */
(function () {
  'use strict';
  var bar = document.querySelector('[data-cta-bar]');
  if (!bar || !('IntersectionObserver' in window)) return;

  var past = false, typing = false;
  var ends = new Set();
  var update = function () { bar.classList.toggle('is-on', past && !typing && ends.size === 0); };

  // The hero: the page's first section. A page without one counts as "past"
  // after one screen, measured by an invisible marker one screen tall.
  var hero = document.querySelector('section');
  if (!hero) {
    hero = document.createElement('div');
    hero.setAttribute('aria-hidden', 'true');
    hero.style.cssText = 'position:absolute;top:0;left:0;width:1px;height:100vh;pointer-events:none;visibility:hidden';
    document.body.insertBefore(hero, document.body.firstChild);
  }
  new IntersectionObserver(function (entries) {
    entries.forEach(function (e) { past = !e.isIntersecting && e.boundingClientRect.top < 0; });
    update();
  }).observe(hero);

  var endIO = new IntersectionObserver(function (entries) {
    entries.forEach(function (e) { if (e.isIntersecting) ends.add(e.target); else ends.delete(e.target); });
    update();
  });
  Array.prototype.forEach.call(document.querySelectorAll('.final, footer'), function (el) {
    if (!bar.contains(el)) endIO.observe(el);
  });

  if (matchMedia('(pointer: coarse)').matches) {
    var isField = function (el) { return el && /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) && !bar.contains(el); };
    document.addEventListener('focusin', function (e) { if (isField(e.target)) { typing = true; update(); } });
    document.addEventListener('focusout', function (e) { if (isField(e.target)) { typing = false; update(); } });
  }
})();
