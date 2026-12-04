// GAME FOREST visual editor: click an element in the live preview, edit it in the side panel.
// The design is structured JSON (never raw HTML); the server whitelists every value on save.
(function () {
  'use strict';
  var root = document.getElementById('ed');
  var DATA = JSON.parse(document.getElementById('ed-data').textContent);
  var D = DATA.design, PUB = DATA.published, SCHEMA = DATA.schema, TPL = DATA.templates;
  var frame = document.getElementById('ed-frame');
  var sel = { sec: null, el: '' };
  var undo = [], redo = [], lastSnap = JSON.stringify(D), saveTimer = null, needReload = false, saving = null, scrollToSec = null;
  var $ = function (s, r) { return (r || document).querySelector(s); };

  // ---------- tiny DOM helper ----------
  function h(tag, attrs) {
    var n = document.createElement(tag);
    if (attrs) for (var k in attrs) {
      if (k === 'class') n.className = attrs[k]; else if (k === 'text') n.textContent = attrs[k];
      else if (k.indexOf('on') === 0) n.addEventListener(k.slice(2), attrs[k]);
      else if (attrs[k] !== null && attrs[k] !== undefined && attrs[k] !== false) n.setAttribute(k, attrs[k]);
    }
    for (var i = 2; i < arguments.length; i++) { var c = arguments[i]; if (c == null) continue; n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); }
    return n;
  }
  function rid() { return 's_' + Math.random().toString(36).slice(2, 9); }
  function secById(id) { for (var i = 0; i < D.sections.length; i++) if (D.sections[i].id === id) return D.sections[i]; return null; }
  function status(t) { document.getElementById('ed-status').textContent = t; }

  // ---------- history / saving ----------
  function commit(opts) {
    opts = opts || {};
    var snap = JSON.stringify(D);
    if (snap === lastSnap) return;
    if (!opts.merge) { undo.push(lastSnap); if (undo.length > 80) undo.shift(); redo = []; }
    lastSnap = snap;
    if (!opts.noReload) needReload = true;
    updateHist(); status('Saving…'); clearTimeout(saveTimer); saveTimer = setTimeout(save, opts.merge ? 600 : 250);
  }
  function updateHist() { document.getElementById('ed-undo').disabled = !undo.length; document.getElementById('ed-redo').disabled = !redo.length; }
  function save() {
    var body = new URLSearchParams(); body.set('data', JSON.stringify(D));
    saving = fetch(DATA.urls.draft, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF': DATA.csrf, 'X-Requested-With': 'fetch', 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() })
      .then(function (r) { return r.json(); }).then(function (j) {
        if (!j.ok) { status('Save failed: ' + (j.error || '')); return; }
        status('Draft saved ' + j.saved + ' — not published yet');
        if (needReload) { needReload = false; reloadFrame(); }
      }).catch(function () { status('Save failed — check your connection'); });
    return saving;
  }
  function reloadFrame() {
    var y = 0; try { y = frame.contentWindow.scrollY; } catch (e) {}
    frame.addEventListener('load', function onl() {
      frame.removeEventListener('load', onl);
      try {
        if (scrollToSec) { var s = frame.contentDocument.getElementById('sec-' + scrollToSec); if (s) s.scrollIntoView({ block: 'start' }); scrollToSec = null; } else frame.contentWindow.scrollTo(0, y);
      } catch (e) {}
      highlight(false);
    });
    try { frame.contentWindow.location.reload(); } catch (e) { frame.src = frame.src; }
  }
  function highlight(scroll) {
    if (!sel.sec) return;
    try { frame.contentWindow.postMessage({ gf: 'highlight', sec: sel.sec, el: sel.el, scroll: !!scroll }, location.origin); } catch (e) {}
  }
  function restore(snap) { D = JSON.parse(snap); lastSnap = snap; needReload = true; renderAll(); updateHist(); status('Saving…'); clearTimeout(saveTimer); saveTimer = setTimeout(save, 150); }
  document.getElementById('ed-undo').addEventListener('click', function () { if (!undo.length) return; redo.push(JSON.stringify(D)); restore(undo.pop()); });
  document.getElementById('ed-redo').addEventListener('click', function () { if (!redo.length) return; undo.push(JSON.stringify(D)); restore(redo.pop()); });
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && !e.shiftKey && e.key === 'z' && !/input|textarea|select/i.test(document.activeElement.tagName)) { e.preventDefault(); $('#ed-undo').click(); }
    if ((e.ctrlKey || e.metaKey) && (e.key === 'y' || (e.shiftKey && e.key === 'Z')) && !/input|textarea|select/i.test(document.activeElement.tagName)) { e.preventDefault(); $('#ed-redo').click(); }
  });

  // ---------- publish / devices / history ----------
  document.getElementById('ed-publish').addEventListener('click', function () {
    if (!confirm('Publish the current draft to your live website?')) return;
    clearTimeout(saveTimer);
    status('Publishing…');
    Promise.resolve(save()).then(function () {
      var b = new URLSearchParams(); b.set('note', 'Published from visual editor');
      return fetch(DATA.urls.publish, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF': DATA.csrf, 'X-Requested-With': 'fetch', 'Content-Type': 'application/x-www-form-urlencoded' }, body: b.toString() });
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (j.ok) { PUB = JSON.parse(JSON.stringify(D)); status('Published ✔'); } else status('Publish failed');
    }).catch(function () { status('Publish failed'); });
  });
  Array.prototype.forEach.call(document.querySelectorAll('.ed-top [data-dev]'), function (b) {
    b.addEventListener('click', function () {
      var w = { desktop: '100%', tablet: '820px', mobile: '390px' }[b.getAttribute('data-dev')];
      document.getElementById('frame-holder').style.width = w;
      Array.prototype.forEach.call(document.querySelectorAll('.ed-top .seg .btn'), function (o) { o.classList.toggle('on', o === b); });
    });
  });
  var vm = document.getElementById('ver-modal');
  document.getElementById('ed-versions-btn').addEventListener('click', function () { vm.hidden = false; });
  Array.prototype.forEach.call(vm.querySelectorAll('[data-modal-close]'), function (b) { b.addEventListener('click', function () { vm.hidden = true; }); });

  // ---------- tabs ----------
  Array.prototype.forEach.call(document.querySelectorAll('.ed-left .tabs button'), function (b) {
    b.addEventListener('click', function () { showTab(b.getAttribute('data-tab')); if (b.getAttribute('data-tab') === 'global') select('__global', ''); });
  });
  function showTab(t) {
    Array.prototype.forEach.call(document.querySelectorAll('.ed-left .tabs button'), function (o) { o.classList.toggle('on', o.getAttribute('data-tab') === t); });
    document.getElementById('tab-sections').hidden = t !== 'sections';
    document.getElementById('tab-global').hidden = t !== 'global';
  }

  // ---------- selection ----------
  function select(sec, el, scroll) {
    sel = { sec: sec, el: el || '' };
    if (sec === '__global') showTab('global'); else showTab('sections');
    renderList(); renderProps(); highlight(scroll);
  }
  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || !e.data || !e.data.gf) return;
    if (e.data.gf === 'select') select(e.data.sec, e.data.el, false);
    if (e.data.gf === 'ready') highlight(false);
  });

  // ---------- section list ----------
  var dragId = null;
  function renderList() {
    var box = document.getElementById('sec-list'); box.textContent = '';
    D.sections.forEach(function (s, i) {
      var row = h('div', { class: 'sec-row' + (sel.sec === s.id ? ' on' : '') + (s.visible ? '' : ' off'), draggable: 'true' },
        h('span', { class: 'grip', text: '⋮⋮' }),
        h('button', { type: 'button', class: 'name', text: (DATA.sectionLabels[s.type] || s.type), onclick: function () { select(s.id, '', true); } }),
        h('button', { type: 'button', class: 'mini', title: 'Show / hide', text: s.visible ? '👁' : '🚫', onclick: function () { s.visible = s.visible ? 0 : 1; commit(); renderList(); } }),
        h('button', { type: 'button', class: 'mini', title: 'Move up', text: '↑', onclick: function () { move(i, -1); } }),
        h('button', { type: 'button', class: 'mini', title: 'Move down', text: '↓', onclick: function () { move(i, 1); } }),
        h('button', { type: 'button', class: 'mini', title: 'Duplicate', text: '⧉', onclick: function () { dup(i); } }),
        h('button', { type: 'button', class: 'mini del', title: 'Delete', text: '🗑', onclick: function () { del(i); } }));
      row.addEventListener('dragstart', function (e) { dragId = s.id; e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', s.id); } catch (x) {} });
      row.addEventListener('dragover', function (e) { e.preventDefault(); row.classList.add('over'); });
      row.addEventListener('dragleave', function () { row.classList.remove('over'); });
      row.addEventListener('drop', function (e) {
        e.preventDefault(); row.classList.remove('over');
        var from = D.sections.findIndex(function (x) { return x.id === dragId; }); if (from < 0 || from === i) return;
        var it = D.sections.splice(from, 1)[0]; D.sections.splice(i, 0, it); commit(); renderList();
      });
      box.appendChild(row);
    });
  }
  function move(i, d) { var j = i + d; if (j < 0 || j >= D.sections.length) return; var t = D.sections[i]; D.sections[i] = D.sections[j]; D.sections[j] = t; scrollToSec = t.id; commit(); renderList(); }
  function dup(i) { var c = JSON.parse(JSON.stringify(D.sections[i])); c.id = rid(); D.sections.splice(i + 1, 0, c); scrollToSec = c.id; commit(); select(c.id, ''); }
  function del(i) { if (!confirm('Delete this section?')) return; var s = D.sections.splice(i, 1)[0]; if (sel.sec === s.id) { sel = { sec: null, el: '' }; } commit(); renderList(); renderProps(); }
  document.getElementById('add-sec').addEventListener('click', function () {
    var type = document.getElementById('add-type').value; var s = JSON.parse(JSON.stringify(TPL[type])); s.id = rid();
    var at = D.sections.findIndex(function (x) { return x.id === sel.sec; });
    if (at >= 0) D.sections.splice(at + 1, 0, s); else D.sections.push(s);
    scrollToSec = s.id; commit(); select(s.id, '');
  });

  // ---------- form controls ----------
  function row(label, ctl) { return h('label', { class: 'prow' }, h('span', { class: 'pl', text: label }), ctl); }
  function textInput(val, cb, opts) {
    opts = opts || {};
    var i = h(opts.multi ? 'textarea' : 'input', { type: opts.multi ? null : 'text', rows: opts.multi ? 5 : null, maxlength: opts.max || 300, placeholder: opts.ph || '' });
    i.value = val == null ? '' : val; i.addEventListener('input', function () { cb(i.value); }); return i;
  }
  function numInput(val, cb, min, max, step) {
    var i = h('input', { type: 'number', min: min, max: max, step: step || 1 }); i.value = val; i.addEventListener('input', function () { cb(i.value === '' ? 0 : parseFloat(i.value)); }); return i;
  }
  function selectInput(val, choices, cb) {
    var s = h('select'); Object.keys(choices).forEach(function (k) { var o = h('option', { value: k, text: choices[k] }); if (String(k) === String(val)) o.selected = true; s.appendChild(o); });
    s.addEventListener('change', function () { cb(s.value); }); return s;
  }
  function checkInput(val, cb) { var c = h('input', { type: 'checkbox' }); c.checked = !!val; c.addEventListener('change', function () { cb(c.checked ? 1 : 0); }); return c; }
  function colorInput(val, cb, fallback) {
    var c = h('input', { type: 'color' }); c.value = /^#[0-9a-f]{6}$/i.test(val || '') ? val : (fallback || '#000000');
    var wrap = h('span', { class: 'colorwrap' }, c, h('button', { type: 'button', class: 'mini', title: 'Use default', text: '×', onclick: function () { cb(''); c.value = fallback || '#000000'; wrap.classList.add('unset'); } }));
    if (!/^#[0-9a-f]{6}$/i.test(val || '')) wrap.classList.add('unset');
    c.addEventListener('input', function () { wrap.classList.remove('unset'); cb(c.value); }); return wrap;
  }
  function imageInput(val, cb) {
    var t = h('input', { type: 'text', placeholder: 'uploads/… or https://…' }); t.value = val || '';
    var th = h('img', { class: 'thumb' }); th.hidden = !val; if (val) th.src = /^https?:/.test(val) ? val : DATA.base + val;
    t.addEventListener('change', function () { cb(t.value.trim()); });
    var pick = h('button', { type: 'button', class: 'btn sm', text: 'Choose / upload', onclick: function () { window.GFMedia.open(function (path, url) { t.value = path; th.src = url; th.hidden = false; cb(path); }); } });
    var clr = h('button', { type: 'button', class: 'btn sm ghost', text: 'Clear', onclick: function () { t.value = ''; th.hidden = true; cb(''); } });
    return h('span', { class: 'imgwrap' }, th, t, h('span', { class: 'row2' }, pick, clr));
  }
  // publish-relative base: derive from the iframe preview URL (…/<admin>/editor/preview)
  (function () { var u = new URL(DATA.urls.preview, location.href); var seg = u.pathname.split('/'); seg.splice(-3); DATA.base = seg.join('/') + '/'; })();

  function group(title) { return h('div', { class: 'pgroup' }, h('div', { class: 'pgt', text: title })); }

  // ---------- properties panel ----------
  function renderProps() {
    var box = document.getElementById('props'); box.textContent = '';
    if (sel.sec === '__global') { renderGlobal(); box.appendChild(h('p', { class: 'help', text: 'Editing global brand settings (left panel).' })); return; }
    var s = secById(sel.sec);
    if (!s) { box.appendChild(h('p', { class: 'help', text: 'Click any text, image, button or section in the preview to edit it here — or pick a section from the list on the left.' })); return; }
    var sch = SCHEMA[s.type];
    if (sel.el) { renderElement(box, s, sch); return; }

    box.appendChild(h('h3', { text: sch.label }));
    var g1 = group('Elements in this section');
    var elRow = h('div', { class: 'chips' });
    Object.keys(sch.els).forEach(function (k) { elRow.appendChild(h('button', { type: 'button', class: 'chip' + (s.els[k] && !s.els[k].show ? ' off' : ''), text: sch.els[k].label, onclick: function () { select(s.id, k, true); } })); });
    g1.appendChild(elRow); box.appendChild(g1);

    var g2 = group('Section');
    g2.appendChild(row('Visible', checkInput(s.visible, function (v) { s.visible = v; commit(); renderList(); })));
    g2.appendChild(row('Hide on desktop', checkInput(s.hide_d, function (v) { s.hide_d = v; commit(); })));
    g2.appendChild(row('Hide on tablet', checkInput(s.hide_t, function (v) { s.hide_t = v; commit(); })));
    g2.appendChild(row('Hide on mobile', checkInput(s.hide_m, function (v) { s.hide_m = v; commit(); })));
    g2.appendChild(row('Content width', selectInput(s.width, { contained: 'Contained', full: 'Full width' }, function (v) { s.width = v; commit(); })));
    g2.appendChild(row('Anchor name (for menu links like /#services)', textInput(s.anchor || '', function (v) { s.anchor = v.toLowerCase().replace(/[^a-z0-9_-]/g, ''); commit({ merge: true }); }, { max: 30, ph: 'e.g. services' })));
    g2.appendChild(row('Text alignment', selectInput(s.align, { '': 'Default', left: 'Left', center: 'Center', right: 'Right' }, function (v) { s.align = v; commit(); })));
    box.appendChild(g2);

    var g3 = group('Spacing (px, −1 = default)');
    [['pt', 'Top'], ['pb', 'Bottom'], ['pt_m', 'Top (mobile)'], ['pb_m', 'Bottom (mobile)']].forEach(function (p) { g3.appendChild(row(p[1], numInput(s[p[0]], function (v) { s[p[0]] = v; commit({ merge: true }); }, -1, 300))); });
    box.appendChild(g3);

    var g4 = group('Background');
    g4.appendChild(row('Colour', colorInput(s.bg, function (v) { s.bg = v; commit({ merge: true }); })));
    g4.appendChild(row('Image', imageInput(s.bg_image, function (v) { s.bg_image = v; commit(); })));
    box.appendChild(g4);

    var ok = Object.keys(sch.opts || {});
    if (ok.length) {
      var g5 = group('Layout options');
      ok.forEach(function (k) {
        var o = sch.opts[k], v = s.opts[k], ctl;
        if (o.kind === 'num') ctl = numInput(v, function (x) { s.opts[k] = x; commit({ merge: true }); }, o.min, o.max);
        else if (o.kind === 'check') ctl = checkInput(v, function (x) { s.opts[k] = x; commit(); });
        else ctl = selectInput(v, o.choices, function (x) { s.opts[k] = x; commit(); });
        g5.appendChild(row(o.label, ctl));
      });
      box.appendChild(g5);
    }
    if (sch.list) renderList2(box, s, sch.list);

    var g6 = group('Reset');
    g6.appendChild(h('button', { type: 'button', class: 'btn sm', text: 'Reset to published version', onclick: function () {
      var p = PUB.sections.filter(function (x) { return x.id === s.id; })[0];
      if (!p) { alert('This section is not published yet.'); return; }
      if (!confirm('Discard unpublished changes to this section?')) return;
      D.sections[D.sections.indexOf(s)] = JSON.parse(JSON.stringify(p)); commit(); renderProps();
    } }));
    g6.appendChild(h('button', { type: 'button', class: 'btn sm ghost', text: 'Reset to default', onclick: function () {
      if (!confirm('Reset this section to the original default?')) return;
      var t = JSON.parse(JSON.stringify(TPL[s.type])); t.id = s.id; D.sections[D.sections.indexOf(s)] = t; commit(); renderProps();
    } }));
    box.appendChild(g6);
  }

  function renderList2(box, s, spec) {
    var g = group(spec.label); var wrap = h('div', { class: 'list2' });
    function draw() {
      wrap.textContent = '';
      s.list.forEach(function (it, i) {
        var card = h('div', { class: 'l2card' });
        Object.keys(spec.fields).forEach(function (fk) {
          var f = spec.fields[fk];
          var ctl = f.kind === 'image' ? imageInput(it[fk], function (v) { it[fk] = v; commit(); })
            : f.kind === 'color' ? colorInput(it[fk], function (v) { it[fk] = v; commit({ merge: true }); }, '#15803d')
            : textInput(it[fk], function (v) { it[fk] = v; commit({ merge: true }); }, { max: 200 });
          card.appendChild(row(f.label, ctl));
        });
        card.appendChild(h('div', { class: 'row2' },
          h('button', { type: 'button', class: 'mini', text: '↑', onclick: function () { if (i > 0) { s.list.splice(i - 1, 0, s.list.splice(i, 1)[0]); commit(); draw(); } } }),
          h('button', { type: 'button', class: 'mini', text: '↓', onclick: function () { if (i < s.list.length - 1) { s.list.splice(i + 1, 0, s.list.splice(i, 1)[0]); commit(); draw(); } } }),
          h('button', { type: 'button', class: 'mini del', text: 'Remove', onclick: function () { s.list.splice(i, 1); commit(); draw(); } })));
        wrap.appendChild(card);
      });
      if (s.list.length < spec.max) wrap.appendChild(h('button', { type: 'button', class: 'btn sm', text: '+ Add', onclick: function () { var n = {}; Object.keys(spec.fields).forEach(function (k) { n[k] = ''; }); s.list.push(n); commit(); draw(); } }));
    }
    draw(); g.appendChild(wrap); box.appendChild(g);
  }

  function renderElement(box, s, sch) {
    var k = sel.el, spec = sch.els[k]; if (!spec) { sel.el = ''; renderProps(); return; }
    var e = s.els[k] = s.els[k] || { show: 1 };
    box.appendChild(h('button', { type: 'button', class: 'btn sm ghost', text: '← ' + sch.label, onclick: function () { select(s.id, '', false); } }));
    box.appendChild(h('h3', { text: spec.label }));
    var g = group('Content');
    if (spec.kind === 'text' || spec.kind === 'longtext' || spec.kind === 'button') {
      g.appendChild(row('Text', textInput(e.text, function (v) {
        e.text = v; try { frame.contentWindow.postMessage({ gf: 'text', sec: s.id, el: k, text: v }, location.origin); } catch (x) {} commit({ merge: true, noReload: true });
      }, { multi: spec.kind === 'longtext', max: spec.kind === 'longtext' ? 2000 : 300 })));
      if (spec.kind === 'button') g.appendChild(row('Link', textInput(e.url, function (v) { e.url = v; commit({ merge: true }); }, { ph: '/games or https://…' })));
    } else if (spec.kind === 'image') {
      g.appendChild(row('Image', imageInput(e.src, function (v) { e.src = v; commit(); })));
      g.appendChild(row('Alt text', textInput(e.alt, function (v) { e.alt = v; commit({ merge: true }); }, { max: 120 })));
    }
    g.appendChild(row('Show', checkInput(e.show, function (v) { e.show = v; commit(); })));
    g.appendChild(row('Hide on mobile', checkInput(e.hide_m, function (v) { e.hide_m = v; commit(); })));
    box.appendChild(g);
    var g2 = group('Style');
    if (spec.kind === 'image') {
      g2.appendChild(row('Width (% , 0 = auto)', numInput(e.w || 0, function (v) { e.w = v; commit({ merge: true }); }, 0, 100)));
      g2.appendChild(row('Height (px, 0 = auto)', numInput(e.h || 0, function (v) { e.h = v; commit({ merge: true }); }, 0, 900)));
      g2.appendChild(row('Corner radius (−1 = default)', numInput(e.radius == null ? -1 : e.radius, function (v) { e.radius = v; commit({ merge: true }); }, -1, 80)));
      g2.appendChild(row('Fit', selectInput(e.fit || 'cover', { cover: 'Cover (crop)', contain: 'Contain (whole image)' }, function (v) { e.fit = v; commit(); })));
    } else {
      g2.appendChild(row('Text colour', colorInput(e.color, function (v) { e.color = v; commit({ merge: true }); })));
      g2.appendChild(row('Size (px, 0 = default)', numInput(e.size || 0, function (v) { e.size = v; commit({ merge: true }); }, 0, 120)));
      g2.appendChild(row('Size on mobile (px)', numInput(e.size_m || 0, function (v) { e.size_m = v; commit({ merge: true }); }, 0, 120)));
      g2.appendChild(row('Alignment', selectInput(e.align || '', { '': 'Default', left: 'Left', center: 'Center', right: 'Right' }, function (v) { e.align = v; commit(); })));
      g2.appendChild(row('Weight', selectInput(e.weight || '', { '': 'Default', 400: 'Regular', 500: 'Medium', 600: 'Semi-bold', 700: 'Bold', 800: 'Extra bold' }, function (v) { e.weight = v; commit(); })));
      if (spec.kind === 'button') {
        g2.appendChild(row('Button colour', colorInput(e.bg, function (v) { e.bg = v; commit({ merge: true }); })));
        g2.appendChild(row('Corner radius (−1 = default)', numInput(e.radius == null ? -1 : e.radius, function (v) { e.radius = v; commit({ merge: true }); }, -1, 60)));
      }
    }
    box.appendChild(g2);
  }

  // ---------- global (theme, header, notice, popup, footer) ----------
  function simpleList(items, fields, max, addLabel) {
    var wrap = h('div', { class: 'list2' });
    function draw() {
      wrap.textContent = '';
      items.forEach(function (it, i) {
        var card = h('div', { class: 'l2card' });
        fields.forEach(function (f) { card.appendChild(row(f[1], textInput(it[f[0]], function (v) { it[f[0]] = v; commit({ merge: true }); }, { max: f[2] || 240, ph: f[3] || '' }))); });
        card.appendChild(h('div', { class: 'row2' },
          h('button', { type: 'button', class: 'mini', text: '↑', onclick: function () { if (i > 0) { items.splice(i - 1, 0, items.splice(i, 1)[0]); commit(); draw(); } } }),
          h('button', { type: 'button', class: 'mini', text: '↓', onclick: function () { if (i < items.length - 1) { items.splice(i + 1, 0, items.splice(i, 1)[0]); commit(); draw(); } } }),
          h('button', { type: 'button', class: 'mini del', text: 'Remove', onclick: function () { items.splice(i, 1); commit(); draw(); } })));
        wrap.appendChild(card);
      });
      if (items.length < max) wrap.appendChild(h('button', { type: 'button', class: 'btn sm', text: addLabel, onclick: function () { var n = {}; fields.forEach(function (f) { n[f[0]] = ''; }); items.push(n); draw(); } }));
    }
    draw(); return wrap;
  }
  function renderGlobal() {
    var box = document.getElementById('tab-global'); box.textContent = '';
    var T = D.theme, H = D.header, N = D.notice, P = D.popup, F = D.footer, M = D.media;
    var g = group('Brand & logo');
    g.appendChild(row('Logo image (light mode)', imageInput(T.logo, function (v) { T.logo = v; commit(); })));
    g.appendChild(row('Logo image (dark mode, optional)', imageInput(T.logo_dark, function (v) { T.logo_dark = v; commit(); })));
    g.appendChild(row('Logo text (2nd word is green)', textInput(T.logo_text, function (v) { T.logo_text = v; commit({ merge: true }); }, { max: 40 })));
    g.appendChild(row('Show tree icon next to text', checkInput(T.logo_icon, function (v) { T.logo_icon = v; commit(); })));
    g.appendChild(row('Logo height (px)', numInput(T.logo_h, function (v) { T.logo_h = v; commit({ merge: true }); }, 20, 120)));
    g.appendChild(row('Tagline (browser title)', textInput(T.tagline, function (v) { T.tagline = v; commit({ merge: true }); }, { max: 80 })));
    g.appendChild(row('Favicon (square image)', imageInput(T.favicon, function (v) { T.favicon = v; commit(); })));
    box.appendChild(g);

    var gh = group('Header');
    gh.appendChild(row('Sticky header', checkInput(H.sticky, function (v) { H.sticky = v; commit(); })));
    gh.appendChild(row('Show search box', checkInput(H.show_search, function (v) { H.show_search = v; commit(); })));
    gh.appendChild(row('Search placeholder', textInput(H.search_ph, function (v) { H.search_ph = v; commit({ merge: true }); }, { max: 60 })));
    gh.appendChild(row('Show contact button', checkInput(H.show_contact, function (v) { H.show_contact = v; commit(); })));
    gh.appendChild(row('Contact button text', textInput(H.contact_text, function (v) { H.contact_text = v; commit({ merge: true }); }, { max: 30 })));
    gh.appendChild(row('Contact button link (empty = WhatsApp)', textInput(H.contact_url, function (v) { H.contact_url = v; commit({ merge: true }); }, { ph: '/page/contact or https://…' })));
    gh.appendChild(row('Show light/dark switch', checkInput(H.show_toggle, function (v) { H.show_toggle = v; commit(); })));
    gh.appendChild(row('Show login / account menu', checkInput(H.show_account, function (v) { H.show_account = v; commit(); })));
    gh.appendChild(row('Floating WhatsApp button', checkInput(H.float_wa, function (v) { H.float_wa = v; commit(); })));
    gh.appendChild(h('p', { class: 'help', text: 'Menu items are edited under “Pages & Navigation”.' }));
    box.appendChild(gh);

    var gn = group('Notice bar (top of every page)');
    gn.appendChild(row('Show notice bar', checkInput(N.show, function (v) { N.show = v; commit(); })));
    gn.appendChild(row('Style', selectInput(N.style, { marquee: 'Scrolling text', rotate: 'One at a time (fade)', 'static': 'Static' }, function (v) { N.style = v; commit(); })));
    gn.appendChild(row('Icon (emoji, empty = megaphone)', textInput(N.icon, function (v) { N.icon = v; commit({ merge: true }); }, { max: 8 })));
    gn.appendChild(row('Background colour', colorInput(N.bg, function (v) { N.bg = v; commit({ merge: true }); })));
    gn.appendChild(row('Text colour', colorInput(N.color, function (v) { N.color = v; commit({ merge: true }); }, '#ffffff')));
    gn.appendChild(row('Visitors can hide it', checkInput(N.dismiss, function (v) { N.dismiss = v; commit(); })));
    gn.appendChild(simpleList(N.items, [['text', 'Notice text'], ['url', 'Link (optional)', 300, '/games']], 8, '+ Add notice'));
    box.appendChild(gn);

    var gp = group('Pop-up announcement');
    gp.appendChild(row('Show pop-up', checkInput(P.show, function (v) { P.show = v; commit(); })));
    gp.appendChild(row('Title', textInput(P.title, function (v) { P.title = v; commit({ merge: true }); }, { max: 120 })));
    gp.appendChild(row('Text', textInput(P.text, function (v) { P.text = v; commit({ merge: true }); }, { multi: true, max: 600 })));
    gp.appendChild(row('Image', imageInput(P.image, function (v) { P.image = v; commit(); })));
    gp.appendChild(row('Button text', textInput(P.btn_text, function (v) { P.btn_text = v; commit({ merge: true }); }, { max: 40 })));
    gp.appendChild(row('Button link (empty = WhatsApp)', textInput(P.btn_url, function (v) { P.btn_url = v; commit({ merge: true }); })));
    gp.appendChild(row('Show it', selectInput(P.every, { session: 'Once per visit', day: 'Once per day', once: 'Only once ever', always: 'On every page' }, function (v) { P.every = v; commit(); })));
    gp.appendChild(row('Delay (seconds)', numInput(P.delay, function (v) { P.delay = v; commit({ merge: true }); }, 0, 60)));
    box.appendChild(gp);

    var gm = group('Page images');
    gm.appendChild(row('Games page banner', imageInput(M.games_banner, function (v) { M.games_banner = v; commit(); })));
    gm.appendChild(row('Default game page banner', imageInput(M.game_banner, function (v) { M.game_banner = v; commit(); })));
    gm.appendChild(row('Login / sign-up side image', imageInput(M.auth_image, function (v) { M.auth_image = v; commit(); })));
    gm.appendChild(h('p', { class: 'help', text: 'Each game’s own logo and banner are set under Games & Products.' }));
    box.appendChild(gm);

    var gmode = group('Light / dark mode');
    gmode.appendChild(row('Default mode for visitors', selectInput(T.mode, { light: 'Light', dark: 'Dark' }, function (v) { T.mode = v; commit(); })));
    gmode.appendChild(row('Visitors may switch', checkInput(T.allow_toggle, function (v) { T.allow_toggle = v; commit(); })));
    box.appendChild(gmode);
    var gc = group('Colours — light mode');
    DATA.colors.forEach(function (c) { gc.appendChild(row(c[1], colorInput(T[c[0]], function (v) { if (v) { T[c[0]] = v; commit({ merge: true }); } }, T[c[0]]))); });
    box.appendChild(gc);
    var gd = group('Colours — dark mode');
    DATA.darkColors.forEach(function (c) { gd.appendChild(row(c[1], colorInput(T[c[0]], function (v) { if (v) { T[c[0]] = v; commit({ merge: true }); } }, T[c[0]]))); });
    box.appendChild(gd);
    var gt = group('Typography & shape'), fonts = {}; DATA.fonts.forEach(function (f) { fonts[f] = f; });
    gt.appendChild(row('Heading font', selectInput(T.font_head, fonts, function (v) { T.font_head = v; commit(); })));
    gt.appendChild(row('Body font', selectInput(T.font_body, fonts, function (v) { T.font_body = v; commit(); })));
    gt.appendChild(row('Base text size', numInput(T.base_font, function (v) { T.base_font = v; commit({ merge: true }); }, 13, 20)));
    gt.appendChild(row('Card radius', numInput(T.radius, function (v) { T.radius = v; commit({ merge: true }); }, 0, 32)));
    gt.appendChild(row('Button radius (999 = pill)', numInput(T.btn_radius, function (v) { T.btn_radius = v; commit({ merge: true }); }, 0, 999)));
    gt.appendChild(row('Page width', numInput(T.container, function (v) { T.container = v; commit({ merge: true }); }, 900, 1600)));
    box.appendChild(gt);

    var gf = group('Footer');
    gf.appendChild(row('About text', textInput(F.about, function (v) { F.about = v; commit({ merge: true }); }, { multi: true, max: 400 })));
    gf.appendChild(row('Copyright line', textInput(F.copyright, function (v) { F.copyright = v; commit({ merge: true }); }, { max: 200 })));
    gf.appendChild(row('Payment note', textInput(F.pay_note, function (v) { F.pay_note = v; commit({ merge: true }); }, { max: 120 })));
    gf.appendChild(row('Show WhatsApp contact', checkInput(F.show_wa, function (v) { F.show_wa = v; commit(); })));
    gf.appendChild(row('Show custom pages', checkInput(F.show_pages, function (v) { F.show_pages = v; commit(); })));
    Object.keys(DATA.socials).forEach(function (k) { gf.appendChild(row(DATA.socials[k] + ' link', textInput(F[k], function (v) { F[k] = v; commit({ merge: true }); }, { ph: 'https://…' }))); });
    gf.appendChild(h('div', { class: 'pgt', text: 'Quick links' }));
    gf.appendChild(simpleList(F.links, [['label', 'Label', 40], ['url', 'Link', 300, '/games']], 10, '+ Add link'));
    box.appendChild(gf);
    box.appendChild(h('p', { class: 'help' }, 'Every other sentence on the site (buttons, page titles, order messages…) is under ', h('a', { href: DATA.urls.texts, text: 'Texts & Notices' }), '.'));
  }

  function renderAll() { renderList(); renderProps(); renderGlobal(); }
  renderAll(); updateHist();
  window.addEventListener('beforeunload', function (e) { if (saveTimer) { e.preventDefault(); e.returnValue = ''; } });
})();
