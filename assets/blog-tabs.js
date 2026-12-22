/* Blog list tabs (/blog): filter the article cards in place by category.
   The server already renders the tab picked from the URL (/blog?category=…),
   so without this script the tabs still work as plain links. */
(function () {
  var tabs = document.querySelector('[data-blog-tabs]');
  if (!tabs) return;
  var section = tabs.closest('section') || document;
  var cards = section.querySelectorAll('.journal-card[data-category]');
  var count = section.querySelector('[data-blog-count]');
  var empty = section.querySelector('[data-blog-tab-empty]');

  function show(category, push) {
    var shown = 0;
    cards.forEach(function (card) {
      var match = !category || card.getAttribute('data-category') === category;
      card.hidden = !match;
      if (match) shown++;
    });
    tabs.querySelectorAll('[data-category]').forEach(function (tab) {
      if (tab.getAttribute('data-category') === category) tab.setAttribute('aria-current', 'true');
      else tab.removeAttribute('aria-current');
    });
    if (count) count.textContent = shown + (shown === 1 ? ' article' : ' articles');
    if (empty) empty.hidden = shown > 0;
    if (push) {
      var url = category ? '/blog?category=' + encodeURIComponent(category) : '/blog';
      history.replaceState(null, '', url + location.hash);
    }
  }

  section.addEventListener('click', function (e) {
    var link = e.target.closest('a[data-category]');
    if (!link || link.classList.contains('journal-card')) return;
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
    e.preventDefault();
    show(link.getAttribute('data-category'), true);
    if (!link.classList.contains('journal-tab')) tabs.scrollIntoView({ block: 'nearest' });
  });
})();
