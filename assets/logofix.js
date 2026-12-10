/* Logo nakijken en verbeteren in de browser (PNG/JPG/WEBP/GIF): achtergrond weghalen, bijsnijden, één kleur, rand.
 * Alles gebeurt lokaal op een canvas; het origineel blijft ongewijzigd. Gebruikt door configurator.js. */
(function () {
  'use strict';
  var MAX = 1600; // langste zijde voor bewerken; grotere logo's worden verkleind (ruim genoeg voor voorbeeld en controle)

  function canvasOf(img, max) {
    var w = img.naturalWidth || img.width, h = img.naturalHeight || img.height;
    var f = Math.min(1, (max || MAX) / Math.max(w, h));
    var c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(w * f)); c.height = Math.max(1, Math.round(h * f));
    c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
    return c;
  }
  function lum(r, g, b) { return (0.299 * r + 0.587 * g + 0.114 * b) / 255; }

  /** Randkleur: als de rand (vrijwel) één dekkende kleur is, is dat waarschijnlijk een achtergrondvlak. */
  function borderColor(d, w, h) {
    var n = 0, opaque = 0, r = 0, g = 0, b = 0, pts = [];
    function at(x, y) { var i = (y * w + x) * 4; pts.push(i); }
    var step = Math.max(1, Math.round((w + h) / 400));
    for (var x = 0; x < w; x += step) { at(x, 0); at(x, h - 1); }
    for (var y = 0; y < h; y += step) { at(0, y); at(w - 1, y); }
    pts.forEach(function (i) { n++; if (d[i + 3] > 200) { opaque++; r += d[i]; g += d[i + 1]; b += d[i + 2]; } });
    if (!n || opaque / n < 0.9) return null; // rand is al (deels) transparant
    r /= opaque; g /= opaque; b /= opaque;
    var close = 0;
    pts.forEach(function (i) { if (Math.abs(d[i] - r) + Math.abs(d[i + 1] - g) + Math.abs(d[i + 2] - b) < 60) close++; });
    if (close / n < 0.85) return null; // rand is geen egaal vlak (bijv. een foto)
    return [Math.round(r), Math.round(g), Math.round(b)];
  }

  /** Wat valt er op aan dit logo? */
  function analyze(img) {
    var c = canvasOf(img, 400), ctx = c.getContext('2d'), w = c.width, h = c.height;
    var d = ctx.getImageData(0, 0, w, h).data;
    var bg = borderColor(d, w, h);
    var white = bg && bg[0] > 225 && bg[1] > 225 && bg[2] > 225;
    // Na het weghalen van het vlak: hoe licht is het logo zelf, en hoeveel lege rand is er?
    var p = process(img, { bg: !!bg, tol: 40, trim: false }, 400);
    var pd = p.getContext('2d').getImageData(0, 0, p.width, p.height).data;
    var sum = 0, cnt = 0, minX = p.width, minY = p.height, maxX = -1, maxY = -1;
    for (var y = 0; y < p.height; y++) for (var x = 0; x < p.width; x++) {
      var i = (y * p.width + x) * 4;
      if (pd[i + 3] > 128) {
        sum += lum(pd[i], pd[i + 1], pd[i + 2]); cnt++;
        if (x < minX) minX = x; if (x > maxX) maxX = x; if (y < minY) minY = y; if (y > maxY) maxY = y;
      }
    }
    var used = cnt ? ((maxX - minX + 1) * (maxY - minY + 1)) / (p.width * p.height) : 1;
    var col = colours(pd, p.width, p.height);
    return {
      colors: col.colors,             // de duidelijke kleuren in het logo (hex), grootste eerst
      photo: col.photo,               // foto of kleurverloop: geen telbaar aantal kleuren
      w: img.naturalWidth || img.width, h: img.naturalHeight || img.height,
      bg: bg ? (white ? 'white' : 'colour') : '',
      light: cnt ? sum / cnt : 0.5,   // gemiddelde helderheid van het logo (0 = zwart, 1 = wit)
      empty: cnt ? 1 - used : 0,      // aandeel lege rand
      blank: !cnt
    };
  }

  /** Kleuren tellen: groeperen in vakjes, randpixels (anti-aliasing) en kleine stukjes negeren. */
  function colours(pd, w, h) {
    var buckets = {}, total = 0, i, k;
    // Alleen pixels midden in een vlak tellen: randpixels zijn mengkleuren (anti-aliasing, JPG-ruis).
    var same = function (a, b) { return pd[b + 3] >= 200 && Math.abs(pd[a] - pd[b]) + Math.abs(pd[a + 1] - pd[b + 1]) + Math.abs(pd[a + 2] - pd[b + 2]) < 40; };
    for (i = 0; i < pd.length; i += 4) {
      if (pd[i + 3] < 200) continue;
      var px = (i / 4) % w, py = Math.floor(i / 4 / w);
      if (px < 1 || py < 1 || px >= w - 1 || py >= h - 1) continue;
      if (!same(i, i - 4) || !same(i, i + 4) || !same(i, i - 4 * w) || !same(i, i + 4 * w)) continue;
      k = ((pd[i] >> 4) << 8) | ((pd[i + 1] >> 4) << 4) | (pd[i + 2] >> 4);
      var b = buckets[k] || (buckets[k] = { n: 0, r: 0, g: 0, b: 0 });
      b.n++; b.r += pd[i]; b.g += pd[i + 1]; b.b += pd[i + 2]; total++;
    }
    if (!total) return { colors: [], photo: false };
    var list = Object.keys(buckets).map(function (key) { return buckets[key]; }).sort(function (a, b) { return b.n - a.n; });
    var cl = [];
    list.forEach(function (b) {
      var r = b.r / b.n, g = b.g / b.n, bl = b.b / b.n, hit = null;
      for (var j = 0; j < cl.length; j++) {
        var c = cl[j];
        if (Math.abs(c.r / c.n - r) + Math.abs(c.g / c.n - g) + Math.abs(c.b / c.n - bl) < 90) { hit = c; break; }
      }
      if (hit) { hit.n += b.n; hit.r += b.r; hit.g += b.g; hit.b += b.b; }
      else cl.push({ n: b.n, r: b.r, g: b.g, b: b.b });
    });
    cl.sort(function (a, b) { return b.n - a.n; });
    var sig = cl.filter(function (c) { return c.n / total >= 0.006; }); // ook dunne lijnen in een eigen kleur tellen mee
    var covered = sig.reduce(function (s, c) { return s + c.n; }, 0) / total;
    // Kleurverloop of foto: veel verschillende tinten nodig om het grootste deel van het logo te dekken.
    var acc = 0, spread = 0;
    for (var q = 0; q < list.length && acc < 0.8 * total; q++) { acc += list[q].n; spread++; }
    var hex = function (c) {
      return '#' + [c.r / c.n, c.g / c.n, c.b / c.n].map(function (v) { var x = Math.round(v).toString(16); return x.length < 2 ? '0' + x : x; }).join('').toUpperCase();
    };
    return { colors: sig.slice(0, 6).map(hex), photo: sig.length > 5 || spread >= 14 || covered < 0.8 };
  }

  /**
   * Rand weghalen: zoek de kleur die het vaakst direct naast doorzichtig ligt (de rand), en haal vanaf de buitenkant
   * pixels in die kleur weg tot een maximale dikte. strength: 1-10 (dikte in procenten van het logo).
   */
  function stripOutline(d, w, h, strength) {
    var n = w * h, i, k, x, y;
    var opaque = function (p) { return d[p * 4 + 3] > 128; };
    var edge = function (p) {
      x = p % w; y = (p - x) / w;
      return (x > 0 && !opaque(p - 1)) || (x < w - 1 && !opaque(p + 1)) || (y > 0 && !opaque(p - w)) || (y < h - 1 && !opaque(p + w)) || x === 0 || y === 0 || x === w - 1 || y === h - 1;
    };
    var buckets = {}, best = null;
    for (i = 0; i < n; i++) {
      if (!opaque(i) || !edge(i)) continue;
      k = ((d[i * 4] >> 4) << 8) | ((d[i * 4 + 1] >> 4) << 4) | (d[i * 4 + 2] >> 4);
      var b = buckets[k] || (buckets[k] = { n: 0, r: 0, g: 0, b: 0 });
      b.n++; b.r += d[i * 4]; b.g += d[i * 4 + 1]; b.b += d[i * 4 + 2];
      if (!best || b.n > best.n) best = b;
    }
    if (!best) return;
    var rc = [best.r / best.n, best.g / best.n, best.b / best.n];
    var close = function (p) { var o = p * 4; return Math.abs(d[o] - rc[0]) + Math.abs(d[o + 1] - rc[1]) + Math.abs(d[o + 2] - rc[2]) < 80; };
    var max = Math.max(2, Math.round(Math.max(w, h) * (Math.max(1, Math.min(10, strength)) / 100)));
    var dist = new Int16Array(n), q = [], head = 0;
    for (i = 0; i < n; i++) if (opaque(i) && close(i) && edge(i)) { dist[i] = 1; q.push(i); }
    while (head < q.length) {
      var p = q[head++]; if (dist[p] >= max) continue;
      x = p % w; y = (p - x) / w;
      var nb = [x > 0 ? p - 1 : -1, x < w - 1 ? p + 1 : -1, y > 0 ? p - w : -1, y < h - 1 ? p + w : -1];
      for (var j = 0; j < 4; j++) { var t = nb[j]; if (t >= 0 && !dist[t] && opaque(t) && close(t)) { dist[t] = dist[p] + 1; q.push(t); } }
    }
    for (i = 0; i < q.length; i++) d[q[i] * 4 + 3] = 0;
    // zachte overgang: halfdoorzichtige randpixels die nu los hangen ook weg
    for (i = 0; i < n; i++) if (d[i * 4 + 3] > 0 && d[i * 4 + 3] <= 128 && edge(i)) d[i * 4 + 3] = 0;
  }

  /** Afstand tot de dichtstbijzijnde logo-pixel (chamfer 3-4), voor de rand. */
  function distance(alpha, w, h) {
    var INF = 1e9, D = new Float32Array(w * h), x, y, i;
    for (i = 0; i < w * h; i++) D[i] = alpha[i] > 128 ? 0 : INF;
    for (y = 0; y < h; y++) for (x = 0; x < w; x++) {
      i = y * w + x; var v = D[i];
      if (x > 0) v = Math.min(v, D[i - 1] + 3);
      if (y > 0) { v = Math.min(v, D[i - w] + 3); if (x > 0) v = Math.min(v, D[i - w - 1] + 4); if (x < w - 1) v = Math.min(v, D[i - w + 1] + 4); }
      D[i] = v;
    }
    for (y = h - 1; y >= 0; y--) for (x = w - 1; x >= 0; x--) {
      i = y * w + x; var u = D[i];
      if (x < w - 1) u = Math.min(u, D[i + 1] + 3);
      if (y < h - 1) { u = Math.min(u, D[i + w] + 3); if (x < w - 1) u = Math.min(u, D[i + w + 1] + 4); if (x > 0) u = Math.min(u, D[i + w - 1] + 4); }
      D[i] = u;
    }
    return D; // in derde pixels
  }

  function hexRgb(hex) { return [parseInt(hex.substr(1, 2), 16), parseInt(hex.substr(3, 2), 16), parseInt(hex.substr(5, 2), 16)]; }

  /**
   * opts: strip (bestaande rand weghalen, 1-10), bg (vlak weghalen), inner (ook vlakkleur binnen het logo, standaard aan), tol (0-120), mono (#hex of ''), outline ('' | 'thin' | 'thick'), outlineColor (#hex), trim (bool)
   * Geeft een canvas terug.
   */
  function process(img, opts, max) {
    var src = canvasOf(img, max || MAX), w = src.width, h = src.height;
    var ctx = src.getContext('2d'), id = ctx.getImageData(0, 0, w, h), d = id.data, i, x, y;

    // 1. Achtergrondvlak weghalen: alleen wat aan de rand vastzit (de binnenkant van een "O" blijft).
    var bc = opts.bg ? borderColor(d, w, h) : null;
    if (opts.bg) {
      if (bc) {
        var tol = Math.max(5, opts.tol || 40), soft = tol * 1.8, seen = new Uint8Array(w * h), stack = [];
        var diff = function (k) { return Math.abs(d[k] - bc[0]) + Math.abs(d[k + 1] - bc[1]) + Math.abs(d[k + 2] - bc[2]); };
        var push = function (px, py) { var k = py * w + px; if (!seen[k]) { seen[k] = 1; stack.push(k); } };
        for (x = 0; x < w; x++) { push(x, 0); push(x, h - 1); }
        for (y = 0; y < h; y++) { push(0, y); push(w - 1, y); }
        while (stack.length) {
          var k = stack.pop(), o = k * 4, df = diff(o);
          if (df > soft) continue;
          if (df <= tol) d[o + 3] = 0;
          else { d[o + 3] = Math.min(d[o + 3], Math.round(255 * (df - tol) / (soft - tol))); continue; } // zachte overgang, niet verder vullen
          var px = k % w, py = (k - px) / w;
          if (px > 0) push(px - 1, py); if (px < w - 1) push(px + 1, py);
          if (py > 0) push(px, py - 1); if (py < h - 1) push(px, py + 1);
        }
      }
    }
    // 1a. Bestaande rand om het logo weghalen: de buitenste laag in één kleur, gezien vanaf de doorzichtige kant.
    if (opts.strip) stripOutline(d, w, h, opts.strip);

    // 1b. Ook het wit (de vlakkleur) binnen het logo weghalen: tussen lijnen, in een "O". Standaard aan; uit te zetten
    //     voor logo's met bewust wit erin (witte tekst in een donker vlak). Bij één kleur altijd, anders wordt het een dichte vorm.
    if (opts.mono || opts.inner !== false) {
      if (opts.bg && bc) {
        var t2 = Math.max(5, opts.tol || 40), s2 = t2 * 1.8;
        for (i = 0; i < d.length; i += 4) {
          var df2 = Math.abs(d[i] - bc[0]) + Math.abs(d[i + 1] - bc[1]) + Math.abs(d[i + 2] - bc[2]);
          if (df2 <= t2) d[i + 3] = 0;
          else if (df2 < s2) d[i + 3] = Math.min(d[i + 3], Math.round(255 * (df2 - t2) / (s2 - t2)));
        }
      }
    }
    if (opts.mono) {
      var m = hexRgb(opts.mono);
      for (i = 0; i < d.length; i += 4) { d[i] = m[0]; d[i + 1] = m[1]; d[i + 2] = m[2]; }
    }
    ctx.putImageData(id, 0, 0);

    // 3. Rand eromheen (dikte naar verhouding van het logo).
    var out = src;
    if (opts.outline) {
      var r = Math.max(2, Math.round(Math.max(w, h) * (opts.outline === 'thick' ? 0.035 : 0.018)));
      var W = w + 2 * r, H = h + 2 * r, big = document.createElement('canvas');
      big.width = W; big.height = H;
      var bctx = big.getContext('2d');
      var alpha = new Uint8Array(W * H);
      for (y = 0; y < h; y++) for (x = 0; x < w; x++) alpha[(y + r) * W + x + r] = d[(y * w + x) * 4 + 3];
      var D = distance(alpha, W, H), ring = bctx.createImageData(W, H), rd = ring.data, oc = hexRgb(opts.outlineColor || '#FFFFFF');
      for (i = 0; i < W * H; i++) {
        var dist = D[i] / 3, a = dist <= r ? 255 : dist <= r + 1 ? Math.round(255 * (r + 1 - dist)) : 0;
        if (a) { rd[i * 4] = oc[0]; rd[i * 4 + 1] = oc[1]; rd[i * 4 + 2] = oc[2]; rd[i * 4 + 3] = a; }
      }
      bctx.putImageData(ring, 0, 0);
      bctx.drawImage(src, r, r);
      out = big;
    }
    // 4. Lege rand eraf.
    if (opts.trim) {
      var oc2 = out.getContext('2d'), od = oc2.getImageData(0, 0, out.width, out.height).data;
      var minX = out.width, minY = out.height, maxX = -1, maxY = -1;
      for (y = 0; y < out.height; y++) for (x = 0; x < out.width; x++) {
        if (od[(y * out.width + x) * 4 + 3] > 8) { if (x < minX) minX = x; if (x > maxX) maxX = x; if (y < minY) minY = y; if (y > maxY) maxY = y; }
      }
      if (maxX >= 0 && (minX > 0 || minY > 0 || maxX < out.width - 1 || maxY < out.height - 1)) {
        var tw = maxX - minX + 1, th = maxY - minY + 1, t = document.createElement('canvas');
        t.width = tw; t.height = th; t.getContext('2d').drawImage(out, minX, minY, tw, th, 0, 0, tw, th);
        out = t;
      }
    }
    return out;
  }

  window.MDO_LOGOFIX = { analyze: analyze, process: process };
})();
