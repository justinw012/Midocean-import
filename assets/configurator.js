/* Midocean configurator – prijsregels gelijk aan includes/class-mdo-pricing.php */
(function () {
  'use strict';

  var root = document.getElementById('mdo-configurator');
  if (!root) return;
  var cfg = JSON.parse(root.getAttribute('data-config'));
  var form = root.closest('form');

  var FONTS = {
    poppins: ['Poppins (strak)', '"MDO Poppins", Arial, sans-serif'],
    montserrat: ['Montserrat (modern)', '"MDO Montserrat", Arial, sans-serif'],
    opensans: ['Open Sans (neutraal)', '"MDO Open Sans", Arial, sans-serif'],
    oswald: ['Oswald (smal)', '"MDO Oswald", "Arial Narrow", sans-serif'],
    anton: ['Anton (dik)', '"MDO Anton", Impact, sans-serif'],
    bebasneue: ['Bebas Neue (hoofdletters)', '"MDO Bebas Neue", Impact, sans-serif'],
    robotoslab: ['Roboto Slab (schreef)', '"MDO Roboto Slab", Georgia, serif'],
    playfair: ['Playfair Display (klassiek)', '"MDO Playfair Display", Georgia, serif'],
    courierprime: ['Courier Prime (typemachine)', '"MDO Courier Prime", "Courier New", monospace'],
    pacifico: ['Pacifico (speels)', '"MDO Pacifico", cursive'],
    lobster: ['Lobster (retro)', '"MDO Lobster", cursive'],
    dancing: ['Dancing Script (handschrift)', '"MDO Dancing Script", cursive'],
    marker: ['Permanent Marker (stift)', '"MDO Permanent Marker", cursive']
  };
  var INKS = ['#1E1E1E', '#FFFFFF', '#C9A227', '#C8312F', '#2443A8'];
  var COLOUR_OPTS = ['1', '2', '3', '4', 'fc'];

  /** Is de gekozen productkleur donker? Dan is witte tekst standaard beter leesbaar. */
  function isDark() {
    var name = String(cfg.colors[st.color].name).toLowerCase().split(/\s*[,/]\s*/)[0].trim();
    var hex = (typeof NAMED !== 'undefined' && NAMED[name]) || '';
    if (/^#[0-9a-f]{6}$/i.test(hex)) {
      var r = parseInt(hex.substr(1, 2), 16), g = parseInt(hex.substr(3, 2), 16), b = parseInt(hex.substr(5, 2), 16);
      return (0.299 * r + 0.587 * g + 0.114 * b) < 140;
    }
    return /zwart|black|navy|marine|donker|dark|bordeaux|petrol|royal|bruin|paars/.test(name);
  }
  function isDarkHex(hex) {
    if (!/^#[0-9a-f]{6}$/i.test(hex || '')) return true;
    var r = parseInt(hex.substr(1, 2), 16), g = parseInt(hex.substr(3, 2), 16), b = parseInt(hex.substr(5, 2), 16);
    return (0.299 * r + 0.587 * g + 0.114 * b) < 160;
  }
  function inkOf(fs) { return fs.ink || (isDark() ? '#FFFFFF' : '#1E1E1E'); }
  /** Laser en blinddruk hebben geen inktkleur: toon een gravure-effect. */
  function effectOf(techId) {
    var n = String((cfg.techniques[techId] || {}).name || '').toLowerCase();
    if (/laser|graveer|gravure|engrav/.test(n)) return 'engrave';
    if (/blind|deboss|emboss|reli/.test(n)) return 'deboss';
    return '';
  }
  var imgSize = {}; // url -> [w, h]

  // ---------- prijs ----------
  function scaleAt(scales, q) { var r = scales[0] || [1, 0, 0]; for (var i = 0; i < scales.length; i++) if (q >= scales[i][0]) r = scales[i]; return r; }
  function rangeFor(ranges, a) {
    for (var i = 0; i < ranges.length; i++) { var to = ranges[i][1] === null ? Infinity : ranges[i][1]; if (a >= ranges[i][0] && a < to) return ranges[i][2]; }
    return ranges.length ? ranges[ranges.length - 1][2] : [];
  }
  function printCost(tech, colours, area, q) {
    var c = Math.max(1, colours | 0), t = tech.type;
    var isArea = t === 'AreaRange' || t === 'ColourAreaRange';
    var s = scaleAt(isArea ? rangeFor(tech.ranges, area) : (tech.ranges[0] ? tech.ranges[0][2] : []), q);
    var unit = s[1] || 0, next = s[2] || 0, setup = tech.setup;
    if (t === 'Area') unit *= area;
    if (t === 'NumberOfColours' || t === 'ColourAreaRange') {
      unit = tech.next ? unit + next * (c - 1) : unit * c;
      if (cfg.setupPerColour) setup *= c;
    }
    return [unit, setup];
  }
  // Kleding: totaal aantal over alle maten.
  function sizeTotal() { var n = 0; Object.keys(st.sizes).forEach(function (k) { n += st.sizes[k] | 0; }); return n; }
  // Productprijs: bij kleding het gewogen gemiddelde van de maten (bijv. XXL duurder), staffel op het totaal.
  function productPrice(color, q) {
    if (color.sizes && sizeTotal() > 0) {
      var sum = 0, n = 0;
      color.sizes.forEach(function (sz) { var k = st.sizes[sz.size] | 0; if (k > 0) { sum += k * scaleAt(sz.scales, q)[1]; n += k; } });
      if (n) return sum / n;
    }
    return scaleAt(color.scales, q)[1];
  }
  function quote(color, q, sels) {
    q = Math.max(1, q | 0);
    var unit = productPrice(color, q), setup = 0;
    sels.forEach(function (s) { var r = printCost(cfg.techniques[s.tech], s.colours, s.w * s.h / 100, q); unit += r[0]; setup += r[1]; });
    if (sels.length) unit += cfg.manip;
    var total = unit * q + setup;
    return { unit: unit, setup: setup, total: total, perPc: total / q };
  }
  // Prijzen rekenen exclusief btw (zoals de winkelwagen); tonen zoals WooCommerce ze toont (meestal incl. btw).
  function eurRaw(n) {
    var p = (+n).toFixed(2).split('.');
    return cfg.currency + ' ' + p[0].replace(/\B(?=(\d{3})+(?!\d))/g, cfg.thousandSep || '') + cfg.decimalSep + p[1];
  }
  // Uitsplitsing onder het totaal: excl. btw, btw, incl. btw (ongeacht de weergave-instelling).
  function vatSplit(total) {
    if (!(cfg.taxRate > 0)) return '';
    var ex = Math.round(total * 100) / 100, vat = Math.round(ex * cfg.taxRate * 100) / 100;
    return '<table class="mdo-vat"><tr><th>Totaal excl. btw</th><td>' + eurRaw(ex) + '</td></tr>' +
      '<tr><th>Btw ' + Math.round(cfg.taxRate * 100) + '%</th><td>' + eurRaw(vat) + '</td></tr>' +
      '<tr class="is-total"><th>Totaal incl. btw</th><td>' + eurRaw(ex + vat) + '</td></tr></table>';
  }
  function eur(n) {
    var p = (n * (cfg.tax || 1)).toFixed(2).split('.');
    return cfg.currency + ' ' + p[0].replace(/\B(?=(\d{3})+(?!\d))/g, cfg.thousandSep || '') + cfg.decimalSep + p[1];
  }

  // ---------- staat ----------
  var st = {
    color: 0, qty: 100, face: cfg.faces.length ? cfg.faces[0].key : null, view: 'design', note: '', sizes: {},
    faces: {}
  };
  cfg.faces.forEach(function (f, i) {
    st.faces[f.key] = { on: i === 0, mode: 'logo', colours: '1', pick: null, size: null, text: '', font: 'poppins', ink: null, pms: '', logo: null, al: 'c', va: 'm' };
  });

  function nColours(fs) { return fs.mode === 'text' ? 1 : (fs.colours === 'fc' ? 1 : parseInt(fs.colours, 10)); }
  function allowed(t, fs) {
    if (!cfg.techniques[t.id]) return false;
    var k = fs.mode === 'text' ? '1' : fs.colours;
    if (k === 'fc') return t.max === 0;
    return t.max === 0 || t.max >= parseInt(k, 10);
  }
  function faceByKey(k) { for (var i = 0; i < cfg.faces.length; i++) if (cfg.faces[i].key === k) return cfg.faces[i]; return null; }
  // Foto's van alle kanten (en de productfoto's) alvast laden, zodat draaien direct werkt.
  var preloaded = {};
  function preloadFaces() {
    var color = cfg.colors[st.color];
    if (!color || preloaded[st.color]) return;
    preloaded[st.color] = true;
    var urls = [].concat.apply([], cfg.faces.map(function (f) { return f.positions.map(function (ps) { return posImg(ps, color); }); })).concat((color.gallery || []).map(function (g) { return g.large; }));
    urls.forEach(function (u) {
      if (!u || imgSize[u]) return;
      var im = new Image();
      im.onload = function () { if (!imgSize[u] && im.naturalWidth) { imgSize[u] = [im.naturalWidth, im.naturalHeight]; if (document.querySelector('img[data-measure="' + (window.CSS && CSS.escape ? CSS.escape(u) : u) + '"]')) soft(); } };
      im.src = u;
    });
  }

  /** Mogelijke (positie, techniek)-combinaties voor een vlak, voordeligste eerst. */
  /**
   * Afmetingen van het ontwerp op een positie, rekening houdend met draaien.
   * len = lengte van het ontwerp zelf (schuifje), thick = hoogte van het ontwerp;
   * w × h = ruimte op het product (wat Midocean drukt en waar de prijs op rekent).
   */
  function dims(p, fs) {
    var a = aspect(fs), vertical = ((fs.rot || 0) % 180) !== 0;
    var maxLen = Math.max(5, Math.floor(vertical ? Math.min(p.h, p.w / a) : Math.min(p.w, p.h / a)));
    var len = Math.max(5, Math.min(maxLen, fs.size || Math.round(maxLen * 0.85)));
    var thick = Math.max(2, Math.round(len * a));
    return { len: len, thick: thick, max: maxLen, vertical: vertical, w: vertical ? thick : len, h: vertical ? len : thick };
  }
  function options(face, fs) {
    var out = [];
    face.positions.forEach(function (p) {
      p.techs.forEach(function (t) {
        if (!allowed(t, fs)) return;
        var d = dims(p, fs);
        var c = quote(cfg.colors[st.color], st.qty, [{ tech: t.id, colours: nColours(fs), w: d.w, h: d.h }]);
        out.push({ key: p.id + '|' + t.id, pos: p, tech: t, cost: c.perPc, isDefault: !!t.default });
      });
    });
    out.sort(function (a, b) { return (a.cost - b.cost) || (b.isDefault - a.isDefault); });
    return out;
  }
  // Breedte van de tekst meten, zodat tekst net als een logo het hele vlak kan vullen.
  var measureCanvas = null, textCache = {};
  function textBox(fs) {
    var txt = fs.text || 'Jouw tekst', key = fs.font + '|' + txt;
    if (textCache[key]) return textCache[key];
    var w = 0;
    try {
      measureCanvas = measureCanvas || document.createElement('canvas');
      var ctx = measureCanvas.getContext && measureCanvas.getContext('2d');
      if (ctx) { ctx.font = '700 84px ' + FONTS[fs.font][1]; w = ctx.measureText(txt).width; }
    } catch (e) { w = 0; }
    if (!w) w = txt.length * 50;
    var vbw = Math.ceil(w + 12);
    return (textCache[key] = { txt: txt, vbw: vbw, aspect: 100 / vbw });
  }
  var loadedFonts = {};
  function loadFont(key) {
    if (loadedFonts[key] || !document.fonts || !document.fonts.load) return;
    loadedFonts[key] = 1;
    document.fonts.load('700 84px ' + FONTS[key][1]).then(function () { textCache = {}; soft(); }).catch(function () {});
  }
  function aspect(fs) {
    if (fs.mode === 'text') return textBox(fs).aspect;
    if (fs.logo && fs.logo.preview && imgSize[fs.logo.preview]) { var d = imgSize[fs.logo.preview]; return d[1] / d[0]; }
    if (!fs.logo && demoSrc && imgSize[demoSrc]) { var e = imgSize[demoSrc]; return e[1] / e[0]; }
    return 0.5;
  }
  function chosen(face, fs) {
    var opts = options(face, fs);
    if (!opts.length) return null;
    for (var i = 0; i < opts.length; i++) if (opts[i].key === fs.pick) return { opt: opts[i], opts: opts };
    return { opt: opts[0], opts: opts };
  }
  function selection(face, fs) {
    var ch = chosen(face, fs);
    if (!ch) return null;
    var p = ch.opt.pos;
    var d = dims(p, fs);
    var ar = alignRules(p);
    var canH = ar.h && p.w - d.w >= 3, canV = ar.v && p.h >= 25 && p.h - d.h >= 8;
    return { face: face, fs: fs, opt: ch.opt, opts: ch.opts, w: d.w, h: d.h, d: d, rot: fs.rot || 0, colours: nColours(fs),
      canH: canH, canV: canV, al: canH ? (fs.al || 'c') : 'c', va: canV ? (fs.va || 'm') : 'm' };
  }
  // Formaatgrenzen over alle technieken/drukvlakken van dit vlak:
  // max = grootste formaat; cheap = grootste formaat dat met een goedkopere keuze kan.
  function growInfo(sel, fs) {
    var max = sel.d.max, cheap = 0, curCost = sel.opt.cost;
    sel.opts.forEach(function (o) {
      var m = dims(o.pos, fs).max;
      if (m > max) max = m;
      if (o.key !== sel.opt.key && o.cost < curCost - 0.004 && m > cheap) cheap = Math.min(m, sel.d.max);
    });
    return { max: max, cheap: cheap };
  }
  // Andere keuze voor formaat "want": voordeligste waarmee het past. Bij up=true alleen keuzes
  // met een groter vlak (anders de grootste); bij up=false alleen goedkopere.
  function growOffer(sel, fs, want, up) {
    var color = cfg.colors[st.color], best = null, biggest = null;
    var curQ = quote(color, st.qty, [{ tech: sel.opt.tech.id, colours: nColours(fs), w: sel.w, h: sel.h }]).perPc;
    sel.opts.forEach(function (o) {
      if (o.key === sel.opt.key) return;
      var f2 = {}; for (var k in fs) f2[k] = fs[k]; f2.size = want;
      var d = dims(o.pos, f2);
      if (up !== false && d.max <= sel.d.max) return;
      var c = quote(color, st.qty, [{ tech: o.tech.id, colours: nColours(fs), w: d.w, h: d.h }]).perPc;
      var cand = { opt: o, d: d, diff: c - curQ };
      if (up === false && (d.max < want || cand.diff > -0.004)) return;
      if (d.max >= want && (!best || cand.diff < best.diff)) best = cand;
      if (!biggest || d.max > biggest.d.max) biggest = cand;
    });
    return best || (up === false ? null : biggest);
  }
  function selections() {
    var out = [];
    cfg.faces.forEach(function (f) { var fs = st.faces[f.key]; if (fs.on) { var s = selection(f, fs); if (s) out.push(s); } });
    return out;
  }
  // Waar heeft uitlijnen geen zin?
  // - Rondom / 360°: links en rechts bestaan niet op een rond product (behalve bij pennen: daar loopt het vlak langs de pen).
  // - Rond of onregelmatig drukvlak (Ellipse/Polygon, bijv. een deksel of doming): altijd in het midden.
  function alignRules(p) {
    var id = String(p.id || '').toUpperCase(), shape = String(p.shape || '').toLowerCase();
    if (shape === 'ellipse' || shape === 'polygon') return { h: false, v: false };
    var round = /360|ROUND ?SCREEN|ROUNDPART|WRAP|AROUND|SUBLIMATION 360/.test(id) && !/PEN|PENCIL/.test(id);
    return { h: !round, v: true };
  }
  // Hoe rond is het drukvlak op de foto? Geeft de halve hoek (radialen) die het vlak beslaat, of 0 voor plat.
  function curveOf(p) {
    var id = String(p.id || '').toUpperCase(), shape = String(p.shape || '').toLowerCase();
    if (shape === 'ellipse' || shape === 'polygon' || /PEN|PENCIL/.test(id)) return 0;
    if (/360|WRAP|AROUND/.test(id)) return 78 * Math.PI / 180;
    if (/ROUND ?SCREEN|ROUNDPART/.test(id)) return 62 * Math.PI / 180;
    return 0;
  }
  // ---------- rondom: logo/tekst om de cilinder (canvas) ----------
  var wrapJob = null, wrapImgs = {};
  function wrapImg(src) {
    if (wrapImgs[src]) return wrapImgs[src].complete && wrapImgs[src].naturalWidth ? wrapImgs[src] : null;
    var im = new Image();
    im.onload = function () {
      if (!imgSize[src] && im.naturalWidth) { imgSize[src] = [im.naturalWidth, im.naturalHeight]; soft(); } else drawWrap();
    };
    im.src = src;
    wrapImgs[src] = im;
    return null;
  }
  // Ontwerp onvervormd tekenen (incl. draaien), daarna kolom voor kolom om de cilinder leggen.
  function drawWrap() {
    var cv = root.querySelector('canvas.mdo-wrap') || (gal && gal.querySelector('canvas.mdo-wrap')), j = wrapJob;
    if (!cv || !j || !cv.getContext) return;
    var dpr = Math.min(3, window.devicePixelRatio || 1), Zw = cv.clientWidth, Zh = cv.clientHeight;
    if (!Zw || !Zh) return;
    cv.width = Math.round(Zw * dpr); cv.height = Math.round(Zh * dpr);
    var out = cv.getContext('2d'); if (!out) return;
    out.clearRect(0, 0, cv.width, cv.height);
    var Aw = j.aw * (j.views ? (j.b1 - j.b0) : 1) * Zw * dpr, Ah = j.ah * Zh * dpr;
    var src = document.createElement('canvas');
    src.width = Math.max(1, Math.round(Aw * 1.5)); src.height = Math.max(1, Math.round(Ah * 1.5));
    var c = src.getContext('2d'), S = 1.5;
    c.translate(src.width / 2, src.height / 2);
    c.rotate(j.rot * Math.PI / 180);
    var iw = (j.vertical ? Ah : Aw) * S, ih = (j.vertical ? Aw : Ah) * S;
    if (j.kind === 'text') {
      var s = Math.min(iw / j.vbw, ih / 100);
      c.scale(s, s);
      c.font = '700 84px ' + j.family;
      c.textAlign = 'center';
      c.fillStyle = j.ink;
      c.fillText(j.txt, 0, 74 - 50);
    } else {
      var im = wrapImg(j.src);
      if (!im) return; // tekent opnieuw zodra het plaatje geladen is
      var r = Math.min(iw / im.naturalWidth, ih / im.naturalHeight), w = im.naturalWidth * r, h = im.naturalHeight * r;
      if (j.filter) c.filter = j.filter;
      c.drawImage(im, -w / 2, -h / 2, w, h);
    }
    var W = cv.width, H = cv.height, sT = Math.sin(j.T), al = (1 - j.aw) / 2, sag = 0.035;
    if (j.views) {
      // Drie aanzichten: elk derde van de foto is hetzelfde product, 120° verder gedraaid.
      var third = W / 3, sil = 0.9, span = j.b1 - j.b0;
      for (var xv = 0; xv < W; xv++) {
        var k = Math.min(2, Math.floor(xv / third)), xl = ((xv + 0.5 - k * third) / third - 0.5) * 2 / sil;
        if (Math.abs(xl) >= 1) continue;
        var angv = Math.asin(xl), cosv = Math.cos(angv);
        var cpos = (k + 0.5) / 3 + angv / (2 * Math.PI);
        var av = (cpos - j.b0) / span;
        if (av < 0 || av > 1) continue; // buiten het drukvlak
        var sxv = (av - al) / j.aw * src.width;
        if (sxv < 0 || sxv >= src.width) continue;
        var dsrc = (2 / sil) / third / (cosv * 2 * Math.PI) / span / j.aw * src.width;
        out.globalAlpha = 0.45 + 0.55 * cosv;
        out.drawImage(src, sxv, 0, Math.max(1, Math.min(dsrc, src.width - sxv)), src.height, xv, (j.at + sag * (1 - cosv)) * H, 1, j.ah * H);
      }
      out.globalAlpha = 1;
      return;
    }
    for (var x = 0; x < W; x++) {
      var sv = ((x + 0.5) / W - 0.5) * 2 * sT;
      if (Math.abs(sv) >= 1) continue;
      var ang = Math.asin(sv), a = 0.5 + ang / (2 * j.T), sx = (a - al) / j.aw * src.width;
      if (sx < 0 || sx >= src.width) continue;
      var cs = Math.cos(ang);
      out.globalAlpha = 0.5 + 0.5 * cs; // licht draait weg naar de zijkanten
      out.drawImage(src, sx, 0, Math.max(1, src.width / (j.aw * W) * (1 / (j.T / sT * cs))), src.height, x, (j.at + sag * (1 - cs)) * H, 1, j.ah * H);
    }
    out.globalAlpha = 1;
  }
  var AL = { l: 'links', c: 'midden', r: 'rechts' }, VA = { t: 'boven', m: 'midden', b: 'onder' };
  function alignText(s) {
    var parts = [];
    if (s.al !== 'c') parts.push(AL[s.al]);
    if (s.va !== 'm') parts.push(VA[s.va]);
    return parts.length ? 'uitgelijnd ' + parts.join(' ') : '';
  }
  function priceSels(sels) { return sels.map(function (s) { return { tech: s.opt.tech.id, colours: s.colours, w: s.w, h: s.h }; }); }

  // ---------- weergave ----------
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  function effectInk(effect) {
    if (effect === 'engrave') return isDark() ? '#C9CDD2' : '#5A5E64';
    if (effect === 'deboss') return isDark() ? 'rgba(255,255,255,0.18)' : 'rgba(0,0,0,0.28)';
    return null;
  }
  // Voorbeeldlogo: ons eigen logo (zonder slogan) in plaats van "Jouw logo".
  var demoSrc = null;
  // Logo dat de bezoeker eerder koos (homepage of een ander product): alleen in deze browser.
  var myLogo = null;
  try { myLogo = localStorage.getItem('mdo_mylogo'); } catch (e) {}
  function loadDemo() {
    if (myLogo) {
      var mi = new Image();
      mi.onload = function () { demoSrc = myLogo; imgSize[demoSrc] = [mi.naturalWidth, mi.naturalHeight]; render(); };
      mi.onerror = function () { myLogo = null; loadDemo(); };
      mi.src = myLogo;
      return;
    }
    if (!cfg.demoLogo) return;
    var im = new Image();
    im.onload = function () {
      try {
        var c = document.createElement('canvas'); c.width = im.naturalWidth; c.height = im.naturalHeight;
        var x = c.getContext('2d'); x.drawImage(im, 0, 0);
        var d = x.getImageData(0, 0, c.width, c.height).data, rows = [], y, i, s = -1, blocks = [];
        for (y = 0; y < c.height; y++) { var ink = 0; for (i = 0; i < c.width; i += 2) if (d[(y * c.width + i) * 4 + 3] > 24) { ink = 1; break; } rows.push(ink); }
        for (y = 0; y <= rows.length; y++) { if (rows[y] && s < 0) s = y; if (!rows[y] && s >= 0) { blocks.push([s, y]); s = -1; } }
        var merged = [];
        blocks.forEach(function (b) { var l = merged[merged.length - 1]; if (l && b[0] - l[1] < c.height * 0.03) l[1] = b[1]; else merged.push(b.slice()); });
        merged.sort(function (a, b) { return (b[1] - b[0]) - (a[1] - a[0]); });
        var top = merged[0] || [0, c.height], h = top[1] - top[0], l = c.width, r = 0;
        for (y = top[0]; y < top[1]; y += 2) for (i = 0; i < c.width; i++) if (d[(y * c.width + i) * 4 + 3] > 24) { if (i < l) l = i; if (i > r) r = i; }
        if (r <= l) { l = 0; r = c.width - 1; }
        var t = document.createElement('canvas'); t.width = r - l + 1; t.height = h;
        t.getContext('2d').drawImage(c, l, top[0], t.width, h, 0, 0, t.width, h);
        demoSrc = t.toDataURL('image/png');
        imgSize[demoSrc] = [t.width, t.height];
      } catch (e) { demoSrc = cfg.demoLogo; imgSize[demoSrc] = [im.naturalWidth, im.naturalHeight]; }
      render();
    };
    im.src = cfg.demoLogo;
  }
  // Voorbeeldlogo in één kleur, tenzij full colour gekozen is of de techniek zelf full colour drukt (bijv. digitale transfer, doming).
  function demoMono(fs, tech) { return fs.colours !== 'fc' && !(tech && tech.max === 0); }
  function demoClass(fs, effect, tech) {
    if (effect) return 'mdo-fx-' + effect + (isDark() ? ' on-dark' : '');
    return demoMono(fs, tech) ? (isDark() ? 'mdo-mono-w' : 'mdo-mono-b') : '';
  }
  function demoFilter(fs, effect, tech) {
    if (effect === 'engrave') return isDark() ? 'grayscale(1) contrast(.6) brightness(1.6)' : 'grayscale(1) contrast(.6) brightness(.55)';
    if (effect === 'deboss') return isDark() ? 'grayscale(1) brightness(2) opacity(.18)' : 'grayscale(1) brightness(0) opacity(.25)';
    return demoMono(fs, tech) ? (isDark() ? 'brightness(0) invert(1)' : 'brightness(0)') : '';
  }
  function demoLogo(dark, effect) {
    var ink = effectInk(effect) || (dark ? '#FFFFFF' : '#1D1A2E');
    var accent = effect ? ink : '#DF3550';
    return '<svg viewBox="0 0 220 110" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Voorbeeldlogo"><circle cx="48" cy="55" r="40" fill="' + ink + '"/><path d="M30 70 L48 32 L66 70 Z" fill="' + (effect ? (isDark() ? '#1E1E1E' : '#FFFFFF') : accent) + '"/><text x="100" y="52" font-family="Helvetica, Arial, sans-serif" font-size="30" font-weight="800" fill="' + ink + '">Jouw</text><text x="100" y="84" font-family="Helvetica, Arial, sans-serif" font-size="30" font-weight="800" fill="' + ink + '">Logo</text></svg>';
  }

  function posImg(pos, color) {
    var url = pos.images[color.code];
    if (!url) { // kleurcode niet gevonden: zoek de code in het artikelnummer
      Object.keys(pos.images).forEach(function (k) { if (!url && k && new RegExp('-' + k + '(-|$)', 'i').test(color.sku)) url = pos.images[k]; });
    }
    return url || pos.images[Object.keys(pos.images)[0]] || color.image;
  }
  // Productfoto's; heeft het product (nog) geen eigen foto's, dan de aanzichten van de drukposities.
  function photosFor(c) {
    if (c.gallery && c.gallery.length) return c.gallery;
    var seen = {}, out = [];
    var add = function (u) { if (u && !seen[u]) { seen[u] = 1; out.push({ large: u, full: u, thumb: u, alt: '' }); } };
    add(c.image);
    (cfg.faces || []).forEach(function (f) { if (f.positions && f.positions[0]) add(posImg(f.positions[0], c)); });
    return out;
  }
  function previewHtml() {
    var face = faceByKey(st.face); if (!face) return '';
    var fs = st.faces[face.key], color = cfg.colors[st.color];
    var sel = fs.on ? selection(face, fs) : null;
    var pos = sel ? sel.opt.pos : face.positions[0];
    var url = posImg(pos, color);
    var dims = imgSize[url];
    var zone = '';
    if (sel && dims && pos.box) {
      var b = pos.box, W = dims[0], H = dims[1];
      var zl = b[0] / W * 100, zt = b[1] / H * 100, zw = (b[2] - b[0]) / W * 100, zh = (b[3] - b[1]) / H * 100;
      var artW = Math.min(100, sel.w / pos.w * 100), artH = Math.min(100, sel.h / pos.h * 100);
      var art;
      var effect = effectOf(sel.opt.tech.id);
      if (fs.mode === 'text') {
        var tb = textBox(fs), txt = tb.txt, vbw = tb.vbw;
        art = '<svg viewBox="0 0 ' + vbw + ' 100" preserveAspectRatio="xMidYMid meet" role="img" aria-label="' + esc(txt) + '"><text x="' + (vbw / 2) + '" y="74" text-anchor="middle" font-size="84" font-weight="700" style="font-family:' + esc(FONTS[fs.font][1]) + '" fill="' + (effectInk(effect) || inkOf(fs)) + '">' + esc(txt) + '</text></svg>';
      } else if (fs.logo && fs.logo.preview) {
        art = '<img src="' + esc(fs.logo.preview) + '" data-measure="' + esc(fs.logo.preview) + '" alt="Jouw logo" class="' + (effect ? 'mdo-fx-' + effect + (isDark() ? ' on-dark' : '') : '') + '">';
      } else if (fs.logo) {
        art = '<span class="mdo-art-file">' + esc(fs.logo.name) + '</span>';
      } else if (demoSrc) {
        art = '<img src="' + esc(demoSrc) + '" alt="Voorbeeldlogo" class="' + demoClass(fs, effect, sel.opt.tech) + '">';
      } else {
        art = demoLogo(isDark(), effect);
      }
      // Binnenste vlak heeft de onverdraaide maat van het ontwerp en wordt rond het midden gedraaid.
      var d = sel.d, innerW = d.vertical ? (d.len / d.thick * 100) : 100, innerH = d.vertical ? (d.thick / d.len * 100) : 100;
      var jc = { l: 'flex-start', c: 'center', r: 'flex-end' }[sel.al], ai = { t: 'flex-start', m: 'center', b: 'flex-end' }[sel.va];
      var inner = '<div class="mdo-art-in" style="width:' + innerW + '%;height:' + innerH + '%;transform:translate(-50%,-50%) rotate(' + sel.rot + 'deg)">' + art + '</div>';
      // Mengen met de foto (glans en structuur blijven zichtbaar) alleen op lichte producten met donkere inkt.
      var lightInk = (fs.mode === 'text' && !effect && !isDarkHex(inkOf(fs))) || (fs.mode !== 'text' && !effect && logoHasLight(fs));
      var blend = isDark() || lightInk ? '' : ' mdo-blend';
      var T = curveOf(pos);
      wrapJob = null;
      if (T && (fs.mode === 'text' || !fs.logo || fs.logo.preview)) {
        var aw = artW / 100, ah = artH / 100;
        // Met bekende diameter precies: het drukvlak (breedte w mm) beslaat een hoek van w/D rad om de as.
        if (cfg.diameter > 0 && pos.w > 0) {
          T = Math.min(Math.PI / 2, pos.w / cfg.diameter);
          var arc = T >= Math.PI / 2 - 1e-6 ? Math.PI * cfg.diameter / 2 : pos.w;
          aw = sel.w / arc;
        }
        wrapJob = { T: T, aw: aw, ah: ah, at: sel.va === 't' ? 0 : sel.va === 'b' ? 1 - ah : (1 - ah) / 2, rot: sel.rot, vertical: !!d.vertical };
        if (fs.mode === 'text') {
          var tb2 = textBox(fs);
          wrapJob.kind = 'text'; wrapJob.txt = tb2.txt; wrapJob.vbw = tb2.vbw; wrapJob.family = FONTS[fs.font][1]; wrapJob.ink = effectInk(effect) || inkOf(fs);
        } else if (fs.logo) {
          wrapJob.kind = 'img'; wrapJob.src = fs.logo.preview;
          wrapJob.filter = effect === 'engrave' ? (isDark() ? 'grayscale(1) contrast(.6) brightness(1.6)' : 'grayscale(1) contrast(.6) brightness(.55)') : effect === 'deboss' ? (isDark() ? 'grayscale(1) brightness(2) opacity(.18)' : 'grayscale(1) brightness(0) opacity(.25)') : '';
        } else if (demoSrc) {
          wrapJob.kind = 'img'; wrapJob.src = demoSrc; wrapJob.filter = demoFilter(fs, effect, sel.opt.tech);
        } else {
          wrapJob.kind = 'img'; wrapJob.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(demoLogo(isDark(), effect).replace('<svg ', '<svg xmlns="http://www.w3.org/2000/svg" width="440" height="220" '));
        }
        // Midocean toont rondom-posities vaak als drie aanzichten van hetzelfde product naast elkaar,
        // met het drukvlak als uitgerolde band eroverheen. Dan elk aanzicht apart om de cilinder tekenen.
        if (zw > 50) {
          wrapJob.views = 3; wrapJob.b0 = zl / 100; wrapJob.b1 = (zl + zw) / 100; wrapJob.aw = sel.w / (pos.w || sel.w);
          zone = '<div class="mdo-zone mdo-zone-line" style="left:' + zl + '%;top:' + zt + '%;width:' + zw + '%;height:' + zh + '%"></div>' +
            '<div class="mdo-zone mdo-curved mdo-wrapfull' + blend + '" style="left:0;top:' + zt + '%;width:100%;height:' + zh + '%"><canvas class="mdo-wrap" aria-label="Voorbeeld van je opdruk rondom"></canvas></div>';
        } else {
          zone = '<div class="mdo-zone mdo-curved' + blend + '" style="left:' + zl + '%;top:' + zt + '%;width:' + zw + '%;height:' + zh + '%"><canvas class="mdo-wrap" aria-label="Voorbeeld van je opdruk rondom"></canvas></div>';
        }
      } else {
        zone = '<div class="mdo-zone' + blend + '" style="left:' + zl + '%;top:' + zt + '%;width:' + zw + '%;height:' + zh + '%;justify-content:' + jc + ';align-items:' + ai + '"><div class="mdo-art" style="width:' + artW + '%;height:' + artH + '%">' + inner + '</div></div>';
      }
    }
    return '<div class="mdo-preview' + (window.MDO_ZOOM ? ' is-zoom' : '') + '"><button type="button" class="mdo-zoomtog" data-zoomtog title="Vergroten: beweeg over de afbeelding" aria-label="Vergroten">&#128269;</button><div class="mdo-photo"><img src="' + esc(url) + '" alt="' + esc(face.label) + ', ' + esc(color.name) + '" data-measure="' + esc(url) + '">' + zone + '</div>' +
      (dims ? '' : '<p class="mdo-muted">Foto laden…</p>') + '</div>';
  }

  var qtyTimer = 0, focusQty = false;
  function nf(n) { return Number(n).toLocaleString('nl-NL'); }
  // Kost een staffel hoger in totaal minder? Dan is "meer stuks voor minder geld" de beste tip.
  function cheaperMore(color, n, ps) {
    var cur = quote(color, n, ps).total, best = null;
    cfg.tiers.forEach(function (t) {
      if (t <= n) return;
      var x = quote(color, t, ps).total;
      if (x < cur - 0.005) best = { qty: t, total: x, save: cur - x };
    });
    return best;
  }
  // Onder de aantallen: tip als meer stuks in totaal goedkoper is, en bij de grootste staffel een offerte op maat.
  function moreHtml() {
    var color = cfg.colors[st.color], n = st.qty, ps = priceSels(selections()), last = cfg.tiers[cfg.tiers.length - 1], h = '';
    var cm = cheaperMore(color, n, ps);
    if (cm) h += '<div class="mdo-more"><p><strong>' + nf(cm.qty - n) + ' stuks meer is goedkoper!</strong> ' + nf(cm.qty) + ' stuks kost ' + eur(cm.total) + ', dat is ' + eur(cm.save) + ' minder dan ' + nf(n) + ' stuks.</p><button type="button" data-act="qty" data-v="' + cm.qty + '" class="mdo-pill">Maak er ' + nf(cm.qty) + ' van</button></div>';
    if (n >= last) h += '<div class="mdo-big"><p><strong>Grote oplage?</strong> Vanaf ' + nf(last) + ' stuks maken we graag een offerte op maat. Leg het in de winkelwagen en kies daar <strong>Offerte aanvragen</strong>.</p></div>';
    return h;
  }
  function priceHtml() {
    var color = cfg.colors[st.color], sels = selections(), n = dispQty();
    var q = quote(color, n, priceSels(sels));
    var next = cfg.tiers.filter(function (t) { return t > n; })[0];
    var tiers = cfg.tiers.map(function (t) {
      var x = quote(color, t, priceSels(sels));
      return '<div class="mdo-tier' + (t === n ? ' is-on' : '') + '"><span>' + t + ' st.</span><span>' + eur(x.perPc) + '</span></div>';
    }).join('');
    var short, block, stockMsg;
    if (color.sizes) {
      var shortSz = color.sizes.filter(function (sz) { return sz.stock !== null && (st.sizes[sz.size] | 0) > sz.stock; });
      short = shortSz.length > 0;
      block = shortSz.some(function (sz) { return !sz.backorders && !readyFrom(sz.stock, sz.arrivals, st.sizes[sz.size] | 0); }) || sizeTotal() === 0;
      stockMsg = (sizeTotal() === 0 ? '<p class="mdo-warn">Vul bij minstens één maat een aantal in.</p>' : '') +
        (!short ? '' : '<p class="mdo-warn">Niet genoeg voorraad in ' + shortSz.map(function (sz) { return esc(sz.size) + ' (nog ' + Math.max(0, sz.stock) + (sz.arrivals && sz.arrivals.length ? ', meer rond ' + fmtDate(parseDate(sz.arrivals[0][0])) : '') + ')'; }).join(', ') + '.' + (block ? ' Bestellen kan zo niet: kies minder stuks in die maat of neem contact met ons op.' : ' Je kunt gewoon bestellen en betalen; na je bestelling laten we je weten wanneer het geleverd wordt.') + '</p>');
    } else {
      short = color.stock !== null && st.qty > color.stock; block = short && !color.backorders;
      // Met een geplande levering bij de leverancier mag er besteld worden; de levertijd schuift dan op.
      var later = short && readyFrom(color.stock, color.arrivals, st.qty);
      if (later) block = false;
      stockMsg = !short ? '' : '<p class="mdo-warn">' + (color.stock > 0 ? 'Nog ' + color.stock + ' stuks op voorraad in ' + esc(color.name) + '.' : 'Op dit moment niet op voorraad in ' + esc(color.name) + '.') + arrivalsText(color.arrivals) + (block ? ' Bestellen kan zo niet: kies een andere kleur' + (color.stock > 0 ? ', maximaal ' + color.stock + ' stuks' : '') + ' of neem contact met ons op.' : (later ? ' Je kunt wel bestellen; de levertijd is dan langer.' : ' Je kunt gewoon bestellen en betalen; na je bestelling laten we je weten wanneer het geleverd wordt.')) + '</p>';
    }
    return (cfg.btw ? '<div class="mdo-btw-row">Prijzen ' + cfg.btw + '</div>' : '') + '<div class="mdo-total"><span class="mdo-total-num">' + eur(q.total) + '</span><span class="mdo-muted">' + (n !== st.qty ? 'Voorbeeld bij ' + n + ' stuks: ' : '') + eur(q.perPc) + ' per stuk, alles inbegrepen' + (q.setup ? ', incl. ' + eur(q.setup) + ' instelkosten' : '') + (cfg.taxLabel ? ', ' + cfg.taxLabel : '') + '</span></div>' + vatSplit(q.total) +
      (next && (color.sizes || !cheaperMore(color, n, priceSels(sels))) ? '<p class="mdo-hint">Vanaf ' + nf(next) + ' stuks: ' + eur(quote(color, next, priceSels(sels)).perPc) + ' per stuk</p>' : '') +
      '<div class="mdo-tiers">' + tiers + '</div>' + stockMsg + deliveryHtml() + (cfg.qtyNote ? '<p class="mdo-qtynote">' + esc(cfg.qtyNote) + '</p>' : '') +
      '<button type="button" class="mdo-buy button alt"' + (block ? ' disabled' : '') + '>' + (cfg.edit ? (cfg.edit.order && cfg.edit.order.copy ? 'Als nieuwe regel toevoegen' : 'Wijziging opslaan') : 'In winkelwagen') + '</button>' +
      (cfg.edit ? '' : '<p class="mdo-quote-alt">Eerst een offerte nodig, ook voor meerdere producten? Leg alles in de winkelwagen en kies daar <strong>Offerte aanvragen</strong>. Je betaalt pas als je akkoord bent.</p>');
  }

  function faceHtml(face) {
    var fs = st.faces[face.key];
    var h = '<label class="mdo-check"><input type="checkbox" data-act="toggle" ' + (fs.on ? 'checked' : '') + '> ' + esc(face.label) + ' bedrukken</label>';
    if (!fs.on) return h;
    var sel = selection(face, fs);
    h += '<div class="mdo-seg">' + [['logo', 'Logo'], ['text', 'Eigen tekst']].map(function (m) {
      return '<button type="button" data-act="mode" data-v="' + m[0] + '" class="' + (fs.mode === m[0] ? 'is-on' : '') + '">' + m[1] + '</button>';
    }).join('') + '</div>';
    if (fs.mode === 'logo') {
      if (myLogo && !fs.logo) {
        var libl = []; try { libl = window.MDO_LOGOLIB ? window.MDO_LOGOLIB.list() : []; } catch (x) {}
        if (libl.length > 1) {
          h += '<div class="mdo-mylogo mdo-mylogos"><span>Kies een van je logo\'s:</span><div class="mdo-mylogo-l">' + libl.map(function (v) {
            return '<button type="button" data-act="usemylogo" data-id="' + esc(v.id) + '" class="mdo-mylogo-v"><img src="' + esc(v.png) + '" alt=""><span>' + esc(v.name || 'Logo') + '</span></button>';
          }).join('') + '</div></div>';
        } else {
          h += '<div class="mdo-mylogo"><img src="' + esc(myLogo) + '" alt=""><span>Je eigen logo staat al in het voorbeeld.</span><button type="button" data-act="usemylogo" class="mdo-pill">Gebruik dit logo</button></div>';
        }
      }
      h += '<div class="mdo-upwrap"><label class="mdo-upload"><input type="file" data-act="logo" accept=".pdf,.eps,.ai,.svg,.png,.jpg,.jpeg"><span>' +
        (fs.logo ? esc(fs.logo.name) : 'Upload je logo (PDF, EPS, AI, SVG, PNG, JPG) – of later aanleveren') + '</span></label>' +
        '<button type="button" class="mdo-info" data-act="logoinfo" aria-label="Welk logo werkt goed?">i</button></div>';
      h += lfHtml(face, fs);
      h += colourHtml(fs, sel);
    } else {
      h += '<input type="text" class="mdo-input" data-act="text" maxlength="60" placeholder="Jouw tekst, bijv. je bedrijfsnaam" value="' + esc(fs.text) + '">';
      // Eigen keuzelijst: een gewone <select> toont op telefoons alle opties in het systeemlettertype.
      h += '<div class="mdo-lbl" id="mdo-font-lbl">Lettertype</div><div class="mdo-fontpick">' +
        '<button type="button" data-act="fontopen" class="mdo-input mdo-fontbtn" aria-haspopup="listbox" aria-expanded="' + (st.fontOpen ? 'true' : 'false') + '" aria-labelledby="mdo-font-lbl" style="font-family:' + esc(FONTS[fs.font][1]) + '"><span>' + esc(fs.text || FONTS[fs.font][0]) + '</span><span class="mdo-fontname">' + esc(FONTS[fs.font][0]) + ' ▾</span></button>' +
        (st.fontOpen ? '<div class="mdo-fontlist" role="listbox" aria-labelledby="mdo-font-lbl">' + Object.keys(FONTS).map(function (k) {
          return '<button type="button" role="option" aria-selected="' + (fs.font === k ? 'true' : 'false') + '" data-act="font" data-v="' + k + '" class="mdo-fontopt' + (fs.font === k ? ' is-on' : '') + '"><span style="font-family:' + esc(FONTS[k][1]) + '">' + esc(fs.text || 'PromoFun') + '</span><span class="mdo-fontname">' + esc(FONTS[k][0]) + '</span></button>';
        }).join('') + '</div>' : '') + '</div>';
      if (!(sel && effectOf(sel.opt.tech.id))) {
        var cur = inkOf(fs);
        h += '<div class="mdo-lbl">Tekstkleur</div><div class="mdo-row">' + INKS.map(function (c) {
          return '<button type="button" data-act="ink" data-v="' + c + '" class="mdo-ink' + (cur.toLowerCase() === c.toLowerCase() ? ' is-on' : '') + '" style="background:' + c + '" aria-label="Tekstkleur ' + c + '"></button>';
        }).join('') +
          '<label class="mdo-picker' + (INKS.map(function (c) { return c.toLowerCase(); }).indexOf(cur.toLowerCase()) < 0 ? ' is-on' : '') + '" title="Eigen kleur kiezen"><input type="color" data-act="inkpick" value="' + esc(/^#[0-9a-f]{6}$/i.test(cur) ? cur : '#1e1e1e') + '" aria-label="Eigen kleur kiezen"><span>Eigen kleur</span></label>' +
          '<input type="text" class="mdo-input mdo-pms" data-act="pms" maxlength="20" placeholder="PMS-code (optioneel)" value="' + esc(fs.pms) + '" aria-label="Pantone-code (optioneel)"></div>' +
          '<p class="mdo-muted">Kleuren op een scherm wijken af van drukinkt. Weet je de Pantone-code (PMS) van je huisstijl, vul die dan in voor een exacte kleur.</p>';
      }
      if (sel && effectOf(sel.opt.tech.id)) {
        h += '<p class="mdo-muted">' + (effectOf(sel.opt.tech.id) === 'engrave' ? 'Bij lasergravering wordt je tekst in het materiaal gegraveerd; de kleur hangt af van het materiaal.' : 'Bij blinddruk wordt je tekst in het materiaal geperst, zonder inkt.') + '</p>';
        var inkOpt = sel.opts.filter(function (o) { return !effectOf(o.tech.id); })[0];
        if (inkOpt) h += '<button type="button" class="mdo-linkbtn" data-act="techinfo">Liever in kleur? Kies ' + esc(cfg.techniques[inkOpt.tech.id].name.toLowerCase()) + ' of een andere techniek</button>';
      }
    }
    if (!sel) return h + '<p class="mdo-warn">Voor deze keuze is op ' + esc(face.label.toLowerCase()) + ' geen techniek beschikbaar.</p>';
    var p = sel.opt.pos;
    // Schuifbalk tot het grootste formaat dat met een van de technieken kan. Voorbij de grens van de
    // huidige techniek is de balk gearceerd; daar loslaten geeft een voorstel om over te stappen.
    var big = growInfo(sel, fs), span = Math.max(1, big.max - 5);
    var pct = function (v) { return Math.round((v - 5) / span * 1000) / 10 + '%'; };
    var valNow = fs.grow ? fs.grow : sel.d.len;
    // Kleuren in de balk: groen = kan ook goedkoper, paars = huidige techniek, gestreept = andere techniek nodig.
    var bg = 'linear-gradient(90deg,' + (big.cheap > 5 ? '#1F9D55 0 ' + pct(big.cheap) + ',' : '') + 'var(--pf-purple,#6123E0) ' + (big.cheap > 5 ? pct(big.cheap) : '0') + ' ' + pct(sel.d.max) + ',transparent ' + pct(sel.d.max) + ')';
    h += '<label class="mdo-size mdo-size-big"><span class="mdo-row-between"><span class="mdo-lbl">Formaat</span><span class="mdo-muted" data-out="size">' + sel.w + ' × ' + sel.h + ' mm · max. ' + p.w + ' × ' + p.h + '</span></span>' +
      '<input type="range" data-act="size" min="5" max="' + big.max + '" step="1" value="' + valNow + '" data-lim="' + sel.d.max + '" data-cheap="' + big.cheap + '" style="--bar:' + bg + '"></label>';
    if (big.cheap > 5 || big.max > sel.d.max) {
      h += '<div class="mdo-size-legend">' + (big.cheap > 5 ? '<span><i style="background:#1F9D55"></i>Kan goedkoper</span>' : '') +
        '<span><i style="background:var(--pf-purple,#6123E0)"></i>' + esc(cfg.techniques[sel.opt.tech.id].name) + '</span>' +
        (big.max > sel.d.max ? '<span><i class="is-more"></i>Groter, tot ' + big.max + ' mm, met andere techniek</span>' : '') + '</div>';
    }
    h += techMarks(face, fs, big, pct);
    var offer = null, offerUp = true;
    if (fs.grow && fs.grow > sel.d.max) offer = growOffer(sel, fs, fs.grow, true);
    else if (fs.offerDown && !fs.noDown && big.cheap > 5 && sel.d.len <= big.cheap) { offer = growOffer(sel, fs, sel.d.len, false); offerUp = false; }
    if (offer) {
      var tn = esc(cfg.techniques[offer.opt.tech.id].name.toLowerCase());
      h += '<div class="mdo-grow' + (offerUp ? '' : ' is-down') + '" role="alert"><p><strong>' + (offerUp ? (offer.d.max >= fs.grow ? 'Zo groot kan' : 'Groter kan') + ' met ' + tn : 'Dit formaat kan ook met ' + tn) + '</strong>' +
        (offer.opt.pos.id !== p.id ? ' (drukvlak ' + offer.opt.pos.w + ' × ' + offer.opt.pos.h + ' mm)' : '') + (offerUp ? ': tot ' + offer.d.w + ' × ' + offer.d.h + ' mm. ' : '. ') +
        (Math.abs(offer.diff) < 0.005 ? 'Zelfde prijs.' : (offer.diff > 0 ? eur(offer.diff) + ' per stuk meer.' : eur(-offer.diff) + ' per stuk goedkoper.')) + '</p>' +
        '<div class="mdo-row"><button type="button" class="button mdo-pill is-on" data-act="growyes" data-v="' + esc(offer.opt.key) + '">' + (offerUp ? 'Overstappen' : 'Ja, goedkoper') + '</button>' +
        '<button type="button" class="mdo-pill" data-act="growno">' + (offerUp ? 'Nee, houd ' + sel.w + ' × ' + sel.h + ' mm' : 'Nee, houd ' + esc(cfg.techniques[sel.opt.tech.id].name.toLowerCase())) + '</button></div></div>';
    }
    h += techCardsHtml(face, fs, sel);
    // Tip: in een smal, hoog vlak past een breed logo veel groter als het gedraaid wordt (en andersom).
    var pNow = sel.opt.pos, curD = dims(pNow, fs), altRot = ((fs.rot || 0) % 180) ? 0 : 90;
    var altD = dims(pNow, { mode: fs.mode, logo: fs.logo, text: fs.text, font: fs.font, rot: altRot, size: 0 });
    if (altD.max > curD.max * 1.6) {
      h += '<p class="mdo-tip">Tip: gedraaid past je ' + (fs.mode === 'text' ? 'tekst' : 'logo') + ' veel groter, tot ' + (altRot ? Math.max(2, Math.round(altD.max * aspect(fs))) + ' × ' + altD.max : altD.max + ' × ' + Math.max(2, Math.round(altD.max * aspect(fs)))) + ' mm in plaats van ' + curD.w + ' × ' + curD.h + ' mm. <button type="button" data-act="rot" data-v="' + altRot + '" class="mdo-linkbtn">' + (altRot ? '90° draaien' : 'Rechtop zetten') + '</button></p>';
    }
    h += '<div class="mdo-field"><span class="mdo-lbl">Draaien</span><div class="mdo-grid mdo-grid-rot">' + [0, 90, 180, 270].map(function (r) {
      return '<button type="button" data-act="rot" data-v="' + r + '" class="mdo-pill mdo-rot' + (sel.rot === r ? ' is-on' : '') + '" aria-label="Draai ' + r + ' graden"><span class="mdo-rot-ico" style="transform:rotate(' + r + 'deg)">A</span>' + r + '°</button>';
    }).join('') + '</div></div>';
    if (sel.canH) {
      h += '<div class="mdo-field"><span class="mdo-lbl">Uitlijnen</span><div class="mdo-grid mdo-grid-3">' + [['l', 'Links'], ['c', 'Midden'], ['r', 'Rechts']].map(function (a) {
        return '<button type="button" data-act="al" data-v="' + a[0] + '" class="mdo-pill' + (sel.al === a[0] ? ' is-on' : '') + '">' + a[1] + '</button>';
      }).join('') + '</div>';
      if (sel.canV) h += '<div class="mdo-grid mdo-grid-3">' + [['t', 'Boven'], ['m', 'Midden'], ['b', 'Onder']].map(function (a) {
        return '<button type="button" data-act="va" data-v="' + a[0] + '" class="mdo-pill' + (sel.va === a[0] ? ' is-on' : '') + '">' + a[1] + '</button>';
      }).join('') + '</div>';
      h += '</div>';
    } else if (sel.canV) {
      h += '<div class="mdo-field"><span class="mdo-lbl">Uitlijnen</span><div class="mdo-grid mdo-grid-3">' + [['t', 'Boven'], ['m', 'Midden'], ['b', 'Onder']].map(function (a) {
        return '<button type="button" data-act="va" data-v="' + a[0] + '" class="mdo-pill' + (sel.va === a[0] ? ' is-on' : '') + '">' + a[1] + '</button>';
      }).join('') + '</div></div>';
    }
    return h;
  }

  // Kleurnaam -> kleur voor het bolletje als er nog geen productfoto is.
  var NAMED = { zwart: '#1E1E1E', wit: '#FFFFFF', 'gebroken wit': '#F1ECE0', rood: '#C8312F', blauw: '#2F6DB5', 'royal blauw': '#2443A8', marineblauw: '#1F2A44', navy: '#1F2A44', 'licht blauw': '#8EC5EA', lichtblauw: '#8EC5EA', babyblauw: '#A9CFEA', turquoise: '#2BB3C0', petrol: '#1F5F6B', groen: '#2E8B57', 'donker groen': '#1F4D2E', limoen: '#B5D334', mintgroen: '#A8DCC7', oranje: '#F07C22', geel: '#F2C230', roze: '#E86AA6', babyroze: '#F4C6D0', babyrose: '#F4C6D0', fuchsia: '#C2185B', paars: '#6A3D9A', bruin: '#7B4A2D', beige: '#D9C7A7', naturel: '#D9C7A7', grijs: '#8A8A86', steengrijs: '#8A8A86', 'donker grijs': '#4A4A48', zilver: '#C0C4C8', 'mat zilver': '#B9BDC2', goud: '#C9A227', transparant: 'transparent', bordeaux: '#6D1A2A', 'burgundy': '#6D1A2A' };
  function dot(name) {
    var parts = String(name).toLowerCase().split(/\s*[,/]\s*/).map(function (n) { return NAMED[n.trim()] || null; }).filter(Boolean);
    if (!parts.length) return '';
    var bg = parts.length > 1 ? 'linear-gradient(135deg,' + parts[0] + ' 50%,' + parts[1] + ' 50%)' : parts[0];
    return '<span class="mdo-dot" style="background:' + bg + '"></span>';
  }

  var mobile = window.matchMedia ? window.matchMedia('(max-width: 767px)') : { matches: false };
  st.step = 0;
  var STEPS = ['Kleur & aantal', 'Bedrukking', 'Overzicht'];

  function swatchesHtml() {
    var color = cfg.colors[st.color];
    return '<section class="mdo-sec"><div class="mdo-lbl">Kleur: <strong>' + esc(color.name) + '</strong>' + (color.pms ? ' <span class="mdo-pms">PMS ' + esc(color.pms) + '</span>' : '') + '</div><div class="mdo-swatches">' +
      cfg.colors.map(function (c, i) {
        var on = i === st.color ? ' is-on' : '';
        if (c.thumb) return '<button type="button" data-act="color" data-v="' + i + '" class="mdo-swatch' + on + '" aria-label="' + esc(c.name) + '" title="' + esc(c.name) + '"><img src="' + esc(c.thumb) + '" alt=""></button>';
        return '<button type="button" data-act="color" data-v="' + i + '" class="mdo-chip' + on + '">' + dot(c.name) + esc(c.name) + '</button>';
      }).join('') + '</div></section>';
  }
  function qtyHtml() {
    var color = cfg.colors[st.color];
    if (color.sizes) {
      return '<section class="mdo-sec"><div class="mdo-row-between"><div class="mdo-lbl">Aantal per maat</div>' + (cfg.sizeChart ? '<a class="mdo-sizechart mdo-pdf" data-title="Maattabel" href="' + esc(cfg.sizeChart) + '" target="_blank" rel="noopener">Maattabel</a>' : '') + '</div><div class="mdo-sizes">' + color.sizes.map(function (sz) {
        var q = st.sizes[sz.size] || '', out = sz.stock !== null && (q | 0) > sz.stock;
        return '<label class="mdo-size' + (out ? ' is-short' : '') + '"><span>' + esc(sz.size) + '</span><input type="number" min="0" inputmode="numeric" data-act="sizeqty" data-v="' + esc(sz.size) + '" class="mdo-input" value="' + q + '" placeholder="0"></label>';
      }).join('') + '</div><p class="mdo-muted mdo-size-total">Totaal: <strong>' + sizeTotal() + '</strong> stuks. De staffelprijs geldt voor het totaal.</p></section>';
    }
    var last = cfg.tiers[cfg.tiers.length - 1];
    var big = st.qty >= last && (st.qtyOwn || st.qty !== last || st.qtyBig);   // 2.500+ gekozen: die knop wordt een invulveld
    var own = !big && (st.qtyOwn || cfg.tiers.indexOf(st.qty) < 0);
    return '<section class="mdo-sec"><div class="mdo-lbl">Aantal</div><div class="mdo-row">' + cfg.tiers.map(function (t) {
      if (t === last && big) return '<label class="mdo-pill is-on mdo-pill-in"><input type="number" min="' + last + '" inputmode="numeric" data-act="qtyin" value="' + st.qty + '" aria-label="Aantal (' + nf(last) + ' of meer)"><span>st.</span></label>';
      return '<button type="button" data-act="qty" data-v="' + t + '" class="mdo-pill' + (!own && !big && t === st.qty ? ' is-on' : '') + '">' + nf(t) + (t === last ? '+' : '') + '</button>';
    }).join('') + '<button type="button" data-act="qtyown" class="mdo-pill' + (own ? ' is-on' : '') + '">Ander aantal</button></div>' +
      (own ? '<label class="mdo-qtyown"><input type="number" min="1" inputmode="numeric" data-act="qtyin" class="mdo-input mdo-qty" value="' + st.qty + '" aria-label="Eigen aantal"><span>stuks</span></label>' : '') + moreHtml() + '</section>';
  }
  function printHtml() {
    if (!cfg.faces.length) return '';
    return '<section class="mdo-sec mdo-print"><div class="mdo-lbl">Bedrukking</div><div class="mdo-tabs">' +
      cfg.faces.map(function (f) {
        return '<button type="button" data-act="face" data-v="' + esc(f.key) + '" class="' + (f.key === st.face ? 'is-on' : '') + '">' + esc(f.label) + (st.faces[f.key].on ? ' ✓' : '') + '</button>';
      }).join('') + '</div>' + (gal ? '' : '<div data-out="preview">' + previewHtml() + '</div>') + '<div data-face="' + esc(st.face) + '">' + faceHtml(faceByKey(st.face)) + '</div></section>';
  }
  function noteHtml() {
    return '<section class="mdo-sec"><div class="mdo-row-between"><label class="mdo-lbl" for="mdo-note">Opmerking (optioneel)</label><button type="button" class="mdo-info" data-act="noteinfo" aria-label="Wat kun je bij opmerking zetten?">i</button></div><textarea id="mdo-note" data-act="note" class="mdo-input" rows="2" maxlength="500">' + esc(st.note) + '</textarea></section>';
  }
  function summaryHtml() {
    var color = cfg.colors[st.color], sels = selections();
    var rows = [['Kleur', color.name], ['Aantal', st.qty + ' stuks']];
    if (color.sizes) rows.push(['Maten', color.sizes.filter(function (sz) { return (st.sizes[sz.size] | 0) > 0; }).map(function (sz) { return st.sizes[sz.size] + '× ' + sz.size; }).join(', ') || '–']);
    if (!sels.length) rows.push(['Bedrukking', 'Blanco']);
    sels.forEach(function (s) {
      var what = s.fs.mode === 'text' ? '“' + (s.fs.text || 'Jouw tekst') + '”' : (s.fs.logo ? s.fs.logo.name : 'logo (later aanleveren)');
      rows.push([s.face.label, cfg.techniques[s.opt.tech.id].name + ', ' + s.w + '×' + s.h + ' mm' + (alignText(s) ? ', ' + alignText(s) : '') + ', ' + what]);
    });
    return '<section class="mdo-sec mdo-summary">' + rows.map(function (r) { return '<div class="mdo-row-between"><span class="mdo-muted">' + esc(r[0]) + '</span><span>' + esc(r[1]) + '</span></div>'; }).join('') + '</section>';
  }

  // ---------- Levertijd ----------
  var MONTHS = ['jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'], DAYS = ['zo', 'ma', 'di', 'wo', 'do', 'vr', 'za'];
  function fmtDate(d) { return DAYS[d.getDay()] + ' ' + d.getDate() + ' ' + MONTHS[d.getMonth()]; }
  function parseDate(s) { var p = String(s).split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
  function addWorkdays(d, n) {
    d = new Date(d.getTime());
    while (d.getDay() === 0 || d.getDay() === 6) d.setDate(d.getDate() + 1);
    while (n > 0) { d.setDate(d.getDate() + 1); if (d.getDay() !== 0 && d.getDay() !== 6) n--; }
    return d;
  }
  // Wanneer is er genoeg voorraad? null = nu al; Date = na een levering; false = onbekend.
  function readyFrom(stock, arrivals, need) {
    if (stock === null || need <= stock) return null;
    var have = Math.max(0, stock);
    for (var i = 0; i < (arrivals || []).length; i++) {
      have += arrivals[i][1];
      if (have >= need) return parseDate(arrivals[i][0]);
    }
    return false;
  }
  function prodDays(techName, qty) {
    var n = String(techName || '').toLowerCase(), row = null;
    (cfg.lead || []).forEach(function (r) {
      if (row) return;
      if (r[0].some(function (k) { return k && k !== '*' && n.indexOf(k) >= 0; })) row = r[1];
    });
    if (!row) (cfg.lead || []).forEach(function (r) { if (!row && r[0].indexOf('*') >= 0) row = r[1]; });
    if (!row) return 0;
    var idx = Math.ceil(qty / 250) - 1;
    if (idx < row.length) return row[Math.max(0, idx)];
    return row[row.length - 1] + Math.ceil((qty - 3000) / 500);
  }
  // Geeft { date, from } of { unknown: true }.
  function delivery() {
    var color = cfg.colors[st.color], start = new Date(), from = null;
    var parts = color.sizes ? color.sizes.filter(function (sz) { return (st.sizes[sz.size] | 0) > 0; }).map(function (sz) { return [sz.stock, sz.arrivals, st.sizes[sz.size] | 0]; }) : [[color.stock, color.arrivals, st.qty]];
    for (var i = 0; i < parts.length; i++) {
      var r = readyFrom(parts[i][0], parts[i][1], parts[i][2]);
      if (r === false) return { unknown: true };
      if (r && (!from || r > from)) from = r;
    }
    if (from && from > start) start = from;
    var ex = cfg.leadExtra || [1, 2, 1], prod = 0;
    selections().forEach(function (s) { prod = Math.max(prod, prodDays(cfg.techniques[s.opt.tech.id].name, st.qty)); });
    return { date: addWorkdays(start, ex[0] + prod + ex[1] + ex[2]), from: from };
  }
  function deliveryHtml() {
    if (!cfg.lead || !cfg.lead.length) return '';
    var d = delivery();
    if (d.unknown) return '<p class="mdo-lead">Levertijd: <strong>op aanvraag</strong> <span class="mdo-muted">(niet genoeg voorraad en nog geen levering gepland bij de leverancier)</span></p>';
    return '<p class="mdo-lead">Verwacht in huis: <strong>rond ' + fmtDate(d.date) + '</strong> <span class="mdo-muted">· indicatie, na goedkeuring van de drukproef' + (d.from ? '; voorraad weer binnen rond ' + fmtDate(d.from) : '') + '</span></p>';
  }
  function arrivalsText(arr) {
    return (arr || []).length ? ' Verwacht: ' + arr.map(function (a) { return a[1].toLocaleString('nl-NL') + ' st. rond ' + fmtDate(parseDate(a[0])); }).join(', ') + '.' : '';
  }

  // Eén "vanaf"-prijs bovenaan, inclusief de gekozen bedrukking (WooCommerce-prijs is verborgen).
  function fromHtml() {
    if (st.touched) {
      var n = dispQty(), qq = quote(cfg.colors[st.color], n, priceSels(selections()));
      return '<p class="mdo-from"><strong>' + eur(qq.perPc) + '</strong> per stuk <span class="mdo-muted">bij ' + n.toLocaleString('nl-NL') + ' stuks, incl. bedrukking' + (cfg.taxLabel ? ', ' + cfg.taxLabel : '') + '</span></p>';
    }
    var color = cfg.colors[st.color], t = cfg.tiers[0] || 50, q = quote(color, t, priceSels(selections()));
    var big = cfg.tiers[cfg.tiers.length - 1], qb = quote(color, big, priceSels(selections()));
    return '<p class="mdo-from">Vanaf <strong>' + eur(qb.perPc) + '</strong> per stuk <span class="mdo-muted">incl. bedrukking' + (cfg.taxLabel ? ', ' + cfg.taxLabel : '') + ' · bij ' + t + ' stuks ' + eur(q.perPc) + '</span></p>';
  }
  function render() {
    var h = '';
    if (mobile.matches) {
      // Mobiel: stappen en voorbeeld bovenaan (in stap 2 blijven ze in beeld), keuzes eronder, prijs onderaan.
      h += '<div class="mdo-mtop' + '"><div class="mdo-steptabs" role="tablist">' + STEPS.map(function (x, i) {
        return '<button type="button" role="tab" aria-selected="' + (i === st.step ? 'true' : 'false') + '" data-act="goto" data-v="' + i + '" class="' + (i === st.step ? 'is-on' : '') + (i < st.step ? ' is-done' : '') + '"><span class="mdo-stepnr">' + (i + 1) + '</span>' + esc(x) + '</button>';
      }).join('') + '</div>' + (gal ? '<div data-slot="stage"></div>' : '') + '</div>';
      if (st.step === 0) h += swatchesHtml() + qtyHtml();
      if (st.step === 1) h += printHtml();
      if (st.step === 2) h += summaryHtml() + noteHtml() + '<section class="mdo-sec mdo-price" data-out="price">' + priceHtml() + '</section>';
      h += '<div data-out="from">' + fromHtml() + '</div>';
      h += '<div class="mdo-bar"><div class="mdo-bar-price" data-out="bar">' + barHtml() + '</div><div class="mdo-bar-btns">' +
        (st.step > 0 ? '<button type="button" data-act="prev" class="mdo-pill">Terug</button>' : '') +
        (st.step < 2 ? '<button type="button" data-act="next" class="button alt mdo-next">' + (st.step === 0 ? 'Bedrukking kiezen' : 'Naar overzicht') + '</button>' : '') + '</div></div>';
    } else {
      h += '<div data-out="from">' + fromHtml() + '</div>' + swatchesHtml() + qtyHtml() + printHtml() + noteHtml() + '<section class="mdo-sec mdo-price" data-out="price">' + priceHtml() + '</section>';
    }
    if (gal && root.contains(gal)) gal.parentNode.removeChild(gal); // niet meeslopen bij het opnieuw opbouwen
    root.innerHTML = h;
    if (focusQty) {
      var sel = focusQty === 'select';
      focusQty = false;
      var qi = root.querySelector('[data-act="qtyin"]');
      if (qi && (!mobile.matches || document.activeElement === document.body)) {
        qi.focus({ preventScroll: true });
        // Net aangeklikt: getal selecteren, zodat typen het vervangt. Tijdens typen: cursor achteraan.
        if (sel) { try { qi.select(); } catch (x) {} }
        else { var v = qi.value; qi.value = ''; qi.value = v; }
      }
    }
    placeStage();
    drawWrap();
    root.classList.toggle('is-mobile', !!mobile.matches);
    document.body.classList.toggle('mdo-has-bar', !!mobile.matches);
    measure();
    syncGallery();
  }

  // Kleding zonder ingevulde maten: prijs bij het eerste staffelaantal tonen, niet bij 1 stuk.
  function dispQty() { var c = cfg.colors[st.color]; return c.sizes && !sizeTotal() ? (cfg.tiers[0] || 50) : st.qty; }
  function barHtml() {
    var n = dispQty(), q = quote(cfg.colors[st.color], n, priceSels(selections()));
    return '<strong>' + eur(q.total) + '</strong><span class="mdo-muted">' + eur(q.perPc) + ' per stuk' + (n !== st.qty ? ' bij ' + n + ' st.' : '') + '</span>';
  }

  // Hoofdfoto van het thema laten meewisselen met de gekozen kleur.

  // ---------- kleuren en technieken als kaarten ----------
  var COLOUR_WORD = { '1': 'Eén kleur', '2': '2 kleuren', '3': '3 kleuren', '4': '4 kleuren', 'fc': 'Foto of veel kleuren' };
  function techFull(t) { return t.max === 0; }
  /** Blok "Kleuren in je logo": wat de site zag, met keuzes in klantentaal als override. */
  function colourHtml(fs, sel) {
    var an = fs.lf && (fs.logo && fs.logo.orig ? fs.lf.anEdit : fs.lf.an), tech = sel && sel.opt.tech, eff = tech && effectOf(tech.id);
    var h = '<div class="mdo-field mdo-cols"><span class="mdo-lbl">Kleuren in je logo</span>';
    var det = '';
    if (an && !an.blank && fs.logo) {
      det = an.photo || an.colors.length > 4 ? 'fc' : String(Math.max(1, an.colors.length));
      h += '<p class="mdo-cols-seen">' + (an.photo ? '<span class="mdo-cols-grad"></span>' : an.colors.slice(0, 4).map(function (c) { return '<span class="mdo-cols-dot" style="background:' + esc(c) + '"></span>'; }).join('')) +
        '<span>' + (an.photo ? 'Je logo heeft veel kleuren of een kleurverloop.' : 'We zien ' + (an.colors.length === 1 ? '1 kleur' : an.colors.length + ' kleuren') + ' in je logo.') + '</span></p>';
    }
    var keys = det ? [det].concat(['1', '2', '3', '4', 'fc'].filter(function (k) { return k !== det; })) : ['1', '2', '3', '4', 'fc'];
    h += '<div class="mdo-cols-pills">' + keys.map(function (k) {
      var lbl = k === det ? 'Zoals mijn logo' + (k === 'fc' ? '' : ' (' + k + ')') : (det && k === '1' ? 'In 1 kleur' : COLOUR_WORD[k]);
      return '<button type="button" data-act="colours" data-v="' + k + '" class="mdo-pill' + (fs.colours === k ? ' is-on' : '') + '">' + esc(lbl) + '</button>';
    }).join('') + '</div>';
    if (tech) {
      var txt = eff ? (eff === 'engrave' ? 'Gravure heeft geen inkt: je logo wordt in één tint in het materiaal gebrand.' : 'Blinddruk heeft geen inkt: je logo wordt in het materiaal geperst.')
        : techFull(tech) ? 'Met ' + esc(cfg.techniques[tech.id].name.toLowerCase()) + ' kunnen alle kleuren, ook foto\'s en kleurverlopen.'
        : 'Bij ' + esc(cfg.techniques[tech.id].name.toLowerCase()) + ' betaal je per kleur.';
      h += '<p class="mdo-muted mdo-cols-note">' + txt + '</p>';
      if (!eff && !techFull(tech)) {
        h += '<input type="text" class="mdo-input" data-act="pms" maxlength="60" placeholder="Weet je de Pantone-kleuren? (optioneel), bijv. 485 C, Black" value="' + esc(fs.pms) + '" aria-label="Pantone-kleuren van je logo">';
      }
    }
    return h + '</div>';
  }
  /** Alle (positie, techniek)-combinaties, ook die nu niet passen (te veel kleuren). */
  function allOpts(face, fs) {
    var out = [];
    face.positions.forEach(function (p) { p.techs.forEach(function (t) { if (cfg.techniques[t.id]) out.push({ key: p.id + '|' + t.id, pos: p, tech: t }); }); });
    return out;
  }
  /** Per techniek één kaart: past hij nu, en zo niet, waarom niet. */
  function techCards(face, fs, sel) {
    var want = sel.d.len, by = {}, order = [];
    allOpts(face, fs).forEach(function (o) {
      var d = dims(o.pos, fs), fitSize = d.max >= want - 0.5, fitCol = allowed(o.tech, fs);
      var cost = fitCol ? quote(cfg.colors[st.color], st.qty, [{ tech: o.tech.id, colours: nColours(fs), w: d.w, h: d.h }]).perPc : null;
      var c = { opt: o, d: d, fit: fitSize && fitCol, fitSize: fitSize, fitCol: fitCol, cost: cost, max: d.max };
      var id = o.tech.id, cur = by[id];
      if (!cur) { by[id] = c; order.push(id); return; }
      // Beste vertegenwoordiger: de gekozen, anders een die past (goedkoopst), anders de grootste.
      if (cur.opt.key === sel.opt.key) return;
      if (c.opt.key === sel.opt.key || (c.fit && (!cur.fit || c.cost < cur.cost)) || (!c.fit && !cur.fit && c.max > cur.max)) by[id] = c;
    });
    var cards = order.map(function (id) { return by[id]; });
    var cheapest = null;
    cards.forEach(function (c) { if (c.fit && (!cheapest || c.cost < cheapest.cost - 0.004)) cheapest = c; });
    cards.forEach(function (c) { c.cheapest = cheapest && c === cheapest && cards.filter(function (x) { return x.fit; }).length > 1; });
    // Passend eerst (goedkoopst voorop), dan de rest.
    cards.sort(function (a, b) { return (b.fit - a.fit) || ((a.cost || 0) - (b.cost || 0)) || (b.max - a.max); });
    return cards;
  }
  function techWhy(c, fs) {
    if (!c.fitCol) {
      var t = c.opt.tech, eff = effectOf(t.id);
      if (eff) return eff === 'engrave' ? 'Eén tint, zonder inkt' : 'Zonder inkt, in het materiaal geperst';
      return fs.colours === 'fc' ? 'Geen foto\'s of kleurverlopen, max. ' + t.max + (t.max === 1 ? ' kleur' : ' kleuren') : 'Max. ' + t.max + (t.max === 1 ? ' kleur' : ' kleuren');
    }
    if (!c.fitSize) return 'Kan tot ' + (c.max >= 100 ? Math.round(c.max / 10) + ' cm' : c.max + ' mm');
    return '';
  }
  function techShort(id) {
    var inf = infoFor(id);
    var pl = inf[1][0] || inf[0] || '';
    return pl.length > 46 ? pl.slice(0, 44).replace(/\s+\S*$/, '') + '…' : pl;
  }
  function techCardsHtml(face, fs, sel) {
    var cards = techCards(face, fs, sel), cur = sel.opt;
    var curCost = quote(cfg.colors[st.color], st.qty, [{ tech: cur.tech.id, colours: nColours(fs), w: sel.w, h: sel.h }]).perPc;
    var h = '<div class="mdo-field"><span class="mdo-lbl">Zo kunnen we het drukken</span><div class="mdo-tcards">';
    cards.forEach(function (c) {
      var on = c.opt.tech.id === cur.tech.id, why = techWhy(c, fs), name = cfg.techniques[c.opt.tech.id].name;
      var price = '';
      if (!why) {
        if (on) price = eur(curCost) + ' p.st.';
        else { var d = c.cost - curCost; price = Math.abs(d) < 0.005 ? 'zelfde prijs' : (d < 0 ? eur(-d) + ' goedkoper' : eur(d) + ' duurder'); }
      }
      h += '<div class="mdo-tcard' + (on ? ' is-on' : '') + (why ? ' is-off' : '') + '">' +
        '<button type="button" class="mdo-tcard-main" data-act="tcard" data-v="' + esc(c.opt.key) + '" aria-pressed="' + on + '">' +
        (c.cheapest ? '<span class="mdo-tcard-tag">Voordeligst</span>' : '') +
        '<span class="mdo-tcard-name">' + esc(name) + '</span>' +
        '<span class="mdo-tcard-price' + (!on && !why && c.cost < curCost - 0.004 ? ' is-less' : '') + '">' + (price || '&nbsp;') + '</span>' +
        '<span class="mdo-tcard-what">' + esc(why || techShort(c.opt.tech.id)) + '</span></button>' +
        '<button type="button" class="mdo-info mdo-tcard-i" data-act="tinfo" data-v="' + esc(c.opt.tech.id) + '" aria-label="Meer over ' + esc(name) + '">i</button></div>';
    });
    h += '</div>';
    if (fs.tnote) h += '<p class="mdo-tnote" role="status">' + esc(fs.tnote) + '</p>';
    h += '<p class="mdo-muted mdo-tcards-note">Prijzen per stuk bij ' + st.qty.toLocaleString('nl-NL') + ' stuks, instelkosten inbegrepen. Grijs = kan niet met je huidige keuze; klik om het passend te maken.</p></div>';
    return h;
  }
  /** Klik op een kaart. Past hij niet, dan maken we het passend en zeggen we wat er veranderde. */
  function techCardPick(face, fs, key) {
    var sel = selection(face, fs); if (!sel) return;
    var c = techCards(face, fs, sel).filter(function (x) { return x.opt.key === key; })[0]; if (!c) return;
    var name = cfg.techniques[c.opt.tech.id].name, t = c.opt.tech, notes = [], fitCol = c.fitCol;
    // Eerder automatisch teruggebracht aantal kleuren (bijv. voor reflecterende transfer)? Kan deze techniek
    // het oorspronkelijke aantal weer aan, dan zetten we dat terug.
    if (fs.colPrev && fs.colPrev !== fs.colours && allowed(t, { mode: fs.mode, colours: fs.colPrev })) {
      fs.colours = fs.colPrev; fs.colPrev = null; fitCol = true;
      notes.push('Je logo staat weer op ' + (fs.colours === 'fc' ? 'alle kleuren' : fs.colours === '1' ? '1 kleur' : fs.colours + ' kleuren') + '.');
    }
    if (!fitCol) {
      if (fs.mode !== 'text' && t.max > 0) {
        var was = fs.colours;
        var an = fs.lf && (fs.logo && fs.logo.orig && fs.lf.anEdit ? fs.lf.anEdit : fs.lf.an), det = an && !an.photo ? an.colors.length : 0;
        if (!fs.colPrev) fs.colPrev = was;
        fs.colours = String(Math.min(4, t.max, det || t.max));
        notes.push(effectOf(t.id) ? name + ' drukt zonder inkt, in één tint.' : 'Je logo wordt in ' + (fs.colours === '1' ? '1 kleur' : fs.colours + ' kleuren') + ' gedrukt' + (was === 'fc' ? ', zonder kleurverlopen' : '') + '. Pas het aantal kleuren hierboven aan als dat niet klopt.');
      }
    }
    fs.pick = key; fs.grow = null; fs.offerDown = false;
    var d = dims(c.opt.pos, fs);
    if (d.max < sel.d.len - 0.5) {
      fs.size = d.max;
      notes.push('Je ' + (fs.mode === 'text' ? 'tekst' : 'logo') + ' is verkleind naar ' + d.max + ' mm, want ' + name.toLowerCase() + ' kan tot die maat.');
    }
    fs.tnote = notes.length ? notes.join(' ') : '';
  }
  /** Streepjes onder de schuifbalk waar een techniek ophoudt. */
  function techMarks(face, fs, big, pct) {
    var sel = selection(face, fs); if (!sel) return '';
    var seen = {}, marks = [];
    techCards(face, fs, sel).forEach(function (c) {
      if (!c.fitCol || c.opt.tech.id === sel.opt.tech.id || c.max >= big.max - 2 || c.max < 10 || seen[c.max]) return;
      seen[c.max] = 1; marks.push(c);
    });
    if (!marks.length) return '';
    marks.sort(function (a, b) { return a.max - b.max; });
    var last = -100;
    return '<div class="mdo-tmarks" aria-hidden="true">' + marks.map(function (c) {
      var p = parseFloat(pct(c.max)), show = p - last > 22;
      if (show) last = p;
      return '<span class="mdo-tmark' + (p > 60 ? ' is-r' : '') + '" style="left:' + p + '%" title="' + esc(cfg.techniques[c.opt.tech.id].name) + ' tot ' + c.max + ' mm">' + (show ? esc(cfg.techniques[c.opt.tech.id].name) + ' tot ' + (c.max >= 100 ? Math.round(c.max / 10) + ' cm' : c.max + ' mm') : '') + '</span>';
    }).join('') + '</div>';
  }
  /** i-knop op een kaart: uitleg van die ene techniek. */
  function openOneTech(id) {
    var t = cfg.techniques[id]; if (!t) return;
    var inf = infoFor(id), mx = null;
    cfg.faces.forEach(function (f) { f.positions.forEach(function (p) { p.techs.forEach(function (x) { if (x.id === id && mx === null) mx = x.max; }); }); });
    var ov = document.createElement('div');
    ov.className = 'mdo-sheet';
    ov.innerHTML = '<div class="mdo-sheet-in" role="dialog" aria-modal="true" aria-label="' + esc(t.name) + '"><div class="mdo-row-between"><strong style="font-size:17px">' + esc(t.name) + '</strong><button type="button" class="mdo-sheet-x" aria-label="Sluiten">×</button></div>' +
      (inf[0] ? '<p>' + esc(inf[0]) + '</p>' : '') +
      '<ul class="mdo-ti-list">' + inf[1].map(function (x) { return '<li class="plus">' + esc(x) + '</li>'; }).join('') + inf[2].map(function (x) { return '<li class="min">' + esc(x) + '</li>'; }).join('') + '</ul>' +
      '<p class="mdo-muted">' + (effectOf(id) ? 'Zonder inkt: de kleur komt van het materiaal.' : mx === 0 ? 'Alle kleuren mogelijk, ook foto\'s en kleurverlopen.' : 'Max. ' + mx + (mx === 1 ? ' kleur' : ' kleuren') + '; elke kleur kost extra.') + '</p></div>';
    ov.addEventListener('click', function (e) { if (e.target === ov || e.target.closest('.mdo-sheet-x')) ov.remove(); });
    ov.addEventListener('keydown', function (e) { if (e.key === 'Escape') ov.remove(); });
    document.body.appendChild(ov);
  }

  // ---------- uitleg technieken (i-knop) ----------
  var INFO = [
    [/zeefdruk|screen/i, 'Inkt wordt door een fijn gaas op het product gedrukt.', ['Felle, egale kleuren', 'Voordelig bij grotere aantallen'], ['Elke extra kleur kost extra', 'Geen kleurverlopen of foto\'s']],
    [/tampon|pad/i, 'Een zachte stempel brengt de inkt over, ook op gebogen vlakken.', ['Geschikt voor kleine en gebogen oppervlakken', 'Scherpe details'], ['Klein drukvlak', 'Beperkt aantal kleuren']],
    [/laser|graveer|gravure|engrav/i, 'Het ontwerp wordt met een laser in het materiaal gegraveerd.', ['Permanent, slijt niet', 'Strak en chique'], ['Eén tint; de kleur hangt af van het materiaal']],
    [/blind|deboss/i, 'Het ontwerp wordt in het materiaal geperst, zonder inkt.', ['Subtiel en luxe'], ['Geen kleur, minder opvallend']],
    [/borduur|bordur|embroid/i, 'Het ontwerp wordt met garen in de stof geborduurd.', ['Luxe en duurzaam'], ['Geen fijne details of kleurverlopen']],
    [/doming/i, 'Een full colour sticker met een glanzende, bolle laag erover.', ['Full colour met 3D-effect'], ['Alleen op kleine, vlakke oppervlakken']],
    [/label|sticker/i, 'Een full colour label dat op het product wordt aangebracht.', ['Full colour, ook foto\'s'], ['Opgeplakt, niet direct op het materiaal gedrukt']],
    [/sublim/i, 'De inkt trekt in het materiaal.', ['Full colour', 'Slijtvast'], ['Alleen op geschikte, lichte materialen']],
    [/transfer/i, 'Het ontwerp wordt eerst op folie gedrukt en daarna met warmte overgebracht.', ['Veel kleuren mogelijk', 'Ook op textiel'], ['Duurder bij grote oppervlakken']],
    [/digita|full colour|uv/i, 'Het ontwerp wordt in full colour direct op het product geprint.', ['Full colour, ook foto\'s en kleurverlopen', 'Geen extra kosten per kleur'], ['Per stuk relatief duur bij grote aantallen']]
  ];
  function infoFor(techId) {
    var t = cfg.techniques[techId] || {};
    if (t.info) {
      var plus = [], min = [], text = [];
      String(t.info).split(/\r?\n/).forEach(function (l) {
        l = l.trim(); if (!l) return;
        if (/^\+/.test(l)) plus.push(l.replace(/^\+\s*/, '')); else if (/^[-−]/.test(l)) min.push(l.replace(/^[-−]\s*/, '')); else text.push(l);
      });
      return [text.join(' '), plus, min];
    }
    for (var i = 0; i < INFO.length; i++) if (INFO[i][0].test(t.name || '')) return [INFO[i][1], INFO[i][2], INFO[i][3]];
    return ['', [], []];
  }
  // Prijs per stuk van één techniek op dit vlak; verschil met de huidige keuze is wat de klant wil weten.
  function optCost(o, fs) {
    var d = dims(o.pos, fs);
    return quote(cfg.colors[st.color], st.qty, [{ tech: o.tech.id, colours: nColours(fs), w: d.w, h: d.h }]).perPc;
  }
  function diffHtml(o, sel, fs, long) {
    if (o.key === sel.opt.key) return long ? '' : '<span class="mdo-ti-price is-cur">Gekozen</span>';
    var d = optCost(o, fs) - optCost(sel.opt, fs);
    var txt = Math.abs(d) < 0.005 ? 'zelfde prijs' : (d > 0 ? '+ ' : '− ') + eur(Math.abs(d)) + (long ? ' per stuk' : ' p.st.');
    return '<span class="mdo-ti-price' + (d < -0.004 ? ' is-less' : '') + '">' + txt + '</span>';
  }
  function techRows(face, fs, sel) {
    return sel.opts.map(function (o, i) {
      var inf = infoFor(o.tech.id), on = o.key === sel.opt.key;
      var size = o.pos.id !== face.positions[0].id ? ' <span class="mdo-muted">(' + o.pos.w + ' × ' + o.pos.h + ' mm)</span>' : '';
      return '<div class="mdo-ti' + (on ? ' is-on' : '') + '" data-act="techpick" data-v="' + esc(o.key) + '" role="radio" tabindex="0" aria-checked="' + on + '">' +
        '<div class="mdo-row-between"><strong><span class="mdo-ti-dot"></span>' + esc(cfg.techniques[o.tech.id].name) + size + '</strong>' + diffHtml(o, sel, fs) + '</div>' +
        (i === 0 && sel.opts.length > 1 ? '<span class="mdo-ti-tag">Voordeligst</span>' : '') +
        (inf[0] ? '<p>' + esc(inf[0]) + '</p>' : '') +
        (inf[1].length || inf[2].length ? '<ul>' + inf[1].map(function (x) { return '<li class="plus">' + esc(x) + '</li>'; }).join('') + inf[2].map(function (x) { return '<li class="min">' + esc(x) + '</li>'; }).join('') + '</ul>' : '') +
        '</div>';
    }).join('') + '<p class="mdo-muted mdo-ti-note">Verschil per stuk met je huidige keuze, bij ' + st.qty.toLocaleString('nl-NL') + ' stuks, instelkosten inbegrepen.</p>';
  }
  function openLogoInfo() {
    var ov = document.createElement('div');
    ov.className = 'mdo-sheet';
    ov.innerHTML = '<div class="mdo-sheet-in" role="dialog" aria-modal="true" aria-label="Welk logo werkt goed?"><div class="mdo-row-between"><strong style="font-size:17px">Welk logo werkt goed?</strong><button type="button" class="mdo-sheet-x" aria-label="Sluiten">×</button></div>' +
      '<div class="mdo-ti is-on"><strong>Het beste: een vectorbestand</strong><p>PDF, AI, EPS of SVG uit het ontwerpprogramma (vraag het je ontwerper of drukker). Blijft scherp op elk formaat en de kleuren zijn precies over te nemen.</p></div>' +
      '<div class="mdo-ti"><strong>Goed: een grote PNG</strong><p>Met doorzichtige achtergrond en groot genoeg, bijvoorbeeld 1000 pixels breed of meer.</p></div>' +
      '<div class="mdo-ti"><strong>Minder goed</strong><ul>' +
      '<li class="min">Een klein plaatje van een website, e-mail of social media: wordt wazig of blokkerig</li>' +
      '<li class="min">Een foto of scan van een logo op papier of scherm</li>' +
      '<li class="min">Een witte achtergrond: op een gekleurd product wordt die als wit vlak meegedrukt</li></ul></div>' +
      '<p><strong>Per techniek</strong></p><ul class="mdo-note-ex">' +
      '<li>Zeefdruk en tampondruk: een logo met een paar egale kleuren; geen foto\'s of kleurverlopen</li>' +
      '<li>Gravure en blinddruk: één tint; heel dunne lijnen en kleine tekst worden minder scherp</li>' +
      '<li>Borduren: eenvoudige vormen en niet te kleine tekst</li>' +
      '<li>Full colour: ook foto\'s en kleurverlopen</li></ul>' +
      '<p class="mdo-muted">Geen goed bestand? Upload wat je hebt of lever het later aan. Je krijgt eerst een drukproef ter goedkeuring.</p></div>';
    ov.addEventListener('click', function (e) { if (e.target === ov || e.target.closest('.mdo-sheet-x')) ov.remove(); });
    ov.addEventListener('keydown', function (e) { if (e.key === 'Escape') ov.remove(); });
    document.body.appendChild(ov);
  }
  function openNoteInfo() {
    var ov = document.createElement('div');
    ov.className = 'mdo-sheet';
    ov.innerHTML = '<div class="mdo-sheet-in" role="dialog" aria-modal="true" aria-label="Uitleg opmerking"><div class="mdo-row-between"><strong style="font-size:17px">Opmerking bij je bestelling</strong><button type="button" class="mdo-sheet-x" aria-label="Sluiten">×</button></div>' +
      '<p>Met de knoppen Formaat, Draaien en Uitlijnen bepaal je de plek van je logo of tekst. Wil je het preciezer, zet het dan hier, bijvoorbeeld:</p>' +
      '<ul class="mdo-note-ex"><li>Logo 1 cm boven de onderrand</li><li>Tekst precies tegenover het handvat</li><li>Logo even groot als op de vorige bestelling</li><li>Bij een mok: logo rechts van het oor</li></ul>' +
      '<p class="mdo-muted">We nemen je wensen mee bij het opmaken van de drukproef. Je krijgt die eerst ter goedkeuring.</p></div>';
    ov.addEventListener('click', function (e) { if (e.target === ov || e.target.closest('.mdo-sheet-x')) ov.remove(); });
    ov.addEventListener('keydown', function (e) { if (e.key === 'Escape') ov.remove(); });
    document.body.appendChild(ov);
  }
  function openTechInfo() {
    var face = faceByKey(st.face), fs = st.faces[face.key], sel = selection(face, fs);
    if (!sel) return;
    var color = cfg.colors[st.color];
    var rows = sel.opts.map(function (o) {
      var inf = infoFor(o.tech.id);
      var on = o.key === sel.opt.key;
      return '<div class="mdo-ti' + (on ? ' is-on' : '') + '" data-pick="' + esc(o.key) + '" role="button" tabindex="0" aria-pressed="' + on + '"><div class="mdo-row-between"><strong>' + esc(cfg.techniques[o.tech.id].name) + '</strong>' + diffHtml(o, sel, fs, true) + '</div>' +
        (inf[0] ? '<p>' + esc(inf[0]) + '</p>' : '') +
        '<ul>' + inf[1].map(function (x) { return '<li class="plus">' + esc(x) + '</li>'; }).join('') + inf[2].map(function (x) { return '<li class="min">' + esc(x) + '</li>'; }).join('') + '</ul>' +
        (on ? '<span class="mdo-ti-cur">✓ Gekozen</span>' : '<span class="mdo-ti-pick">Tik om te kiezen</span>') + '</div>';
    }).join('');
    var ov = document.createElement('div');
    ov.className = 'mdo-sheet';
    ov.innerHTML = '<div class="mdo-sheet-in" role="dialog" aria-modal="true" aria-label="Uitleg technieken"><div class="mdo-row-between"><strong style="font-size:17px">Technieken voor ' + esc(face.label.toLowerCase()) + '</strong><button type="button" class="mdo-sheet-x" aria-label="Sluiten">×</button></div>' +
      '<p class="mdo-muted">Bedragen zijn het verschil per stuk met je huidige keuze, bij ' + st.qty.toLocaleString('nl-NL') + ' stuks en met de instelkosten verdeeld over de stuks.</p>' + rows + '</div>';
    ov.addEventListener('click', function (e) {
      var p = e.target.closest('[data-pick]');
      if (p) { fs.pick = p.getAttribute('data-pick'); fs.size = null; ov.remove(); render(); return; }
      if (e.target === ov || e.target.closest('.mdo-sheet-x')) ov.remove();
    });
    ov.addEventListener('keydown', function (e) {
      var p = e.target.closest('[data-pick]');
      if (p && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); p.click(); }
      else if (e.key === 'Escape') ov.remove();
    });
    document.body.appendChild(ov);
  }

  // Podium (links op desktop, bovenaan op mobiel): groot bedrukt voorbeeld + strook met
  // de drukposities en de gewone productfoto's van de gekozen kleur.
  var gal = document.getElementById('mdo-gallery'), galView = 'design';
  function stageHtml() {
    var c = cfg.colors[st.color], g = photosFor(c), design = galView === 'design' || !g[galView], face = faceByKey(st.face);
    var tabs = '<div class="mdo-stage-tabs" role="tablist">' +
      '<button type="button" role="tab" data-gview="design" class="' + (design ? 'is-on' : '') + '">Jouw ontwerp</button>' +
      (g.length ? '<button type="button" role="tab" data-gview="photos" class="' + (!design ? 'is-on' : '') + '">Productfoto\'s (' + g.length + ')</button>' : '') + '</div>';
    if (design) {
      var fs = face && st.faces[face.key];
      var cap = !face ? '' : (fs && fs.on ? 'Voorbeeld op: <strong>' + esc(face.label) + '</strong>' : '<strong>' + esc(face.label) + '</strong> – niet bedrukt');
      return tabs + '<div class="mdo-stage-main"><div class="mdo-stage-design" data-out="preview">' + previewHtml() + '</div></div>' +
        (cap ? '<p class="mdo-stage-cap">' + cap + '<span class="mdo-muted"> · indicatie, je krijgt eerst een drukproef</span></p>' : '');
    }
    var cur = g[galView];
    return tabs + '<div class="mdo-stage-main"><a class="mdo-gallery-main" href="' + esc(cur.full) + '" data-act="zoom"><img src="' + esc(cur.large) + '" alt="' + esc(cur.alt || c.name) + '"></a>' +
      '</div>' +
      '<div class="mdo-gallery-thumbs mdo-stage-strip mdo-thumbs-all">' + g.map(function (x, i) {
        return '<button type="button" data-gi="' + i + '" class="' + (galView === i ? 'is-on' : '') + '" aria-label="Foto ' + (i + 1) + '"><img src="' + esc(x.thumb) + '" alt=""></button>';
      }).join('') + '</div>';
  }
  // Mobiel: het podium tussen de stappen en de keuzes; desktop: terug naar zijn eigen plek links.
  // Desktop: beschrijving en specificaties in de linkerkolom onder het voorbeeld (vult de lege ruimte).
  // Het voorbeeld blijft meescrollen tot de beschrijving eraan komt (een "spoor" met berekende hoogte).
  var leftCol = null, track = null, tabsEl = document.querySelector('.woocommerce-tabs'), tabsHome = null;
  if (gal && tabsEl && gal.parentNode) {
    leftCol = document.createElement('div');
    leftCol.className = 'images mdo-leftcol';
    track = document.createElement('div');
    track.className = 'mdo-track';
    gal.parentNode.insertBefore(leftCol, gal);
    // Voorbeeld en keuzes in één rij: zo stopt het meescrollende voorbeeld onderaan de keuzes
    // en schuift het niet over de beschrijving, beoordelingen en "Ook leuk" eronder.
    var sum = document.querySelector('.mdo-configured .summary, .product .summary');
    if (sum && sum.parentNode === leftCol.parentNode) {
      var row = document.createElement('div');
      row.className = 'mdo-row';
      leftCol.parentNode.insertBefore(row, leftCol);
      row.appendChild(leftCol);
      row.appendChild(sum);
    }
    leftCol.appendChild(track);
    track.appendChild(gal);
    gal.classList.remove('images');
    tabsHome = { parent: tabsEl.parentNode, next: tabsEl.nextSibling };
  }
  // Beschrijving direct onder het voorbeeld. Past de hele linkerkolom in beeld, dan scrollt hij mee
  // (zo blijft het voorbeeld zichtbaar tijdens het kiezen); anders blijft hij gewoon staan.
  // Het voorbeeld moet tijdens het kiezen in beeld blijven. Past voorbeeld + beschrijving niet in het
  // scherm (tablet, lage schermen), dan gaat de beschrijving terug onder de configurator en scrollt
  // alleen het voorbeeld mee.
  // Desktop: beschrijving en specificaties altijd links onder het voorbeeld. Het voorbeeld scrollt mee
  // in een "spoor" dat zo hoog is als de keuzes rechts min de beschrijving; zo blijft het in beeld
  // tijdens het kiezen en komt de beschrijving onderaan netjes naast het einde van de keuzes uit.
  // Desktop: beschrijving en specificaties direct links onder het voorbeeld. Past dat samen in beeld,
  // dan scrollt de linkerkolom mee tijdens het kiezen; anders scrollt hij gewoon met de pagina.
  var sizing = false;
  function sizeTrack() {
    if (!leftCol || sizing) return;
    sizing = true;
    track.style.minHeight = '';
    track.classList.remove('is-stick');
    if (mobile.matches) { leftCol.classList.remove('is-sticky'); sizing = false; return; }
    if (tabsEl.parentNode !== leftCol) leftCol.appendChild(tabsEl);
    leftCol.classList.toggle('is-sticky', leftCol.getBoundingClientRect().height <= window.innerHeight - 40);
    sizing = false;
  }
  window.addEventListener('resize', function () { sizeTrack(); });
  function placeTabs() {
    if (!leftCol) return;
    if (!mobile.matches && tabsEl.parentNode !== leftCol) leftCol.appendChild(tabsEl);
    else if (mobile.matches && tabsEl.parentNode === leftCol) tabsHome.parent.insertBefore(tabsEl, tabsHome.next);
    sizeTrack();
  }
  if (leftCol && window.ResizeObserver) {
    var ro = new ResizeObserver(function () { sizeTrack(); });
    var sm = document.querySelector('.mdo-configured .summary, .product .summary');
    if (sm) ro.observe(sm); ro.observe(tabsEl); ro.observe(gal);
  }
  var galHome = gal ? { parent: gal.parentNode, next: gal.nextSibling } : null;
  function placeStage() {
    placeTabs();
    if (!gal) return;
    var slot = root.querySelector('[data-slot="stage"]');
    if (mobile.matches && slot) slot.appendChild(gal);
    else if (gal.parentNode !== galHome.parent) galHome.parent.insertBefore(gal, galHome.next);
  }
  function syncGallery() {
    if (!gal) return;
    // Mobiel: bij Kleur & aantal en Bedrukking een iets kleiner voorbeeld (scrolt gewoon mee, niet vast bovenin).
    gal.classList.toggle('is-compact', !!(mobile.matches && st.step < 2));
    gal.classList.toggle('is-step0', st.step === 0);
    gal.innerHTML = stageHtml();
    drawWrap();
    preloadFaces();
    measure(); // nieuwe foto (bijv. andere kleur): maat opmeten zodra hij geladen is, dan het ontwerp erop zetten
  }
  if (gal) {
    gal.classList.add('mdo-stage');
    gal.addEventListener('click', function (e) {
      var v = e.target.closest('[data-gview]');
      if (v) { galView = v.getAttribute('data-gview') === 'design' ? 'design' : 0; syncGallery(); return; }
      var b = e.target.closest('[data-gi]');
      if (b) { galView = parseInt(b.getAttribute('data-gi'), 10); syncGallery(); return; }
      var z = e.target.closest('[data-act="zoom"]');
      if (z) {
        e.preventDefault();
        var ov = document.createElement('div');
        ov.className = 'mdo-lightbox';
        ov.innerHTML = '<img src="' + esc(z.getAttribute('href')) + '" alt=""><button type="button" aria-label="Sluiten">&times;</button>';
        ov.addEventListener('click', function () { ov.remove(); });
        document.body.appendChild(ov);
      }
    });
  }
  if (mobile.addEventListener) mobile.addEventListener('change', render);

  function q$(sel) { return root.querySelector(sel) || (gal && gal.querySelector(sel)); }
  function soft() {
    var pv = q$('[data-out="preview"]'); if (pv) { pv.innerHTML = previewHtml(); drawWrap(); }
    var fr = root.querySelector('[data-out="from"]'); if (fr) fr.innerHTML = fromHtml();
    var pr = root.querySelector('[data-out="price"]'); if (pr) pr.innerHTML = priceHtml();
    var br = root.querySelector('[data-out="bar"]'); if (br) br.innerHTML = barHtml();
    var face = faceByKey(st.face), fs = face && st.faces[face.key];
    var so = root.querySelector('[data-out="size"]');
    if (so && fs && fs.on) { var s = selection(face, fs); if (s) so.textContent = s.w + ' × ' + s.h + ' mm · max. ' + s.opt.pos.w + ' × ' + s.opt.pos.h; }
    measure();
  }

  function measure() {
    [].slice.call(root.querySelectorAll('img[data-measure]')).concat(gal ? [].slice.call(gal.querySelectorAll('img[data-measure]')) : []).forEach(function (img) {
      var u = img.getAttribute('data-measure');
      if (imgSize[u]) return;
      var done = function () { if (img.naturalWidth) { imgSize[u] = [img.naturalWidth, img.naturalHeight]; soft(); } };
      if (img.complete) done(); else img.addEventListener('load', done, { once: true });
    });
  }

  // ---------- interactie ----------
  function curFace() { return st.faces[st.face]; }

  // Na de eerste keuze van de klant: de prijs bovenaan gelijk aan die onderaan (niet meer "vanaf").
  function touch(e) {
    var t = e.target.closest && e.target.closest('[data-act]');
    if (t && !/info$|^(zoom|fontopen|goto|prev|next)$/.test(t.getAttribute('data-act') || '')) st.touched = true;
  }
  root.addEventListener('click', touch, true);
  root.addEventListener('input', touch, true);
  root.addEventListener('change', touch, true);
  root.addEventListener('click', function (e) {
    var b = e.target.closest('button[data-act],[data-act="techpick"]'); if (!b) return;
    galView = 'design';
    var a = b.getAttribute('data-act'), v = b.getAttribute('data-v'), fs = curFace();
    if (a === 'color') { st.color = parseInt(v, 10); galView = 'design'; if (cfg.colors[st.color].sizes) st.qty = Math.max(1, sizeTotal()); }
    else if (a === 'qty') {
      var tq = parseInt(v, 10);
      st.qtyBig = tq === cfg.tiers[cfg.tiers.length - 1]; // 2.500+: invulveld met 2.500, zelf op te hogen
      st.qty = tq; st.qtyOwn = false; if (st.qtyBig) focusQty = 'select';
    }
    else if (a === 'qtyown') { st.qtyOwn = true; st.qtyBig = false; if (st.qty >= cfg.tiers[cfg.tiers.length - 1]) st.qty = cfg.tiers[cfg.tiers.length - 2] || st.qty; focusQty = 'select'; }
    else if (a === 'face') st.face = v;
    else if (a === 'mode') { fs.mode = v; fs.pick = null; fs.tnote = ''; }
    else if (a === 'colours') { fs.colours = v; fs.colOwn = true; fs.colPrev = null; fs.pick = null; fs.tnote = ''; }
    else if (a === 'font') { fs.font = v; st.fontOpen = false; loadFont(v); }
    else if (a === 'fontopen') { st.fontOpen = !st.fontOpen; if (st.fontOpen) Object.keys(FONTS).forEach(loadFont); }
    else if (a === 'ink') fs.ink = v;
    else if (a === 'techinfo') { openTechInfo(); return; }
    else if (a === 'techpick') { if (fs.pick === v) return; fs.pick = v; fs.size = null; fs.grow = null; fs.noDown = false; }
    else if (a === 'growyes') { var keep = fs.grow || fs.size; fs.pick = v; fs.size = keep; fs.grow = null; fs.offerDown = false; fs.noDown = false; }
    else if (a === 'growno') { if (!fs.grow) fs.noDown = true; fs.grow = null; fs.offerDown = false; }
    else if (a === 'al') fs.al = v;
    else if (a === 'va') fs.va = v;
    else if (a === 'noteinfo') { openNoteInfo(); return; }
    else if (a === 'logoinfo') { openLogoInfo(); return; }
    else if (a === 'tcard') techCardPick(faceByKey(st.face), fs, v);
    else if (a === 'tinfo') { openOneTech(v); return; }
    else if (a === 'lf') { lfSuggest(fs, v); return; }
    else if (a === 'lfno') { if (fs.lf) fs.lf.no[v] = 1; }
    else if (a === 'lforig') lfOrig(fs);
    else if (a === 'lfedit') { lfEditor(fs); return; }
    else if (a === 'rot') { fs.rot = parseInt(v, 10); fs.size = null; }
    else if (a === 'goto') { st.step = parseInt(v, 10); render(); return; }
    else if (a === 'next') { st.step = Math.min(2, st.step + 1); render(); root.scrollIntoView({ behavior: 'smooth', block: 'start' }); return; }
    else if (a === 'prev') { st.step = Math.max(0, st.step - 1); render(); root.scrollIntoView({ behavior: 'smooth', block: 'start' }); return; }
    else return;
    render();
  });

  root.addEventListener('keydown', function (e) {
    var t = e.target.closest && e.target.closest('[data-act="techpick"]');
    if (t && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); t.click(); }
  });

  root.addEventListener('change', function (e) {
    var t = e.target, a = t.getAttribute('data-act'), fs = curFace();
    if (a === 'toggle') { fs.on = t.checked; render(); }
    else if (a === 'tech') { fs.pick = t.value; fs.size = null; fs.grow = null; render(); }
    else if (a === 'size') { fs.offerDown = true; render(); }
    else if (a === 'fontsel') { fs.font = t.value; render(); loadFont(fs.font); }
    else if (a === 'inkpick') { fs.ink = t.value; render(); }
    else if (a === 'qtyin') { clearTimeout(qtyTimer); var q = parseInt(t.value, 10); if (q > 0 && q !== st.qty) { st.qty = q; st.qtyOwn = true; focusQty = true; render(); } }
    else if (a === 'sizeqty') {
      var n = Math.max(0, parseInt(t.value, 10) || 0), k = t.getAttribute('data-v');
      if (n) st.sizes[k] = n; else delete st.sizes[k];
      st.qty = Math.max(1, sizeTotal());
      render();
    }
    else if (a === 'logo' && t.files && t.files[0]) upload(t.files[0], fs);
  });

  root.addEventListener('input', function (e) {
    var t = e.target, a = t.getAttribute('data-act'), fs = curFace();
    if (a === 'qtyin') {
      // Na een korte pauze bijwerken, zodat "230" niet al bij "2" verspringt; cursor blijft in het vak.
      clearTimeout(qtyTimer);
      qtyTimer = setTimeout(function () {
        var q = parseInt(t.value, 10);
        // In het 2.500+-veld niet tussentijds wisselen naar het andere veld terwijl iemand nog typt (bijv. "3" van 3000).
        if (t.closest('.mdo-pill-in') && q < cfg.tiers[cfg.tiers.length - 1]) return;
        if (q > 0 && q !== st.qty) { st.qty = q; st.qtyOwn = true; focusQty = true; render(); }
      }, 600);
    }
    else if (a === 'size') {
      // Bij een grens (einde goedkopere techniek, einde huidige techniek) blijft de knop even "hangen":
      // pas wie duidelijk verder schuift, gaat er overheen.
      var v = parseInt(t.value, 10), lim = parseInt(t.getAttribute('data-lim'), 10) || v, cheap = parseInt(t.getAttribute('data-cheap'), 10) || 0;
      fs.tnote = '';
      var zone = Math.max(2, Math.round((parseInt(t.max, 10) - 5) * 0.06));
      if (v > lim && v <= lim + zone) { v = lim; t.value = v; }
      if (cheap > 5 && v > cheap && v <= cheap + zone && cheap < lim) { v = cheap; t.value = v; }
      if (v > lim) { fs.grow = v; fs.size = lim; } else { fs.grow = null; fs.size = v; }
      fs.offerDown = false;
      soft();
    }
    else if (a === 'text') { fs.text = t.value; soft(); }
    else if (a === 'inkpick') { fs.ink = t.value; soft(); }
    else if (a === 'pms') { fs.pms = t.value; }
    else if (a === 'note') st.note = t.value;
  });

  root.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act="usemylogo"]');
    if (!b || !myLogo) return;
    e.preventDefault();
    try {
      var vid = b.getAttribute('data-id'), vv = vid && window.MDO_LOGOLIB ? window.MDO_LOGOLIB.get(vid) : null;
      var png = vv ? vv.png : myLogo, vname = vv && vv.name ? String(vv.name).replace(/[^\w\- ]+/g, '').trim().replace(/\s+/g, '-').slice(0, 50) : '';
      var parts = png.split(','), bin = atob(parts[1]), arr = new Uint8Array(bin.length);
      for (var i = 0; i < bin.length; i++) arr[i] = bin.charCodeAt(i);
      var file = new File([arr], (vname || 'mijn-logo') + '.png', { type: 'image/png' }), fs0 = curFace();
      upload(file, fs0, true, png);
      // Gevectoriseerd in "Mijn logo"? Dan het SVG-bestand ook meesturen voor de drukker.
      fs0.myVec = null;
      var svg = null; if (vv) svg = vv.svg || null; else { try { svg = localStorage.getItem('mdo_mylogo_svg'); } catch (x2) {} }
      fs0.myVecFor = png;
      if (svg) {
        var fd2 = new FormData();
        fd2.append('action', 'mdo_logo'); fd2.append('nonce', cfg.nonce); fd2.append('file', new File([svg], (vname || 'mijn-logo') + '-vector.svg', { type: 'image/svg+xml' }));
        fetch(cfg.ajaxUrl, { method: 'POST', body: fd2, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
          if (r && r.success) { fs0.myVec = { token: r.data.token, name: r.data.name }; render(); }
        }).catch(function () {});
      }
    } catch (x) { alert('Dit lukt niet; upload je logo hieronder.'); }
  });
  function upload(file, fs, fromMine, mineSrc) {
    // Logo ook gebruiken voor de voorbeelden in de shop en op de homepage (alleen in deze browser).
    if (!fromMine && window.MDO_LOGO && window.MDO_LOGO.fromFile) window.MDO_LOGO.fromFile(file, function (ok) { if (ok) { try { myLogo = localStorage.getItem('mdo_mylogo'); } catch (e) {} } });
    var fd = new FormData();
    fd.append('action', 'mdo_logo'); fd.append('nonce', cfg.nonce); fd.append('file', file);
    // Direct een voorbeeld tonen van het eigen bestand; het uploaden loopt op de achtergrond.
    var local = fromMine ? (mineSrc || myLogo) : (/^image\/(png|jpe?g|gif|webp|svg\+xml)$/.test(file.type) && window.URL && URL.createObjectURL ? URL.createObjectURL(file) : '');
    fs.logo = { name: file.name + ' (uploaden…)', token: '', preview: local };
    lfStart(fs, /^image\/(png|jpe?g|gif|webp)$/.test(file.type) ? local : '');
    render();
    fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      if (r && r.success) { fs.logo = { name: r.data.name, token: r.data.token, preview: local || r.data.preview }; if (!local && r.data.preview) lfStart(fs, r.data.preview); else lfAuto(fs); }
      else { fs.logo = null; fs.lf = null; alert((r && r.data) || 'Upload mislukt.'); }
      render();
    }).catch(function () { fs.logo = null; alert('Upload mislukt.'); render(); });
  }

  // ---------- logo nakijken en verbeteren (assets/logofix.js) ----------
  // De site kijkt zelf of er iets aan het logo te verbeteren valt en stelt het voor, met een voorbeeld ervoor en erna.
  // Het origineel blijft altijd bewaard; de klant kan terug met "Origineel gebruiken".
  var LF = window.MDO_LOGOFIX;
  // Logo aangepast via "Mijn logo" bovenin? Dan meteen de nieuwe versie gebruiken.
  window.addEventListener('mdo:mylogo', function () { try { myLogo = localStorage.getItem('mdo_mylogo'); } catch (e) {} render(); });
  function prodHex() {
    var name = String(cfg.colors[st.color].name).toLowerCase().split(/\s*[,/]\s*/)[0].trim(), h = NAMED[name];
    return /^#[0-9a-f]{6}$/i.test(h || '') ? h : (isDark() ? '#2A2A2A' : '#F2F2F2');
  }
  function lfStart(fs, local, restore) {
    fs.lf = null;
    if (!LF || !local) return;
    var img = new Image();
    img.onload = function () {
      var cur = fs.logo && (restore && fs.logo.orig ? fs.logo.orig.preview : fs.logo.preview);
      if (!fs.logo || cur !== local) return; // intussen een ander logo gekozen
      var an; try { an = LF.analyze(img); } catch (e) { return; }
      if (an.blank) return;
      // Bij bewerken van een bestaande regel: geen voorstellen opdringen en het aantal kleuren laten staan.
      fs.lf = { img: img, an: an, opts: null, no: restore ? { bg: 1, contrast: 1, trim: 1 } : {}, cache: {} };
      if (restore && fs.logo.orig) { try { var ei = new Image(); ei.onload = function () { try { fs.lf.anEdit = LF.analyze(ei); render(); } catch (e) {} }; ei.src = fs.logo.preview; } catch (e) {} }
      if (restore) { render(); return; }
      if (!fs.colOwn) { fs.colours = (an.photo || an.colors.length > 4) ? 'fc' : String(Math.max(1, an.colors.length)); fs.pick = null; }
      lfAuto(fs);
      render();
    };
    img.src = local;
  }
  /** Alleen lege rand en verder niets mis? Dan stil bijsnijden, daar heeft niemand een mening over. */
  function lfAuto(fs) {
    var lf = fs.lf;
    if (!lf || lf.opts || lf.no.trim || !fs.logo || !fs.logo.token || fs.logo.orig) return;
    if (!lf.an.bg && lf.an.empty > 0.15) { lf.no.trim = 1; lfApply(fs, { trim: true }); }
  }
  function lfColourWord(hex) { return hex === '#FFFFFF' ? 'wit' : hex === '#000000' ? 'zwart' : hex; }
  function lfText(o, lf) {
    var t = [];
    if (o.bg) t.push((lf.an.bg === 'white' ? 'wit vlak weggehaald' : 'achtergrondvlak weggehaald') + (o.inner === false && !o.mono ? ' (alleen rondom)' : ''));
    if (o.mono) t.push('logo in ' + lfColourWord(o.mono));
    if (o.outline) {
      var w = lfColourWord(o.outlineColor || '#FFFFFF');
      t.push((w === 'wit' ? 'witte rand' : w === 'zwart' ? 'zwarte rand' : 'rand in ' + w) + ' (' + (o.outline === 'thick' ? 'dik' : 'dun') + ')');
    }
    if (o.trim) t.push('lege rand bijgesneden');
    return t.join(', ');
  }
  function lfApply(fs, opts) {
    var lf = fs.lf; if (!lf || !fs.logo) return;
    var orig = fs.logo.orig || { token: fs.logo.token, name: fs.logo.name, preview: fs.logo.preview };
    if (!orig.token) { alert('Je logo wordt nog geüpload. Probeer het over een paar seconden opnieuw.'); return; }
    var edits = lfText(opts, lf);
    if (!edits) { lfOrig(fs); render(); return; }
    lf.busy = true; render();
    setTimeout(function () { // eerst "bezig" tonen, dan rekenen
      var c; try { c = LF.process(lf.img, opts); } catch (e) { lf.busy = false; render(); return; }
      try { lf.anEdit = LF.analyze(c); } catch (e) { lf.anEdit = null; }
      if (!fs.colOwn && lf.anEdit && !lf.anEdit.blank) fs.colours = (lf.anEdit.photo || lf.anEdit.colors.length > 4) ? 'fc' : String(Math.max(1, lf.anEdit.colors.length));
      c.toBlob(function (blob) {
        lf.busy = false;
        if (!blob) { render(); return; }
        var name = String(orig.name).replace(/\.[a-z0-9]+$/i, '') + '-aangepast.png';
        var local = URL.createObjectURL(blob);
        fs.logo = { name: name + ' (uploaden…)', token: '', preview: local, orig: orig, edits: edits };
        lf.opts = opts;
        render();
        var fd = new FormData();
        fd.append('action', 'mdo_logo'); fd.append('nonce', cfg.nonce); fd.append('file', new File([blob], name, { type: 'image/png' }));
        fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
          if (!fs.logo || fs.logo.preview !== local) return;
          if (r && r.success) fs.logo = { name: name, token: r.data.token, preview: local, orig: orig, edits: edits };
          else { lfOrig(fs); alert((r && r.data) || 'Opslaan van het aangepaste logo lukte niet.'); }
          render();
        }).catch(function () { if (fs.logo && fs.logo.preview === local) { lfOrig(fs); alert('Opslaan van het aangepaste logo lukte niet.'); render(); } });
      }, 'image/png');
    }, 30);
  }
  function lfOrig(fs) {
    if (fs.logo && fs.logo.orig) fs.logo = fs.logo.orig;
    if (fs.lf) {
      fs.lf.opts = null; fs.lf.anEdit = null; fs.lf.no = { bg: 1, contrast: 1, trim: 1 };
      var an = fs.lf.an;
      if (!fs.colOwn) fs.colours = (an.photo || an.colors.length > 4) ? 'fc' : String(Math.max(1, an.colors.length));
    }
  }
  function lfSuggest(fs, v) {
    var lf = fs.lf; if (!lf) return;
    var o = {}, cur = lf.opts || {}, ink = isDark() ? '#FFFFFF' : '#000000';
    Object.keys(cur).forEach(function (k) { o[k] = cur[k]; });
    if (v === 'bg') { o.bg = true; o.tol = 40; o.trim = true; }
    else if (v === 'mono') { o.mono = ink; o.trim = true; }
    else if (v === 'ring') { o.outline = 'thin'; o.outlineColor = ink; o.trim = true; }
    lfApply(fs, o);
  }
  /** Heeft het eigen logo witte of hele lichte delen (bijv. een witte rand)? Dan niet "vermenigvuldigen" met de foto,
   *  want dan verdwijnt het wit in het voorbeeld. */
  function logoHasLight(fs) {
    if (!fs.logo || !fs.lf) return false;
    var an = fs.logo.orig ? fs.lf.anEdit : fs.lf.an;
    return !!(an && an.colors && an.colors.some(function (h) {
      var r = parseInt(h.substr(1, 2), 16), g = parseInt(h.substr(3, 2), 16), b = parseInt(h.substr(5, 2), 16);
      return 0.299 * r + 0.587 * g + 0.114 * b > 205;
    }));
  }
  function lfThumb(lf, key, opts) {
    if (!(key in lf.cache)) { try { lf.cache[key] = LF.process(lf.img, opts, 220).toDataURL('image/png'); } catch (e) { lf.cache[key] = ''; } }
    return lf.cache[key];
  }
  function lfFig(src, cap, bg, act, v) {
    var inner = '<span class="mdo-lfix-img" style="background-color:' + esc(bg) + '">' + (src ? '<img src="' + esc(src) + '" alt="">' : '') + '</span><span class="mdo-lfix-cap">' + esc(cap) + '</span>';
    return act ? '<button type="button" class="mdo-lfix-fig is-btn" data-act="' + act + '" data-v="' + esc(v) + '">' + inner + '</button>' : '<span class="mdo-lfix-fig">' + inner + '</span>';
  }
  function lfHtml(face, fs) {
    var lf = fs.lf;
    if (!lf || !fs.logo || fs.mode !== 'logo') return '';
    if (lf.busy) return '<div class="mdo-lfix"><p class="mdo-lfix-busy">Logo aanpassen…</p></div>';
    var cur = lf.opts || {}, h = '', bg = prodHex() === 'transparent' ? '#F2F2F2' : prodHex();
    var cname = String(cfg.colors[st.color].name).toLowerCase();
    if (lf.an.bg && !cur.bg && !lf.no.bg && !fs.logo.orig) {
      h += '<div class="mdo-lfix-card"><p><strong>' + (lf.an.bg === 'white' ? 'Er staat een wit vlak om je logo.' : 'Er staat een gekleurd vlak om je logo.') + '</strong> Dat wordt meegedrukt. Zo ziet het eruit zonder:</p>' +
        '<div class="mdo-lfix-ba">' + lfFig(lfThumb(lf, 'orig', {}), 'Nu', bg) + '<span class="mdo-lfix-arrow" aria-hidden="true">→</span>' + lfFig(lfThumb(lf, 'bg', { bg: true, tol: 40, trim: true }), 'Zonder vlak', bg) + '</div>' +
        '<div class="mdo-lfix-btns"><button type="button" class="mdo-pill is-on" data-act="lf" data-v="bg">Ja, weghalen</button><button type="button" class="mdo-pill" data-act="lfno" data-v="bg">Laat zo</button></div></div>';
    } else {
      var free = cur.bg || !lf.an.bg, dark = isDark();
      var bad = !cur.mono && !cur.outline && (dark ? lf.an.light < 0.3 : lf.an.light > 0.85);
      if (free && bad && !lf.no.contrast) {
        var ink = dark ? '#FFFFFF' : '#000000', base = { bg: !!cur.bg, tol: 40, trim: true };
        var mono = {}, ring = {};
        Object.keys(base).forEach(function (k) { mono[k] = base[k]; ring[k] = base[k]; });
        mono.mono = ink; ring.outline = 'thin'; ring.outlineColor = ink;
        h += '<div class="mdo-lfix-card"><p><strong>Je logo valt weg op ' + esc(cname) + '.</strong> Kies wat je mooier vindt:</p>' +
          '<div class="mdo-lfix-ba">' + lfFig(lfThumb(lf, 'mono' + ink + base.bg, mono), dark ? 'Wit maken' : 'Zwart maken', bg, 'lf', 'mono') +
          lfFig(lfThumb(lf, 'ring' + ink + base.bg, ring), dark ? 'Witte rand' : 'Zwarte rand', bg, 'lf', 'ring') + '</div>' +
          '<div class="mdo-lfix-btns"><button type="button" class="mdo-pill" data-act="lfno" data-v="contrast">Laat zo</button></div></div>';
      }
    }
    var sel = selection(face, fs);
    if (sel && !fs.logo.orig && lf.an.w / sel.w < 5) {
      h += '<p class="mdo-lfix-warn">Dit logo is klein (' + lf.an.w + ' × ' + lf.an.h + ' pixels). Op ' + sel.w + ' mm breed kan het wazig worden. Heb je een groter bestand of een PDF?</p>';
    }
    var foot = fs.logo.orig
      ? '<span>Aangepast: ' + esc(fs.logo.edits) + '.</span> <button type="button" class="mdo-lfix-link" data-act="lfedit">Zelf aanpassen</button> · <button type="button" class="mdo-lfix-link" data-act="lforig">Origineel gebruiken</button>'
      : '<button type="button" class="mdo-lfix-link" data-act="lfedit">Logo zelf aanpassen</button>';
    return '<div class="mdo-lfix">' + h + '<div class="mdo-lfix-foot">' + foot + '</div></div>';
  }
  /** "Zelf aanpassen": dezelfde mogelijkheden als schakelaars, met een groot voorbeeld. */
  function lfEditor(fs) {
    var lf = fs.lf; if (!lf) return;
    var o = {}, cur = lf.opts || { trim: true };
    Object.keys(cur).forEach(function (k) { o[k] = cur[k]; });
    if (!o.tol) o.tol = 40;
    var bg = prodHex() === 'transparent' ? '#F2F2F2' : prodHex();
    var seg = function (name, items, val) {
      return '<div class="mdo-seg mdo-lfe-seg" data-name="' + name + '">' + items.map(function (it) {
        return '<button type="button" data-v="' + it[0] + '" class="' + (val === it[0] ? 'is-on' : '') + '">' + it[1] + '</button>';
      }).join('') + '</div>';
    };
    var col = function (v) { return v === '#FFFFFF' || v === '#000000' || !v ? (v || '') : 'own'; };
    var ov = document.createElement('div');
    ov.className = 'mdo-sheet';
    ov.innerHTML = '<div class="mdo-sheet-in mdo-lfe" role="dialog" aria-modal="true" aria-label="Logo aanpassen"><div class="mdo-row-between"><strong style="font-size:17px">Logo aanpassen</strong><button type="button" class="mdo-sheet-x" aria-label="Sluiten">×</button></div>' +
      '<div class="mdo-lfe-prev" style="background-color:' + esc(bg) + '"><img alt="Voorbeeld"></div>' +
      '<label class="mdo-check"><input type="checkbox" data-k="bg"' + (o.bg ? ' checked' : '') + (lf.an.bg ? '' : ' disabled') + '> Achtergrondvlak weghalen' + (lf.an.bg ? '' : ' <span class="mdo-cq-opt">(geen vlak gevonden)</span>') + '</label>' +
      '<label class="mdo-check mdo-lfe-inner"' + (lf.an.bg ? '' : ' hidden') + '><input type="checkbox" data-k="inner"' + (o.inner !== false ? ' checked' : '') + '> Ook ' + (lf.an.bg === 'white' ? 'het wit' : 'die kleur') + ' binnen het logo weghalen <span class="mdo-cq-opt">(uit als je logo bewust ' + (lf.an.bg === 'white' ? 'wit' : 'die kleur') + ' bevat)</span></label>' +
      '<label class="mdo-lfe-range"' + (lf.an.bg ? '' : ' hidden') + '>Hoe streng <input type="range" min="10" max="120" step="5" data-k="tol" value="' + o.tol + '"></label>' +
      '<div><span class="mdo-lbl">Kleur van het logo</span>' + seg('mono', [['', 'Origineel'], ['#FFFFFF', 'Wit'], ['#000000', 'Zwart'], ['own', 'Eigen kleur']], col(o.mono)) +
      '<input type="color" data-k="monoc" value="' + (o.mono && col(o.mono) === 'own' ? o.mono : '#DF3550') + '"' + (col(o.mono) === 'own' ? '' : ' hidden') + '></div>' +
      '<div><span class="mdo-lbl">Rand eromheen</span>' + seg('outline', [['', 'Geen'], ['thin', 'Dun'], ['thick', 'Dik']], o.outline || '') +
      seg('outlineColor', [['#FFFFFF', 'Wit'], ['#000000', 'Zwart'], ['own', 'Eigen kleur']], col(o.outlineColor || '#FFFFFF')) +
      '<input type="color" data-k="ringc" value="' + (o.outlineColor && col(o.outlineColor) === 'own' ? o.outlineColor : '#DF3550') + '"' + (col(o.outlineColor || '#FFFFFF') === 'own' ? '' : ' hidden') + '></div>' +
      '<label class="mdo-check"><input type="checkbox" data-k="trim"' + (o.trim ? ' checked' : '') + '> Lege rand eraf</label>' +
      '<div class="mdo-lfix-btns"><button type="button" class="button alt" data-x="apply">Toepassen</button><button type="button" class="mdo-pill" data-x="cancel">Annuleren</button></div></div>';
    var prev = ov.querySelector('.mdo-lfe-prev img'), timer = null;
    var ownMono = ov.querySelector('[data-k="monoc"]'), ownRing = ov.querySelector('[data-k="ringc"]');
    var ringSeg = ov.querySelector('[data-name="outlineColor"]');
    function sync() {
      ringSeg.hidden = !o.outline;
      ownRing.hidden = !o.outline || col(o.outlineColor) !== 'own';
      ownMono.hidden = col(o.mono) !== 'own';
      clearTimeout(timer);
      timer = setTimeout(function () { try { prev.src = LF.process(lf.img, o, 600).toDataURL('image/png'); } catch (e) {} }, 60);
    }
    ov.addEventListener('click', function (e) {
      if (e.target === ov || e.target.closest('.mdo-sheet-x') || e.target.closest('[data-x="cancel"]')) { ov.remove(); return; }
      if (e.target.closest('[data-x="apply"]')) { ov.remove(); lfApply(fs, o); return; }
      var b = e.target.closest('.mdo-lfe-seg button'); if (!b) return;
      var grp = b.parentNode, name = grp.getAttribute('data-name'), v = b.getAttribute('data-v');
      grp.querySelectorAll('button').forEach(function (x) { x.classList.toggle('is-on', x === b); });
      if (name === 'mono') {
        o.mono = v === 'own' ? ownMono.value.toUpperCase() : v;
        if (v && lf.an.bg && !o.bg) { o.bg = true; var cb2 = ov.querySelector('[data-k="bg"]'); if (cb2) cb2.checked = true; }
      }
      else if (name === 'outline') {
        o.outline = v; if (v && !o.outlineColor) o.outlineColor = '#FFFFFF';
        if (v && lf.an.bg && !o.bg) { o.bg = true; var cb = ov.querySelector('[data-k="bg"]'); if (cb) cb.checked = true; }
      }
      else if (name === 'outlineColor') o.outlineColor = v === 'own' ? ownRing.value.toUpperCase() : v;
      sync();
    });
    ov.addEventListener('input', function (e) {
      var k = e.target.getAttribute('data-k');
      if (k === 'bg' || k === 'trim' || k === 'inner') o[k] = e.target.checked;
      else if (k === 'tol') o.tol = parseInt(e.target.value, 10);
      else if (k === 'monoc') o.mono = e.target.value.toUpperCase();
      else if (k === 'ringc') o.outlineColor = e.target.value.toUpperCase();
      sync();
    });
    ov.addEventListener('keydown', function (e) { if (e.key === 'Escape') ov.remove(); });
    document.body.appendChild(ov);
    sync();
  }

  // ---------- bestellen ----------
  function printsOut() {
    return selections().map(function (s) {
      return {
        position: s.opt.pos.id, tech: s.opt.tech.id, colours: s.colours, mode: s.fs.mode, w: s.w, h: s.h,
        logo: s.fs.logo ? s.fs.logo.token : '', logoname: s.fs.logo ? s.fs.logo.name : '',
        logo_orig: s.fs.logo && s.fs.logo.orig ? s.fs.logo.orig.token : '', logo_orig_name: s.fs.logo && s.fs.logo.orig ? s.fs.logo.orig.name : '',
        logo_edits: s.fs.logo && s.fs.logo.orig ? s.fs.logo.edits : '',
        logo_vec: s.fs.logo && s.fs.myVec && !s.fs.logo.orig && s.fs.logo.preview === s.fs.myVecFor ? s.fs.myVec.token : '',
        text: s.fs.text, font: s.fs.font, ink: inkOf(s.fs), pms: s.fs.pms, rot: s.rot, al: s.al, va: s.va
      };
    });
  }
  root.addEventListener('click', function (e) {
    if (!e.target.closest('.mdo-buy')) return;
    var pending = selections().some(function (s) { return s.fs.logo && !s.fs.logo.token; });
    if (pending) { alert('Je logo wordt nog geüpload. Wacht een paar seconden en probeer het dan opnieuw.'); return; }
    var color = cfg.colors[st.color];
    var prints = printsOut();
    form.querySelector('[name="variation_id"]').value = color.id;
    var cfgOut = { prints: prints, note: st.note };
    if (color.sizes) {
      if (!sizeTotal()) return;
      cfgOut.sizes = {};
      color.sizes.forEach(function (sz) { if ((st.sizes[sz.size] | 0) > 0) cfgOut.sizes[sz.size] = st.sizes[sz.size] | 0; });
      st.qty = sizeTotal();
    }
    form.querySelector('[name="mdo_config"]').value = JSON.stringify(cfgOut);
    form.querySelector('[name="quantity"]').value = st.qty;
    form.querySelectorAll('.mdo-attr').forEach(function (n) { n.remove(); });
    Object.keys(color.attrs).forEach(function (k) {
      var i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = color.attrs[k]; i.className = 'mdo-attr'; form.appendChild(i);
    });
    if (cfg.edit) hidden('mdo_replace', cfg.edit.key);
    var btn = e.target.closest('.mdo-buy'), sent = false;
    btn.disabled = true;
    var go = function (layer) {
      if (sent) return; sent = true;
      hidden('mdo_thumb', layer ? JSON.stringify(layer) : '');
      if (cfg.edit && cfg.edit.order) { saveOrderLine(btn); return; }
      form.submit();
    };
    setTimeout(function () { go(null); }, 3000); // plaatje niet gelukt: gewoon doorgaan
    try { artLayer(go); } catch (x) { go(null); }
  });
  // Bestelregel bijwerken (vanuit Mijn account / bedankpagina) in plaats van in de winkelwagen leggen.
  function saveOrderLine(btn) {
    var O = cfg.edit.order, fd = new FormData();
    fd.append('action', 'mdo_order_line'); fd.append('nonce', O.nonce);
    fd.append('order', O.id); fd.append('item', O.item); fd.append('key', O.key);
    if (O.admin) fd.append('mdo_admin', '1');
    if (O.copy) fd.append('mdo_copy', '1');
    ['variation_id', 'quantity', 'mdo_config', 'mdo_thumb'].forEach(function (n) { var i = form.querySelector('[name="' + n + '"]'); if (i) fd.append(n, i.value); });
    var msg = root.querySelector('.mdo-oe-msg');
    if (!msg) { msg = document.createElement('p'); msg.className = 'mdo-oe-msg'; btn.parentNode.insertBefore(msg, btn.nextSibling); }
    msg.className = 'mdo-oe-msg'; msg.textContent = 'Opslaan…';
    fetch(O.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      if (r && r.success && r.data && r.data.redirect) { location.href = r.data.redirect; return; }
      btn.disabled = false; msg.className = 'mdo-oe-msg is-err'; msg.textContent = (r && r.data) || 'Opslaan lukte niet. Probeer het opnieuw.';
    }).catch(function () { btn.disabled = false; msg.className = 'mdo-oe-msg is-err'; msg.textContent = 'Opslaan lukte niet. Controleer je verbinding.'; });
  }
  if (cfg.edit && cfg.edit.order && !document.querySelector('.mdo-oe-banner')) {
    var bn = document.createElement('div'); bn.className = 'mdo-oe-banner';
    bn.innerHTML = cfg.edit.order.copy
      ? '<strong>Beheer: nieuwe regel voor bestelling #' + esc(cfg.edit.order.num) + '</strong><span>Je begint met een kopie van de bestaande regel. Pas kleur, aantal, logo en opdruk aan; bij opslaan komt dit er als extra regel bij en blijft de oorspronkelijke staan. <a href="' + esc(cfg.edit.order.back) + '">Terug zonder opslaan</a></span>'
      : cfg.edit.order.admin
      ? '<strong>Beheer: je past regel aan van bestelling #' + esc(cfg.edit.order.num) + '</strong><span>Alles kan, ook aantal, kleur en techniek. Prijs en totaal worden opnieuw berekend; de klant krijgt hier geen mail van. <a href="' + esc(cfg.edit.order.back) + '">Terug zonder opslaan</a></span>'
      : '<strong>Je past het ontwerp aan van ' + (cfg.edit.order.free ? 'offerteaanvraag' : 'bestelling') + ' #' + esc(cfg.edit.order.num) + '</strong><span>' + (cfg.edit.order.free ? 'Je kunt alles aanpassen, ook aantal en techniek.' : 'Je kunt logo, positie, formaat en tekst aanpassen. Wijzigingen die de prijs veranderen gaan via ons.') + ' <a href="' + esc(cfg.edit.order.back) + '">Terug zonder opslaan</a></span>';
    root.parentNode.insertBefore(bn, root);
  }
  function hidden(name, value) {
    var i = form.querySelector('input[name="' + name + '"]');
    if (!i) { i = document.createElement('input'); i.type = 'hidden'; i.name = name; form.appendChild(i); }
    i.value = value;
  }

  // ---------- plaatje voor de winkelwagen ----------
  // Alleen de opdruk (transparant), op de maat van het drukvlak. De server zet hem op de productfoto.
  function artLayer(done) {
    var list = selections();
    if (!list.length) return done(null);
    var cur = faceByKey(st.face), s = null;
    list.forEach(function (x) { if (!s && cur && x.face.key === cur.key) s = x; });
    s = s || list[0];
    var fs = s.fs, pos = s.opt.pos, b = pos.box;
    if (!b || b.length < 4) return done(null);
    var bw = b[2] - b[0], bh = b[3] - b[1];
    if (!(bw > 0 && bh > 0)) return done(null);
    var k = 600 / Math.max(bw, bh), W = Math.max(1, Math.round(bw * k)), H = Math.max(1, Math.round(bh * k));
    var aw = W * Math.min(1, s.w / pos.w), ah = H * Math.min(1, s.h / pos.h);
    var x0 = s.al === 'l' ? 0 : s.al === 'r' ? W - aw : (W - aw) / 2;
    var y0 = s.va === 't' ? 0 : s.va === 'b' ? H - ah : (H - ah) / 2;
    var vert = !!s.d.vertical, cw = vert ? ah : aw, ch = vert ? aw : ah;
    var effect = effectOf(s.opt.tech.id);
    var lightInk = (fs.mode === 'text' && !effect && !isDarkHex(inkOf(fs))) || (fs.mode !== 'text' && !effect && logoHasLight(fs));
    var c = document.createElement('canvas'); c.width = W; c.height = H;
    var ctx = c.getContext('2d');
    function finish(src) {
      ctx.save();
      ctx.translate(x0 + aw / 2, y0 + ah / 2);
      ctx.rotate((s.rot || 0) * Math.PI / 180);
      ctx.drawImage(src, -src.width / 2, -src.height / 2);
      ctx.restore();
      done({ pos: pos.id, art: c.toDataURL('image/png'), blend: isDark() || lightInk ? 0 : 1 });
    }
    // Inhoud op ware grootte binnen cw × ch, met de kleur zoals in het voorbeeld.
    var t = document.createElement('canvas'), tx = t.getContext('2d');
    if (fs.mode === 'text') {
      var tb = textBox(fs), f = Math.min(cw / tb.vbw, ch / 100);
      t.width = Math.max(1, Math.round(tb.vbw * f)); t.height = Math.max(1, Math.round(100 * f));
      tx.font = '700 ' + (84 * f) + 'px ' + FONTS[fs.font][1];
      tx.textAlign = 'center'; tx.textBaseline = 'alphabetic';
      tx.fillStyle = effectInk(effect) || inkOf(fs);
      tx.fillText(tb.txt, t.width / 2, 74 * f);
      return finish(t);
    }
    var own = !!fs.logo, src = own ? fs.logo.preview : demoSrc;
    if ((own && !src) || (!own && !myLogo)) {
      // Bijv. PDF/AI/EPS, of nog geen logo (later aanleveren): geen voorbeeld in de browser. Toon dan een stippelvlak met de bestandsnaam,
      // zodat de winkelwagen wel laat zien waar het logo komt.
      t.width = Math.max(1, Math.round(cw)); t.height = Math.max(1, Math.round(ch));
      tx.setLineDash([Math.max(4, cw / 30), Math.max(3, cw / 45)]);
      tx.lineWidth = Math.max(2, cw / 120);
      tx.strokeStyle = isDark() ? 'rgba(255,255,255,.9)' : 'rgba(97,35,224,.9)';
      tx.strokeRect(tx.lineWidth, tx.lineWidth, t.width - 2 * tx.lineWidth, t.height - 2 * tx.lineWidth);
      var label = 'Jouw logo', fsz = Math.max(10, Math.min(t.height * 0.32, t.width / (label.length * 0.62)));
      tx.font = '700 ' + fsz + 'px Poppins, sans-serif'; tx.textAlign = 'center'; tx.textBaseline = 'middle';
      tx.fillStyle = tx.strokeStyle; tx.fillText(label, t.width / 2, t.height / 2);
      return finish(t);
    }
    if (!src) src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(demoLogo(isDark(), effect).replace('<svg ', '<svg xmlns="http://www.w3.org/2000/svg" width="440" height="220" '));
    var im = new Image();
    im.onload = function () {
      try {
        var iw = im.naturalWidth || 440, ih = im.naturalHeight || 220, f = Math.min(cw / iw, ch / ih);
        t.width = Math.max(1, Math.round(iw * f)); t.height = Math.max(1, Math.round(ih * f));
        tx.drawImage(im, 0, 0, t.width, t.height);
        var ink = null, alpha = 1;
        if (effect === 'engrave') { ink = isDark() ? [201, 205, 210] : [90, 94, 100]; alpha = 0.9; }
        else if (effect === 'deboss') { ink = isDark() ? [255, 255, 255] : [0, 0, 0]; alpha = isDark() ? 0.18 : 0.28; }
        else if (!own && demoMono(fs, s.opt.tech)) ink = isDark() ? [255, 255, 255] : [29, 26, 46];
        if (ink) {
          var d = tx.getImageData(0, 0, t.width, t.height), p = d.data;
          for (var i = 0; i < p.length; i += 4) { p[i] = ink[0]; p[i + 1] = ink[1]; p[i + 2] = ink[2]; p[i + 3] = Math.round(p[i + 3] * alpha); }
          tx.putImageData(d, 0, 0);
        }
        finish(t);
      } catch (x) { done(null); }
    };
    im.onerror = function () { done(null); };
    im.src = src;
  }

  // Vanuit de filters: ?aantal=250&kleur=03 (gekozen aantal en kleur meenemen).
  var urlQty = 0;
  try {
    var up = new URLSearchParams(location.search), uk = String(up.get('kleur') || '').toLowerCase();
    urlQty = parseInt(up.get('aantal'), 10) || 0;
    if (uk) cfg.colors.forEach(function (c, i) { if (String(c.code || '').toLowerCase() === uk) st.color = i; });
  } catch (e) {}
  if (cfg.colors[st.color] && cfg.colors[st.color].sizes) st.qty = 1;
  else if (urlQty > 0) { st.qty = urlQty; st.touched = true; }
  // Vanuit de winkelwagen ("Wijzigen"): het ontwerp van die regel terugzetten.
  if (cfg.edit) {
    var E = cfg.edit, M = E.mdo || {}, firstFace = null;
    cfg.colors.forEach(function (c, i) { if (+c.id === +E.variation) st.color = i; });
    Object.keys(st.faces).forEach(function (k) { st.faces[k].on = false; });
    (M.prints || []).forEach(function (p) {
      cfg.faces.forEach(function (f) {
        f.positions.forEach(function (ps) {
          if (ps.id !== p.position) return;
          var fs = st.faces[f.key];
          fs.on = true; fs.pick = p.position + '|' + p.tech; fs.mode = p.mode === 'text' ? 'text' : 'logo';
          fs.colours = p.full ? 'fc' : String(p.colours || 1); fs.text = p.text || ''; fs.font = FONTS[p.font] ? p.font : 'poppins';
          fs.ink = p.ink || null; fs.pms = p.pms || ''; fs.rot = p.rot | 0; fs.al = p.al || 'c'; fs.va = p.va || 'm';
          fs.size = Math.round(((p.rot | 0) % 180 ? p.h : p.w)) || null;
          var lb = String(E.logoBase || '').replace(/^https?:/, location.protocol); // zelfde schema als de pagina (anders geblokkeerd)
          // Voorbeeld van het klantlogo: plaatje direct, SVG direct, PDF/EPS/AI via de omgezette .png die bij het uploaden is gemaakt.
          var pv = function (t) { return /\.(png|jpe?g|gif|webp|svg)$/i.test(t) ? lb + t : /\.(pdf|eps|ai)$/i.test(t) ? lb + t + '.png' : ''; };
          if (p.logo) fs.logo = { name: p.logoname || 'logo', token: p.logo, preview: pv(p.logo) };
          if (p.logo && p.logo_orig) {
            fs.logo.orig = { name: p.logo_orig_name || 'logo', token: p.logo_orig, preview: pv(p.logo_orig) };
            fs.logo.edits = p.logo_edits || 'aangepast';
          }
          if (fs.logo) { fs.colOwn = true; lfStart(fs, fs.logo.orig ? fs.logo.orig.preview : fs.logo.preview, true); }
          if (fs.mode === 'text') loadFont(fs.font);
          if (!firstFace) firstFace = f.key;
        });
      });
    });
    if (firstFace) st.face = firstFace;
    st.note = M.note || '';
    if (M.sizes) { st.sizes = {}; M.sizes.forEach(function (z) { st.sizes[z.size] = z.qty | 0; }); st.qty = sizeTotal(); }
    else if (E.qty > 0) st.qty = E.qty;
    st.touched = true;
  }
  render();
  loadFont('poppins');
  loadDemo();
  // Incl./excl. btw omzetten zonder herladen (je ontwerp blijft staan).
  function applyBtw(mode) {
    var incl = mode === 'incl';
    cfg.tax = incl && cfg.taxRate > 0 ? Math.round((1 + cfg.taxRate) * 10000) / 10000 : 1;
    cfg.taxLabel = cfg.taxRate > 0 ? (incl ? 'incl. btw' : 'excl. btw') : '';
    cfg.btw = String(cfg.btw || '').replace(/ class="is-on" aria-current="true"/g, '').replace(new RegExp('(mdo_btw=' + mode + '[^"]*")'), '$1 class="is-on" aria-current="true"');
  }
  // Terug met de knop van de browser: koopknop weer bruikbaar maken.
  // Vergrootglas op de voorbeeldafbeelding: knop schakelt in, daarna volgt het detail de muis (of je vinger).
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-zoomtog]'); if (!b) return;
    e.preventDefault(); e.stopPropagation();
    window.MDO_ZOOM = !window.MDO_ZOOM;
    document.querySelectorAll('.mdo-preview').forEach(function (p) { p.classList.toggle('is-zoom', !!window.MDO_ZOOM); });
  }, true);
  document.addEventListener('pointermove', function (e) {
    var p = e.target.closest && e.target.closest('.mdo-preview.is-zoom'); if (!p) return;
    var r = p.getBoundingClientRect();
    p.style.setProperty('--zx', Math.max(0, Math.min(100, (e.clientX - r.left) / r.width * 100)) + '%');
    p.style.setProperty('--zy', Math.max(0, Math.min(100, (e.clientY - r.top) / r.height * 100)) + '%');
  });
  window.addEventListener('pageshow', function (e) { if (e.persisted) render(); });
  document.addEventListener('mdo-btw', function (e) { e.preventDefault(); applyBtw(e.detail); render(); });
  var ck = /(?:^|; )mdo_btw=(incl|excl)/.exec(document.cookie);
  if (ck && cfg.btw && (ck[1] === 'incl') !== ((cfg.tax || 1) > 1)) { applyBtw(ck[1]); render(); }
})();
