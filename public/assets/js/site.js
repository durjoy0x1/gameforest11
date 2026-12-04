(function () {
  'use strict';
  document.documentElement.classList.add('js');
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  var setCookie = function (k, v, days) { document.cookie = k + '=' + v + ';path=/;max-age=' + (days * 86400) + ';SameSite=Lax'; };
  var store = { get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} } };
  var sstore = { get: function (k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } }, set: function (k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} } };

  // light / dark switch (remembered in a cookie so the server renders the right mode)
  $$('[data-theme-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var h = document.documentElement, next = h.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      h.setAttribute('data-theme', next); setCookie('gf_theme', next, 365);
    });
  });

  // mobile drawer
  var drawer = $('#drawer'), nt = $('[data-nav-toggle]');
  var closeDrawer = function () { if (!drawer) return; drawer.hidden = true; document.body.style.overflow = ''; if (nt) nt.setAttribute('aria-expanded', 'false'); };
  if (nt && drawer) {
    nt.addEventListener('click', function () { drawer.hidden = false; document.body.style.overflow = 'hidden'; nt.setAttribute('aria-expanded', 'true'); var f = $('a,button,input', drawer); if (f) f.focus(); });
    drawer.addEventListener('click', function (e) { if (e.target === drawer || e.target.closest('[data-nav-close]')) closeDrawer(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeDrawer(); });
  }
  // account dropdown: close when clicking elsewhere
  document.addEventListener('click', function (e) { $$('details.acct[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; }); });

  // notice bar
  var nb = $('.notice-bar[data-notice]');
  if (nb && !document.body.classList.contains('is-edit')) {
    var nkey = 'gf_notice_' + nb.getAttribute('data-notice');
    if (sstore.get(nkey) === '1') nb.remove();
    else {
      var x = $('[data-notice-close]', nb); if (x) x.addEventListener('click', function () { sstore.set(nkey, '1'); nb.remove(); });
      var items = $('.nb-items', nb);
      if (nb.classList.contains('style-marquee') && items) {
        items.innerHTML += items.innerHTML; // seamless loop
        items.style.setProperty('--nb-speed', Math.max(18, items.scrollWidth / 2 / 60) + 's');
      }
      if (nb.classList.contains('style-rotate')) {
        var its = $$('.nb-item', nb), ni = 0;
        if (its.length) { its[0].classList.add('on'); if (its.length > 1) setInterval(function () { its[ni].classList.remove('on'); ni = (ni + 1) % its.length; its[ni].classList.add('on'); }, 4500); }
      }
    }
  }

  // announcement popup
  var pop = $('#gf-popup');
  if (pop) {
    var pk = 'gf_popup_' + pop.getAttribute('data-popup'), every = pop.getAttribute('data-every'), seen = false;
    if (every === 'session') seen = sstore.get(pk) === '1';
    else if (every === 'day') seen = store.get(pk) === new Date().toDateString();
    else if (every === 'once') seen = store.get(pk) === '1';
    var closePop = function () { pop.hidden = true; if (every === 'session') sstore.set(pk, '1'); else if (every === 'day') store.set(pk, new Date().toDateString()); else if (every === 'once') store.set(pk, '1'); };
    if (!seen) setTimeout(function () { pop.hidden = false; }, (parseInt(pop.getAttribute('data-delay'), 10) || 0) * 1000);
    pop.addEventListener('click', function (e) { if (e.target === pop || e.target.closest('[data-popup-close]') || e.target.closest('[data-popup-close-after]')) closePop(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !pop.hidden) closePop(); });
  }

  // live filter on the games page
  var gf = $('[data-game-filter]');
  if (gf) {
    var cards = $$('[data-name]', $('[data-game-list]')), none = $('[data-no-match]');
    var runF = function () {
      var q = gf.value.trim().toLowerCase(), n = 0;
      cards.forEach(function (c) { var ok = !q || c.getAttribute('data-name').indexOf(q) >= 0; c.hidden = !ok; if (ok) n++; });
      if (none) none.hidden = n > 0;
    };
    gf.addEventListener('input', runF); runF();
  }

  // show / hide password
  $$('[data-toggle-pass]').forEach(function (b) {
    b.addEventListener('click', function () {
      var i = b.parentNode.querySelector('input');
      if (i) i.type = i.type === 'password' ? 'text' : 'password';
    });
  });

  // copy buttons
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function (e) {
      e.preventDefault(); e.stopPropagation();
      var t = b.getAttribute('data-copy');
      var done = function () { var o = b.textContent; b.textContent = b.getAttribute('data-copied') || 'Copied'; setTimeout(function () { b.textContent = o; }, 1200); };
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(t).then(done);
      else { var ta = document.createElement('textarea'); ta.value = t; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); done(); } catch (x) {} ta.remove(); }
    });
  });

  // game page: pack selection + live total (the server recalculates everything again)
  var buy = $('[data-buy]');
  if (buy) {
    var sym = buy.getAttribute('data-symbol') || '';
    var multi = buy.getAttribute('data-multi') === '1';
    var useQty = buy.getAttribute('data-qty') === '1';
    var fmt = function (n) { return sym + (Math.round(n) === n ? n.toLocaleString('en-US') : n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })); };
    var packs = $$('.pack', buy);
    var linesBox = $('[data-lines]', buy), totalBox = $('[data-total]', buy), btn = $('[data-buy-btn]', buy);
    var update = function () {
      var total = 0, lines = [];
      packs.forEach(function (p) {
        var cb = $('input[type=checkbox]', p), qw = $('.qty', p), q = 1;
        p.classList.toggle('sel', cb.checked);
        if (qw) qw.hidden = !cb.checked;
        if (cb.checked) {
          if (qw) { var qi = $('input', qw); q = Math.max(parseInt(p.getAttribute('data-min'), 10) || 1, Math.min(parseInt(p.getAttribute('data-max'), 10) || 99, parseInt(qi.value, 10) || 1)); qi.value = q; }
          var line = parseFloat(p.getAttribute('data-price')) * q; total += line;
          lines.push($('.pk-main b', p).textContent + (q > 1 ? ' × ' + q : '') + ' — ' + fmt(line));
        }
      });
      linesBox.innerHTML = '';
      if (!lines.length) { var s = document.createElement('span'); s.className = 'muted'; s.textContent = linesBox.getAttribute('data-empty') || 'Nothing selected yet'; linesBox.appendChild(s); }
      lines.forEach(function (l) { var d = document.createElement('div'); d.textContent = l; linesBox.appendChild(d); });
      totalBox.textContent = fmt(total);
      btn.disabled = !lines.length;
    };
    packs.forEach(function (p) {
      var cb = $('input[type=checkbox]', p);
      cb.addEventListener('change', function () {
        if (cb.checked && !multi) packs.forEach(function (o) { if (o !== p) $('input[type=checkbox]', o).checked = false; });
        update();
      });
      $$('.qty button', p).forEach(function (b) {
        b.addEventListener('click', function (e) { e.preventDefault(); var i = $('.qty input', p); i.value = (parseInt(i.value, 10) || 1) + parseInt(b.getAttribute('data-q'), 10); update(); });
      });
      var qi = $('.qty input', p); if (qi) qi.addEventListener('change', update);
    });
    if (location.hash.indexOf('#pack-') === 0) { var hp = $(location.hash); if (hp) { var hc = $('input[type=checkbox]', hp); if (hc && !hc.disabled) { hc.checked = true; hp.scrollIntoView({ block: 'center' }); } } }
    update();
  }

  // conditional form fields
  $$('.gf-form').forEach(function (form) {
    var fields = $$('.ff[data-ff]', form);
    var valueOf = function (key) {
      var els = $$('[name="f[' + key + ']"]', form);
      if (!els.length) return '';
      var first = els[0];
      var wrap = first.closest('.ff');
      if (wrap && wrap.hidden) return '';
      if (first.type === 'radio') { var c = els.filter(function (e) { return e.checked; })[0]; return c ? c.value : ''; }
      if (first.type === 'checkbox') return first.checked ? '1' : '';
      return first.value;
    };
    var run = function () {
      fields.forEach(function (f) {
        var k = f.getAttribute('data-cond-f'); if (!k) return;
        var op = f.getAttribute('data-cond-op'), cv = f.getAttribute('data-cond-v'), v = valueOf(k), show;
        if (op === 'filled') show = v !== ''; else if (op === 'neq') show = v !== cv; else show = v === cv;
        f.hidden = !show;
        $$('input,select,textarea', f).forEach(function (i) { i.disabled = !show; });
      });
    };
    form.addEventListener('change', run); form.addEventListener('input', run); run();
  });

  // payment method cards
  var pay = $('[data-pay]');
  if (pay) {
    var methods = $$('.method', pay);
    var sync = function () { methods.forEach(function (m) { m.classList.toggle('sel', $('input', m).checked); }); };
    methods.forEach(function (m) { $('input', m).addEventListener('change', sync); });
    if (methods.length === 1) { $('input', methods[0]).checked = true; }
    sync();
  }

  // forgot password WhatsApp link builder (never contains a password)
  var wi = $('[data-wa-input]');
  if (wi) {
    var links = $$('[data-wa-base]');
    wi.addEventListener('input', function () {
      links.forEach(function (a) { a.href = a.getAttribute('data-wa-base') + encodeURIComponent(a.getAttribute('data-wa-text') + wi.value.trim()); });
    });
  }

  // banner slider with arrows + dots
  $$('[data-slider]').forEach(function (w) {
    var s = $('.slider', w), slides = $$('.slide', s), dots = $$('[data-dot]', w), i = 0, timer = null;
    if (slides.length < 2) return;
    var go = function (n) { i = (n + slides.length) % slides.length; s.scrollTo({ left: slides[i].offsetLeft - s.offsetLeft, behavior: 'smooth' }); };
    s.addEventListener('scroll', function () { var n = Math.round(s.scrollLeft / s.clientWidth); if (n !== i) i = n; dots.forEach(function (d, k) { d.classList.toggle('on', k === n); }); }, { passive: true });
    $$('[data-sl]', w).forEach(function (b) { b.addEventListener('click', function () { go(i + parseInt(b.getAttribute('data-sl'), 10)); restart(); }); });
    dots.forEach(function (d) { d.addEventListener('click', function () { go(parseInt(d.getAttribute('data-dot'), 10)); restart(); }); });
    var restart = function () { if (w.getAttribute('data-autoplay') !== '1') return; clearInterval(timer); timer = setInterval(function () { go(i + 1); }, 5000); };
    restart();
  });

  // Payment page: each method shows only the fields of its own verification mode (SMS: Transaction ID only;
  // manual: sender number, Transaction ID, screenshot). Hidden fields are disabled so they are not required/sent.
  $$('form[data-pay-modes]').forEach(function (f) {
    var groups = $$('[data-mode-fields]', f), hint = $('[data-mode-hint]', f);
    var sync = function () {
      var r = $('input[name=method_id]:checked', f), label = r ? r.closest('[data-mode]') : null, mode = label ? label.getAttribute('data-mode') : '';
      groups.forEach(function (g) {
        var on = g.getAttribute('data-mode-fields') === mode;
        g.hidden = !on;
        $$('input,textarea,select', g).forEach(function (i) { i.disabled = !on; });
      });
      if (hint) hint.hidden = !!mode;
    };
    $$('input[name=method_id]', f).forEach(function (r) { r.addEventListener('change', sync); });
    sync();
  });

  // Loading state for order / payment forms. Shown only while the browser is really sending the form,
  // always recovers (cancelled submit, Back button, slow or failed request), and never blocks a retry.
  // The server also refuses a second submission of the same form (checkout_token), so retrying is safe.
  $$('form[data-form],form[data-pay]').forEach(function (f) {
    var b = $('button[type=submit]', f), label = b ? b.innerHTML : '', timer = null, note = null;
    var reset = function () {
      if (!b) return;
      clearTimeout(timer); b.disabled = false; b.removeAttribute('aria-busy'); b.innerHTML = label; f.removeAttribute('data-busy');
    };
    f.addEventListener('submit', function (e) {
      if (!b || f.hasAttribute('data-preview')) return;
      if (f.getAttribute('data-busy') === '1') { e.preventDefault(); return; }       // ignore double clicks
      setTimeout(function () {
        if (e.defaultPrevented) return;                                                // another script cancelled the submit
        f.setAttribute('data-busy', '1'); b.disabled = true; b.setAttribute('aria-busy', 'true');
        b.textContent = b.getAttribute('data-wait') || 'Please wait…';
        timer = setTimeout(function () {                                               // no answer yet: let the customer act
          reset();
          if (!note) { note = document.createElement('p'); note.className = 'flash flash-error'; note.setAttribute('role', 'alert'); b.parentNode.insertBefore(note, b); }
          note.textContent = b.getAttribute('data-slow') || 'This is taking longer than usual. Check your internet connection, then press the button again — you will not be charged twice.';
        }, 25000);
      }, 0);
    });
    window.addEventListener('pageshow', function (ev) { if (ev.persisted) reset(); });  // restored by the Back button
    window.addEventListener('pagehide', function () { clearTimeout(timer); });
  });
})();
