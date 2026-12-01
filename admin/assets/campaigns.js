// Admin → QR Campaigns (campaigns.php, campaign-edit.php):
//  - Copy buttons for tracking URLs ([data-copy]).
//  - "Are you sure?" on delete forms ([data-confirm]).
//  - One tooltip for every chart mark ([data-tip-title] + [data-tip] = [[value, label], ...]),
//    on hover and on keyboard focus; the trend chart's columns are read with the arrow keys.
//  - The live UTM preview under the campaign form ([data-utm-form]).
// Text from the page goes into the tooltip with textContent only.
(function () {
  // ---------- copy ----------
  function flash(btn) {
    var old = btn.textContent;
    btn.textContent = 'Copied';
    btn.classList.add('is-copied');
    setTimeout(function () { btn.textContent = old; btn.classList.remove('is-copied'); }, 1500);
  }
  function legacyCopy(text, btn) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { if (document.execCommand('copy')) flash(btn); } catch (e) { /* the URL is still selectable in its field */ }
    document.body.removeChild(ta);
  }
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var text = btn.getAttribute('data-copy');
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(function () { flash(btn); }, function () { legacyCopy(text, btn); });
      } else {
        legacyCopy(text, btn);
      }
    });
  });

  // ---------- confirm ----------
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (!confirm(form.getAttribute('data-confirm'))) e.preventDefault();
    });
  });

  // ---------- tooltip ----------
  var tip = document.querySelector('.qc-tip');
  var marks = document.querySelectorAll('[data-tip-title]');
  if (tip && marks.length) {
    var current = null;
    var fill = function (mark) {
      tip.replaceChildren();
      var title = document.createElement('div');
      title.className = 'qc-tip-title';
      title.textContent = mark.getAttribute('data-tip-title');
      tip.appendChild(title);
      var rows = [];
      try { rows = JSON.parse(mark.getAttribute('data-tip') || '[]'); } catch (e) { rows = []; }
      rows.forEach(function (r) {
        var row = document.createElement('div');
        row.className = 'qc-tip-row';
        var v = document.createElement('b');
        v.textContent = r[0];
        row.appendChild(v);
        row.appendChild(document.createTextNode(r[1]));
        tip.appendChild(row);
      });
    };
    var place = function (x, y) {
      var w = tip.offsetWidth, h = tip.offsetHeight, pad = 12;
      var left = x + 14, top = y - h - 12;
      if (left + w + pad > window.innerWidth) left = x - w - 14;
      if (top < pad) top = y + 18;
      tip.style.left = Math.max(pad, left) + 'px';
      tip.style.top = Math.max(pad, Math.min(top, window.innerHeight - h - pad)) + 'px';
    };
    var show = function (mark, x, y) {
      if (current && current !== mark) current.classList.remove('is-on');
      current = mark;
      mark.classList.add('is-on');
      fill(mark);
      tip.hidden = false;
      if (x == null) { // keyboard: above the middle of the mark
        var r = mark.getBoundingClientRect();
        x = r.left + r.width / 2 - 14;
        y = r.top + Math.min(r.height, 40);
      }
      place(x, y);
    };
    var hide = function (mark) {
      if (mark && mark !== current) return;
      if (current) current.classList.remove('is-on');
      current = null;
      tip.hidden = true;
    };
    marks.forEach(function (mark) {
      mark.addEventListener('pointerenter', function (e) { show(mark, e.clientX, e.clientY); });
      mark.addEventListener('pointermove', function (e) { if (current === mark) place(e.clientX, e.clientY); });
      mark.addEventListener('pointerleave', function () { hide(mark); });
      mark.addEventListener('focus', function () { show(mark); });
      mark.addEventListener('blur', function () { hide(mark); });
    });
    window.addEventListener('scroll', function () { hide(); }, { passive: true });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
  }

  // ---------- arrow keys across the trend columns (one tab stop for the chart) ----------
  document.querySelectorAll('[data-roving]').forEach(function (group) {
    var items = Array.prototype.slice.call(group.querySelectorAll('button'));
    group.addEventListener('keydown', function (e) {
      var i = items.indexOf(document.activeElement);
      if (i < 0) return;
      var next = { ArrowRight: i + 1, ArrowDown: i + 1, ArrowLeft: i - 1, ArrowUp: i - 1, Home: 0, End: items.length - 1 }[e.key];
      if (next == null) return;
      e.preventDefault();
      next = Math.max(0, Math.min(items.length - 1, next));
      items[i].tabIndex = -1;
      items[next].tabIndex = 0;
      items[next].focus();
    });
  });

  // ---------- UTM preview (same rules as qr_utm_value() in includes/qr-campaigns.php) ----------
  var form = document.querySelector('[data-utm-form]');
  var out = form && form.querySelector('[data-utm-preview]');
  if (form && out) {
    var utm = function (s) {
      var v = String(s || '').trim().toLowerCase();
      try { v = v.replace(/[^\p{L}\p{N}._]+/gu, '-'); } catch (e) { v = v.replace(/[^a-z0-9._]+/g, '-'); }
      return v.replace(/^-+|-+$/g, '').slice(0, 100);
    };
    var nameInput = form.querySelector('[data-utm-name]');
    var update = function () {
      var parts = [];
      form.querySelectorAll('[data-utm]').forEach(function (input) {
        var v = utm(input.value);
        if (!v && input.getAttribute('data-utm') === 'utm_campaign' && nameInput) v = utm(nameInput.value);
        if (v) parts.push(input.getAttribute('data-utm') + '=' + encodeURIComponent(v));
      });
      parts.push('utm_content=<placement>');
      out.textContent = '?' + parts.join('&');
    };
    form.addEventListener('input', update);
    update();
  }
})();
