/* Custom asset tree editor (Admin > Asset tree). Vanilla JS + optional select2. */
(function () {
  'use strict';
  var D = window.customTreeData;
  var root = document.getElementById('custom-tree-editor');
  if (!D || !root) { return; }

  var ICONS = ['fas fa-laptop', 'fas fa-computer', 'fas fa-desktop', 'fas fa-tv', 'fas fa-mobile-screen', 'fas fa-tablet-screen-button',
    'fas fa-microchip', 'fas fa-hard-drive', 'fas fa-memory', 'fas fa-keyboard', 'fas fa-computer-mouse', 'fas fa-headphones',
    'fas fa-camera', 'fas fa-camera-retro', 'fas fa-video', 'fas fa-print', 'fas fa-barcode', 'fas fa-film',
    'fas fa-server', 'fas fa-network-wired', 'fas fa-wifi', 'fas fa-tower-broadcast', 'fas fa-shield-halved', 'fas fa-fingerprint',
    'fas fa-phone-volume', 'fas fa-volume-high', 'fas fa-plug', 'fas fa-lightbulb', 'fas fa-battery-full', 'fas fa-satellite-dish',
    'fas fa-chair', 'fas fa-couch', 'fas fa-table-cells-large', 'fas fa-box-archive', 'fas fa-box', 'fas fa-boxes-stacked',
    'fas fa-snowflake', 'fas fa-fan', 'fas fa-wind', 'fas fa-droplet', 'fas fa-glass-water', 'fas fa-fire-burner',
    'fas fa-temperature-low', 'fas fa-scissors', 'fas fa-paint-roller', 'fas fa-tree', 'fas fa-user-tag', 'fas fa-pen-nib',
    'fas fa-screwdriver-wrench', 'fas fa-toolbox', 'fas fa-car', 'fas fa-key', 'fas fa-tag', 'fas fa-layer-group',
    'fas fa-cube', 'fas fa-cubes', 'fas fa-building', 'fas fa-warehouse', 'fas fa-truck', 'fas fa-star'];
  var PALETTE = ['#60a5fa', '#34d399', '#f472b6', '#fb923c', '#a78bfa', '#facc15', '#22d3ee', '#f87171', '#4ade80', '#c084fc'];

  var clone = function (o) { return JSON.parse(JSON.stringify(o)); };
  var uid = function (p) { return (p || 'n') + Math.random().toString(36).slice(2, 10); };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var fmt = function (n) { return Number(n || 0).toLocaleString(); };

  var saved = clone(D.tree);
  var state = clone(D.tree);
  var collapsed = {};
  var filter = '';
  state.groups.forEach(function (g) { collapsed[g.id] = true; });

  var catById = {}; D.categories.forEach(function (c) { catById[c.id] = c; });
  var statusById = {}; D.statuses.forEach(function (s) { statusById[s.id] = s; });

  var elGroups = root.querySelector('.custom-te-groups');
  var elPreview = root.querySelector('.custom-te-pv');
  var elDirty = root.querySelector('.custom-te-dirty');

  /* ---------- counts ---------- */
  function count(cats, type, value) {
    var n = 0;
    (cats || []).forEach(function (c) {
      var k = D.counts[c]; if (!k) { return; }
      if (!type) { n += k.total || 0; }
      else if (type === 'state') { n += (k.state && k.state[value]) || 0; }
      else { n += (k.status && k.status[value]) || 0; }
    });
    return n;
  }

  /* ---------- dirty tracking ---------- */
  function isDirty() { return JSON.stringify(state) !== JSON.stringify(saved); }
  function touch(rerender) {
    elDirty.hidden = !isDirty();
    if (rerender) { render(); } else { renderPreview(); updateCounts(); }
  }
  window.addEventListener('beforeunload', function (e) { if (isDirty()) { e.preventDefault(); e.returnValue = ''; } });

  /* ---------- options ---------- */
  root.querySelectorAll('[data-opt]').forEach(function (cb) {
    var k = cb.getAttribute('data-opt');
    cb.checked = !!state.options[k];
    cb.addEventListener('change', function () { state.options[k] = cb.checked; touch(false); });
  });
  function syncOptions() {
    root.querySelectorAll('[data-opt]').forEach(function (cb) { cb.checked = !!state.options[cb.getAttribute('data-opt')]; });
  }

  /* ---------- rendering ---------- */
  function filterOptions(selected) {
    var h = '<optgroup label="States">';
    Object.keys(D.states).forEach(function (k) {
      h += '<option value="state:' + esc(k) + '"' + (selected === 'state:' + k ? ' selected' : '') + '>' + esc(D.states[k]) + ' (any status)</option>';
    });
    h += '</optgroup><optgroup label="Statuses">';
    D.statuses.forEach(function (s) {
      h += '<option value="status:' + s.id + '"' + (selected === 'status:' + s.id ? ' selected' : '') + '>' + esc(s.name) + '</option>';
    });
    return h + '</optgroup>';
  }

  function childHtml(g, c) {
    var sel = c.type + ':' + c.value;
    return '<div class="custom-te-child' + (c.hidden ? ' is-hidden' : '') + '" draggable="false" data-child="' + esc(c.id) + '">' +
      '<span class="custom-te-handle" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span>' +
      '<input type="color" class="custom-te-color" data-f="color" value="' + esc(c.color || '#94a3b8') + '" title="Dot colour">' +
      '<input type="text" class="form-control custom-te-clabel" data-f="label" maxlength="60" value="' + esc(c.label) + '" placeholder="Branch name">' +
      '<select class="form-control" data-f="filter">' + filterOptions(sel) + '</select>' +
      '<span class="custom-te-count" data-count="child">' + fmt(count(g.categories, c.type, c.value)) + '</span>' +
      '<button type="button" class="custom-te-ibtn' + (c.hidden ? ' off' : '') + '" data-act="toggle-child" title="' + (c.hidden ? 'Hidden - click to show' : 'Visible - click to hide') + '"><i class="fas ' + (c.hidden ? 'fa-eye-slash' : 'fa-eye') + '"></i></button>' +
      '<button type="button" class="custom-te-ibtn danger" data-act="del-child" title="Remove branch"><i class="fas fa-trash-can"></i></button>' +
      '</div>';
  }

  function groupHtml(g, idx) {
    var isCol = !!collapsed[g.id];
    var cats = g.categories.map(function (id) { return '<option value="' + id + '" selected>' + esc(catById[id] ? catById[id].name : ('#' + id)) + '</option>'; }).join('');
    D.categories.forEach(function (c) { if (g.categories.indexOf(c.id) === -1) { cats += '<option value="' + c.id + '">' + esc(c.name) + '</option>'; } });
    var kids = g.children.length ? g.children.map(function (c) { return childHtml(g, c); }).join('') : '<div class="custom-te-empty">No branches yet. Clicking the group in the sidebar lists all its assets.</div>';
    return '<div class="custom-te-group' + (isCol ? ' collapsed' : '') + (g.hidden ? ' is-hidden' : '') + '" data-group="' + esc(g.id) + '" style="animation-delay:' + Math.min(idx * 25, 500) + 'ms">' +
      '<div class="custom-te-ghead">' +
        '<span class="custom-te-handle" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span>' +
        '<button type="button" class="custom-te-chev" data-act="toggle-collapse" title="Expand / collapse"><i class="fas fa-chevron-down"></i></button>' +
        '<button type="button" class="custom-te-iconbtn" data-act="pick-icon" title="Change icon" style="--te-c:' + esc(g.color || '#60a5fa') + '"><i class="' + esc(g.icon) + '"></i></button>' +
        '<input type="color" class="custom-te-color" data-f="gcolor" value="' + esc(g.color || '#60a5fa') + '" title="Icon colour">' +
        '<input type="text" class="form-control custom-te-label" data-f="glabel" maxlength="60" value="' + esc(g.label) + '" placeholder="Group name">' +
        '<span class="custom-te-count" data-count="group">' + fmt(count(g.categories)) + '</span>' +
        '<button type="button" class="custom-te-ibtn' + (g.hidden ? ' off' : '') + '" data-act="toggle-group" title="' + (g.hidden ? 'Hidden - click to show' : 'Visible - click to hide') + '"><i class="fas ' + (g.hidden ? 'fa-eye-slash' : 'fa-eye') + '"></i></button>' +
        '<button type="button" class="custom-te-ibtn danger" data-act="del-group" title="Delete group"><i class="fas fa-trash-can"></i></button>' +
      '</div>' +
      '<div class="custom-te-gbody">' +
        '<div class="custom-te-row"><label>Categories</label><select class="form-control custom-te-cats" data-f="cats" multiple>' + cats + '</select></div>' +
        '<div class="custom-te-row"><label></label><label class="custom-te-check"><input type="checkbox" data-f="alllink"' + (g.show_all_link ? ' checked' : '') + '> Show an "All ' + esc(g.label) + '" link</label></div>' +
        '<div class="custom-te-children">' + kids + '</div>' +
        '<div class="custom-te-addrow">' +
          '<button type="button" class="btn btn-default" data-act="add-child"><i class="fas fa-plus"></i> Add branch</button>' +
          '<button type="button" class="btn btn-default" data-act="fill-children" title="Add a branch for every status used in these categories"><i class="fas fa-wand-magic-sparkles"></i> Add all used statuses</button>' +
          '<button type="button" class="btn btn-default" data-act="add-states" title="Add Deployed / Ready / Pending / Undeployable / Archived"><i class="fas fa-layer-group"></i> Add state branches</button>' +
        '</div>' +
      '</div>' +
    '</div>';
  }

  function render() {
    var list = state.groups.filter(function (g) { return !filter || g.label.toLowerCase().indexOf(filter) > -1; });
    elGroups.innerHTML = list.length ? list.map(groupHtml).join('') :
      '<div class="box"><div class="box-body custom-te-empty">' + (filter ? 'No groups match "' + esc(filter) + '".' : 'No groups yet. Use "Add group" or "Rebuild from data".') + '</div></div>';
    if (window.jQuery && jQuery.fn.select2) {
      jQuery(elGroups).find('.custom-te-cats').select2({ width: '100%', placeholder: 'Pick one or more categories' })
        .on('change', function () {
          var g = findGroup(this.closest('[data-group]').getAttribute('data-group'));
          g.categories = (jQuery(this).val() || []).map(Number);
          touch(false);
        });
    }
    elDirty.hidden = !isDirty();
    renderPreview();
  }

  function updateCounts() {
    state.groups.forEach(function (g) {
      var el = elGroups.querySelector('[data-group="' + g.id + '"]'); if (!el) { return; }
      el.querySelector('[data-count="group"]').textContent = fmt(count(g.categories));
      g.children.forEach(function (c) {
        var ce = el.querySelector('[data-child="' + c.id + '"] [data-count="child"]');
        if (ce) { ce.textContent = fmt(count(g.categories, c.type, c.value)); }
      });
    });
  }

  function renderPreview() {
    var hideEmpty = state.options.hide_empty, showCounts = state.options.show_counts;
    var h = '';
    state.groups.forEach(function (g) {
      if (g.hidden || !g.categories.length) { return; }
      var total = count(g.categories);
      if (hideEmpty && !total) { return; }
      var kids = '';
      if (g.show_all_link) { kids += '<li><i class="fas fa-layer-group" style="font-size:10px"></i> All ' + esc(g.label) + (showCounts ? '<span class="pv-n">' + fmt(total) + '</span>' : '') + '</li>'; }
      g.children.forEach(function (c) {
        if (c.hidden) { return; }
        var n = count(g.categories, c.type, c.value);
        if (hideEmpty && !n) { return; }
        kids += '<li><i class="fas fa-circle" style="color:' + esc(c.color || '#94a3b8') + '"></i> ' + esc(c.label) + (showCounts ? '<span class="pv-n">' + fmt(n) + '</span>' : '') + '</li>';
      });
      h += '<li><div class="pv-g" data-pv="' + esc(g.id) + '"><span class="pv-i" style="--pv-c:' + esc(g.color || '#60a5fa') + '"><i class="' + esc(g.icon) + '"></i></span>' + esc(g.label) +
        (showCounts ? '<span class="pv-n">' + fmt(total) + '</span>' : '') + '</div>' + (kids ? '<ul>' + kids + '</ul>' : '') + '</li>';
    });
    elPreview.innerHTML = h || '<li style="padding:10px">Nothing visible yet.</li>';
  }

  /* ---------- lookups ---------- */
  function findGroup(id) { for (var i = 0; i < state.groups.length; i++) { if (state.groups[i].id === id) { return state.groups[i]; } } return null; }
  function findChild(g, id) { for (var i = 0; i < g.children.length; i++) { if (g.children[i].id === id) { return g.children[i]; } } return null; }
  function shortName(status, groupLabel) {
    var s = status;
    [groupLabel, groupLabel.replace(/s$/i, '')].forEach(function (w) {
      if (w) { s = s.replace(new RegExp('\\s*\\b' + w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\b\\s*', 'ig'), ' '); }
    });
    s = s.replace(/\s+/g, ' ').trim();
    return s || status;
  }

  /* ---------- input events ---------- */
  elGroups.addEventListener('input', function (e) {
    var t = e.target, gEl = t.closest('[data-group]'); if (!gEl) { return; }
    var g = findGroup(gEl.getAttribute('data-group')), f = t.getAttribute('data-f');
    if (f === 'glabel') { g.label = t.value; }
    else if (f === 'gcolor') { g.color = t.value; gEl.querySelector('.custom-te-iconbtn').style.setProperty('--te-c', t.value); }
    else {
      var cEl = t.closest('[data-child]'); if (!cEl) { return; }
      var c = findChild(g, cEl.getAttribute('data-child'));
      if (f === 'label') { c.label = t.value; }
      if (f === 'color') { c.color = t.value; }
    }
    touch(false);
  });
  elGroups.addEventListener('change', function (e) {
    var t = e.target, gEl = t.closest('[data-group]'); if (!gEl) { return; }
    var g = findGroup(gEl.getAttribute('data-group')), f = t.getAttribute('data-f');
    if (f === 'alllink') { g.show_all_link = t.checked; touch(false); return; }
    if (f === 'cats' && !(window.jQuery && jQuery.fn.select2)) {
      g.categories = Array.prototype.filter.call(t.options, function (o) { return o.selected; }).map(function (o) { return Number(o.value); });
      touch(false); return;
    }
    if (f === 'filter') {
      var c = findChild(g, t.closest('[data-child]').getAttribute('data-child'));
      var parts = t.value.split(':');
      c.type = parts[0]; c.value = parts[0] === 'status' ? Number(parts[1]) : parts[1];
      touch(false);
    }
  });

  /* ---------- buttons ---------- */
  root.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]'); if (!b || b.tagName === 'INPUT') { return; }
    var act = b.getAttribute('data-act');
    var gEl = b.closest('[data-group]'), g = gEl ? findGroup(gEl.getAttribute('data-group')) : null;
    var cEl = b.closest('[data-child]'), c = (g && cEl) ? findChild(g, cEl.getAttribute('data-child')) : null;

    switch (act) {
      case 'toggle-collapse': collapsed[g.id] = !collapsed[g.id]; gEl.classList.toggle('collapsed', collapsed[g.id]); break;
      case 'toggle-group': g.hidden = !g.hidden; touch(true); break;
      case 'toggle-child': c.hidden = !c.hidden; touch(true); break;
      case 'del-group':
        if (confirmInline(b, 'Delete group?')) { state.groups.splice(state.groups.indexOf(g), 1); touch(true); }
        break;
      case 'del-child': g.children.splice(g.children.indexOf(c), 1); touch(true); break;
      case 'add-child': {
        var used = g.children.map(function (x) { return x.type + ':' + x.value; });
        var firstStatus = D.statuses.filter(function (s) { return used.indexOf('status:' + s.id) === -1 && count(g.categories, 'status', s.id) > 0; })[0] || D.statuses[0];
        g.children.push({ id: uid('c'), label: firstStatus ? shortName(firstStatus.name, g.label) : 'New branch', type: 'status', value: firstStatus ? firstStatus.id : 0, color: firstStatus && firstStatus.color ? firstStatus.color : '#94a3b8', hidden: false });
        collapsed[g.id] = false; touch(true);
        break;
      }
      case 'fill-children': {
        var have = g.children.map(function (x) { return x.type + ':' + x.value; });
        var added = 0;
        D.statuses.map(function (s) { return { s: s, n: count(g.categories, 'status', s.id) }; })
          .filter(function (x) { return x.n > 0 && have.indexOf('status:' + x.s.id) === -1; })
          .sort(function (a, b2) { return b2.n - a.n; })
          .forEach(function (x) { added++; g.children.push({ id: uid('c'), label: shortName(x.s.name, g.label), type: 'status', value: x.s.id, color: x.s.color || '#94a3b8', hidden: false }); });
        toast(added ? 'Added ' + added + ' branch' + (added > 1 ? 'es' : '') : 'Every used status is already a branch', true);
        collapsed[g.id] = false; touch(true);
        break;
      }
      case 'add-states': {
        var colors = { Deployed: '#3b82f6', RTD: '#10b981', Pending: '#f59e0b', Undeployable: '#ef4444', Archived: '#94a3b8' };
        var hasS = g.children.map(function (x) { return x.type + ':' + x.value; });
        Object.keys(D.states).forEach(function (k) {
          if (hasS.indexOf('state:' + k) === -1) { g.children.push({ id: uid('c'), label: D.states[k], type: 'state', value: k, color: colors[k], hidden: false }); }
        });
        collapsed[g.id] = false; touch(true);
        break;
      }
      case 'pick-icon': openIconPicker(b, g); break;
      case 'add-group': {
        var ng = { id: uid('g'), label: 'New group', icon: 'fas fa-box', color: PALETTE[state.groups.length % PALETTE.length], categories: [], hidden: false, show_all_link: true, children: [] };
        state.groups.unshift(ng); collapsed[ng.id] = false; filter = ''; root.querySelector('[data-act="search"]').value = '';
        touch(true);
        var inp = elGroups.querySelector('[data-group="' + ng.id + '"] .custom-te-label'); if (inp) { inp.focus(); inp.select(); }
        break;
      }
      case 'expand': state.groups.forEach(function (x) { collapsed[x.id] = false; }); render(); break;
      case 'collapse': state.groups.forEach(function (x) { collapsed[x.id] = true; }); render(); break;
      case 'discard':
        if (!isDirty()) { toast('Nothing to discard', true); break; }
        state = clone(saved); syncOptions(); render(); toast('Changes discarded', true);
        break;
      case 'regenerate':
        if (confirmInline(b, 'Replace with automatic tree?')) {
          state = clone(D.defaultTree); state.groups.forEach(function (x) { collapsed[x.id] = true; });
          syncOptions(); render(); toast('Rebuilt from current data. Review, then Save.', true);
        }
        break;
      case 'save': save(b); break;
    }
  });

  root.querySelector('[data-act="search"]').addEventListener('input', function (e) { filter = e.target.value.trim().toLowerCase(); render(); });

  /* two-step confirm without a blocking dialog */
  function confirmInline(btn, text) {
    if (btn.getAttribute('data-armed') === '1') { btn.removeAttribute('data-armed'); return true; }
    var oldHtml = btn.innerHTML, oldTitle = btn.title;
    btn.setAttribute('data-armed', '1'); btn.title = text + ' Click again to confirm';
    if (btn.classList.contains('btn')) { btn.innerHTML = '<i class="fas fa-triangle-exclamation"></i> Click again to confirm'; }
    else { btn.classList.add('off'); }
    setTimeout(function () { btn.removeAttribute('data-armed'); btn.innerHTML = oldHtml; btn.title = oldTitle; btn.classList.remove('off'); }, 3000);
    return false;
  }

  /* ---------- icon picker ---------- */
  var picker = null;
  function closePicker() { if (picker) { picker.remove(); picker = null; } }
  function openIconPicker(btn, g) {
    closePicker();
    picker = document.createElement('div');
    picker.className = 'custom-te-icons';
    picker.innerHTML = '<input type="text" class="form-control" placeholder="Custom: fas fa-laptop" value="' + esc(g.icon) + '">' +
      '<div class="custom-te-icons-grid">' + ICONS.map(function (ic) { return '<button type="button" data-ic="' + ic + '" title="' + ic + '"><i class="' + ic + '"></i></button>'; }).join('') + '</div>';
    document.body.appendChild(picker);
    var r = btn.getBoundingClientRect();
    picker.style.left = (window.scrollX + r.left) + 'px';
    picker.style.top = (window.scrollY + r.bottom + 6) + 'px';
    var input = picker.querySelector('input');
    var apply = function (ic) {
      if (!/^[a-z0-9\- ]{3,60}$/.test(ic)) { return; }
      g.icon = ic; btn.innerHTML = '<i class="' + esc(ic) + '"></i>'; touch(false);
    };
    picker.addEventListener('click', function (e) { var b = e.target.closest('[data-ic]'); if (b) { apply(b.getAttribute('data-ic')); closePicker(); } });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { apply(input.value.trim()); closePicker(); } if (e.key === 'Escape') { closePicker(); } });
    input.focus(); input.select();
    setTimeout(function () { document.addEventListener('mousedown', outside); }, 0);
    function outside(e) { if (picker && !picker.contains(e.target) && e.target !== btn) { closePicker(); document.removeEventListener('mousedown', outside); } }
  }

  /* ---------- drag and drop (groups and branches) ---------- */
  var drag = null;
  elGroups.addEventListener('mousedown', function (e) {
    var h = e.target.closest('.custom-te-handle'); if (!h) { return; }
    var item = h.closest('[data-child]') || h.closest('[data-group]');
    item.setAttribute('draggable', 'true');
  });
  elGroups.addEventListener('dragstart', function (e) {
    var item = e.target.closest && (e.target.closest('[data-child]') || e.target.closest('[data-group]'));
    if (!item || item.getAttribute('draggable') !== 'true') { e.preventDefault(); return; }
    drag = { el: item, kind: item.hasAttribute('data-child') ? 'child' : 'group', group: item.closest('[data-group]').getAttribute('data-group') };
    item.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
    try { e.dataTransfer.setData('text/plain', 'x'); } catch (err) { /* IE */ }
  });
  function clearMarks() { elGroups.querySelectorAll('.drop-before,.drop-after').forEach(function (x) { x.classList.remove('drop-before', 'drop-after'); }); }
  elGroups.addEventListener('dragover', function (e) {
    if (!drag) { return; }
    var target = drag.kind === 'child' ? e.target.closest('[data-child]') : e.target.closest('[data-group]');
    if (!target || target === drag.el) { return; }
    if (drag.kind === 'child' && target.closest('[data-group]').getAttribute('data-group') !== drag.group) { return; }
    e.preventDefault();
    clearMarks();
    var r = target.getBoundingClientRect();
    target.classList.add(e.clientY < r.top + r.height / 2 ? 'drop-before' : 'drop-after');
  });
  elGroups.addEventListener('drop', function (e) {
    if (!drag) { return; }
    var target = elGroups.querySelector('.drop-before,.drop-after'); if (!target) { return; }
    e.preventDefault();
    var before = target.classList.contains('drop-before');
    if (drag.kind === 'group') {
      var from = findGroup(drag.el.getAttribute('data-group')), to = findGroup(target.getAttribute('data-group'));
      state.groups.splice(state.groups.indexOf(from), 1);
      state.groups.splice(state.groups.indexOf(to) + (before ? 0 : 1), 0, from);
    } else {
      var g = findGroup(drag.group);
      var cf = findChild(g, drag.el.getAttribute('data-child')), ct = findChild(g, target.getAttribute('data-child'));
      g.children.splice(g.children.indexOf(cf), 1);
      g.children.splice(g.children.indexOf(ct) + (before ? 0 : 1), 0, cf);
    }
    touch(true);
  });
  elGroups.addEventListener('dragend', function () {
    if (drag) { drag.el.classList.remove('dragging'); drag.el.setAttribute('draggable', 'false'); }
    drag = null; clearMarks();
  });

  /* preview click scrolls to the group */
  elPreview.addEventListener('click', function (e) {
    var p = e.target.closest('[data-pv]'); if (!p) { return; }
    var id = p.getAttribute('data-pv');
    collapsed[id] = false;
    filter = ''; root.querySelector('[data-act="search"]').value = '';
    render();
    var el = elGroups.querySelector('[data-group="' + id + '"]');
    if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); el.animate([{ boxShadow: '0 0 0 3px var(--te-accent)' }, { boxShadow: '0 0 0 0 transparent' }], { duration: 1200 }); }
  });

  /* ---------- save ---------- */
  function save(btn) {
    var bad = state.groups.filter(function (g) { return !g.hidden && !g.categories.length; });
    if (bad.length) {
      toast('"' + bad[0].label + '" has no category. Pick one or hide it.', false);
      collapsed[bad[0].id] = false; render(); return;
    }
    btn.disabled = true;
    var old = btn.innerHTML; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving';
    fetch(D.saveUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') || {}).content },
      body: JSON.stringify(state)
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (!res.ok || !res.j.ok) { throw new Error((res.j && res.j.message) || 'Save failed'); }
        state = clone(res.j.tree); saved = clone(res.j.tree); syncOptions(); render();
        toast('Saved. Reload any page to see the new sidebar.', true);
      })
      .catch(function (err) { toast(err.message || 'Save failed', false); })
      .then(function () { btn.disabled = false; btn.innerHTML = old; });
  }

  function toast(msg, ok) {
    var t = document.createElement('div');
    t.className = 'custom-te-toast ' + (ok ? 'ok' : 'err');
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(function () { t.style.transition = 'opacity .3s, transform .3s'; t.style.opacity = '0'; t.style.transform = 'translateY(6px)'; }, 2600);
    setTimeout(function () { t.remove(); }, 3000);
  }

  render();
})();
