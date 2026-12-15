/* Sign-in page enhancements (progressive: the CSS-only page in section 17m of the theme
   is complete without this file).

   1. Asset-tag scene on the navy panel: three printed asset labels drop in once,
      a scanner line passes over the front label and it is marked "Checked in".
      Afterwards the labels tilt gently toward the pointer. Transform/opacity only.
   2. Headline "text pressure": letters thin out as the pointer passes near them.
      Each letter sits in a fixed-width cell measured at full weight, so a weight
      change never reflows the word (that reflow, snapped to whole pixels, is what
      made letters jitter). Weights are eased per frame with a time-based ease and
      set through font-weight: Windows' Segoe UI Variable ignores a "wght"
      variation setting while font-weight is bold.

   Desktop pointer devices only; reduced motion keeps the static scene and skips the
   pointer effects; the frame loop stops when everything has settled. */
(function () {
  'use strict';
  if (!document.querySelector('.login-box')) return;
  var main = document.querySelector('main');
  if (!main) return;

  var desktop = window.matchMedia('(min-width: 992px)');
  var finePointer = window.matchMedia('(hover: hover) and (pointer: fine)');
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
  var interactive = finePointer.matches && !reduced.matches;
  var SVGNS = 'http://www.w3.org/2000/svg';

  function el(tag, cls, parent) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (parent) parent.appendChild(e);
    return e;
  }
  function svg(tag, attrs, parent) {
    var e = document.createElementNS(SVGNS, tag);
    for (var k in attrs) e.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(e);
    return e;
  }
  // small deterministic generator so the barcodes/codes look the same on every load
  function rng(seed) { return function () { seed = (seed * 1664525 + 1013904223) % 4294967296; return seed / 4294967296; }; }

  /* ---------------- 1. asset-tag scene ---------------- */
  // Laid out like the 60x30 mm labels the label printer makes: 2D code on the left,
  // organisation, model, serial and asset tag in the middle, logo on the right,
  // barcode across the bottom. Organisation name and tag prefix come from the CSS
  // custom properties --lg-tag-org / --lg-tag-prefix (site overrides), falling back to
  // the logo's alt text and "AST". Models and serials are made-up examples.
  var cs = window.getComputedStyle(document.body);
  function cssText(name) { return (cs.getPropertyValue(name) || '').trim().replace(/^["']|["']$/g, ''); }
  var logo = document.getElementById('login-logo');
  var ORG = cssText('--lg-tag-org') || (logo && logo.getAttribute('alt')) || 'Asset management';
  var PREFIX = cssText('--lg-tag-prefix') || 'AST';
  var TAGS = [
    { model: 'DELL P2422H MONITOR', serial: 'CN0V1K9M4R', id: PREFIX + '-MON-23-00381', seed: 7 },
    { model: 'LENOVO USB-C DOCK', serial: '1S40AY0090X', id: PREFIX + '-DOC-22-00214', seed: 19 },
    { model: 'HP PROBOOK 445 G8', serial: '5CD2143XKM', id: PREFIX + '-LAP-22-01147', seed: 3, front: true }
  ];

  function buildTag(t) {
    var wrap = el('div', 'lg-tag' + (t.front ? ' lg-tag--front' : ''));
    var card = el('div', 'lg-tag__card', wrap);
    var s = svg('svg', { viewBox: '0 0 600 300', 'aria-hidden': 'true', focusable: 'false' }, card);
    var r = rng(t.seed * 7919);

    // 2D code: 25 x 25 modules with three finder patterns
    var ox = 21, oy = 42, n = 25, m = 194 / n;
    function mod(gx, gy) { svg('rect', { x: (ox + gx * m).toFixed(2), y: (oy + gy * m).toFixed(2), width: (m + 0.3).toFixed(2), height: (m + 0.3).toFixed(2), class: 'lg-t-ink' }, s); }
    function inFinder(gx, gy) { return (gx < 8 && gy < 8) || (gx > n - 9 && gy < 8) || (gx < 8 && gy > n - 9); }
    for (var gy = 0; gy < n; gy++) for (var gx = 0; gx < n; gx++) {
      if (inFinder(gx, gy)) continue;
      var timing = (gy === 6 || gx === 6) && (gx + gy) % 2 === 0;
      if (timing || r() > 0.5) mod(gx, gy);
    }
    [[0, 0], [n - 7, 0], [0, n - 7]].forEach(function (f) {
      for (var y = 0; y < 7; y++) for (var x = 0; x < 7; x++) {
        var ring = x === 0 || y === 0 || x === 6 || y === 6, core = x > 1 && x < 5 && y > 1 && y < 5;
        if (ring || core) mod(f[0] + x, f[1] + y);
      }
    });

    // text block
    svg('text', { x: 233, y: 70, class: 'lg-t-org', textLength: 207, lengthAdjust: 'spacingAndGlyphs' }, s).textContent = ORG;
    svg('text', { x: 233, y: 108, class: 'lg-t-line', textLength: 200, lengthAdjust: 'spacingAndGlyphs' }, s).textContent = t.model;
    svg('text', { x: 233, y: 146, class: 'lg-t-line' }, s).textContent = 'S: ' + t.serial;
    svg('text', { x: 233, y: 184, class: 'lg-t-line', textLength: 205, lengthAdjust: 'spacingAndGlyphs' }, s).textContent = t.id;

    // logo, printed in black like the real label
    if (logo && logo.getAttribute('src')) {
      svg('image', { href: logo.getAttribute('src'), x: 455, y: 38, width: 126, height: 126, class: 'lg-t-logo', preserveAspectRatio: 'xMidYMid meet' }, s);
    }

    // barcode across the bottom
    var bx = 34;
    while (bx < 566) {
      var bw = 1.5 + Math.floor(r() * 3) * 1.6;
      if (bx + bw > 568) break;
      svg('rect', { x: bx.toFixed(1), y: 254, width: bw.toFixed(1), height: 38, class: 'lg-t-ink' }, s);
      bx += bw + 1.6 + Math.floor(r() * 3) * 1.6;
    }

    if (t.front) {
      el('i', 'lg-tag__scan', card);
      var ok = el('span', 'lg-tag__ok', wrap);
      ok.textContent = 'Checked in';
    }
    return wrap;
  }

  var scene = el('div', 'lg-tags');
  scene.setAttribute('aria-hidden', 'true');
  var depths = [0.45, 0.7, 1];
  var tagEls = TAGS.map(function (t, i) { var w = buildTag(t); scene.appendChild(w); return { el: w, depth: depths[i], x: 0, y: 0 }; });
  document.body.appendChild(scene);

  /* ---------------- 2. headline as letter cells ---------------- */
  var raw = window.getComputedStyle(main, '::before').getPropertyValue('content');
  var text = (raw && raw !== 'none' && raw !== 'normal') ? raw.replace(/^["']|["']$/g, '') : '';
  var letters = [];
  if (text && interactive) {
    var title = el('div', 'lg-title');
    title.setAttribute('aria-hidden', 'true');
    for (var i = 0; i < text.length; i++) {
      var sp = el('span', '', title);
      sp.textContent = text[i];
      letters.push({ el: sp, cx: 0, cy: 0, w: 700, shown: -1 });
    }
    document.body.appendChild(title);
    document.body.classList.add('lg-title-js');
  }

  function measure() {
    // free the cells, measure each letter at full weight, then lock the widths
    for (var i = 0; i < letters.length; i++) { letters[i].el.style.width = ''; letters[i].el.style.fontWeight = '700'; }
    for (i = 0; i < letters.length; i++) {
      var r = letters[i].el.getBoundingClientRect();
      letters[i].el.style.width = r.width.toFixed(2) + 'px';
      letters[i].cx = r.left + r.width / 2;
      letters[i].cy = r.top + r.height / 2;
      letters[i].shown = -1;
    }
  }

  if (!interactive) return;

  /* ---------------- shared frame loop ---------------- */
  var REST = 700, THIN = 360, REACH = 320;
  var POINTER_T = 0.12, WEIGHT_T = 0.14, TILT_T = 0.35;
  var tx = 0, ty = 0, px = 0, py = 0, have = false, inside = false;
  var raf = 0, last = 0;

  function tick(now) {
    raf = 0;
    if (!desktop.matches) return;
    var dt = last ? Math.min((now - last) / 1000, 0.05) : 1 / 60;
    last = now;
    var ap = 1 - Math.exp(-dt / POINTER_T);
    var aw = 1 - Math.exp(-dt / WEIGHT_T);
    var at = 1 - Math.exp(-dt / TILT_T);

    px += (tx - px) * ap;
    py += (ty - py) * ap;
    var busy = Math.abs(tx - px) + Math.abs(ty - py) > 0.25;

    // headline
    for (var i = 0; i < letters.length; i++) {
      var L = letters[i], target = REST;
      if (inside && have) {
        var dx = px - L.cx, dy = (py - L.cy) * 0.6;
        var k = Math.max(0, 1 - Math.sqrt(dx * dx + dy * dy) / REACH);
        target = REST - (REST - THIN) * k * k * (3 - 2 * k);
      }
      L.w += (target - L.w) * aw;
      if (Math.abs(target - L.w) > 0.1) busy = true; else L.w = target;
      var v = Math.round(L.w * 4) / 4;
      if (v !== L.shown) { L.shown = v; L.el.style.fontWeight = String(v); }
    }

    // labels: shift and tilt toward the pointer, the front one most
    var panelW = window.innerWidth * 0.46, h = window.innerHeight;
    var nx = inside && have ? (px / panelW - 0.5) * 2 : 0;
    var ny = inside && have ? (py / h - 0.5) * 2 : 0;
    for (var j = 0; j < tagEls.length; j++) {
      var T = tagEls[j];
      var gx = nx * 10 * T.depth, gy = ny * 8 * T.depth;
      T.x += (gx - T.x) * at;
      T.y += (gy - T.y) * at;
      if (Math.abs(gx - T.x) + Math.abs(gy - T.y) > 0.02) busy = true;
      T.el.style.transform = 'translate3d(' + T.x.toFixed(2) + 'px,' + T.y.toFixed(2) + 'px,0) rotateX(' + (-T.y * 0.35).toFixed(2) + 'deg) rotateY(' + (T.x * 0.35).toFixed(2) + 'deg)';
    }

    if (busy) raf = requestAnimationFrame(tick); else last = 0;
  }
  function wake() { if (!raf && !document.hidden) raf = requestAnimationFrame(tick); }

  document.addEventListener('pointermove', function (e) {
    if (!desktop.matches) return;
    inside = e.clientX < window.innerWidth * 0.46;
    if (!have) { px = e.clientX; py = e.clientY; have = true; }
    tx = e.clientX;
    ty = e.clientY;
    wake();
  }, { passive: true });
  document.documentElement.addEventListener('pointerleave', function () { inside = false; wake(); });
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { last = 0; wake(); } });
  window.addEventListener('resize', function () { measure(); wake(); }, { passive: true });
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(measure);
  setTimeout(measure, 900); // after the headline's entrance has settled
  measure();
})();
