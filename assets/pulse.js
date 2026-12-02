// Built-in website analytics: counts this page view for Admin → Analytics.
//
// Sends one small beacon to /api/pulse.php when the page opens, and one more
// with the seconds the page was in view when the visitor leaves or switches
// away. No cookies: a random visitor id and the current visit (which ends
// after 30 minutes without a page view) are kept in localStorage. The server
// stores no IP address (includes/site-stats.php). Browsers driven by
// automation (navigator.webdriver) are not counted.
//
// The leave beacon also says how the visitor used the page (Admin → Analytics →
// Visitor journeys): how far down they scrolled, how many times they clicked,
// which calls to action they clicked (booking, WhatsApp, call, email, buttons),
// and how far they got with each form: opened, clicked into, how many fields
// filled, sent. Only counts and stages: never what anyone types.
(function () {
  if (navigator.webdriver || !window.JSON) return;
  var ENDPOINT = '/api/pulse.php';
  var VISIT_GAP = 30 * 60 * 1000;
  var CLICK_IDS = ['gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'li_fat_id', 'ttclid'];

  function rid() {
    var b = new Uint8Array(8), s = '';
    if (window.crypto && crypto.getRandomValues) crypto.getRandomValues(b);
    else for (var i = 0; i < 8; i++) b[i] = Math.floor(Math.random() * 256);
    for (var j = 0; j < 8; j++) s += (b[j] < 16 ? '0' : '') + b[j].toString(16);
    return s;
  }
  function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function set(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* private mode: counted as a new visitor */ } }
  function send(obj) {
    var body = JSON.stringify(obj);
    try {
      if (navigator.sendBeacon && navigator.sendBeacon(ENDPOINT, new Blob([body], { type: 'text/plain' }))) return;
    } catch (e) { /* fall through */ }
    try { fetch(ENDPOINT, { method: 'POST', body: body, keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'text/plain' } }); } catch (e) { /* offline */ }
  }

  var now = Date.now();
  var visitor = get('dl_pulse_v'), isNew = !/^[a-f0-9]{16}$/.test(visitor || '');
  if (isNew) { visitor = rid(); set('dl_pulse_v', visitor); }
  var visit = null;
  try { visit = JSON.parse(get('dl_pulse_s') || 'null'); } catch (e) { visit = null; }
  var entry = !visit || !/^[a-f0-9]{16}$/.test(visit.id || '') || !(now - visit.t < VISIT_GAP);
  if (entry) visit = { id: rid(), t: now };
  function touchVisit() { visit.t = Date.now(); set('dl_pulse_s', JSON.stringify(visit)); }
  touchVisit();

  var params;
  try { params = new URLSearchParams(location.search); } catch (e) { params = { get: function () { return ''; } }; }
  var click = '';
  for (var i = 0; i < CLICK_IDS.length; i++) if (params.get(CLICK_IDS[i])) { click = CLICK_IDS[i]; break; }
  var tz = '';
  try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) { /* old browser */ }
  // Landing from a QR code: lead-source.js has already taken the token out of the address bar.
  var qr = (window.DLLeadSource && window.DLLeadSource.qrArrival) || params.get('dl_qr') || '';

  var pv = rid();
  send({
    pv: pv, v: visitor, s: visit.id, n: isNew ? 1 : 0, e: entry ? 1 : 0,
    p: location.pathname.slice(0, 300), t: (document.title || '').slice(0, 200),
    r: entry ? (document.referrer || '').slice(0, 500) : '',
    utm_source: (params.get('utm_source') || '').slice(0, 100),
    utm_medium: (params.get('utm_medium') || '').slice(0, 100),
    utm_campaign: (params.get('utm_campaign') || '').slice(0, 100),
    click: click, tz: tz, l: (navigator.language || '').slice(0, 20),
    q: /^[a-f0-9]{16}$/.test(qr) ? qr : ''
  });

  window.DLPulse = { pv: pv }; // lead-source.js sends it with a lead, linking the lead to this visit

  // ── How the page is used ──
  var dirty = false, scroll = 0, clicks = 0, events = [], lastClick = { el: null, at: 0 };

  // scroll depth: the furthest point of the page that has been on screen, in %
  function measureScroll() {
    var h = Math.max(document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0);
    var pct = h > 0 ? Math.min(100, Math.round((window.scrollY + window.innerHeight) / h * 100)) : 100;
    if (pct > scroll) { scroll = pct; dirty = true; }
  }
  var scrollTimer = 0;
  window.addEventListener('scroll', function () {
    if (!scrollTimer) scrollTimer = setTimeout(function () { scrollTimer = 0; measureScroll(); }, 250);
  }, { passive: true });
  if (document.readyState === 'complete') measureScroll();
  else window.addEventListener('load', function () { setTimeout(measureScroll, 0); });

  // calls to action: what opens the booking form or the chat, calls, emails, and anything styled as a button
  var CTA_CLASS = /(^|[\s_-])(btn|cta|button)([\s_-]|$)/i;
  function ctaOf(t) {
    var a = t.closest('a, button, [role="button"]');
    if (!a || a.closest('#booking-modal, #wa-panel')) return null; // steps inside the forms, not calls to action
    if (a.id === 'wa-fab') return a.getAttribute('aria-expanded') === 'true' ? null : { k: 'whatsapp', l: 'WhatsApp chat button', t: '' };
    var href = a.getAttribute('href') || '';
    var k = a.closest('[data-book]') ? 'booking'
      : /^https?:\/\/(wa\.me|api\.whatsapp\.com|web\.whatsapp\.com|(www\.)?whatsapp\.com)\b/i.test(href) ? 'whatsapp'
      : /^tel:/i.test(href) ? 'call'
      : /^mailto:/i.test(href) ? 'email'
      : (typeof a.className === 'string' && CTA_CLASS.test(a.className)) ? 'button' : '';
    if (!k) return null;
    if (k === 'button' && a.form && a.type === 'submit' && tracked(a.form)) return null; // counted as the form being sent
    var place = a.closest('[data-book-where]');
    place = place ? place.getAttribute('data-book-where')
      : a.closest('#site-popup') ? 'Popup' : a.closest('nav, header') ? 'Menu' : a.closest('footer') ? 'Footer' : '';
    var text = (a.getAttribute('aria-label') || a.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 100);
    return { k: k, l: (place ? place + ': ' : '') + text, t: k === 'booking' || k === 'call' || k === 'email' ? '' : href.slice(0, 300) };
  }

  // forms: the booking popup, the WhatsApp chat, and any <form method="post"> or [data-track-form]
  var bookingModal = document.getElementById('booking-modal');
  var waPanel = document.getElementById('wa-panel');
  var BOOKING = { f: 'booking', l: 'Booking form' }, WHATSAPP = { f: 'whatsapp', l: 'WhatsApp chat' };
  var forms = {}, known = {};
  function tracked(form) {
    return !!form && !(bookingModal && bookingModal.contains(form)) && (form.hasAttribute('data-track-form') || form.method === 'post');
  }
  function plainForm(form) {
    var f = (form.getAttribute('data-track-form') || form.id || form.getAttribute('name') || 'form').toLowerCase().replace(/[^a-z0-9_-]+/g, '-').slice(0, 40);
    return { f: f, l: (form.getAttribute('data-track-label') || form.getAttribute('aria-label') || f).slice(0, 100), el: form };
  }
  function formOf(t) {
    if (bookingModal && bookingModal.contains(t)) return BOOKING;
    if (waPanel && waPanel.contains(t)) return WHATSAPP;
    var form = t.closest('form');
    return tracked(form) ? plainForm(form) : null;
  }
  function state(d) {
    known[d.f] = d;
    return forms[d.f] || (forms[d.f] = { f: d.f, l: d.l, st: 0, n: 0, t: 0, at: 0 });
  }
  function reach(d, stage) {
    var s = state(d);
    if (stage > s.st) { s.st = stage; s.at = s.at || Date.now(); dirty = true; }
  }
  // Fields filled out of fields there are (the required ones, when a form marks any). Radio and
  // checkbox groups count once; hidden, disabled and anti-spam fields don't count. Values are never read out.
  function fieldCount(root) {
    var groups = {}, list = [], els = root ? root.querySelectorAll('input, select, textarea') : [];
    for (var i = 0; i < els.length; i++) {
      var el = els[i], type = (el.type || '').toLowerCase();
      if (el.disabled || el.tabIndex < 0 || /^(hidden|submit|button|reset|image|password)$/.test(type)
        || el.name === 'csrf_token' || /honeypot/i.test(el.id) || el.closest('[hidden], [aria-hidden="true"]')) continue;
      var key = (type === 'radio' || type === 'checkbox') && el.name ? el.name : 'f' + i;
      var g = groups[key];
      if (!g) { g = groups[key] = { req: false, ok: false }; list.push(g); }
      if (el.required) g.req = true;
      if (type === 'radio' || type === 'checkbox' ? el.checked : String(el.value || '').trim() !== '') g.ok = true;
    }
    var req = list.filter(function (g) { return g.req; }), use = req.length ? req : list, n = 0;
    for (var j = 0; j < use.length; j++) if (use[j].ok) n++;
    return { n: n, t: use.length };
  }
  function measure(d) {
    var s = state(d), c;
    if (d === WHATSAPP) {
      var box = document.getElementById('wa-input');
      c = { n: waPanel.querySelectorAll('.wa-msg-user').length, t: 0 };
      if (box && box.type === 'tel' && String(box.value || '').replace(/\D/g, '').length >= 7) reach(d, 3); // phone typed, not sent
    } else {
      c = fieldCount(d === BOOKING ? document.getElementById('booking-form') : d.el);
      if (c.t > 0 && c.n >= c.t) reach(d, 3);
    }
    if (c.n > s.n) { s.n = c.n; dirty = true; }
    if (c.t > s.t) { s.t = c.t; dirty = true; }
  }
  var measureTimers = {};
  function measureSoon(d) {
    clearTimeout(measureTimers[d.f]);
    measureTimers[d.f] = setTimeout(function () { measure(d); }, 400);
  }
  // clicking or typing in a form = "clicked in"; closing it is not
  function touched(t) {
    var d = formOf(t);
    if (!d || t.closest('[data-book-close], .booking-close, #wa-close')) return;
    if (d === BOOKING && !t.closest('.booking-right')) return;
    if (d === WHATSAPP && !t.closest('#wa-body, .wa-input-bar')) return;
    reach(d, 2);
    if (t.closest('[type="submit"]')) measure(d); // count now: once sent, the fields are hidden or gone
    else measureSoon(d);
  }

  document.addEventListener('click', function (e) {
    var t = e.target;
    if (!e.isTrusted || !t || !t.closest) return;
    clicks++; dirty = true;
    lastClick = { el: t, at: Date.now() };
    var c = ctaOf(t);
    if (c) {
      events.push({ id: rid(), k: c.k, l: c.l, t: c.t, at: Date.now() });
      if (events.length > 40) events.shift();
    }
    touched(t);
  }, { capture: true, passive: true });
  // (not focusin: the booking popup and the chat move focus by themselves when they open or ask)
  ['input', 'change'].forEach(function (type) {
    document.addEventListener(type, function (e) { if (e.isTrusted && e.target && e.target.closest) touched(e.target); }, { capture: true, passive: true });
  });
  document.addEventListener('submit', function (e) { // a normal form posting (the booking popup sends by itself, see below)
    var form = e.target;
    if (!e.defaultPrevented && tracked(form)) { var d = plainForm(form); measure(d); reach(d, 4); }
  });

  if (bookingModal && bookingModal.classList.contains('open')) reach(BOOKING, 1); // /book opens it before this runs
  if ('MutationObserver' in window) {
    if (bookingModal) {
      new MutationObserver(function () { if (bookingModal.classList.contains('open')) reach(BOOKING, 1); })
        .observe(bookingModal, { attributes: true, attributeFilter: ['class'] });
      var done = bookingModal.querySelector('[data-step="success"]');
      if (done) new MutationObserver(function () { if (!done.hidden) reach(BOOKING, 4); }).observe(done, { attributes: true, attributeFilter: ['hidden'] });
    }
    if (waPanel) {
      // counted as opened when the visitor pressed the chat button; the home page also opens it by itself
      new MutationObserver(function () {
        if (waPanel.classList.contains('open') && lastClick.el && lastClick.el.closest('#wa-fab') && Date.now() - lastClick.at < 2000) reach(WHATSAPP, 1);
      }).observe(waPanel, { attributes: true, attributeFilter: ['class'] });
    }
  }
  if ('IntersectionObserver' in window) { // a form on the page counts as opened once half of it has been on screen
    var seen = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) { reach(plainForm(en.target), 1); seen.unobserve(en.target); } });
    }, { threshold: 0.5 });
    Array.prototype.forEach.call(document.querySelectorAll('form'), function (form) { if (tracked(form)) seen.observe(form); });
  }

  // seconds the page was actually in view, and all of the above, sent whenever the visitor leaves it
  var shownAt = document.visibilityState === 'visible' ? Date.now() : 0, total = 0, sent = 0;
  function flush() {
    if (shownAt) { total += Date.now() - shownAt; shownAt = 0; }
    measureScroll();
    for (var f in forms) if (forms[f].st >= 2 && forms[f].st < 4) measure(known[f]);
    var secs = Math.round(total / 1000);
    if (secs > sent) { sent = secs; dirty = true; }
    if (!dirty) return;
    dirty = false;
    // times are ms after this page view began (now), which the server already has: no clock or delivery delay to trust
    var fm = [];
    for (var k in forms) {
      var s = forms[k];
      if (s.st) fm.push({ f: s.f, l: s.l, st: s.st, n: s.n, t: s.t, at: s.at - now });
    }
    var ev = events.splice(0, events.length).map(function (x) { return { id: x.id, k: x.k, l: x.l, t: x.t, at: x.at - now }; });
    send({ pv: pv, sec: secs, sc: scroll, ck: clicks, ev: ev, fm: fm });
  }
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') flush();
    else { shownAt = Date.now(); touchVisit(); }
  });
  window.addEventListener('pagehide', flush);
})();
