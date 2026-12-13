/* PromoFun – logo voorbereiden (knop "Mijn logo" bovenin).
 * Alles gebeurt in de browser van de bezoeker: achtergrond weg, bestaande rand weg, nieuwe rand, één kleur,
 * bijsnijden en vectoriseren (overtrekken naar SVG). Het resultaat wordt "mijn logo" en staat daarna op alle producten
 * en in de configurator ("Gebruik dit logo"). Gebruikt assets/logofix.js en (alleen bij vectoriseren) vendor/imagetracer.js. */
(function () {
  'use strict';
  var C = window.MDO_LOGOEDITOR || {}, LF = window.MDO_LOGOFIX;
  if (!LF) return;
  var KEY = 'mdo_mylogo', KEY_SRC = 'mdo_mylogo_src', KEY_OPT = 'mdo_mylogo_opts', KEY_SVG = 'mdo_mylogo_svg';

  function ls(k, v) {
    try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); return true; } catch (e) { return v === undefined ? null : false; }
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  // ---------- bibliotheek: meerdere logo's / varianten met een naam ----------
  // mdo_logos = [{ id, name, png, src (sleutel van het bronbestand), opts, svg }]; bronbestanden apart (mdo_logosrc_<sleutel>),
  // zodat varianten van hetzelfde logo het origineel delen. Het actieve logo staat daarnaast in mdo_mylogo (voor de rest van de site).
  var LIB = 'mdo_logos', LIB_ACT = 'mdo_mylogo_id';
  function uid() { return Date.now().toString(36) + Math.random().toString(36).slice(2, 6); }
  function lib() {
    var l = null; try { l = JSON.parse(ls(LIB) || 'null'); } catch (e) {}
    if (!Array.isArray(l)) {
      l = [];
      var own = ls(KEY);
      if (own) { // bestaand "mijn logo" overnemen
        var id = uid(), sk = id, op = {}; try { op = JSON.parse(ls(KEY_OPT) || '{}') || {}; } catch (e) {}
        if (ls(KEY_SRC)) ls('mdo_logosrc_' + sk, ls(KEY_SRC)); else sk = '';
        l.push({ id: id, name: 'Mijn logo', png: own, src: sk, opts: op, svg: ls(KEY_SVG) || '' });
        ls(LIB_ACT, id);
      }
      libPut(l);
    }
    return l;
  }
  function libPut(l) {
    var ok = ls(LIB, JSON.stringify(l));
    // Ongebruikte bronbestanden opruimen.
    var used = {}; l.forEach(function (v) { if (v.src) used[v.src] = 1; });
    try { for (var i = localStorage.length - 1; i >= 0; i--) { var k = localStorage.key(i); if (k && k.indexOf('mdo_logosrc_') === 0 && !used[k.slice(12)]) localStorage.removeItem(k); } } catch (e) {}
    return ok;
  }
  function libGet(id) { var l = lib(); for (var i = 0; i < l.length; i++) if (l[i].id === id) return l[i]; return null; }
  /** Een variant actief maken: die staat dan op alle producten. */
  function activate(v) {
    if (!v) return;
    if (window.MDO_LOGO && window.MDO_LOGO.set) window.MDO_LOGO.set(v.png); else ls(KEY, v.png);
    ls(LIB_ACT, v.id); ls(KEY_OPT, JSON.stringify(v.opts || {}));
    if (v.src && ls('mdo_logosrc_' + v.src)) ls(KEY_SRC, ls('mdo_logosrc_' + v.src)); else ls(KEY_SRC, null);
    if (v.svg) ls(KEY_SVG, v.svg); else ls(KEY_SVG, null);
    window.dispatchEvent(new Event('mdo:mylogo'));
  }
  window.MDO_LOGOLIB = { list: function () { return lib(); }, get: libGet, active: function () { return ls(LIB_ACT); }, activate: function (id) { activate(libGet(id)); } };

  // ---------- knop bovenin ----------
  function refreshButtons() {
    var own = ls(KEY);
    document.querySelectorAll('.mdo-hlogo, .mdo-mm-logo').forEach(function (b) {
      var im = b.querySelector('.mdo-hlogo-img');
      if (im) im.innerHTML = own ? '<img src="' + esc(own) + '" alt="">' : '<i class="fa fa-magic" aria-hidden="true"></i>';
      b.classList.toggle('has-logo', !!own);
    });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-mdo-logoeditor]');
    if (b) { e.preventDefault(); open(); }
  });
  window.addEventListener('mdo:mylogo', refreshButtons);
  if (document.readyState !== 'loading') refreshButtons(); else document.addEventListener('DOMContentLoaded', refreshButtons);

  // ---------- editor ----------
  var st = null, tracerLoading = null;

  function loadTracer(cb) {
    if (window.ImageTracer) { cb(); return; }
    if (!tracerLoading) {
      tracerLoading = [];
      var s = document.createElement('script'); s.src = C.tracer; s.async = true;
      s.onload = function () { var l = tracerLoading; tracerLoading = null; l.forEach(function (f) { f(); }); };
      s.onerror = function () { tracerLoading = null; alert('Vectoriseren kon niet worden geladen. Probeer het later opnieuw.'); };
      document.head.appendChild(s);
    }
    if (tracerLoading) tracerLoading.push(cb);
  }

  function open(id) {
    var l = lib(), cur = libGet(id || ls(LIB_ACT)) || l[0] || null;
    var src = cur ? (cur.src && ls('mdo_logosrc_' + cur.src)) || cur.png : null, opts = cur ? cur.opts || {} : {};
    st = { img: null, an: null, name: '', o: { bg: false, inner: true, tol: 40, strip: 0, mono: '', outline: '', outlineW: 4, outlineColor: '#FFFFFF', trim: true, vector: false, vcol: 0 }, svg: '', out: null, bgView: 'check' };
    if (cur && cur.src) Object.keys(opts).forEach(function (k) { if (k in st.o) st.o[k] = opts[k]; });
    st.id = cur ? cur.id : ''; st.srcKey = cur ? cur.src : ''; st.vname = cur ? cur.name : '';
    var ov = document.createElement('div');
    ov.className = 'mdo-le';
    ov.innerHTML = '<div class="mdo-le-in" role="dialog" aria-modal="true" aria-label="Logo voorbereiden">' +
      '<div class="mdo-le-head"><strong>Logo voorbereiden</strong><button type="button" class="mdo-le-x" aria-label="Sluiten">&times;</button></div>' +
      '<p class="mdo-le-intro">Maak je logo klaar voor bedrukking: achtergrond weg, rand erbij of eraf, in één kleur, of scherper maken. Daarna staat je logo op alle producten. Alles gebeurt op je eigen apparaat.</p>' +
      '<div class="mdo-le-body">' +
        '<div class="mdo-le-left">' +
          '<div class="mdo-le-prev is-check"><div class="mdo-le-empty"><label class="mdo-le-pick"><input type="file" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml" hidden><span class="mdo-le-btn">Kies je logo</span></label><span>PNG, JPG, WEBP of SVG. Sleep het bestand er ook gewoon op.</span></div><img alt="Voorbeeld van je logo" hidden></div>' +
          '<div class="mdo-le-bgs" role="group" aria-label="Achtergrond van het voorbeeld"><span>Bekijk op:</span>' +
            '<button type="button" data-bgv="check" class="is-on" aria-label="Ruitjes (doorzichtig)"><i class="sw sw-check"></i></button>' +
            '<button type="button" data-bgv="#FFFFFF" aria-label="Wit"><i class="sw" style="background:#fff"></i></button>' +
            '<button type="button" data-bgv="#1E1E1E" aria-label="Zwart"><i class="sw" style="background:#1E1E1E"></i></button>' +
            '<button type="button" data-bgv="#D9C7A5" aria-label="Beige"><i class="sw" style="background:#D9C7A5"></i></button>' +
            '<button type="button" data-bgv="#1F3B73" aria-label="Donkerblauw"><i class="sw" style="background:#1F3B73"></i></button></div>' +
          '<p class="mdo-le-info" aria-live="polite"></p>' +
          '<label class="mdo-le-name" data-need="img">Naam <input type="text" data-k="vname" maxlength="60" placeholder="Bijv. Mixx met witte rand"></label>' +
          '<div class="mdo-le-lib"></div>' +
        '</div>' +
        '<div class="mdo-le-right">' +
          '<fieldset class="mdo-le-set" data-need="img"><legend>Achtergrond</legend>' +
            '<label class="mdo-le-check"><input type="checkbox" data-k="bg"> Achtergrondvlak weghalen <span class="mdo-le-hint" data-h="bg"></span></label>' +
            '<label class="mdo-le-check" data-show="bg"><input type="checkbox" data-k="inner"> Ook binnen het logo (tussen letters en lijnen)</label>' +
            '<label class="mdo-le-range" data-show="bg">Hoe streng <input type="range" min="10" max="120" step="5" data-k="tol"></label>' +
          '</fieldset>' +
          '<fieldset class="mdo-le-set" data-need="img"><legend>Rand</legend>' +
            '<label class="mdo-le-check"><input type="checkbox" data-k="stripOn"> Bestaande rand weghalen</label>' +
            '<label class="mdo-le-range" data-show="strip">Hoe dik is die rand <input type="range" min="1" max="10" step="1" data-k="strip"></label>' +
            '<label class="mdo-le-check"><input type="checkbox" data-k="ringOn"> Rand (outline) toevoegen</label>' +
            '<label class="mdo-le-range" data-show="outline">Dikte rand <input type="range" min="1" max="12" step="1" data-k="outlineW" value="4"></label>' +
            '<div class="mdo-le-row" data-show="outline"><span class="mdo-le-lbl">Kleur rand</span>' + seg('outlineColor', [['#FFFFFF', 'Wit'], ['#000000', 'Zwart'], ['own', 'Eigen']]) + '<input type="color" data-k="ringc" value="#DF3550"></div>' +
          '</fieldset>' +
          '<fieldset class="mdo-le-set" data-need="img"><legend>Kleur van het logo</legend>' +
            '<div class="mdo-le-row">' + seg('mono', [['', 'Origineel'], ['#FFFFFF', 'Wit'], ['#000000', 'Zwart'], ['own', 'Eigen']]) + '<input type="color" data-k="monoc" value="#6123E0"></div>' +
            '<label class="mdo-le-check"><input type="checkbox" data-k="trim"> Lege ruimte rondom weghalen</label>' +
          '</fieldset>' +
          '<fieldset class="mdo-le-set" data-need="img"><legend>Scherper maken</legend>' +
            '<label class="mdo-le-check"><input type="checkbox" data-k="vector"> Vectoriseren (overtrekken naar lijnen en vlakken)</label>' +
            '<label class="mdo-le-range" data-show="vector">Aantal kleuren <input type="range" min="2" max="16" step="1" data-k="vcol"><b data-out="vcol"></b></label>' +
            '<p class="mdo-le-note">Werkt het best bij logo\'s met egale kleuren. Bij foto\'s of kleurverlopen kun je dit beter uit laten.</p>' +
          '</fieldset>' +
        '</div>' +
      '</div>' +
      '<div class="mdo-le-foot">' +
        '<a class="mdo-le-dl mdo-le-design" href="' + esc((window.MDO_LOGOEDITOR && MDO_LOGOEDITOR.designer || '') + (st && st.id ? '?v=' + encodeURIComponent(st.id) : '')) + '">Tekst toevoegen / ontwerpen</a>' +
        '<label class="mdo-le-pick mdo-le-other" data-need="img"><input type="file" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml" hidden><span>Ander bestand</span></label>' +
        '<button type="button" class="mdo-le-dl" data-dl="png" data-need="img">Download PNG</button>' +
        '<button type="button" class="mdo-le-dl" data-dl="svg" data-need="svg">Download SVG</button>' +
        '<button type="button" class="mdo-le-dl" data-dl="eps" data-need="svg">Download EPS</button>' +
        '<button type="button" class="mdo-le-dl" data-dl="pdf" data-need="svg">Download PDF</button>' +

        '<span class="mdo-le-sp"></span>' +
        '<button type="button" class="mdo-le-cancel">Annuleren</button>' +
        '<button type="button" class="mdo-le-savenew" data-need="img">Opslaan als nieuwe variant</button>' +
        '<button type="button" class="mdo-le-save" data-need="img">Opslaan</button>' +
      '</div></div>';
    document.body.appendChild(ov);
    document.documentElement.classList.add('mdo-le-open');
    st.ov = ov;
    wire(ov);
    sync();
    if (src) loadSrc(src, st.vname || 'mijn logo', !(cur && cur.src));
  }

  function seg(name, items) {
    return '<div class="mdo-le-seg" data-name="' + name + '">' + items.map(function (it) { return '<button type="button" data-v="' + it[0] + '">' + it[1] + '</button>'; }).join('') + '</div>';
  }

  function close() {
    if (!st) return;
    st.ov.remove(); st = null;
    document.documentElement.classList.remove('mdo-le-open');
  }

  function loadFile(f) {
    if (!f) return;
    if (!/^image\/(png|jpe?g|webp|gif|svg\+xml)$/.test(f.type)) { alert('Kies een PNG, JPG, WEBP of SVG. Heb je een PDF of AI? Upload die dan gewoon bij het product; wij maken hem drukklaar.'); return; }
    var r = new FileReader();
    r.onload = function () {
      if (!st) return;
      st.id = ''; st.srcKey = ''; st.vname = String(f.name).replace(/\.[a-z0-9]+$/i, '');
      loadSrc(String(r.result), f.name, false, true);
    };
    r.readAsDataURL(f);
  }

  /** fresh: nieuw bestand → instellingen opnieuw voorstellen. */
  function loadSrc(url, name, already, fresh) {
    var img = new Image();
    img.onload = function () {
      if (!st) return;
      // Bronbestand verkleinen tot max. 1600 px (bewaren + rekenen).
      var c = document.createElement('canvas'), k = Math.min(1, 1600 / Math.max(img.naturalWidth || 1, img.naturalHeight || 1));
      c.width = Math.max(1, Math.round((img.naturalWidth || 400) * k)); c.height = Math.max(1, Math.round((img.naturalHeight || 300) * k));
      c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
      var im2 = new Image();
      im2.onload = function () {
        if (!st) return;
        st.img = im2; st.srcData = c.toDataURL('image/png'); st.name = name || 'logo';
        st.realW = img.naturalWidth; st.realH = img.naturalHeight;
        try { st.an = LF.analyze(im2); } catch (e) { st.an = null; }
        if (fresh || already) {
          // Voorstel: vlak weg als er een is; aantal kleuren voor vectoriseren uit wat we zien.
          st.o.bg = !!(st.an && st.an.bg); st.o.inner = true; st.o.strip = 0; st.o.mono = ''; st.o.outline = ''; st.o.vector = false;
        }
        if (!st.o.vcol) st.o.vcol = st.an && !st.an.photo ? Math.min(16, Math.max(2, st.an.colors.length + 1)) : 8;
        sync(); run();
      };
      im2.src = c.toDataURL('image/png');
    };
    img.onerror = function () { alert('Dit bestand kunnen we niet lezen.'); };
    img.src = url;
  }

  var timer = null;
  function run() {
    clearTimeout(timer);
    timer = setTimeout(doRun, 80);
  }
  function doRun() {
    if (!st || !st.img) return;
    var o = st.o, info = st.ov.querySelector('.mdo-le-info');
    var c;
    try { c = LF.process(st.img, { bg: o.bg, inner: o.inner, tol: o.tol, strip: o.strip, mono: o.mono, outline: o.outline, outlineW: o.outlineW || 4, outlineColor: o.outlineColor, trim: o.trim }); } catch (e) { info.textContent = 'Bewerken lukte niet met dit bestand.'; return; }
    st.out = c; st.svg = '';
    if (!o.vector) { show(c.toDataURL('image/png')); report(c); return; }
    info.textContent = 'Bezig met vectoriseren…';
    loadTracer(function () {
      if (!st) return;
      setTimeout(function () {
        try {
          var topt = { colorsampling: 2, mincolorratio: 0, colorquantcycles: 3, ltres: 1, qtres: 1, pathomit: 8, rightangleenhance: true, blurradius: 0, strokewidth: 0, linefilter: true, roundcoords: 1, viewbox: true, desc: false };
          // Logo met egale kleuren: precies die kleuren gebruiken (plus doorzichtig), anders verschuiven ze.
          var an = null; try { an = LF.analyze(c); } catch (e) {}
          var flat = !!(an && !an.photo && an.colors.length);
          // Opschalen, randen verzachten en elke pixel op een logokleur zetten: strakke lijnen, ook bij een klein bestand.
          var id = LF.prepTrace(c, flat ? an.colors : null), t = { width: id.width, height: id.height };
          if (flat) {
            topt.pal = [{ r: 0, g: 0, b: 0, a: 0 }].concat(an.colors.map(function (h) { return { r: parseInt(h.substr(1, 2), 16), g: parseInt(h.substr(3, 2), 16), b: parseInt(h.substr(5, 2), 16), a: 255 }; }));
            topt.numberofcolors = topt.pal.length; topt.colorquantcycles = 1;
          } else {
            topt.numberofcolors = o.vcol || 8;
          }
          st.vphoto = !flat;
          var svg = window.ImageTracer.imagedataToSVG(id, topt);
          // Doorzichtige vlakken uit de tekening halen.
          svg = svg.replace(/<path[^>]*opacity="0"[^>]*\/>/g, '');
          st.svg = svg;
          var u = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' })), vi = new Image();
          vi.onload = function () {
            if (!st) return;
            var big = document.createElement('canvas'), kk = 1400 / Math.max(t.width, t.height);
            big.width = Math.round(t.width * kk); big.height = Math.round(t.height * kk);
            big.getContext('2d').drawImage(vi, 0, 0, big.width, big.height);
            URL.revokeObjectURL(u);
            st.out = big; show(big.toDataURL('image/png')); report(big, true);
          };
          vi.src = u;
        } catch (e) { info.textContent = 'Vectoriseren lukte niet met dit logo.'; show(c.toDataURL('image/png')); }
      }, 20);
    });
  }
  function show(url) {
    var im = st.ov.querySelector('.mdo-le-prev img'), em = st.ov.querySelector('.mdo-le-empty');
    im.src = url; im.hidden = false; em.hidden = true;
    sync();
  }
  function report(c, vec) {
    var info = st.ov.querySelector('.mdo-le-info'), an = null;
    try { an = LF.analyze(c); } catch (e) {}
    var t = [];
    if (vec) t.push('Gevectoriseerd: scherp op elk formaat.');
    else {
      t.push('Bestand: ' + st.realW + ' × ' + st.realH + ' pixels.');
      if (Math.max(st.realW, st.realH) < 800) t.push('Dat is vrij klein voor grote bedrukking; vectoriseren kan helpen.');
    }
    if (an && !an.blank) t.push(an.photo ? 'Veel kleuren of een kleurverloop.' : (an.colors.length === 1 ? '1 kleur.' : an.colors.length + ' kleuren.'));
    info.textContent = t.join(' ');
  }

  function sync() {
    if (!st) return;
    var ov = st.ov, o = st.o, has = !!st.img;
    ov.querySelectorAll('[data-need="img"]').forEach(function (el) { el.classList.toggle('is-off', !has); if (el.tagName === 'BUTTON') el.disabled = !has; });
    ov.querySelectorAll('[data-need="svg"]').forEach(function (el) { el.hidden = !st.svg; });
    var nm = ov.querySelector('[data-k="vname"]'); if (nm && document.activeElement !== nm) nm.value = st.vname || '';
    var save1 = ov.querySelector('.mdo-le-save'); if (save1) save1.textContent = st.id ? 'Opslaan' : 'Opslaan als mijn logo';
    var sn = ov.querySelector('.mdo-le-savenew'); if (sn) sn.hidden = !st.id;
    libHtml();
    var set = function (k, v) { var el = ov.querySelector('[data-k="' + k + '"]'); if (!el) return; if (el.type === 'checkbox') el.checked = !!v; else el.value = v; };
    set('bg', o.bg); set('inner', o.inner); set('tol', o.tol); set('stripOn', o.strip > 0); set('strip', o.strip || 3); set('trim', o.trim); set('ringOn', !!o.outline); set('outlineW', o.outlineW || 4); set('vector', o.vector); set('vcol', o.vcol || 8);
    var out = ov.querySelector('[data-out="vcol"]'); if (out) out.textContent = o.vcol || 8;
    var hint = ov.querySelector('[data-h="bg"]'); if (hint) hint.textContent = st.an ? (st.an.bg ? (st.an.bg === 'white' ? '(wit vlak gevonden)' : '(gekleurd vlak gevonden)') : '(geen vlak gevonden)') : '';
    var showIf = function (n, v) { ov.querySelectorAll('[data-show="' + n + '"]').forEach(function (el) { el.hidden = !v; }); };
    showIf('bg', o.bg); showIf('strip', o.strip > 0); showIf('outline', !!o.outline); showIf('vector', o.vector && !!st.vphoto);
    var segv = function (name, v) {
      var g = ov.querySelector('.mdo-le-seg[data-name="' + name + '"]'); if (!g) return;
      var own = v && !/^#(FFFFFF|000000)$/i.test(v);
      g.querySelectorAll('button').forEach(function (b) { var bv = b.getAttribute('data-v'); b.classList.toggle('is-on', bv === 'own' ? own : bv === (v || '')); });
    };
    segv('outline', o.outline); segv('outlineColor', o.outlineColor); segv('mono', o.mono);
    ov.querySelector('[data-k="ringc"]').hidden = !o.outline || /^#(FFFFFF|000000)$/i.test(o.outlineColor);
    ov.querySelector('[data-k="monoc"]').hidden = !o.mono || /^#(FFFFFF|000000)$/i.test(o.mono);
  }

  function libHtml() {
    var box = st.ov.querySelector('.mdo-le-lib'), l = lib(), act = ls(LIB_ACT);
    if (!l.length) { box.innerHTML = ''; return; }
    box.innerHTML = '<p class="mdo-le-libt">Mijn logo\'s</p><div class="mdo-le-libl">' + l.map(function (v) {
      return '<div class="mdo-le-v' + (v.id === st.id ? ' is-on' : '') + '"><button type="button" class="mdo-le-vpick" data-vid="' + esc(v.id) + '" title="Bewerken">' +
        '<span class="mdo-le-vimg"><img src="' + esc(v.png) + '" alt=""></span><span class="mdo-le-vname">' + esc(v.name || 'Logo') + '</span>' +
        (v.id === act ? '<span class="mdo-le-vact">op de producten</span>' : '') + (v.svg ? '<span class="mdo-le-vsvg">SVG</span>' : '') + '</button>' +
        '<button type="button" class="mdo-le-vdel" data-vdel="' + esc(v.id) + '" aria-label="Verwijderen">&times;</button></div>';
    }).join('') + '<label class="mdo-le-v mdo-le-vadd"><input type="file" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml" hidden><span class="mdo-le-vimg">+</span><span class="mdo-le-vname">Ander logo</span></label></div>';
  }

  function wire(ov) {
    ov.addEventListener('click', function (e) {
      var t = e.target;
      if (t === ov || t.closest('.mdo-le-x') || t.closest('.mdo-le-cancel')) { close(); return; }
      var bg = t.closest('[data-bgv]');
      if (bg) {
        var v = bg.getAttribute('data-bgv'), pv = ov.querySelector('.mdo-le-prev');
        ov.querySelectorAll('[data-bgv]').forEach(function (b) { b.classList.toggle('is-on', b === bg); });
        pv.classList.toggle('is-check', v === 'check'); pv.style.backgroundColor = v === 'check' ? '' : v;
        return;
      }
      var b = t.closest('.mdo-le-seg button');
      if (b && st.img) {
        var name = b.parentNode.getAttribute('data-name'), val = b.getAttribute('data-v');
        if (val === 'own') val = (ov.querySelector(name === 'mono' ? '[data-k="monoc"]' : '[data-k="ringc"]').value || '#DF3550').toUpperCase();
        st.o[name] = val;
        // Een rand of één kleur om een vlak heen heeft geen zin: vlak dan mee weghalen.
        if ((name === 'outline' && val) || (name === 'mono' && val)) { if (st.an && st.an.bg) st.o.bg = true; }
        sync(); run(); return;
      }
      var dl = t.closest('[data-dl]');
      if (dl && st.out) { download(dl.getAttribute('data-dl')); return; }
      var vp = t.closest('[data-vid]');
      if (vp) { var id = vp.getAttribute('data-vid'); if (id !== st.id) { close(); open(id); } return; }
      var vd = t.closest('[data-vdel]');
      if (vd) {
        var did = vd.getAttribute('data-vdel'), dv = libGet(did);
        if (!dv || !confirm('"' + (dv.name || 'Logo') + '" verwijderen?')) return;
        var l = lib().filter(function (v) { return v.id !== did; }); libPut(l);
        if (ls(LIB_ACT) === did) {
          if (l.length) activate(l[0]);
          else { ls(KEY, null); ls(KEY_SRC, null); ls(KEY_OPT, null); ls(KEY_SVG, null); ls(LIB_ACT, null); if (window.MDO_LOGO && window.MDO_LOGO.clear) window.MDO_LOGO.clear(); window.dispatchEvent(new Event('mdo:mylogo')); }
        }
        if (did === st.id) { st.id = ''; }
        sync(); return;
      }
      if (t.closest('.mdo-le-savenew') && st.out) { save(true); return; }
      if (t.closest('.mdo-le-save') && st.out) { save(); }
    });
    ov.addEventListener('change', function (e) {
      if (e.target.type === 'file') { loadFile(e.target.files && e.target.files[0]); e.target.value = ''; return; }
    });
    ov.addEventListener('input', function (e) {
      var k = e.target.getAttribute('data-k'); if (!k || !st) return;
      var o = st.o;
      if (k === 'ringOn') { o.outline = e.target.checked ? 'w' : ''; if (o.outline && st.an && st.an.bg) o.bg = true; }
      else if (k === 'outlineW') o.outlineW = parseInt(e.target.value, 10);
      else if (k === 'stripOn') o.strip = e.target.checked ? (parseInt(ov.querySelector('[data-k="strip"]').value, 10) || 3) : 0;
      else if (k === 'strip' || k === 'tol' || k === 'vcol') o[k] = parseInt(e.target.value, 10);
      else if (k === 'vname') { st.vname = e.target.value; return; }
      else if (k === 'ringc') o.outlineColor = e.target.value.toUpperCase();
      else if (k === 'monoc') o.mono = e.target.value.toUpperCase();
      else o[k] = e.target.checked;
      sync(); run();
    });
    ov.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    var pv = ov.querySelector('.mdo-le-prev');
    var zb = document.createElement('button'); zb.type = 'button'; zb.className = 'mdo-le-zoomtog'; zb.title = 'Vergroten: beweeg over het logo'; zb.innerHTML = '&#128269;';
    zb.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); pv.classList.toggle('is-zoom'); });
    pv.appendChild(zb);
    pv.addEventListener('pointermove', function (e) {
      if (!pv.classList.contains('is-zoom')) return;
      var r = pv.getBoundingClientRect();
      pv.style.setProperty('--zx', Math.max(0, Math.min(100, (e.clientX - r.left) / r.width * 100)) + '%');
      pv.style.setProperty('--zy', Math.max(0, Math.min(100, (e.clientY - r.top) / r.height * 100)) + '%');
    });
    pv.addEventListener('dragover', function (e) { e.preventDefault(); pv.classList.add('is-drop'); });
    pv.addEventListener('dragleave', function () { pv.classList.remove('is-drop'); });
    pv.addEventListener('drop', function (e) { e.preventDefault(); pv.classList.remove('is-drop'); loadFile(e.dataTransfer.files && e.dataTransfer.files[0]); });
  }

  // Vectorlogo (SVG met M/L/Q/Z-paden) naar EPS of PDF, 200 mm op de langste zijde.
  function vecExport(svg, kind) {
    var d = new DOMParser().parseFromString(svg, 'image/svg+xml'), r = d.documentElement, vb = (r.getAttribute('viewBox') || '').trim().split(/[\s,]+/).map(Number);
    if (vb.length < 4 || !(vb[2] > 0) || !(vb[3] > 0)) return null;
    var K = 567 / Math.max(vb[2], vb[3]), W = vb[2] * K, H = vb[3] * K, ps = kind === 'eps', body = '';
    var n = function (v) { return (+v).toFixed(2).replace(/\.?0+$/, ''); };
    [].forEach.call(d.querySelectorAll('path'), function (p) {
      var f = p.getAttribute('fill') || '#000', o = p.getAttribute('opacity'), dd = p.getAttribute('d'), m, rgb = [0, 0, 0];
      if (!dd || f === 'none' || (o !== null && +o === 0)) return;
      if ((m = f.match(/rgb\((\d+),\s*(\d+),\s*(\d+)\)/))) rgb = [+m[1], +m[2], +m[3]];
      else if ((m = f.match(/^#([0-9a-f]{6})$/i))) rgb = [parseInt(m[1].substr(0, 2), 16), parseInt(m[1].substr(2, 2), 16), parseInt(m[1].substr(4, 2), 16)];
      var t = dd.match(/[MLQZ]|-?[\d.]+(?:e-?\d+)?/gi) || [], i = 0, cx = 0, cy = 0, X = function (v) { return (+v - vb[0]) * K; }, Y = function (v) { return H - (+v - vb[1]) * K; };
      var out = (ps ? 'newpath\n' : '') + n(rgb[0] / 255) + ' ' + n(rgb[1] / 255) + ' ' + n(rgb[2] / 255) + (ps ? ' setrgbcolor\n' : ' rg\n');
      while (i < t.length) {
        var c = t[i++].toUpperCase();
        if (c === 'M' || c === 'L') { cx = X(t[i]); cy = Y(t[i + 1]); i += 2; out += n(cx) + ' ' + n(cy) + (c === 'M' ? (ps ? ' moveto\n' : ' m\n') : (ps ? ' lineto\n' : ' l\n')); }
        else if (c === 'Q') {
          var qx = X(t[i]), qy = Y(t[i + 1]), x = X(t[i + 2]), y = Y(t[i + 3]); i += 4;
          out += [cx + 2 / 3 * (qx - cx), cy + 2 / 3 * (qy - cy), x + 2 / 3 * (qx - x), y + 2 / 3 * (qy - y), x, y].map(n).join(' ') + (ps ? ' curveto\n' : ' c\n');
          cx = x; cy = y;
        } else if (c === 'Z') out += ps ? 'closepath\n' : 'h\n';
      }
      body += out + (ps ? 'fill\n' : 'f\n');
    });
    if (!body) return null;
    if (ps) return '%!PS-Adobe-3.0 EPSF-3.0\n%%BoundingBox: 0 0 ' + Math.ceil(W) + ' ' + Math.ceil(H) + '\n%%HiResBoundingBox: 0 0 ' + n(W) + ' ' + n(H) + '\n%%Title: Logo\n%%Creator: PromoFun logo-editor\n%%Pages: 1\n%%EndComments\n%%Page: 1 1\ngsave\n' + body + 'grestore\nshowpage\n%%EOF\n';
    var obj = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
      '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + n(W) + ' ' + n(H) + '] /TrimBox [0 0 ' + n(W) + ' ' + n(H) + '] /Contents 4 0 R /Resources << >> >>',
      '<< /Length ' + body.length + ' >>\nstream\n' + body + 'endstream', '<< /Producer (PromoFun logo-editor) /Title (Logo) >>'];
    var o = '%PDF-1.4\n', offs = [];
    obj.forEach(function (b, j) { offs.push(o.length); o += (j + 1) + ' 0 obj\n' + b + '\nendobj\n'; });
    var x0 = o.length;
    o += 'xref\n0 ' + (obj.length + 1) + '\n0000000000 65535 f \n';
    offs.forEach(function (q) { o += ('0000000000' + q).slice(-10) + ' 00000 n \n'; });
    return o + 'trailer << /Size ' + (obj.length + 1) + ' /Root 1 0 R /Info 5 0 R >>\nstartxref\n' + x0 + '\n%%EOF\n';
  }

  function download(kind) {
    var base = String(st.name || 'logo').replace(/\.[a-z0-9]+$/i, '') + '-promofun';
    var a = document.createElement('a');
    if (kind === 'svg' && st.svg) { a.href = URL.createObjectURL(new Blob([st.svg], { type: 'image/svg+xml' })); a.download = base + '.svg'; }
    else if ((kind === 'eps' || kind === 'pdf') && st.svg) {
      var v = vecExport(st.svg, kind);
      if (!v) { alert('Dit logo kon niet als ' + kind.toUpperCase() + ' worden gemaakt. Download de SVG.'); return; }
      a.href = URL.createObjectURL(new Blob([v], { type: kind === 'eps' ? 'application/postscript' : 'application/pdf' })); a.download = base + '.' + kind;
    }
    else { a.href = st.out.toDataURL('image/png'); a.download = base + '.png'; }
    document.body.appendChild(a); a.click(); a.remove();
  }

  function save(asNew) {
    // Bewaren op max. 1200 px (past in de browseropslag); het origineel apart (gedeeld door de varianten) om later verder te bewerken.
    var c = st.out, k = Math.min(1, 1200 / Math.max(c.width, c.height)), t = c;
    if (k < 1) { t = document.createElement('canvas'); t.width = Math.round(c.width * k); t.height = Math.round(c.height * k); t.getContext('2d').drawImage(c, 0, 0, t.width, t.height); }
    var l = lib(), v = !asNew && st.id ? libGet(st.id) : null;
    if (!st.srcKey || !ls('mdo_logosrc_' + st.srcKey)) { st.srcKey = uid(); if (!ls('mdo_logosrc_' + st.srcKey, st.srcData)) st.srcKey = ''; }
    var name = String(st.vname || '').trim();
    if (!name || (asNew && v === null && l.some(function (x) { return x.name === name; }))) name = (name || 'Mijn logo') + (asNew ? ' – variant ' + (l.length + 1) : '');
    var o = {}; Object.keys(st.o).forEach(function (kk) { o[kk] = st.o[kk]; });
    var data = { id: v ? v.id : uid(), name: name, png: t.toDataURL('image/png'), src: st.srcKey, opts: o, svg: st.svg || '' };
    var nl = v ? l.map(function (x) { return x.id === v.id ? data : x; }) : l.concat([data]);
    var ok = libPut(nl);
    if (!ok) { // browseropslag vol: alleen het actieve logo bewaren
      alert('Je browser heeft geen ruimte meer voor nog een logo. Verwijder eerst een oude variant.');
      return;
    }
    activate(data);
    close();
    toast('"' + name + '" is opgeslagen en staat nu op de producten.');
  }
  function toast(msg) {
    var d = document.createElement('div'); d.className = 'mdo-le-toast'; d.setAttribute('role', 'status'); d.textContent = msg;
    document.body.appendChild(d); setTimeout(function () { d.classList.add('is-out'); }, 3500); setTimeout(function () { d.remove(); }, 4200);
  }

  window.MDO_LOGOEDITOR_OPEN = open;
})();
