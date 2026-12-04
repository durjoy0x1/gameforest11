// Runs inside the preview iframe of the Visual Editor (same origin as the admin page).
(function () {
  'use strict';
  var cur = null;
  function target(e) {
    var n = e.target.closest ? e.target.closest('[data-gf-el][data-gf-sec]') : null;
    if (n && n.getAttribute('data-gf-el') === '') {
      // section background: allowed
    }
    return n;
  }
  function mark(n) {
    var all = document.querySelectorAll('.gf-selected'); for (var i = 0; i < all.length; i++) all[i].classList.remove('gf-selected');
    if (n) n.classList.add('gf-selected');
  }
  function find(sec, el) {
    if (sec === '__global') return document.querySelector('[data-gf-sec="__global"][data-gf-el="' + el + '"]');
    if (el) return document.getElementById('e-' + sec + '-' + el);
    return document.getElementById('sec-' + sec);
  }
  document.addEventListener('click', function (e) {
    var n = target(e);
    if (!n) return;
    e.preventDefault(); e.stopPropagation();
    mark(n);
    parent.postMessage({ gf: 'select', sec: n.getAttribute('data-gf-sec'), el: n.getAttribute('data-gf-el') || '' }, location.origin);
  }, true);
  document.addEventListener('submit', function (e) { e.preventDefault(); }, true);
  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || !e.data || !e.data.gf) return;
    var d = e.data;
    if (d.gf === 'highlight') { var n = find(d.sec, d.el || ''); mark(n); if (n && d.scroll) n.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
    if (d.gf === 'text') { var t = find(d.sec, d.el); if (t) t.textContent = d.text || '·'; }
  });
  parent.postMessage({ gf: 'ready' }, location.origin);
})();
