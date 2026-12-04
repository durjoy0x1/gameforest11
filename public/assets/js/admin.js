(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  var st = $('[data-side-toggle]');
  if (st) st.addEventListener('click', function () { $('#side').classList.toggle('open'); });

  // confirm dialogs on forms / buttons
  document.addEventListener('submit', function (e) {
    var f = e.target, m = f.getAttribute && f.getAttribute('data-confirm');
    var sub = e.submitter && e.submitter.getAttribute('data-confirm');
    var msg = sub || m;
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  // device toggles (forms builder / payment preview)
  $$('[data-dev]').forEach(function (b) {
    if (b.closest('.ed-top')) return;
    b.addEventListener('click', function () {
      var wrap = document.getElementById((b.getAttribute('data-dev-target') || 'fb-frame') + '-wrap');
      if (!wrap) return;
      wrap.classList.toggle('mobile', b.getAttribute('data-dev') === 'mobile');
      $$('[data-dev]', b.parentNode).forEach(function (o) { o.classList.toggle('ghost', o !== b); });
    });
  });

  // ---- media library modal ----
  var modal = $('#media-modal'), cb = null;
  var GF = window.GFMedia = {
    open: function (callback) { if (!modal) return; cb = callback; modal.hidden = false; GF.load(); },
    close: function () { if (modal) modal.hidden = true; cb = null; GF.reloadOnUpload = false; },
    load: function () {
      var grid = $('#media-grid'); grid.textContent = 'Loading…';
      fetch(modal.getAttribute('data-list-url'), { headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        grid.textContent = '';
        if (!j.assets || !j.assets.length) { grid.textContent = 'No images yet. Upload one above.'; return; }
        j.assets.forEach(function (a) {
          var b = document.createElement('button'); b.type = 'button'; b.className = 'media-pick';
          var i = document.createElement('img'); i.src = a.url; i.alt = ''; i.loading = 'lazy'; b.appendChild(i);
          var s = document.createElement('small'); s.textContent = a.name; b.appendChild(s);
          b.addEventListener('click', function () { var c = cb; GF.close(); if (c) c(a.path, a.url); });
          grid.appendChild(b);
        });
      }).catch(function () { grid.textContent = 'Could not load images.'; });
    }
  };
  if (modal) {
    $$('[data-modal-close]', modal).forEach(function (b) { b.addEventListener('click', GF.close); });
    modal.addEventListener('click', function (e) { if (e.target === modal) GF.close(); });
    $('#media-upload').addEventListener('click', function () {
      var f = $('#media-file').files[0], msg = $('#media-msg');
      if (!f) { msg.textContent = 'Choose a file first.'; return; }
      var fd = new FormData(); fd.append('file', f);
      msg.textContent = 'Uploading…';
      fetch(modal.getAttribute('data-upload-url'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF': modal.getAttribute('data-csrf'), 'X-Requested-With': 'fetch' } })
        .then(function (r) { return r.json(); }).then(function (j) {
          if (j.ok) { msg.textContent = 'Uploaded.'; $('#media-file').value = ''; if (GF.reloadOnUpload) { location.reload(); return; } GF.load(); } else msg.textContent = j.error || 'Upload failed.';
        }).catch(function () { msg.textContent = 'Upload failed.'; });
    });
  }
  document.addEventListener('click', function (e) {
    var pick = e.target.closest('[data-media-pick]');
    if (pick) {
      var field = pick.closest('[data-media-field]'), inp = $('[data-media-input]', field), th = $('.media-thumb', field);
      GF.open(function (path, url) { inp.value = path; inp.dispatchEvent(new Event('input', { bubbles: true })); if (th) { th.src = url; th.hidden = false; } });
    }
    var clr = e.target.closest('[data-media-clear]');
    if (clr) { var f2 = clr.closest('[data-media-field]'); $('[data-media-input]', f2).value = ''; var t2 = $('.media-thumb', f2); if (t2) t2.hidden = true; }
    if (e.target.closest('[data-media-pick-standalone]')) { GF.open(function () { location.reload(); }); GF.reloadOnUpload = true; }
  });

  // video tutorial form: live YouTube preview + show only the fields for the chosen source
  $$('[data-video-form]').forEach(function (f) {
    var src = $('select[name=source]', f), url = $('input[name=video_url]', f), file = $('input[name=video_file]', f);
    var box = $('[data-video-preview]', f), ifr = box && $('iframe', box), shown = '';
    var ytId = function (u) {
      u = (u || '').trim();
      if (/^[A-Za-z0-9_-]{11}$/.test(u)) return u;
      var m = u.match(/(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/|v\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/);
      return m ? m[1] : '';
    };
    var sync = function () {
      var yt = !src || src.value === 'youtube';
      url.closest('.fld').hidden = !yt;
      file.closest('.fld').hidden = yt;
      var id = yt ? ytId(url.value) : '';
      if (box) {
        box.hidden = !id;
        if (id && id !== shown) { ifr.src = 'https://www.youtube-nocookie.com/embed/' + id + '?rel=0'; shown = id; }
      }
    };
    if (src) src.addEventListener('change', sync);
    url.addEventListener('input', sync);
    sync();
  });
})();
