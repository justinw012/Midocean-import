/* Mijn account / bedankpagina: logo later aanleveren per drukpositie. */
(function () {
  'use strict';
  var C = window.MDO_OE || {};
  document.addEventListener('change', function (e) {
    var inp = e.target;
    if (!inp.matches || !inp.matches('.mdo-oe-up input[type=file]') || !inp.files || !inp.files[0]) return;
    var box = inp.closest('.mdo-oe'), line = inp.closest('.mdo-oe-line'), pos = inp.closest('.mdo-oe-pos'), lab = inp.closest('.mdo-oe-up');
    var f = inp.files[0];
    if (f.size > 20 * 1024 * 1024) { alert('Dit bestand is groter dan 20 MB.'); return; }
    lab.classList.add('is-busy'); lab.firstChild.textContent = 'Uploaden…';
    var fd = new FormData(); fd.append('action', 'mdo_logo'); fd.append('nonce', C.nonce); fd.append('file', f);
    fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      if (!r || !r.success) throw new Error((r && r.data) || 'Upload mislukt.');
      var fd2 = new FormData();
      fd2.append('action', 'mdo_order_logo'); fd2.append('nonce', C.nonce2);
      fd2.append('order', box.dataset.order); fd2.append('key', box.dataset.key); fd2.append('item', line.dataset.item);
      fd2.append('pos', pos.dataset.pos); fd2.append('token', r.data.token); fd2.append('name', r.data.name);
      return fetch(C.ajax, { method: 'POST', body: fd2, credentials: 'same-origin' }).then(function (x) { return x.json(); });
    }).then(function (r) {
      if (!r || !r.success) throw new Error((r && r.data) || 'Opslaan mislukt.');
      pos.classList.add('is-done');
      lab.outerHTML = '<span class="mdo-oe-ok">✓ ' + String(r.data.name || 'logo ontvangen').replace(/[<>&"]/g, '') + ' — bedankt!</span>';
    }).catch(function (err) {
      lab.classList.remove('is-busy'); lab.firstChild.textContent = 'Logo uploaden';
      alert(err.message || 'Upload mislukt. Probeer het opnieuw.');
    });
  });
})();
