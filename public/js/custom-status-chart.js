/* ==========================================================================
   Custom "Assets by Status" chart v2 (replaces Snipe-IT's stock pie chart)
   - Doughnut, animated total in the centre, ranked legend with bars
   - "By status" / "By state" toggle (both Snipe-IT API endpoints)
   - Hover: slice pops out, others fade, centre shows value + % (no tooltip)
     Hover state only changes when the hovered slice changes -> no jitter
   - Slivers under 1.5% are grouped into "Other"
   - Theme-aware (follows html[data-theme]); no page reload on resize
   Requires Chart.js 2.9 (already loaded on the dashboard) and jQuery.
   ========================================================================== */
(function () {
  'use strict';

  var cfg = window.xStatusChartConfig || {};
  var URLS = {
    name: cfg.nameUrl || '/api/v1/statuslabels/assets/name',
    type: cfg.typeUrl || '/api/v1/statuslabels/assets/type'
  };
  var MODE = cfg.mode === 'type' ? 'type' : 'name';
  var TOP_N = 8;
  var MIN_SLICE_PCT = 1.5;
  var POP = 9;
  var PALETTE = ['#6366f1', '#06b6d4', '#f59e0b', '#ec4899', '#10b981', '#8b5cf6', '#f97316', '#3b82f6', '#84cc16'];
  var OTHER_COLOR = '#94a3b8';

  var old = document.getElementById('statusPieChart');
  if (!old) { return; }
  var host = old.closest('.chart-responsive') || old.parentElement;

  /* ---------- styles ---------- */
  if (!document.getElementById('x-sc-style')) {
    var st = document.createElement('style');
    st.id = 'x-sc-style';
    st.textContent = [
      '.x-sc{--sc-surface:var(--x-surface,#fff);--sc-text:var(--x-text,#1b2333);--sc-muted:var(--x-muted,#66728a);--sc-border:var(--x-border,#e3e8f0);--sc-soft:var(--x-surface-2,#f7f9fc);--sc-accent:var(--x-accent,#2563eb)}',
      '.x-sc-top{display:flex;justify-content:space-between;align-items:center;margin:-4px 0 12px;gap:8px}',
      '.x-sc-seg{display:inline-flex;background:var(--sc-soft);border:1px solid var(--sc-border);border-radius:10px;padding:3px;position:relative}',
      '.x-sc-seg button{position:relative;z-index:1;border:0;background:transparent;color:var(--sc-muted);font-weight:600;font-size:12px;padding:5px 12px;border-radius:7px;cursor:pointer;transition:color .25s}',
      '.x-sc-seg button.active{color:var(--sc-text)}',
      '.x-sc-pill{position:absolute;z-index:0;top:3px;bottom:3px;border-radius:7px;background:var(--sc-surface);box-shadow:0 1px 3px rgba(16,24,40,.12);transition:left .35s cubic-bezier(.2,.8,.2,1),width .35s cubic-bezier(.2,.8,.2,1)}',
      '.x-sc-meta{font-size:11.5px;color:var(--sc-muted);white-space:nowrap}',
      '.x-sc-donut{position:relative;height:250px;margin:0 auto 14px;max-width:310px}',
      '.x-sc-donut canvas{position:relative;z-index:1}',
      '.x-sc-center{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;pointer-events:none;text-align:center;z-index:0}',
      '.x-sc-total{font-size:30px;font-weight:750;letter-spacing:-.02em;color:var(--sc-text);font-variant-numeric:tabular-nums;line-height:1.1;transition:color .3s}',
      '.x-sc-cap{font-size:10.5px;font-weight:650;letter-spacing:.06em;text-transform:uppercase;color:var(--sc-muted);max-width:128px;margin-top:4px;line-height:1.3;min-height:2.6em;display:flex;align-items:flex-start;justify-content:center}',
      '.x-sc-pctc{margin-top:2px;font-size:11px;font-weight:700;padding:1px 8px;border-radius:999px;background:var(--sc-soft);color:var(--sc-muted);font-variant-numeric:tabular-nums;opacity:0;transform:translateY(-3px);transition:opacity .2s,transform .2s}',
      '.x-sc-center.focused .x-sc-pctc{opacity:1;transform:none}',
      '.x-sc-center.swap .x-sc-total,.x-sc-center.swap .x-sc-cap{animation:x-sc-swap .22s cubic-bezier(.2,.8,.2,1)}',
      '.x-sc-legend{list-style:none;margin:0;padding:0 4px 0 0;max-height:300px;overflow-y:auto}',
      '.x-sc-row{display:grid;grid-template-columns:10px 1fr auto auto;align-items:center;gap:6px 10px;padding:7px 8px;border-radius:9px;cursor:default;opacity:0;transform:translateY(6px);animation:x-sc-in .45s cubic-bezier(.2,.8,.2,1) forwards;transition:background-color .2s,opacity .2s}',
      '.x-sc-row.hl{background:var(--sc-soft)}',
      '.x-sc-legend.has-focus .x-sc-row:not(.hl){opacity:.45}',
      '.x-sc-dot{width:10px;height:10px;border-radius:3px;transition:transform .2s}',
      '.x-sc-row.hl .x-sc-dot{transform:scale(1.35)}',
      '.x-sc-name{font-size:12.5px;font-weight:550;color:var(--sc-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
      '.x-sc-num{font-size:12.5px;font-weight:700;color:var(--sc-text);font-variant-numeric:tabular-nums;text-align:right}',
      '.x-sc-pct{font-size:11px;color:var(--sc-muted);font-variant-numeric:tabular-nums;width:38px;text-align:right}',
      '.x-sc-bar{grid-column:2/5;height:4px;border-radius:4px;background:var(--sc-border);overflow:hidden}',
      '.x-sc-bar i{display:block;height:100%;width:0;border-radius:4px;transition:width .9s cubic-bezier(.2,.8,.2,1)}',
      '.x-sc-sub{font-size:10.5px;font-weight:700;letter-spacing:.07em;text-transform:uppercase;color:var(--sc-muted);padding:10px 8px 4px}',
      '.x-sc-empty{padding:40px 0;text-align:center;color:var(--sc-muted)}',
      '@keyframes x-sc-in{to{opacity:1;transform:none}}',
      '@keyframes x-sc-swap{from{opacity:.2;transform:scale(.94)}to{opacity:1;transform:none}}',
      '@media (prefers-reduced-motion:reduce){.x-sc-row{animation:none;opacity:1;transform:none}.x-sc-bar i,.x-sc-pill{transition:none}}'
    ].join('\n');
    document.head.appendChild(st);
  }

  /* ---------- markup ---------- */
  var root = document.createElement('div');
  root.className = 'x-sc';
  root.innerHTML =
    '<div class="x-sc-top">' +
      '<div class="x-sc-seg" role="tablist"><span class="x-sc-pill"></span>' +
        '<button type="button" data-mode="name" role="tab">By status</button>' +
        '<button type="button" data-mode="type" role="tab">By state</button>' +
      '</div>' +
      '<span class="x-sc-meta"></span>' +
    '</div>' +
    '<div class="x-sc-donut"><canvas id="statusPieChart"></canvas>' +
      '<div class="x-sc-center"><div class="x-sc-total">0</div><div class="x-sc-cap">total assets</div><div class="x-sc-pctc"></div></div>' +
    '</div>' +
    '<ul class="x-sc-legend" aria-label="Assets by status"></ul>';
  host.parentNode.replaceChild(root, host);

  var canvas = root.querySelector('canvas');
  var elTotal = root.querySelector('.x-sc-total');
  var elCap = root.querySelector('.x-sc-cap');
  var elPct = root.querySelector('.x-sc-pctc');
  var elCenter = root.querySelector('.x-sc-center');
  var elLegend = root.querySelector('.x-sc-legend');
  var elMeta = root.querySelector('.x-sc-meta');
  var seg = root.querySelector('.x-sc-seg');
  var pill = root.querySelector('.x-sc-pill');

  var chart = null, cache = {}, current = null, countAnim = null;
  var focusIdx = null;          // slice currently focused (null = none)
  var fmt = function (n) { return Number(n).toLocaleString(); };
  var cssVar = function (name, fb) {
    var v = getComputedStyle(root).getPropertyValue(name).trim();
    return v || fb;
  };

  /* "By state" buckets get colours that mean something */
  function stateColor(label, mode) {
    if (mode !== 'type') { return null; }
    var l = label.toLowerCase();
    if (l.indexOf('un-deploy') > -1 || l.indexOf('undeploy') > -1) { return '#ef4444'; }
    if (l.indexOf('ready') > -1) { return '#10b981'; }
    if (l.indexOf('deployed') > -1) { return '#3b82f6'; }
    if (l.indexOf('pending') > -1) { return '#f59e0b'; }
    if (l.indexOf('archiv') > -1) { return '#94a3b8'; }
    return null;
  }

  /* ---------- data shaping ---------- */
  function shape(raw, mode) {
    var labels = (raw && raw.labels) || [];
    var data = (raw && raw.datasets && raw.datasets[0] && raw.datasets[0].data) || [];
    var items = [];
    for (var i = 0; i < labels.length; i++) {
      var v = Number(data[i]) || 0;
      // the API appends " (count)" to each label; we show the count in its own column
      if (v > 0) { items.push({ label: String(labels[i]).replace(/\s*\(\d[\d,]*\)\s*$/, ''), value: v }); }
    }
    items.sort(function (a, b) { return b.value - a.value; });
    var total = items.reduce(function (s, x) { return s + x.value; }, 0);
    var top = [], rest = [];
    items.forEach(function (x) {
      var pct = total ? x.value / total * 100 : 0;
      if (top.length < TOP_N && (pct >= MIN_SLICE_PCT || mode === 'type')) { top.push(x); } else { rest.push(x); }
    });
    top.forEach(function (x, k) { x.color = stateColor(x.label, mode) || PALETTE[k % PALETTE.length]; x.slice = k; });
    var slices = top.slice();
    if (rest.length) {
      var otherVal = rest.reduce(function (s, x) { return s + x.value; }, 0);
      rest.forEach(function (x) { x.color = OTHER_COLOR; x.slice = top.length; });
      slices.push({ label: 'Other (' + rest.length + ')', value: otherVal, color: OTHER_COLOR, slice: top.length, isOther: true });
    }
    return { items: items, top: top, rest: rest, slices: slices, total: total };
  }

  /* ---------- centre ---------- */
  function countUp(value) {
    if (countAnim) { cancelAnimationFrame(countAnim); }
    var start = performance.now(), dur = 900;
    var step = function (t) {
      var p = Math.min(1, (t - start) / dur), e = 1 - Math.pow(1 - p, 4);
      elTotal.textContent = fmt(Math.round(value * e));
      if (p < 1) { countAnim = requestAnimationFrame(step); }
    };
    countAnim = requestAnimationFrame(step);
  }
  function showCenter(item) {
    if (countAnim) { cancelAnimationFrame(countAnim); countAnim = null; }
    elCenter.classList.remove('swap'); void elCenter.offsetWidth; elCenter.classList.add('swap');
    if (item) {
      elTotal.textContent = fmt(item.value);
      elTotal.style.color = item.color;
      elCap.textContent = item.label;
      elPct.textContent = (current.total ? (item.value / current.total * 100) : 0).toFixed(1) + '%';
      elCenter.classList.add('focused');
    } else {
      elTotal.textContent = fmt(current ? current.total : 0);
      elTotal.style.color = '';
      elCap.textContent = 'total assets';
      elCenter.classList.remove('focused');
    }
  }

  /* ---------- focus (one code path for slice + legend hover) ---------- */
  function hexA(hex, a) {
    var h = hex.replace('#', '');
    if (h.length === 3) { h = h.split('').map(function (c) { return c + c; }).join(''); }
    var n = parseInt(h, 16);
    return 'rgba(' + ((n >> 16) & 255) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + a + ')';
  }
  function paintFocus(duration) {
    if (!chart) { return; }
    var meta = chart.getDatasetMeta(0);
    var base = chart.outerRadius;
    meta.data.forEach(function (el, i) {
      var col = current.slices[i].color;
      el._model.outerRadius = (i === focusIdx) ? base + POP : base;
      el._model.backgroundColor = (focusIdx === null || i === focusIdx) ? col : hexA(col, 0.28);
    });
    chart.render({ duration: duration, easing: 'easeOutQuart' });
  }
  function setFocus(sliceIdx, legendItem) {
    // only react to real changes: this is what stops the jitter
    var key = sliceIdx === null ? null : sliceIdx + '|' + (legendItem ? legendItem.label : '');
    if (key === setFocus.last) { return; }
    setFocus.last = key;
    focusIdx = sliceIdx;
    var rows = elLegend.querySelectorAll('.x-sc-row');
    for (var i = 0; i < rows.length; i++) {
      var on = sliceIdx !== null && (legendItem
        ? rows[i].getAttribute('data-label') === legendItem.label
        : Number(rows[i].getAttribute('data-slice')) === sliceIdx);
      rows[i].classList.toggle('hl', on);
    }
    elLegend.classList.toggle('has-focus', sliceIdx !== null);
    canvas.style.cursor = sliceIdx !== null ? 'pointer' : 'default';
    paintFocus(280);
    showCenter(sliceIdx === null ? null : (legendItem || current.slices[sliceIdx]));
  }

  /* ---------- legend ---------- */
  function row(x, idx) {
    var pct = current.total ? (x.value / current.total * 100) : 0;
    var li = document.createElement('li');
    li.className = 'x-sc-row';
    li.style.animationDelay = Math.min(idx * 35, 700) + 'ms';
    li.setAttribute('data-slice', x.slice);
    li.setAttribute('data-label', x.label);
    li.innerHTML =
      '<span class="x-sc-dot" style="background:' + x.color + '"></span>' +
      '<span class="x-sc-name"></span>' +
      '<span class="x-sc-num">' + fmt(x.value) + '</span>' +
      '<span class="x-sc-pct">' + (pct < 0.1 ? '&lt;0.1' : pct.toFixed(1)) + '%</span>' +
      '<span class="x-sc-bar"><i style="background:' + x.color + '"></i></span>';
    li.querySelector('.x-sc-name').textContent = x.label;
    li.querySelector('.x-sc-name').title = x.label;
    li.addEventListener('mouseenter', function () { setFocus(x.slice, x); });
    setTimeout(function () { li.querySelector('.x-sc-bar i').style.width = Math.max(pct, 0.6) + '%'; }, 80 + Math.min(idx * 35, 700));
    return li;
  }
  function renderLegend(mode) {
    elLegend.innerHTML = '';
    var n = 0;
    current.top.forEach(function (x) { elLegend.appendChild(row(x, n++)); });
    if (current.rest.length) {
      var h = document.createElement('li');
      h.className = 'x-sc-sub';
      h.textContent = mode === 'type' ? 'Other states' : 'Other statuses';
      elLegend.appendChild(h);
      current.rest.forEach(function (x) { elLegend.appendChild(row(x, n++)); });
    }
  }

  /* ---------- chart ---------- */
  function draw(shaped, mode) {
    current = shaped;
    focusIdx = null; setFocus.last = undefined;
    elMeta.textContent = shaped.items.length + (mode === 'type' ? ' states' : ' statuses');
    if (!shaped.total) {
      elLegend.innerHTML = '<li class="x-sc-empty">No assets to show yet</li>';
      showCenter(null);
      if (chart) { chart.destroy(); chart = null; }
      return;
    }
    var surface = cssVar('--sc-surface', '#ffffff');
    var colors = shaped.slices.map(function (s) { return s.color; });
    var data = {
      labels: shaped.slices.map(function (s) { return s.label; }),
      datasets: [{
        data: shaped.slices.map(function (s) { return s.value; }),
        backgroundColor: colors.slice(),
        hoverBackgroundColor: colors.slice(),
        borderColor: surface,
        hoverBorderColor: surface,
        borderWidth: 2,
        hoverBorderWidth: 2
      }]
    };
    if (chart) { chart.destroy(); }
    chart = new Chart(canvas.getContext('2d'), {
      type: 'doughnut',
      data: data,
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutoutPercentage: 68,
        legend: { display: false },
        tooltips: { enabled: false },
        events: [],                       // we drive hover ourselves (no flicker)
        layout: { padding: POP + 3 },
        animation: { animateRotate: true, animateScale: true, duration: 1100, easing: 'easeOutQuart' }
      }
    });
    elCenter.classList.remove('focused');
    elTotal.style.color = '';
    elCap.textContent = 'total assets';
    countUp(shaped.total);
    renderLegend(mode);
  }

  canvas.addEventListener('mousemove', function (e) {
    if (!chart) { return; }
    var els = chart.getElementAtEvent(e);
    setFocus(els && els.length ? els[0]._index : null);
  });
  canvas.addEventListener('mouseleave', function () { setFocus(null); });
  elLegend.addEventListener('mouseleave', function () { setFocus(null); });

  function setMode(mode) {
    MODE = mode;
    var btns = seg.querySelectorAll('button');
    for (var i = 0; i < btns.length; i++) {
      var on = btns[i].getAttribute('data-mode') === mode;
      btns[i].classList.toggle('active', on);
      btns[i].setAttribute('aria-selected', on ? 'true' : 'false');
      if (on) { pill.style.left = btns[i].offsetLeft + 'px'; pill.style.width = btns[i].offsetWidth + 'px'; }
    }
    if (cache[mode]) { draw(cache[mode], mode); return; }
    $.ajax({
      type: 'GET',
      url: URLS[mode],
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
      dataType: 'json',
      success: function (raw) { cache[mode] = shape(raw, mode); if (MODE === mode) { draw(cache[mode], mode); } },
      error: function () { elLegend.innerHTML = '<li class="x-sc-empty">Could not load chart data</li>'; }
    });
  }

  seg.addEventListener('click', function (e) {
    var b = e.target.closest('button[data-mode]');
    if (b && b.getAttribute('data-mode') !== MODE) { setMode(b.getAttribute('data-mode')); }
  });

  /* follow light/dark switch: recolour slice borders, keep focus state */
  new MutationObserver(function () {
    if (!chart) { return; }
    var surface = cssVar('--sc-surface', '#ffffff');
    chart.data.datasets[0].borderColor = surface;
    chart.data.datasets[0].hoverBorderColor = surface;
    chart.update(0);
    paintFocus(0);
  }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });

  setMode(MODE);
})();
