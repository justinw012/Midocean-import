/* Logo-ontwerper: tekst en plaatjes op een vlak, slepen / schalen / draaien (muis en aanraking). */
(function () {
  'use strict';
  var CFG = window.MDO_DESIGNER || { fonts: [] }, root = document.getElementById('mdo-dz');
  var DW = 1200, DH = 800, LIB = 'mdo_logos', ACT = 'mdo_mylogo_id', K = 'mdo_mylogo', KS = 'mdo_mylogo_src', KO = 'mdo_mylogo_opts', KV = 'mdo_mylogo_svg';
  var COLORS = ['#000000', '#FFFFFF', '#E3001B', '#F28C00', '#FFD500', '#1E8E3E', '#0057B8', '#1B2A5C', '#6123E0', '#888888'];
  var BGS = [['', 'Doorzichtig'], ['#ffffff', 'Wit'], ['#222222', 'Donker'], ['#E3D2A8', 'Beige'], ['#1B3A78', 'Blauw']];

  function ls(k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); return true; } catch (e) { return false; } }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function uid() { return Date.now().toString(36) + Math.random().toString(36).slice(2, 6); }
  function lib() { var l = null; try { l = JSON.parse(ls(LIB) || 'null'); } catch (e) {} return Array.isArray(l) ? l : []; }

  var layers = [], sel = null, bg = '', cur = null /* geladen variant */, undo = [];
  var cv, cx, wrap, scale = 1, dpr = window.devicePixelRatio || 1;

  function snap() { undo.push(JSON.stringify(layers.map(ser))); if (undo.length > 40) undo.shift(); }
  function ser(l) { var o = {}; for (var k in l) if (k !== 'img') o[k] = l[k]; return o; }

  // ---------- lagen ----------
  function addText(t) {
    var l = { id: uid(), type: 'text', text: t || 'Jouw tekst', font: 'MDO Poppins', color: '#000000', bold: true, italic: false, size: 160, x: DW / 2, y: DH / 2, s: 1, r: 0 };
    layers.push(l); sel = l.id; draw(); ui();
    return l;
  }
  function addImage(src, name, noSel) {
    var im = new Image();
    im.onload = function () {
      var w = im.naturalWidth || 400, h = im.naturalHeight || 300, k = Math.min(1, 700 / Math.max(w, h)), c = document.createElement('canvas');
      c.width = Math.max(1, Math.round(w * k)); c.height = Math.max(1, Math.round(h * k));
      c.getContext('2d').drawImage(im, 0, 0, c.width, c.height);
      var s0 = Math.min(1, (DH * 0.7) / c.height, (DW * 0.7) / c.width);
      var l = { id: uid(), type: 'img', src: c.toDataURL('image/png'), name: name || 'Logo', w: c.width, h: c.height, x: DW / 2, y: DH / 2, s: s0, r: 0, img: c };
      layers.push(l); if (!noSel) sel = l.id; draw(); ui();
    };
    im.src = src;
  }
  function byId(id) { for (var i = 0; i < layers.length; i++) if (layers[i].id === id) return layers[i]; return null; }
  function size(l) {
    if (l.type === 'img') return { w: l.w, h: l.h };
    cx.save(); cx.font = fontStr(l);
    var lines = String(l.text).split('\n'), w = 10, i;
    for (i = 0; i < lines.length; i++) w = Math.max(w, cx.measureText(lines[i]).width);
    cx.restore();
    return { w: w + 8, h: lines.length * l.size * 1.2 };
  }
  function fontStr(l) { return (l.italic ? 'italic ' : '') + (l.bold ? '800 ' : '400 ') + l.size + 'px "' + l.font + '", system-ui, sans-serif'; }

  // ---------- tekenen ----------
  function paint(c2, l) {
    c2.save(); c2.translate(l.x, l.y); c2.rotate(l.r); c2.scale(l.s, l.s);
    if (l.type === 'img') { if (l.img) c2.drawImage(l.img, -l.w / 2, -l.h / 2); }
    else {
      c2.font = fontStr(l); c2.fillStyle = l.color; c2.textAlign = 'center'; c2.textBaseline = 'middle';
      var lines = String(l.text).split('\n'), lh = l.size * 1.2, y0 = -(lines.length - 1) * lh / 2;
      lines.forEach(function (t, i) { c2.fillText(t, 0, y0 + i * lh); });
    }
    c2.restore();
  }
  function draw() {
    if (!cv) return;
    cx.setTransform(dpr, 0, 0, dpr, 0, 0); cx.clearRect(0, 0, cv.width, cv.height);
    cx.save(); cx.scale(scale, scale);
    if (bg) { cx.fillStyle = bg; cx.fillRect(0, 0, DW, DH); }
    layers.forEach(function (l) { paint(cx, l); });
    var s = byId(sel);
    if (s) {
      var z = size(s), hw = z.w * s.s / 2, hh = z.h * s.s / 2;
      cx.save(); cx.translate(s.x, s.y); cx.rotate(s.r);
      cx.lineWidth = 2 / scale; cx.setLineDash([8 / scale, 6 / scale]); cx.strokeStyle = '#6123E0'; cx.strokeRect(-hw, -hh, hw * 2, hh * 2); cx.setLineDash([]);
      cx.beginPath(); cx.moveTo(0, -hh); cx.lineTo(0, -hh - 36 / scale); cx.stroke();
      [[hw, hh], [0, -hh - 36 / scale]].forEach(function (p, i) {
        cx.beginPath(); cx.arc(p[0], p[1], 11 / scale, 0, 7); cx.fillStyle = '#fff'; cx.fill(); cx.stroke();
        cx.fillStyle = '#6123E0'; cx.font = (13 / scale) + 'px system-ui'; cx.textAlign = 'center'; cx.textBaseline = 'middle'; cx.fillText(i ? '\u21bb' : '\u2197', p[0], p[1] + 1 / scale);
      });
      cx.restore();
    }
    cx.restore();
  }
  function fit() {
    var st = root.querySelector('.dz-stage'); if (!st) return;
    var aw = st.clientWidth - 20, ah = st.clientHeight - 20; scale = Math.max(0.1, Math.min(aw / DW, ah / DH));
    var w = Math.floor(DW * scale), h = Math.floor(DH * scale);
    cv.width = Math.round(w * dpr); cv.height = Math.round(h * dpr); cv.style.width = w + 'px'; cv.style.height = h + 'px';
    draw();
  }

  // ---------- aanwijzen ----------
  function pt(e) { var r = cv.getBoundingClientRect(); return { x: (e.clientX - r.left) / scale, y: (e.clientY - r.top) / scale }; }
  function local(l, p) { var dx = p.x - l.x, dy = p.y - l.y, c = Math.cos(-l.r), s = Math.sin(-l.r); return { x: (dx * c - dy * s) / l.s, y: (dx * s + dy * c) / l.s }; }
  function hit(p) {
    for (var i = layers.length - 1; i >= 0; i--) { var l = layers[i], q = local(l, p), z = size(l); if (Math.abs(q.x) <= z.w / 2 && Math.abs(q.y) <= z.h / 2) return l; }
    return null;
  }
  function handle(p) {
    var s = byId(sel); if (!s) return null;
    var z = size(s), tol = 26 / scale, q = local(s, p);
    var d1 = Math.hypot((q.x - z.w / 2) * s.s, (q.y - z.h / 2) * s.s), d2 = Math.hypot(q.x * s.s, (q.y + z.h / 2) * s.s + 36 / scale);
    return d1 < tol ? 'scale' : d2 < tol ? 'rot' : null;
  }
  var ptrs = {}, drag = null;
  function down(e) {
    cv.setPointerCapture(e.pointerId); ptrs[e.pointerId] = pt(e);
    var ids = Object.keys(ptrs);
    if (ids.length === 2) { var a = ptrs[ids[0]], b = ptrs[ids[1]], s = byId(sel); if (s) { snap(); drag = { mode: 'pinch', d0: Math.hypot(a.x - b.x, a.y - b.y), a0: Math.atan2(b.y - a.y, b.x - a.x), s0: s.s, r0: s.r }; } return; }
    var p = ptrs[e.pointerId], h = handle(p), s2 = byId(sel);
    if (h && s2) { snap(); drag = h === 'scale' ? { mode: 'scale', d0: Math.hypot(p.x - s2.x, p.y - s2.y), s0: s2.s } : { mode: 'rot', a0: Math.atan2(p.y - s2.y, p.x - s2.x), r0: s2.r }; return; }
    var l = hit(p);
    if (l) { sel = l.id; snap(); drag = { mode: 'move', dx: l.x - p.x, dy: l.y - p.y }; } else { sel = null; drag = null; }
    draw(); ui();
  }
  function move(e) {
    if (!ptrs[e.pointerId]) return; ptrs[e.pointerId] = pt(e);
    var s = byId(sel); if (!drag || !s) return;
    var p = ptrs[e.pointerId];
    if (drag.mode === 'move') { s.x = p.x + drag.dx; s.y = p.y + drag.dy; }
    else if (drag.mode === 'scale') { s.s = clamp(drag.s0 * Math.hypot(p.x - s.x, p.y - s.y) / Math.max(1, drag.d0), 0.05, 12); }
    else if (drag.mode === 'rot') { s.r = drag.r0 + Math.atan2(p.y - s.y, p.x - s.x) - drag.a0; }
    else if (drag.mode === 'pinch') { var ids = Object.keys(ptrs); if (ids.length < 2) return; var a = ptrs[ids[0]], b = ptrs[ids[1]]; s.s = clamp(drag.s0 * Math.hypot(a.x - b.x, a.y - b.y) / Math.max(1, drag.d0), 0.05, 12); s.r = drag.r0 + Math.atan2(b.y - a.y, b.x - a.x) - drag.a0; }
    draw(); syncProps();
  }
  function up(e) { delete ptrs[e.pointerId]; drag = null; if (Object.keys(ptrs).length === 1) { var id = Object.keys(ptrs)[0], s = byId(sel); if (s) drag = { mode: 'move', dx: s.x - ptrs[id].x, dy: s.y - ptrs[id].y }; } }
  function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }

  // ---------- opslaan ----------
  function render() {
    var k = 2, c = document.createElement('canvas'); c.width = DW * k; c.height = DH * k;
    var x = c.getContext('2d'); x.scale(k, k); layers.forEach(function (l) { paint(x, l); });
    var d = x.getImageData(0, 0, c.width, c.height).data, l0 = c.width, r0 = -1, t0 = c.height, b0 = -1, X, Y;
    for (Y = 0; Y < c.height; Y += 2) for (X = 0; X < c.width; X++) if (d[(Y * c.width + X) * 4 + 3] > 8) { if (X < l0) l0 = X; if (X > r0) r0 = X; if (Y < t0) t0 = Y; if (Y > b0) b0 = Y; }
    if (r0 < l0) return null;
    var pad = 6, w = r0 - l0 + 1 + pad * 2, h = b0 - t0 + 1 + pad * 2, kk = Math.min(1, 1200 / Math.max(w, h)), o = document.createElement('canvas');
    o.width = Math.max(1, Math.round(w * kk)); o.height = Math.max(1, Math.round(h * kk));
    var ox = o.getContext('2d'); ox.imageSmoothingQuality = 'high'; ox.drawImage(c, l0 - pad, t0 - pad, w, h, 0, 0, o.width, o.height);
    return o.toDataURL('image/png');
  }
  function save(asNew) {
    var png = render(); if (!png) { toast('Het ontwerp is nog leeg.'); return; }
    var l = lib(), id = !asNew && cur ? cur.id : uid(), name = (root.querySelector('.dz-name').value || '').trim() || 'Mijn ontwerp';
    var data = { id: id, name: name, png: png, src: '', opts: {}, svg: '', design: { layers: layers.map(ser), v: 1 } };
    var nl = l.some(function (v) { return v.id === id; }) ? l.map(function (v) { return v.id === id ? data : v; }) : l.concat([data]);
    if (!ls(LIB, JSON.stringify(nl))) { // vol: zonder bewerkbare lagen nogmaals proberen
      delete data.design;
      if (!ls(LIB, JSON.stringify(nl))) { toast('Geen ruimte meer in je browser. Verwijder eerst een oude variant.'); return; }
      toast('Opgeslagen, maar zonder bewerkbare lagen (browser bijna vol).');
    }
    ls(K, png); ls(ACT, id); ls(KO, '{}'); ls(KS, null); ls(KV, null);
    cur = data; ui();
    toast('"' + name + '" is opgeslagen en staat nu op de producten.');
  }
  function toast(t) { var d = document.createElement('div'); d.className = 'dz-toast'; d.textContent = t; document.body.appendChild(d); setTimeout(function () { d.remove(); }, 3200); }

  // ---------- scherm ----------
  function build() {
    root.innerHTML =
      '<div class="dz-top"><a class="dz-back" href="' + esc(CFG.shop) + '">\u2190 Terug</a><input class="dz-name" placeholder="Naam van je ontwerp" maxlength="60"><button class="dz-btn" data-a="new" hidden>Als nieuwe variant</button><button class="dz-btn pri" data-a="save">Opslaan</button></div>' +
      '<div class="dz-main"><div class="dz-stage"><div class="dz-cv"><canvas></canvas></div><div class="dz-bgs"></div></div>' +
      '<div class="dz-panel"><div class="dz-tools"><button class="dz-btn" data-a="text">+ Tekst</button><button class="dz-btn" data-a="logo">+ Logo</button><button class="dz-btn" data-a="undo">Ongedaan</button></div><div class="dz-props"></div></div></div>';
    wrap = root.querySelector('.dz-cv'); cv = wrap.querySelector('canvas'); cx = cv.getContext('2d');
    root.querySelector('.dz-bgs').innerHTML = 'Bekijk op: ' + BGS.map(function (b, i) { return '<button data-bg="' + b[0] + '" title="' + b[1] + '" class="' + (i ? '' : 'on') + '" style="background:' + (b[0] || 'repeating-conic-gradient(#ddd 0 25%,#fff 0 50%) 0 0/10px 10px') + '"></button>'; }).join('');
    cv.addEventListener('pointerdown', down); cv.addEventListener('pointermove', move); cv.addEventListener('pointerup', up); cv.addEventListener('pointercancel', up);
    cv.addEventListener('wheel', function (e) { var s = byId(sel); if (!s) return; e.preventDefault(); s.s = clamp(s.s * (e.deltaY < 0 ? 1.06 : 0.94), 0.05, 12); draw(); syncProps(); }, { passive: false });
    window.addEventListener('resize', fit);
    window.addEventListener('keydown', function (e) { if (/^(INPUT|TEXTAREA|SELECT)$/.test((e.target || {}).tagName)) return; if (e.key === 'Delete' || e.key === 'Backspace') { del(); } });
    root.addEventListener('click', function (e) {
      var b = e.target.closest('[data-a],[data-bg]'); if (!b) return;
      if (b.hasAttribute('data-bg')) { bg = b.getAttribute('data-bg'); [].forEach.call(root.querySelectorAll('[data-bg]'), function (x) { x.classList.toggle('on', x === b); }); draw(); return; }
      var a = b.getAttribute('data-a');
      if (a === 'text') addText(); else if (a === 'logo') pick(); else if (a === 'save') save(false); else if (a === 'new') save(true);
      else if (a === 'undo') { var u = undo.pop(); if (u) { restore(JSON.parse(u)); } }
      else if (a === 'del') del(); else if (a === 'dup') dup(); else if (a === 'front') order(1); else if (a === 'back') order(-1); else if (a === 'center') { var s = byId(sel); if (s) { snap(); s.x = DW / 2; s.y = DH / 2; draw(); } }
    });
    wrap.style.backgroundImage = 'repeating-conic-gradient(#eee 0 25%,#fff 0 50%)'; wrap.style.backgroundSize = '16px 16px';
    fit(); ui();
  }
  function restore(arr) {
    layers = []; arr.forEach(function (o) { var l = o; if (l.type === 'img') { var im = new Image(); l.img = im; im.onload = draw; im.src = l.src; } layers.push(l); });
    if (!byId(sel)) sel = null; draw(); ui();
  }
  function del() { if (!sel) return; snap(); layers = layers.filter(function (l) { return l.id !== sel; }); sel = null; draw(); ui(); }
  function dup() { var s = byId(sel); if (!s) return; snap(); var c = JSON.parse(JSON.stringify(ser(s))); c.id = uid(); c.x += 40; c.y += 40; if (s.type === 'img') { c.img = s.img; } layers.push(c); sel = c.id; draw(); ui(); }
  function order(d) { var i = layers.indexOf(byId(sel)); if (i < 0) return; var j = i + d; if (j < 0 || j >= layers.length) return; snap(); var t = layers[i]; layers[i] = layers[j]; layers[j] = t; draw(); }
  function pick() {
    var l = lib(), d = document.createElement('div'); d.className = 'dz-pick';
    d.innerHTML = '<div><h3>Logo toevoegen</h3><div class="dz-pl">' + l.map(function (v) { return '<button data-v="' + esc(v.id) + '"><img src="' + esc(v.png) + '" alt=""><span>' + esc(v.name || 'Logo') + '</span></button>'; }).join('') +
      '<label><input type="file" accept="image/png,image/jpeg,image/webp,image/svg+xml" hidden><span class="plus">+</span><span>Bestand kiezen</span></label></div></div>';
    document.body.appendChild(d);
    d.addEventListener('click', function (e) {
      var b = e.target.closest('[data-v]');
      if (b) { var v = l.filter(function (x) { return x.id === b.getAttribute('data-v'); })[0]; if (v) { snap(); addImage(v.png, v.name); } d.remove(); return; }
      if (e.target === d) d.remove();
    });
    d.querySelector('input').addEventListener('change', function (e) {
      var f = e.target.files[0]; if (!f) return; var r = new FileReader(); r.onload = function () { snap(); addImage(String(r.result), f.name.replace(/\.[a-z0-9]+$/i, '')); }; r.readAsDataURL(f); d.remove();
    });
  }

  function ui() {
    var s = byId(sel), p = root.querySelector('.dz-props'), nw = root.querySelector('[data-a="new"]');
    nw.hidden = !cur;
    if (!s) { p.innerHTML = '<p class="dz-hint full">Tik op een onderdeel om het te bewerken. Sleep om te verplaatsen. Met twee vingers (of de hoekjes) maak je het groter of draai je het. Klaar? Druk op Opslaan.</p>'; return; }
    var h = '';
    if (s.type === 'text') {
      h += '<label class="full">Tekst<textarea data-p="text">' + esc(s.text) + '</textarea></label>';
      h += '<label>Lettertype<select data-p="font">' + CFG.fonts.map(function (f) { return '<option value="' + esc(f.name) + '"' + (f.name === s.font ? ' selected' : '') + ' style="font-family:\'' + esc(f.name) + '\'">' + esc(f.label) + '</option>'; }).join('') + '</select></label>';
      h += '<label>Stijl<span class="dz-row"><button class="dz-tg' + (s.bold ? ' on' : '') + '" data-t="bold"><b>B</b></button><button class="dz-tg' + (s.italic ? ' on' : '') + '" data-t="italic"><i>I</i></button></span></label>';
      h += '<label class="full">Kleur<span class="dz-row">' + COLORS.map(function (c) { return '<button class="dz-sw' + (c.toLowerCase() === String(s.color).toLowerCase() ? ' on' : '') + '" data-c="' + c + '" style="background:' + c + '"></button>'; }).join('') + '<input type="color" class="dz-color" data-p="color" value="' + esc(s.color) + '"></span></label>';
    }
    h += '<label>Grootte<input type="range" data-p="s" min="5" max="400" value="' + Math.round(s.s * 100) + '"></label>';
    h += '<label>Draaien<input type="range" data-p="r" min="-180" max="180" value="' + Math.round(s.r * 180 / Math.PI) + '"></label>';
    h += '<div class="full dz-row"><button class="dz-btn" data-a="center">Centreren</button><button class="dz-btn" data-a="front">Naar voren</button><button class="dz-btn" data-a="back">Naar achteren</button><button class="dz-btn" data-a="dup">Kopie</button><button class="dz-btn" data-a="del" style="border-color:#B3261E;color:#B3261E">Verwijderen</button></div>';
    p.innerHTML = h;
  }
  function syncProps() {
    var s = byId(sel); if (!s) return; var a = root.querySelector('[data-p="s"]'), b = root.querySelector('[data-p="r"]');
    if (a) a.value = Math.round(s.s * 100); if (b) { var d = Math.round(s.r * 180 / Math.PI); d = ((d + 540) % 360) - 180; b.value = d; }
  }
  document.addEventListener('input', function (e) {
    var k = e.target.getAttribute && e.target.getAttribute('data-p'); if (!k || !root.contains(e.target)) return;
    var s = byId(sel); if (!s) return;
    if (!e.target._snapped) { snap(); e.target._snapped = true; setTimeout(function () { e.target._snapped = false; }, 800); }
    var v = e.target.value;
    if (k === 's') s.s = clamp(v / 100, 0.05, 12); else if (k === 'r') s.r = v * Math.PI / 180; else if (k === 'text') s.text = v || ' '; else if (k === 'font') { s.font = v; if (document.fonts && document.fonts.load) document.fonts.load('400 40px "' + v + '"').then(draw); } else if (k === 'color') { s.color = v; ui_sw(); }
    draw();
  });
  function ui_sw() { [].forEach.call(root.querySelectorAll('.dz-sw'), function (b) { b.classList.remove('on'); }); }
  document.addEventListener('click', function (e) {
    if (!root.contains(e.target)) return; var s = byId(sel); if (!s) return;
    var c = e.target.closest('[data-c]'), t = e.target.closest('[data-t]');
    if (c) { snap(); s.color = c.getAttribute('data-c'); draw(); ui(); }
    if (t) { snap(); var k = t.getAttribute('data-t'); s[k] = !s[k]; draw(); ui(); }
  });

  // ---------- start ----------
  build();
  var q = /[?&]v=([^&]+)/.exec(location.search), vid = q ? decodeURIComponent(q[1]) : '';
  var fonts = CFG.fonts.map(function (f) { return document.fonts && document.fonts.load ? document.fonts.load('400 40px "' + f.name + '"') : null; }).filter(Boolean);
  Promise.all(fonts).catch(function () {}).then(function () {
    if (vid) {
      var v = lib().filter(function (x) { return x.id === vid; })[0];
      if (v) {
        cur = v; root.querySelector('.dz-name').value = v.name || '';
        if (v.design && v.design.layers) restore(v.design.layers); else addImage(v.png, v.name);
        ui(); return;
      }
    }
    draw();
  });
})();
