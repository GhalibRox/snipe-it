/* ==========================================================================
   Custom UI fixes (loaded on every page from the sidebar partial)
   1. Copy buttons: clean text, real copy icon, "Copied!" feedback
   3. Column resizing for every bootstrap-table (widths remembered per table)
   ========================================================================== */
(function () {
  'use strict';
  if (window.__customui) { return; }
  window.__customui = true;
  var $ = window.jQuery;

  /* ---------------- 1. Copy buttons ---------------- */
  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var ta = document.createElement('textarea');
      ta.value = text; ta.setAttribute('readonly', '');
      ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy') ? resolve() : reject(); } catch (e) { reject(e); }
      ta.remove();
    });
  }
  function flash(el, ok) {
    var label = ok ? 'Copied!' : 'Copy failed';
    el.classList.remove('custom-copied', 'custom-copy-failed');
    void el.offsetWidth;
    el.classList.add(ok ? 'custom-copied' : 'custom-copy-failed');
    if ($ && $.fn.tooltip) {
      $(el).attr('data-original-title', label).tooltip('fixTitle').tooltip('show');
    }
    clearTimeout(el.__customt);
    el.__customt = setTimeout(function () {
      el.classList.remove('custom-copied', 'custom-copy-failed');
      if ($ && $.fn.tooltip) { $(el).tooltip('hide').attr('data-original-title', 'Copy'); }
    }, 1400);
  }
  // capture phase: runs before ClipboardJS (which copied untrimmed text)
  document.addEventListener('click', function (e) {
    var el = e.target.closest && e.target.closest('.js-copy-link');
    if (!el) { return; }
    var text = el.getAttribute('data-clipboard-text');
    var sel = el.getAttribute('data-clipboard-target');
    if (text === null && sel) {
      var src = document.querySelector(sel);
      text = src ? (src.value !== undefined && src.tagName === 'INPUT' ? src.value : src.textContent) : '';
    }
    if (text === null) { return; }               // not ours: let ClipboardJS handle it
    e.preventDefault();
    e.stopPropagation();
    text = String(text).replace(/ /g, ' ').replace(/[ \t]+\n/g, '\n').trim();
    copyText(text).then(function () { flash(el, true); }, function () { flash(el, false); });
  }, true);
  // keyboard: copy buttons are icons, make them focusable/activatable
  function enhanceCopy(root) {
    (root || document).querySelectorAll('.js-copy-link:not([data-custom])').forEach(function (el) {
      el.setAttribute('data-custom', '1');
      if (!el.hasAttribute('tabindex')) { el.setAttribute('tabindex', '0'); }
      el.setAttribute('role', 'button');
      if (!el.getAttribute('aria-label')) { el.setAttribute('aria-label', 'Copy'); }
      el.removeAttribute('aria-hidden');
      if (el.getAttribute('title') || el.getAttribute('data-original-title')) {
        el.setAttribute(el.getAttribute('data-original-title') ? 'data-original-title' : 'title', 'Copy');
      }
    });
  }
  document.addEventListener('keydown', function (e) {
    if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('js-copy-link')) {
      e.preventDefault(); e.target.click();
    }
  });

  /* ---------------- 3. Column resizing ---------------- */
  var KEY = 'custom-colw:';
  function load(id) { try { return JSON.parse(localStorage.getItem(KEY + id) || '{}'); } catch (e) { return {}; } }
  function save(id, w) { try { localStorage.setItem(KEY + id, JSON.stringify(w)); } catch (e) { /* quota */ } }

  function applyWidths(table) {
    var id = table.id; if (!id) { return; }
    var wrap = table.closest('.bootstrap-table');
    var widths = load(id);
    var ths = table.querySelectorAll(':scope > thead > tr:last-child > th');
    var css = '';
    ths.forEach(function (th, i) {
      var f = th.getAttribute('data-field');
      var w = f && widths[f];
      if (!w) { return; }
      var n = i + 1;
      var rule = '{width:' + w + 'px!important;min-width:' + w + 'px!important;max-width:' + w + 'px!important;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}';
      css += '#' + id + ' > thead > tr > th:nth-child(' + n + '),#' + id + ' > tbody > tr > td:nth-child(' + n + ')' + rule;
      if (wrap) { css += '[data-custom-wrap="' + id + '"] .sticky-header-container thead th:nth-child(' + n + ')' + rule; }
    });
    if (wrap) { wrap.setAttribute('data-custom-wrap', id); }
    var st = document.getElementById('custom-colw-' + id);
    if (!st) { st = document.createElement('style'); st.id = 'custom-colw-' + id; document.head.appendChild(st); }
    st.textContent = css;
  }

  function addHandles(table) {
    var id = table.id; if (!id) { return; }
    table.querySelectorAll(':scope > thead > tr:last-child > th').forEach(function (th) {
      var f = th.getAttribute('data-field');
      if (!f || f === 'state' || th.querySelector('.custom-col-resize')) { return; }
      // frozen columns are position:sticky (already a positioning context); only
      // static headers need relative, overriding sticky would shift them
      if (getComputedStyle(th).position === 'static') { th.style.position = 'relative'; }
      var h = document.createElement('span');
      h.className = 'custom-col-resize';
      h.title = 'Drag to resize, double-click to reset';
      th.appendChild(h);
      h.addEventListener('click', function (e) { e.stopPropagation(); e.preventDefault(); });
      h.addEventListener('dblclick', function (e) {
        e.stopPropagation(); e.preventDefault();
        var w = load(id); delete w[f]; save(id, w); applyWidths(table); refresh(table);
      });
      h.addEventListener('pointerdown', function (e) {
        e.stopPropagation(); e.preventDefault();
        var startX = e.clientX, startW = th.getBoundingClientRect().width;
        document.body.classList.add('custom-resizing');
        h.setPointerCapture(e.pointerId);
        var raf = 0, lastX = startX;
        function move(ev) {
          lastX = ev.clientX;
          if (raf) { return; }
          raf = requestAnimationFrame(function () {
            raf = 0;
            var w = load(id); w[f] = Math.max(48, Math.round(startW + (lastX - startX))); save(id, w);
            applyWidths(table);
          });
        }
        function up() {
          h.removeEventListener('pointermove', move);
          h.removeEventListener('pointerup', up);
          h.removeEventListener('pointercancel', up);
          document.body.classList.remove('custom-resizing');
          refresh(table);
        }
        h.addEventListener('pointermove', move);
        h.addEventListener('pointerup', up);
        h.addEventListener('pointercancel', up);
      });
    });
  }
  function refresh(table) {
    // let bootstrap-table / sticky header re-measure once, after the drag
    if ($ && $(table).data('bootstrap.table')) {
      try { $(table).bootstrapTable('resetView'); } catch (e) { /* older bt */ }
    }
  }

  function enhanceTable(table) {
    applyWidths(table);
    addHandles(table);
    var wrapper = table.closest('.bootstrap-table');
  }

  function scan() {
    enhanceCopy(document);
    document.querySelectorAll('.bootstrap-table table.table[id]').forEach(function (t) {
      if (!t.closest('.sticky-header-container')) { enhanceTable(t); }
    });
  }

  if ($) {
    // bootstrap-table re-renders header/body on load, sort, page change, column toggle
    $(document).on('post-header.bs.table post-body.bs.table load-success.bs.table column-switch.bs.table', 'table', function () {
      var t = this;
      setTimeout(function () {             // after Snipe-IT's own handlers re-bind
        if (t.id && !t.closest('.sticky-header-container')) { enhanceTable(t); }
        enhanceCopy(t.closest('.bootstrap-table') || document);
      }, 30);
    });
  }
  /* ---------------- 3b. Remembered page past the end ----------------
     Tables remember their page number. Opening a filtered list (e.g. one category)
     after browsing deep into the full list asks for a page that doesn't exist: the
     server returns no rows but a total above zero, and the table shows "No matching
     records". Go back to page 1 once when that happens. */
  if ($) {
    $(document).on('load-success.bs.table', 'table', function (e, data) {
      var $t = $(this);
      if (data && data.total > 0 && Array.isArray(data.rows) && data.rows.length === 0) {
        if ($t.data('custom-repaged')) { return; }
        $t.data('custom-repaged', true);
        setTimeout(function () { try { $t.bootstrapTable('selectPage', 1); } catch (err) { /* not a bootstrap-table */ } }, 0);
      } else {
        $t.removeData('custom-repaged');
      }
    });
  }

  /* ---------------- 3c. Sidebar sections open their main page ----------------
     Assets, Maintenances, People, Settings and Reports are "#" links that only unfold a
     sub-menu; with the sidebar collapsed to icons a click did nothing useful. A click on
     the section now opens its main page (the sub-menu shows open there). The arrow at the
     right still only folds/unfolds. */
  var SECTION_HOME = ['/hardware', '/maintenances', '/users', '/admin', '/reports'];
  function sectionTarget(link) {
    var menu = link.parentElement.querySelector(':scope > .treeview-menu');
    if (!menu) { return null; }
    var links = menu.querySelectorAll('a[href]'), first = null;
    for (var i = 0; i < links.length; i++) {
      var raw = links[i].getAttribute('href');
      if (!raw || raw.charAt(0) === '#') { continue; }
      var u;
      try { u = new URL(links[i].href, location.href); } catch (e) { continue; }
      if (u.origin !== location.origin) { continue; }
      if (!u.search && SECTION_HOME.indexOf(u.pathname.replace(/\/+$/, '')) !== -1) { return u.href; }
      if (!first) { first = u.href; }
    }
    return first;
  }
  function wireSections() {
    document.querySelectorAll('.sidebar-menu > li.treeview > a').forEach(function (a) {
      var raw = a.getAttribute('href');
      if (raw && raw !== '#') { return; }
      var target = sectionTarget(a);
      if (a.id === 'settings') {          // Settings: the Admin Settings page, when this user has it
        var admin = document.querySelector('.main-header a[href$="/admin"], .main-header a[href$="/admin/"]');
        if (admin) { target = admin.href; }
      }
      if (target) { a.setAttribute('href', target); a.setAttribute('data-section-home', '1'); }
    });
  }
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0) { return; }
    var a = e.target.closest && e.target.closest('.sidebar-menu > li.treeview > a[data-section-home]');
    if (!a) { return; }
    if (e.target.closest('.pull-right, .pull-right-container, .fa-angle-left')) {
      e.preventDefault();                 // arrow: fold/unfold only (AdminLTE handles it)
      return;
    }
    e.stopPropagation();                  // keep AdminLTE's tree from cancelling the navigation
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }   // new tab/window: browser default
    e.preventDefault();
    location.assign(a.href);
  }, true);

  /* ---------------- 4. Instant navigation: prefetch on hover ---------------- */
  // Speculation Rules (Chrome/Edge): fetch a same-origin page when the pointer rests on its
  // link (~200 ms), so the click lands on an already-loaded page. GET pages only; anything
  // that exports, downloads, prints, generates or ends the session is excluded.
  function addPrefetch() {
    if (!HTMLScriptElement.supports || !HTMLScriptElement.supports('speculationrules')) { return; }
    if (document.getElementById('custom-prefetch')) { return; }
    var rules = {
      prefetch: [{
        source: 'document',
        where: { and: [
          { href_matches: '/*' },
          { not: { href_matches: [
            '/logout*', '/*export*', '/*download*', '/*label*', '/*print*', '/*qr_code*', '/*barcode*',
            '/reports/*', '/import*', '/*delete*', '/*destroy*', '/api/*', '/*.csv', '/*.pdf'
          ] } },
          { not: { selector_matches: '[target="_blank"], [download], [data-toggle], [data-method], .no-prefetch' } }
        ] },
        eagerness: 'moderate'
      }]
    };
    var s = document.createElement('script');
    s.type = 'speculationrules';
    s.id = 'custom-prefetch';
    var nonced = document.querySelector('script[nonce]');
    if (nonced && nonced.nonce) { s.nonce = nonced.nonce; }
    s.textContent = JSON.stringify(rules);
    document.head.appendChild(s);
  }

  var mo = new MutationObserver(function (muts) {
    for (var i = 0; i < muts.length; i++) {
      if (muts[i].addedNodes.length) { clearTimeout(mo.t); mo.t = setTimeout(scan, 120); return; }
    }
  });
  function start() { wireSections(); scan(); addPrefetch(); mo.observe(document.body, { childList: true, subtree: true }); }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
})();
