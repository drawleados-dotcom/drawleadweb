// Admin → Insights and API keys: copy buttons, confirmations, uploads with a
// progress bar, the phone preview, the body editor and the live SEO checks.
// The server repeats every check that matters (includes/insights.php).
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) return;
    var text = b.getAttribute('data-copy'), was = b.dataset.label || (b.dataset.label = b.textContent);
    function done(ok) {
      b.textContent = ok ? 'Copied' : 'Press Ctrl+C';
      b.classList.toggle('is-copied', ok);
      setTimeout(function () { b.textContent = was; b.classList.remove('is-copied'); }, 1800);
    }
    function old() {
      var t = document.createElement('textarea');
      t.value = text; document.body.appendChild(t); t.select();
      var ok = false; try { ok = document.execCommand('copy'); } catch (err) { /* shown below */ }
      t.remove(); done(ok);
    }
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(function () { done(true); }, old);
    else old();
  });
  document.addEventListener('submit', function (e) {
    var q = e.target.getAttribute('data-confirm');
    if (q && !window.confirm(q)) e.preventDefault();
  });

  var form = document.getElementById('insForm');
  if (!form) return;
  var $ = function (id) { return document.getElementById(id); };
  var busy = 0, dirty = form.dataset.dirty === '1';

  form.addEventListener('input', function () { dirty = true; });
  window.addEventListener('beforeunload', function (e) { if (dirty) e.preventDefault(); });
  form.addEventListener('submit', function (e) {
    if (busy) { e.preventDefault(); window.alert('A file is still uploading. Save again when it is done.'); return; }
    sync(); dirty = false;
  });

  // ── Type ──
  function setType() { form.dataset.type = form.querySelector('[name=type]:checked').value; }
  form.querySelectorAll('[name=type]').forEach(function (r) { r.addEventListener('change', setType); });
  setType();

  // ── Slug from the title, until someone edits the slug ──
  var title = $('title'), slug = $('slug'), auto = !slug.dataset.saved && slug.value === '';
  function slugify(s) { return s.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, ''); }
  function showSlug() { $('slugShow').textContent = slugify(slug.value) || 'your-slug'; }
  title.addEventListener('input', function () { if (auto) { slug.value = slugify(title.value).slice(0, 100).replace(/-+$/, ''); showSlug(); } });
  slug.addEventListener('input', function () { auto = slug.value === ''; showSlug(); });

  // ── Uploads: reserve with insight-upload.php, then PUT the file ──
  function upload(file, onProgress) {
    if (file.size > +form.dataset.max) return Promise.reject(new Error('The file is ' + (file.size / 1048576).toFixed(1) + ' MB. The limit is 25 MB.'));
    var data = new FormData();
    data.append('csrf_token', form.dataset.csrf); data.append('filename', file.name); data.append('size', file.size);
    busy++;
    return fetch('insight-upload.php', { method: 'POST', body: data }).then(function (r) { return r.json(); }).then(function (res) {
      if (res.error) throw new Error(res.error.message);
      return new Promise(function (ok, fail) {
        var x = new XMLHttpRequest();
        x.open('PUT', res.upload_url);
        x.setRequestHeader('Content-Type', 'application/octet-stream');
        x.upload.onprogress = function (e) { if (e.lengthComputable) onProgress(Math.round(e.loaded / e.total * 100)); };
        x.onload = function () {
          var j = null; try { j = JSON.parse(x.responseText); } catch (err) { /* not JSON */ }
          if (x.status === 200 && j) ok(j);
          else fail(new Error(j && j.error ? j.error.message : 'The upload failed (' + x.status + '). Try again.'));
        };
        x.onerror = function () { fail(new Error('The connection dropped. Try again.')); };
        x.send(file);
      });
    }).finally(function () { busy--; });
  }

  document.querySelectorAll('.ins-drop').forEach(function (box) {
    var zone = box.querySelector('.dropzone'), input = zone.querySelector('input'), msg = box.querySelector('[data-upload-msg]'),
      bar = box.querySelector('progress'), id = box.querySelector('[data-upload-id]'), img = box.querySelector('[data-upload-img]'),
      clear = box.querySelector('[data-upload-clear]'), kind = box.dataset.upload;
    function say(t, bad) { msg.textContent = t; msg.classList.toggle('is-error', !!bad); }
    function take(file) {
      if (!file) return;
      var okType = kind === 'page' ? /\.(html|zip)$/i : /\.(png|jpe?g|webp)$/i;
      if (!okType.test(file.name)) { say(kind === 'page' ? 'Choose an .html or .zip file.' : 'Choose a PNG, JPG or WebP image.', true); return; }
      bar.hidden = false; bar.value = 0; zone.classList.add('is-busy'); say('Uploading ' + file.name);
      upload(file, function (p) { bar.value = p; if (p === 100) say('Checking ' + file.name); }).then(function (up) {
        id.value = up.upload_id; dirty = true;
        say(file.name + ', ' + (file.size / 1048576).toFixed(2) + ' MB. Uploaded.');
        if (kind === 'page') {
          var ph = $('insPhone');
          ph.removeAttribute('data-empty');
          ph.querySelector('iframe').src = up.preview_url; $('insPhoneOpen').href = up.preview_url;
          box.querySelector('[data-upload-title]').textContent = 'Drop a new file here to replace it';
        } else { img.src = up.url; img.hidden = false; clear.hidden = false; }
        check();
      }).catch(function (e) { say(e.message, true); }).finally(function () { bar.hidden = true; zone.classList.remove('is-busy'); input.value = ''; });
    }
    input.addEventListener('change', function () { take(input.files[0]); });
    ['dragenter', 'dragover'].forEach(function (t) { zone.addEventListener(t, function (e) { e.preventDefault(); zone.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (t) { zone.addEventListener(t, function (e) { e.preventDefault(); zone.classList.remove('is-over'); }); });
    zone.addEventListener('drop', function (e) { take(e.dataTransfer.files[0]); });
    if (clear) clear.addEventListener('click', function () { id.value = ''; img.hidden = true; img.removeAttribute('src'); clear.hidden = true; dirty = true; say('Image removed.'); check(); });
  });
  // A file dropped beside a drop area must not replace the form in this tab.
  ['dragover', 'drop'].forEach(function (t) { window.addEventListener(t, function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') !== -1) e.preventDefault(); }); });

  // ── Editor ──
  var body = form.querySelector('.rte-body'), hidden = $('body_html'), say = $('rteMsg'), range = null;
  body.innerHTML = hidden.value || '<p><br></p>'; // cleaned by the server when it was saved
  try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { /* older browser */ }
  function sync() { hidden.value = body.innerHTML; }
  function changed() { sync(); dirty = true; check(); }
  function inside(sel) {
    var s = window.getSelection(), n = s.rangeCount ? s.anchorNode : null;
    n = n && (n.nodeType === 1 ? n : n.parentElement);
    var m = n && body.contains(n) ? n.closest(sel) : null;
    return m && body.contains(m) && m !== body ? m : null;
  }
  document.addEventListener('selectionchange', function () {
    var s = window.getSelection();
    if (s.rangeCount && body.contains(s.anchorNode)) {
      range = s.getRangeAt(0).cloneRange();
      var t = inside('table');
      form.querySelectorAll('[data-in=table]').forEach(function (b) { b.hidden = !t; });
    }
  });
  function restore() {
    body.focus();
    if (range) { var s = window.getSelection(); s.removeAllRanges(); s.addRange(range); }
  }
  function caret(el) {
    var r = document.createRange(); r.selectNodeContents(el);
    var s = window.getSelection(); s.removeAllRanges(); s.addRange(r); range = r.cloneRange();
  }
  /** Put a block after the one the cursor is in. */
  function insertBlock(el) {
    var n = range && body.contains(range.startContainer) ? range.startContainer : body.lastChild;
    while (n && n.parentNode !== body) n = n.parentNode;
    if (n) n.after(el); else body.appendChild(el);
    if (!el.nextSibling) { var p = document.createElement('p'); p.innerHTML = '<br>'; el.after(p); }
    changed();
  }
  function make(html) { var d = document.createElement('div'); d.innerHTML = html; return d.firstElementChild; }
  var acts = {
    link: function () {
      var a = inside('a'), url = window.prompt('Link address. Use /page for a page on this site.', a ? a.getAttribute('href') : 'https://');
      if (url === null) return;
      restore(); url = url.trim();
      if (url === '' || url === 'https://') { document.execCommand('unlink'); return changed(); }
      if (a) a.setAttribute('href', url);
      else if (window.getSelection().isCollapsed) { var n = document.createElement('a'); n.href = url; n.textContent = url; window.getSelection().getRangeAt(0).insertNode(n); }
      else document.execCommand('createLink', false, url);
      changed();
    },
    image: function () { $('bodyImage').click(); },
    table: function () {
      var row = '<tr><td><br></td><td><br></td><td><br></td></tr>';
      var t = make('<table><thead><tr><th>Heading</th><th>Heading</th><th>Heading</th></tr></thead><tbody>' + row + row + '</tbody></table>');
      insertBlock(t); caret(t.querySelector('th'));
    },
    row: function () {
      var t = inside('table'), tr = inside('tr'); if (!t || !tr) return;
      var n = document.createElement('tr');
      for (var i = 0; i < tr.cells.length; i++) n.appendChild(make2('td'));
      if (tr.parentNode.nodeName === 'THEAD') (t.tBodies[0] || t.appendChild(document.createElement('tbody'))).prepend(n); else tr.after(n);
      caret(n.cells[0]); changed();
    },
    col: function () {
      var t = inside('table'), c = inside('td,th'); if (!t || !c) return;
      var at = c.cellIndex;
      Array.prototype.forEach.call(t.rows, function (r) { var x = r.cells[Math.min(at, r.cells.length - 1)]; x.after(make2(x.nodeName.toLowerCase())); });
      changed();
    },
    deltable: function () { var t = inside('table'); if (t) { t.remove(); range = null; changed(); } },
    faq: function () {
      var box = inside('.insight-faq'), h = document.createElement('h3'), p = document.createElement('p');
      h.textContent = 'Write the question'; p.textContent = 'Write the answer';
      if (box) { box.append(h, p); changed(); }
      else { box = document.createElement('div'); box.className = 'insight-faq'; box.append(h, p); insertBlock(box); }
      caret(h);
      say.textContent = 'To add another question, keep the cursor in the FAQ block and press FAQ again.';
    }
  };
  function make2(tag) { var c = document.createElement(tag); c.innerHTML = '<br>'; return c; }
  form.querySelector('.rte-toolbar').addEventListener('mousedown', function (e) { if (e.target.closest('button')) e.preventDefault(); }); // keep the selection
  form.querySelector('.rte-toolbar').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    if (b.dataset.act) return acts[b.dataset.act]();
    restore();
    if (b.dataset.block) document.execCommand('formatBlock', false, b.dataset.block);
    else document.execCommand(b.dataset.cmd, false, null);
    changed();
  });
  $('bodyImage').addEventListener('change', function () {
    var f = this.files[0]; this.value = ''; if (!f) return;
    var alt = window.prompt('Alt text: say what the picture shows.', ''); if (alt === null) return;
    say.textContent = 'Uploading ' + f.name;
    upload(f, function (p) { say.textContent = 'Uploading ' + f.name + ': ' + p + '%'; }).then(function (up) {
      var fig = document.createElement('figure'), im = document.createElement('img');
      im.src = up.url; im.alt = alt.trim(); im.width = up.width; im.height = up.height; im.style.height = 'auto';
      fig.appendChild(im); insertBlock(fig); say.textContent = 'Image added.';
    }).catch(function (e) { say.textContent = e.message; });
  });
  body.addEventListener('input', changed);
  // Pasted text keeps its headings, lists, links and tables, but not its fonts, colours or scripts.
  body.addEventListener('paste', function (e) {
    var html = e.clipboardData.getData('text/html');
    if (!html) return;
    e.preventDefault();
    var doc = new DOMParser().parseFromString(html, 'text/html');
    doc.querySelectorAll('script,style,meta,link,title,iframe,svg,object,form').forEach(function (n) { n.remove(); });
    doc.querySelectorAll('*').forEach(function (n) {
      Array.prototype.slice.call(n.attributes).forEach(function (a) { if (!/^(href|src|alt|colspan|rowspan)$/.test(a.name) || /^\s*(javascript|data|file|blob):/i.test(a.value)) n.removeAttribute(a.name); });
    });
    doc.querySelectorAll('span,font,o\\:p').forEach(function (n) { n.replaceWith.apply(n, Array.prototype.slice.call(n.childNodes)); });
    document.execCommand('insertHTML', false, doc.body.innerHTML);
  });

  // ── SEO counters, Google preview, checklist ──
  function cut(s, n) { return s.length > n ? s.slice(0, n - 1).trimEnd() + '…' : s; }
  function check() {
    var t = title.value.trim(), mt = $('meta_title').value.trim() || t, md = $('meta_description').value.trim() || $('summary').value.trim(),
      kw = $('focus_keyword').value.trim().toLowerCase(), s = slugify(slug.value);
    form.querySelectorAll('[data-count]').forEach(function (c) {
      var own = $(c.dataset.count).value.trim(), n = (own || (c.dataset.count === 'meta_title' ? mt : md)).length;
      c.textContent = n + ' of ' + c.dataset.max + (own ? '' : c.dataset.count === 'meta_title' ? ' (from the title)' : ' (from the summary)');
      c.className = 'ins-count ' + (n >= +c.dataset.min && n <= +c.dataset.max ? 'is-good' : 'is-off');
    });
    $('gUrl').textContent = 'drawlead.com › insights › ' + (s || 'your-slug');
    $('gTitle').textContent = cut(mt || 'Your title', 60);
    $('gDesc').textContent = cut(md || 'Your description', 160);
    var imgs = body.querySelectorAll('img'), noAlt = Array.prototype.filter.call(imgs, function (i) { return !i.alt.trim(); }).length,
      cover = form.querySelector('[name=cover_upload_id]').value !== '',
      inner = Array.prototype.some.call(body.querySelectorAll('a[href]'), function (a) { return /^\/(?!\/)|^https?:\/\/(www\.)?drawlead\.com(\/|$)/i.test(a.getAttribute('href')); }),
      h1 = body.querySelectorAll('h1').length;
    var list = [
      [kw !== '' && mt.toLowerCase().indexOf(kw) !== -1, kw === '' ? 'Add a focus keyword' : 'Keyword is in the title'],
      [t !== '' && h1 === 0, h1 ? 'One H1: change the H1 in the text to Heading (saving does this for you)' : 'One H1: the title'],
      [md.length >= 120 && md.length <= 160, 'Description is 120 to 160 characters (' + md.length + ' now)'],
      [noAlt === 0 && cover && $('cover_alt').value.trim() !== '', noAlt ? noAlt + (noAlt === 1 ? ' image in the text has' : ' images in the text have') + ' no alt text' : !cover ? 'Add a cover image with alt text' : 'Every image has alt text'],
      [inner, 'Links to another page on this site'],
      [s !== '' && s.length <= 60, 'Slug is 60 characters or less (' + s.length + ' now)']
    ];
    $('insChecks').replaceChildren.apply($('insChecks'), list.map(function (c) {
      var li = document.createElement('li'); li.className = c[0] ? 'pass' : 'fail'; li.textContent = (c[0] ? '✓ ' : '✕ ') + c[1]; return li;
    }));
  }
  form.addEventListener('input', check);
  showSlug(); check();
})();
