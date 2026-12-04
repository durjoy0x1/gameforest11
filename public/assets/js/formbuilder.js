// Form builder: edits a JSON definition, autosaves a draft, previews in an iframe. Server re-validates everything.
(function () {
  'use strict';
  var root = document.getElementById('fb'); if (!root) return;
  var DATA = JSON.parse(document.getElementById('fb-data').textContent);
  var def = DATA.def, TYPES = DATA.types, FORMATS = DATA.formats;
  var csrf = root.getAttribute('data-csrf'), draftUrl = root.getAttribute('data-draft-url');
  var frame = document.getElementById('fb-frame'), statusEl = document.getElementById('fb-status');
  var open = {}, timer = null;
  var $ = function (s, r) { return (r || document).querySelector(s); };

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
  function changed() {
    statusEl.textContent = 'Saving…'; clearTimeout(timer);
    timer = setTimeout(function () {
      var b = new URLSearchParams(); b.set('data', JSON.stringify(def));
      fetch(draftUrl, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF': csrf, 'X-Requested-With': 'fetch', 'Content-Type': 'application/x-www-form-urlencoded' }, body: b.toString() })
        .then(function (r) { return r.json(); }).then(function (j) {
          if (j.ok) { statusEl.textContent = 'Draft saved ' + j.saved + ' — not published yet'; var y = 0; try { y = frame.contentWindow.scrollY; } catch (e) {} frame.onload = function () { try { frame.contentWindow.scrollTo(0, y); } catch (e) {} }; try { frame.contentWindow.location.reload(); } catch (e) { frame.src = frame.src; } }
          else statusEl.textContent = 'Save failed: ' + (j.error || '');
        }).catch(function () { statusEl.textContent = 'Save failed — check your connection'; });
    }, 500);
  }
  function lab(text, ctl, cls) { return h('label', { class: 'prow ' + (cls || '') }, h('span', { class: 'pl', text: text }), ctl); }
  function txt(obj, key, o) {
    o = o || {}; var i = h(o.multi ? 'textarea' : 'input', { type: o.multi ? null : (o.type || 'text'), rows: o.multi ? 3 : null, placeholder: o.ph || '', maxlength: o.max || 300 });
    i.value = obj[key] == null ? '' : obj[key]; i.addEventListener('input', function () { obj[key] = o.type === 'number' ? (parseInt(i.value, 10) || 0) : i.value; changed(); if (o.redraw) draw(); }); return i;
  }
  function sel(obj, key, choices, redraw) {
    var s = h('select'); Object.keys(choices).forEach(function (k) { var o = h('option', { value: k, text: choices[k] }); if (String(obj[key]) === String(k)) o.selected = true; s.appendChild(o); });
    s.addEventListener('change', function () { obj[key] = s.value; changed(); if (redraw) draw(); }); return s;
  }
  function chk(obj, key, redraw) { var c = h('input', { type: 'checkbox' }); c.checked = !!obj[key]; c.addEventListener('change', function () { obj[key] = c.checked ? 1 : 0; changed(); if (redraw) draw(); }); return c; }
  function color(obj, key) {
    var c = h('input', { type: 'color' }); c.value = /^#[0-9a-f]{6}$/i.test(obj[key] || '') ? obj[key] : '#ffffff';
    c.addEventListener('input', function () { obj[key] = c.value; changed(); });
    return h('span', { class: 'colorwrap' }, c, h('button', { type: 'button', class: 'mini', text: '×', title: 'Use default', onclick: function () { obj[key] = ''; changed(); } }));
  }
  function slug(s) { return (s || '').toLowerCase().replace(/[^a-z0-9_]+/g, '_').replace(/^_+|_+$/g, '').replace(/^[0-9_]+/, '').slice(0, 30); }

  function drawSettings() {
    var box = $('#fb-settings'); box.textContent = '';
    box.appendChild(lab('Form heading', txt(def, 'heading', { max: 120 })));
    box.appendChild(lab('Intro text', txt(def, 'intro', { multi: true, max: 600 })));
    box.appendChild(lab('Submit button label', txt(def, 'button', { max: 40 })));
    box.appendChild(lab('Success message', txt(def, 'success', { max: 200 })));
    box.appendChild(lab('Label placement', sel(def, 'label_pos', { top: 'Above the field', left: 'Beside the field' })));
    box.appendChild(lab('Form background', color(def.style, 'bg')));
    box.appendChild(lab('Border colour', color(def.style, 'border')));
    box.appendChild(lab('Corner radius (px)', txt(def.style, 'radius', { type: 'number' })));
    box.appendChild(lab('Spacing between fields (px)', txt(def.style, 'gap', { type: 'number' })));
  }

  function newField(type) {
    var base = { id: '', type: type, label: TYPES[type], placeholder: '', helper: '', example: '', required: 0, min: 0, max: 0, format: 'none', default: '', error: '',
      width: 'full', size: 'md', align: 'left', visible: 1, role: '', options: [], options_text: '', cond: null };
    var n = 1, ids = def.fields.map(function (f) { return f.id; }); while (ids.indexOf('field_' + n) >= 0) n++;
    base.id = 'field_' + n; return base;
  }

  function drawFields() {
    var box = $('#fb-fields'); box.textContent = '';
    def.fields.forEach(function (f, i) {
      var isOpen = !!open[f.id];
      var card = h('div', { class: 'fcard' + (isOpen ? ' open' : '') + (f.visible ? '' : ' off') });
      var head = h('div', { class: 'fhead' },
        h('button', { type: 'button', class: 'ftitle', onclick: function () { open[f.id] = !open[f.id]; draw(); } }, h('b', { text: f.label || f.id }), h('small', { text: ' ' + TYPES[f.type] + (f.required ? ' · required' : '') + ' · ' + f.id })),
        h('button', { type: 'button', class: 'mini', text: '↑', title: 'Move up', onclick: function () { if (i > 0) { def.fields.splice(i - 1, 0, def.fields.splice(i, 1)[0]); changed(); draw(); } } }),
        h('button', { type: 'button', class: 'mini', text: '↓', title: 'Move down', onclick: function () { if (i < def.fields.length - 1) { def.fields.splice(i + 1, 0, def.fields.splice(i, 1)[0]); changed(); draw(); } } }),
        h('button', { type: 'button', class: 'mini', text: '⧉', title: 'Duplicate', onclick: function () { var c = JSON.parse(JSON.stringify(f)); c.id = f.id + '_2'; def.fields.splice(i + 1, 0, c); changed(); draw(); } }),
        h('button', { type: 'button', class: 'mini del', text: '🗑', title: 'Delete', onclick: function () { if (confirm('Delete this field?')) { def.fields.splice(i, 1); changed(); draw(); } } }));
      card.appendChild(head);
      if (isOpen) {
        var body = h('div', { class: 'fbody' });
        var t = f.type, input = !(t === 'info' || t === 'divider');
        body.appendChild(lab(t === 'divider' ? 'Heading text' : 'Label', txt(f, 'label', { max: 120, redraw: false })));
        var idIn = txt(f, 'id', { max: 30 });
        idIn.addEventListener('change', function () { f.id = slug(idIn.value) || ('field_' + (i + 1)); changed(); draw(); });
        body.appendChild(lab('Field key (internal)', idIn));
        body.appendChild(lab('Type', sel(f, 'type', TYPES, true)));
        if (t === 'info') body.appendChild(lab('Text shown to customer', txt(f, 'helper', { multi: true, max: 300 })));
        if (input) {
          if (['text', 'textarea', 'phone', 'number', 'password'].indexOf(t) >= 0) body.appendChild(lab('Placeholder', txt(f, 'placeholder', { max: 120 })));
          body.appendChild(lab('Helper text', txt(f, 'helper', { max: 300 })));
          body.appendChild(lab('Example (shown under the field)', txt(f, 'example', { max: 120, ph: 'e.g. 123456789' })));
          body.appendChild(lab('Required', chk(f, 'required')));
          if (['text', 'textarea', 'password'].indexOf(t) >= 0) {
            body.appendChild(lab('Min length', txt(f, 'min', { type: 'number' }))); body.appendChild(lab('Max length', txt(f, 'max', { type: 'number' })));
          }
          if (t === 'number') { body.appendChild(lab('Minimum value', txt(f, 'min', { type: 'number' }))); body.appendChild(lab('Maximum value', txt(f, 'max', { type: 'number' }))); }
          if (t === 'text' || t === 'textarea') body.appendChild(lab('Allowed format', sel(f, 'format', FORMATS)));
          if (['text', 'textarea', 'number', 'radio', 'select', 'checkbox'].indexOf(t) >= 0) body.appendChild(lab(t === 'checkbox' ? 'Default (1 = ticked)' : 'Default value', txt(f, 'default', { max: 200 })));
          if (t === 'radio' || t === 'select') {
            var ta = h('textarea', { rows: 4, placeholder: 'One option per line.\nUse value|Label if they differ.' }); ta.value = f.options_text || '';
            ta.addEventListener('input', function () { f.options_text = ta.value; changed(); });
            body.appendChild(lab('Options (one per line)', ta));
          }
          if (t === 'phone') body.appendChild(lab('Special meaning', sel(f, 'role', { '': 'None', phone: 'Contact phone', whatsapp: 'WhatsApp number (used for the admin’s WhatsApp button)' })));
          body.appendChild(lab('Custom error message', txt(f, 'error', { max: 200, ph: 'Leave empty for the automatic message' })));
        }
        body.appendChild(lab('Width', sel(f, 'width', { full: 'Full', half: 'Half', third: 'One third' })));
        if (input) body.appendChild(lab('Input size', sel(f, 'size', { sm: 'Small', md: 'Medium', lg: 'Large' })));
        body.appendChild(lab('Alignment', sel(f, 'align', { left: 'Left', center: 'Center' })));
        body.appendChild(lab('Visible', chk(f, 'visible')));
        // conditional rule
        var earlier = def.fields.slice(0, i).filter(function (x) { return ['info', 'divider', 'file', 'password'].indexOf(x.type) < 0; });
        if (earlier.length) {
          var has = !!f.cond;
          var cw = h('div', { class: 'condbox' });
          cw.appendChild(lab('Show only when…', (function () { var c = h('input', { type: 'checkbox' }); c.checked = has; c.addEventListener('change', function () { f.cond = c.checked ? { field: earlier[0].id, op: 'eq', value: '' } : null; changed(); draw(); }); return c; })()));
          if (has) {
            var fs = {}; earlier.forEach(function (x) { fs[x.id] = x.label + ' (' + x.id + ')'; });
            cw.appendChild(lab('Field', sel(f.cond, 'field', fs, true)));
            cw.appendChild(lab('Condition', sel(f.cond, 'op', { eq: 'equals', neq: 'does not equal', filled: 'is filled in' }, true)));
            if (f.cond.op !== 'filled') {
              var src = def.fields.filter(function (x) { return x.id === f.cond.field; })[0], opts = {};
              if (src && (src.type === 'radio' || src.type === 'select')) { (src.options_text || '').split('\n').forEach(function (l) { l = l.trim(); if (l) { var v = l.split('|')[0].trim(); opts[v] = l.indexOf('|') >= 0 ? l.split('|')[1].trim() : l; } }); }
              if (src && src.type === 'checkbox') { opts = { '1': 'ticked' }; }
              if (Object.keys(opts).length) { if (!(f.cond.value in opts)) f.cond.value = Object.keys(opts)[0]; cw.appendChild(lab('Value', sel(f.cond, 'value', opts))); }
              else cw.appendChild(lab('Value', txt(f.cond, 'value', { max: 80 })));
            }
          }
          body.appendChild(cw);
        }
        card.appendChild(body);
      }
      box.appendChild(card);
    });
    if (!def.fields.length) box.appendChild(h('p', { class: 'help', text: 'No fields yet. Add one below.' }));
  }
  function draw() { drawSettings(); drawFields(); }

  $('#fb-add').addEventListener('click', function () {
    var f = newField($('#fb-newtype').value); def.fields.push(f); open[f.id] = true; changed(); draw();
  });
  Array.prototype.forEach.call(document.querySelectorAll('.fb-dev [data-dev]'), function (b) {
    b.addEventListener('click', function () { document.getElementById('fb-frame-wrap').classList.toggle('mobile', b.getAttribute('data-dev') === 'mobile'); });
  });
  def.fields.forEach(function (f) { if (f.options && !f.options_text) f.options_text = f.options.map(function (o) { return o.value === o.label ? o.value : o.value + '|' + o.label; }).join('\n'); });
  draw();
})();
