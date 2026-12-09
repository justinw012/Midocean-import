/* PromoFun – uitleg-pop-ups (rondleiding). Eén rondleiding per keer; "Niet meer tonen" of de laatste stap onthoudt hem. */
(function () {
  'use strict';
  var C = window.MDO_TOUR; if (!C || !C.tour || !C.tour.steps || !C.tour.steps.length) return;
  var steps = C.tour.steps, i = 0, box, hole, lastEl = null;

  function find(sel) {
    if (!sel) return null;
    var list = document.querySelectorAll(sel);
    for (var k = 0; k < list.length; k++) { var r = list[k].getBoundingClientRect(); if (r.width > 0 && r.height > 0) return list[k]; }
    return null;
  }
  function save() {
    var fd = new FormData(); fd.append('action', 'mdo_tour_done'); fd.append('nonce', C.nonce); fd.append('tour', C.tour.id);
    try { fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }); } catch (e) {}
  }
  function close(remember) {
    if (remember) save();
    if (lastEl) lastEl.classList.remove('mdo-tour-on');
    if (box) box.remove(); if (hole) hole.remove();
    window.removeEventListener('resize', place); window.removeEventListener('scroll', place, true);
    document.removeEventListener('keydown', key);
  }
  function key(e) { if (e.key === 'Escape') close(box.querySelector('.mdo-tour-never input').checked); }

  function place() {
    var s = steps[i], el = find(s.el);
    if (lastEl && lastEl !== el) lastEl.classList.remove('mdo-tour-on');
    lastEl = el;
    box.classList.toggle('is-center', !el);
    hole.style.display = el ? 'block' : 'none';
    if (!el) { box.style.left = ''; box.style.top = ''; return; }
    el.classList.add('mdo-tour-on');
    var r = el.getBoundingClientRect(), pad = 6, vw = window.innerWidth, vh = window.innerHeight;
    hole.style.left = (r.left - pad) + 'px'; hole.style.top = (r.top - pad) + 'px';
    hole.style.width = (r.width + pad * 2) + 'px'; hole.style.height = (r.height + pad * 2) + 'px';
    var bw = box.offsetWidth, bh = box.offsetHeight, x, y, side;
    if (r.right + 16 + bw < vw) { x = r.right + 16; y = r.top; side = 'left'; }            // rechts ernaast
    else if (r.bottom + 16 + bh < vh) { x = r.left; y = r.bottom + 16; side = 'top'; }      // eronder
    else if (r.top - 16 - bh > 0) { x = r.left; y = r.top - 16 - bh; side = 'bottom'; }     // erboven
    else { x = r.left - 16 - bw; y = r.top; side = 'right'; }                                // links ernaast
    x = Math.max(12, Math.min(x, vw - bw - 12)); y = Math.max(12, Math.min(y, vh - bh - 12));
    box.style.left = x + 'px'; box.style.top = y + 'px';
    box.setAttribute('data-side', side);
  }
  function show(n) {
    i = n;
    var s = steps[i], last = i === steps.length - 1, el = find(s.el);
    if (el) { var r = el.getBoundingClientRect(); if (r.top < 0 || r.bottom > window.innerHeight) el.scrollIntoView({ block: 'center' }); }
    box.querySelector('.mdo-tour-t').textContent = s.t || '';
    box.querySelector('.mdo-tour-x').innerHTML = s.x || ''; // tekst komt uit de plugin zelf
    box.querySelector('.mdo-tour-n').textContent = steps.length > 1 ? (i + 1) + ' van ' + steps.length : '';
    box.querySelector('.mdo-tour-prev').hidden = i === 0;
    var next = box.querySelector('.mdo-tour-next'), go = box.querySelector('.mdo-tour-go');
    next.textContent = last ? 'Klaar' : 'Volgende';
    if (s.go) { go.hidden = false; go.href = s.go[0]; go.textContent = s.go[1]; } else go.hidden = true;
    setTimeout(place, 30);
    next.focus();
  }
  function start() {
    hole = document.createElement('div'); hole.className = 'mdo-tour-hole';
    box = document.createElement('div'); box.className = 'mdo-tour'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'false'); box.setAttribute('aria-label', 'Uitleg');
    box.innerHTML = '<button type="button" class="mdo-tour-close" aria-label="Sluiten">&times;</button>' +
      '<p class="mdo-tour-t"></p><div class="mdo-tour-x"></div>' +
      '<div class="mdo-tour-foot"><label class="mdo-tour-never"><input type="checkbox"> Niet meer tonen</label><span class="mdo-tour-n"></span></div>' +
      '<div class="mdo-tour-btns"><button type="button" class="button mdo-tour-prev">Vorige</button><a class="button mdo-tour-go" hidden></a><button type="button" class="button button-primary mdo-tour-next">Volgende</button></div>';
    document.body.appendChild(hole); document.body.appendChild(box);
    box.addEventListener('click', function (e) {
      var never = box.querySelector('.mdo-tour-never input').checked;
      if (e.target.closest('.mdo-tour-close')) { close(never); return; }
      if (e.target.closest('.mdo-tour-prev')) { show(Math.max(0, i - 1)); return; }
      if (e.target.closest('.mdo-tour-go')) { save(); return; }
      if (e.target.closest('.mdo-tour-next')) { if (i === steps.length - 1) close(true); else show(i + 1); }
    });
    window.addEventListener('resize', place); window.addEventListener('scroll', place, true);
    document.addEventListener('keydown', key);
    show(0);
  }
  if (document.readyState === 'complete') setTimeout(start, 400); else window.addEventListener('load', function () { setTimeout(start, 400); });
})();
