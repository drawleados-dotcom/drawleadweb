/* A blog post's "On this page" (templates/blog-post-body.php), after home10.js.
   The step of the section being read is lit and the steps already read are
   ticked, like the 8-Week page's week navigator, and the line beside the
   steps fills as the reader moves down. An IntersectionObserver watches the
   headings, so nothing reads layout while the page scrolls. The heading of
   the card folds the list away; on phones it starts folded, above the
   article. Without JavaScript the list is open and every link still jumps to
   its section. */
(function () {
  'use strict';
  var toc = document.querySelector('[data-jp-toc]');
  if (!toc) return;
  var toggle = toc.querySelector('[data-jp-toggle]');
  var box = toc.querySelector('[data-jp-scroll]');
  var list = toc.querySelector('[data-jp-list]');
  var links = Array.prototype.slice.call(toc.querySelectorAll('[data-jp-link]'));
  var heads = links.map(function (a) { return document.getElementById(decodeURIComponent(a.hash.slice(1))); });
  var on = -1;

  var fold = function (shut) {
    toc.classList.toggle('is-shut', shut);
    toggle.setAttribute('aria-expanded', shut ? 'false' : 'true');
  };
  toggle.addEventListener('click', function () { fold(!toc.classList.contains('is-shut')); });
  if (matchMedia('(max-width: 960px)').matches) fold(true);

  var paint = function () {
    links.forEach(function (a, i) {
      a.classList.toggle('is-on', i === on);
      a.classList.toggle('is-done', i < on);
      if (i === on) a.setAttribute('aria-current', 'location'); else a.removeAttribute('aria-current');
    });
    list.style.setProperty('--p', on < 0 ? 0 : links.length > 1 ? (on / (links.length - 1)).toFixed(3) : 1);
    // a long list scrolls inside the card: keep the lit step in view (the card only, never the page)
    var a = links[on];
    if (a && box.scrollHeight > box.clientHeight + 2) {
      var top = a.offsetTop, bottom = top + a.offsetHeight;
      if (top < box.scrollTop + 8) box.scrollTop = top - 8;
      else if (bottom > box.scrollTop + box.clientHeight - 8) box.scrollTop = bottom - box.clientHeight + 8;
    }
  };

  links.forEach(function (a, i) {
    a.addEventListener('click', function () { on = i; paint(); });
  });

  if (!('IntersectionObserver' in window)) return;
  // The current section is the last one whose heading has risen past a line a
  // quarter of the way down the screen (the band above that line is what the
  // observer watches; a heading in it or above it has been passed). A short
  // section can't steal the light from the one just jumped to.
  var passed = heads.map(function () { return false; });
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (e) {
      var i = heads.indexOf(e.target), r = e.rootBounds;
      passed[i] = e.isIntersecting || (r ? e.boundingClientRect.top < r.top : e.boundingClientRect.top < 0);
    });
    on = passed.lastIndexOf(true);
    paint();
  }, { rootMargin: '0px 0px -75% 0px' });
  heads.forEach(function (h) { if (h) io.observe(h); });
})();
