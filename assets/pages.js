/* Contactformulier [promofun_contact]: versturen zonder de pagina te verlaten. */
(function () {
  'use strict';
  var C = window.MDO_CONTACT || {};
  document.querySelectorAll('[data-mdo-contact]').forEach(function (f) {
    var msg = f.querySelector('.mdo-pg-msg'), btn = f.querySelector('button[type="submit"]');
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var el = f.elements;
      if (!el.name.value.trim() || !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(el.email.value.trim()) || !el.message.value.trim()) {
        msg.className = 'mdo-pg-msg is-err'; msg.textContent = 'Vul je naam, een geldig e-mailadres en je bericht in.'; return;
      }
      var fd = new FormData(f);
      fd.append('action', 'mdo_contact'); fd.append('nonce', C.nonce);
      btn.disabled = true; msg.className = 'mdo-pg-msg'; msg.textContent = 'Versturen…';
      fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
        if (r && r.success) {
          var ok = document.createElement('div');
          ok.className = 'mdo-pg-ok';
          ok.textContent = (r.data && r.data.msg) || 'Bedankt voor je bericht!';
          f.querySelectorAll('label,.mdo-pg-two,button,.mdo-pg-msg').forEach(function (n) { n.remove(); });
          f.appendChild(ok);
          return;
        }
        btn.disabled = false; msg.className = 'mdo-pg-msg is-err'; msg.textContent = (r && r.data && r.data.msg) || 'Versturen lukte niet. Probeer het opnieuw.';
      }).catch(function () { btn.disabled = false; msg.className = 'mdo-pg-msg is-err'; msg.textContent = 'Versturen lukte niet. Controleer je verbinding.'; });
    });
  });
})();
