// Admin → Private Booking: copy buttons and the tracking link builder.
(function () {
  function flash(btn) {
    var old = btn.getAttribute('data-label') || btn.textContent;
    btn.setAttribute('data-label', old);
    btn.textContent = 'Copied';
    setTimeout(function () { btn.textContent = old; }, 1500);
  }
  function copy(text, btn) {
    function legacy() {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { if (document.execCommand('copy')) flash(btn); } catch (e) { /* the link can still be selected by hand */ }
      document.body.removeChild(ta);
    }
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () { flash(btn); }, legacy);
    } else {
      legacy();
    }
  }

  document.querySelectorAll('[data-pb-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () { copy(btn.getAttribute('data-pb-copy'), btn); });
  });

  var builder = document.querySelector('[data-pb-builder]');
  if (!builder) return;
  var out = builder.querySelector('[data-pb-built]');

  // Same rules as qr_utm_value() in includes/qr-campaigns.php: lower case, hyphens
  // for spaces, so one campaign never splits into "January Offer" and "january-offer".
  function clean(s) {
    return String(s || '').trim().toLowerCase().replace(/[^\p{L}\p{N}._]+/gu, '-').replace(/^-+|-+$/g, '').slice(0, 100);
  }
  function update() {
    var parts = [];
    builder.querySelectorAll('[data-utm]').forEach(function (input) {
      var v = clean(input.value);
      if (v) parts.push(input.getAttribute('data-utm') + '=' + encodeURIComponent(v));
    });
    out.value = builder.getAttribute('data-base') + (parts.length ? '?' + parts.join('&') : '');
  }
  builder.addEventListener('input', update);
  out.addEventListener('focus', function () { out.select(); });
  builder.querySelector('[data-pb-copy-built]').addEventListener('click', function () { copy(out.value, this); });
  update();
})();
