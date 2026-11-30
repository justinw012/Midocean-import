/* Veelgestelde vragen: zoeken, onderwerpen kiezen, één vraag tegelijk open. */
(function () {
  'use strict';
  document.querySelectorAll('[data-mdo-faq]').forEach(function (root) {
    var input = root.querySelector('[data-faq-q]'), chips = root.querySelectorAll('[data-faq-g]'), none = root.querySelector('.mdo-faq-none');
    var group = '';
    function norm(s) { return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
    function apply() {
      var q = norm(input.value.trim()), any = false;
      root.querySelectorAll('[data-faq-group]').forEach(function (g) {
        var inGroup = group === '' || g.getAttribute('data-faq-group') === group, shown = 0;
        g.querySelectorAll('.mdo-faq-item').forEach(function (it) {
          var hit = inGroup && (!q || norm(it.textContent).indexOf(q) >= 0);
          it.hidden = !hit;
          if (hit) shown++;
          if (q && hit && shown === 1) it.open = true; // eerste treffer openklappen
        });
        g.hidden = !shown;
        if (shown) any = true;
      });
      none.hidden = any;
    }
    input.addEventListener('input', apply);
    chips.forEach(function (c) {
      c.addEventListener('click', function () {
        group = c.getAttribute('data-faq-g');
        chips.forEach(function (x) { x.classList.toggle('is-on', x === c); });
        apply();
      });
    });
    // Eén vraag tegelijk open.
    root.addEventListener('toggle', function (e) {
      if (e.target.matches && e.target.matches('.mdo-faq-item') && e.target.open) {
        root.querySelectorAll('.mdo-faq-item[open]').forEach(function (d) { if (d !== e.target) d.open = false; });
      }
    }, true);
    // Link naar een vraag (#vraag-tekst) opent die vraag.
    if (location.hash.length > 1) {
      var h = norm(decodeURIComponent(location.hash.slice(1)).replace(/-/g, ' '));
      root.querySelectorAll('.mdo-faq-item summary').forEach(function (s) { if (norm(s.textContent).indexOf(h) >= 0) { s.parentNode.open = true; s.scrollIntoView({ block: 'center' }); } });
    }
  });
})();
