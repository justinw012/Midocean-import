/* Winkelwagen: offerte aanvragen voor alles in de winkelwagen (wordt een bestelling met status Offerteaanvraag). */
(function () {
  'use strict';
  var C = window.MDO_QUOTE || {};
  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-mdo-quote]');
    if (!b) return;
    e.preventDefault();
    open();
  });
  function open() {
    var ov = document.createElement('div');
    ov.className = 'mdo-cq-sheet';
    ov.innerHTML = '<div class="mdo-cq-in" role="dialog" aria-modal="true" aria-label="Offerte aanvragen">' +
      '<div class="mdo-cq-head"><strong>' + (C.admin ? 'Offerte aanmaken' : 'Offerte aanvragen') + '</strong><button type="button" class="mdo-cq-x" aria-label="Sluiten">×</button></div>' +
      '<p class="mdo-cq-sub">' + (C.admin ? 'Vul de gegevens van de klant in. De offerte komt bij Bestellingen te staan.' : 'Voor alles in je winkelwagen. We sturen je de offerte per mail; je betaalt pas als je akkoord bent.') + '</p>' +
      '<form novalidate><label>Naam *<input name="name" autocomplete="name" required></label>' +
      '<label>Bedrijf<input name="company" autocomplete="organization"></label>' +
      '<label>E-mail *<input name="email" type="email" autocomplete="email" required></label>' +
      '<label>Telefoon<input name="phone" type="tel" autocomplete="tel"></label>' +
      '<label>Opmerking<textarea name="note" rows="3" placeholder="Bijvoorbeeld gewenste leverdatum of afleveradres"></textarea></label>' +
      '<input name="website" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">' +
      '<p class="mdo-cq-msg" role="status"></p><button type="submit" class="button alt">' + (C.admin ? 'Offerte aanmaken' : 'Aanvraag versturen') + '</button></form></div>';
    var close = function () { ov.remove(); };
    ov.addEventListener('click', function (e) { if (e.target === ov || e.target.closest('.mdo-cq-x')) close(); });
    ov.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    var f = ov.querySelector('form'), msg = ov.querySelector('.mdo-cq-msg'), btn = f.querySelector('button[type="submit"]');
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!f.elements.name.value.trim() || !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(f.elements.email.value.trim())) {
        msg.className = 'mdo-cq-msg is-err'; msg.textContent = 'Vul ' + (C.admin ? 'de' : 'je') + ' naam en een geldig e-mailadres in.'; return;
      }
      var fd = new FormData(f);
      fd.append('action', 'mdo_quote'); fd.append('nonce', C.nonce);
      btn.disabled = true; msg.className = 'mdo-cq-msg'; msg.textContent = 'Versturen…';
      fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
        if (r && r.success && r.data && r.data.edit) { location.href = r.data.edit; return; }
        if (r && r.success) {
          f.outerHTML = '<p class="mdo-cq-ok">' + esc((r.data && r.data.msg) || 'Bedankt!') + '</p><p><a class="button" href="' + esc(location.origin + '/') + '">Verder winkelen</a></p>';
          document.querySelectorAll('.woocommerce-cart-form,.cart-collaterals').forEach(function (n) { n.style.display = 'none'; });
          document.body.dispatchEvent(new Event('wc_fragment_refresh'));
          if (window.jQuery) window.jQuery(document.body).trigger('wc_fragment_refresh');
          return;
        }
        btn.disabled = false; msg.className = 'mdo-cq-msg is-err'; msg.textContent = (r && r.data && r.data.msg) || 'Versturen lukte niet. Probeer het opnieuw.';
      }).catch(function () { btn.disabled = false; msg.className = 'mdo-cq-msg is-err'; msg.textContent = 'Versturen lukte niet. Controleer je verbinding en probeer het opnieuw.'; });
    });
    document.body.appendChild(ov);
    setTimeout(function () { var n = f.elements.name; if (n && n.focus) n.focus(); }, 50);
  }
})();
