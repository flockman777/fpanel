/* SSL/TLS Certificates — client-side search, pagination and info-box dismiss. */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  // -------------------------------------------------------------- Wizard list
  function initWizard() {
    var form = document.querySelector('[data-ssl-wizard]');
    if (!form) return;
    var list = form.querySelector('[data-ssl-wizard-list]');
    var search = form.querySelector('[data-ssl-wizard-search]');
    var sizeSel = form.querySelector('[data-ssl-page-size]');
    var pager = form.querySelector('[data-ssl-pager]');
    var empty = form.querySelector('[data-ssl-wizard-empty]');
    if (!list || !pager) return;

    var items = Array.prototype.slice.call(list.querySelectorAll('.ssl-domain-item'));
    var total = items.length;
    var pageSize = parseInt(sizeSel && sizeSel.value ? sizeSel.value : '20', 10) || 20;
    var page = 1;
    var query = '';

    function matches(item, q) {
      if (!q) return true;
      var hay = (item.getAttribute('data-domain') || '') + ' ' + (item.textContent || '');
      return hay.toLowerCase().indexOf(q) !== -1;
    }

    function filtered() {
      return items.filter(function (item) { return matches(item, query); });
    }

    function makeBtn(label, targetPage, opts) {
      opts = opts || {};
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'ssl-pg' + (opts.active ? ' is-active' : '');
      b.textContent = label;
      if (opts.title) b.title = opts.title;
      if (opts.aria) b.setAttribute('aria-label', opts.aria);
      if (opts.active) b.setAttribute('aria-current', 'page');
      if (opts.disabled) b.disabled = true;
      if (!opts.disabled) {
        b.addEventListener('click', function () {
          page = targetPage;
          render();
        });
      }
      return b;
    }

    function render() {
      var vis = filtered();
      var pages = Math.max(1, Math.ceil(vis.length / pageSize));
      if (page > pages) page = pages;
      if (page < 1) page = 1;
      var start = (page - 1) * pageSize;
      var end = start + pageSize;

      // Hide every item first, then reveal the current page of matches.
      items.forEach(function (item) { item.hidden = true; });
      vis.slice(start, end).forEach(function (item) { item.hidden = false; });

      if (empty) empty.hidden = vis.length !== 0;
      pager.innerHTML = '';
      if (vis.length === 0) {
        pager.hidden = true;
        return;
      }
      pager.hidden = false;

      pager.appendChild(makeBtn('«', 1, {
        disabled: page <= 1, title: 'First page', aria: 'First page'
      }));
      pager.appendChild(makeBtn('‹', page - 1, {
        disabled: page <= 1, title: 'Previous page', aria: 'Previous page'
      }));

      // Compact numeric pager: up to 7 page buttons around the current page.
      var winStart = Math.max(1, page - 3);
      var winEnd = Math.min(pages, winStart + 6);
      winStart = Math.max(1, winEnd - 6);
      if (winStart > 1) {
        pager.appendChild(makeBtn('1', 1, { active: page === 1 }));
        if (winStart > 2) {
          var gap = document.createElement('span');
          gap.className = 'ssl-pg';
          gap.textContent = '…';
          gap.style.pointerEvents = 'none';
          pager.appendChild(gap);
        }
      }
      for (var p = winStart; p <= winEnd; p++) {
        pager.appendChild(makeBtn(String(p), p, { active: p === page, aria: 'Page ' + p }));
      }
      if (winEnd < pages) {
        if (winEnd < pages - 1) {
          var gap2 = document.createElement('span');
          gap2.className = 'ssl-pg';
          gap2.textContent = '…';
          gap2.style.pointerEvents = 'none';
          pager.appendChild(gap2);
        }
        pager.appendChild(makeBtn(String(pages), pages, { active: page === pages }));
      }

      pager.appendChild(makeBtn('›', page + 1, {
        disabled: page >= pages, title: 'Next page', aria: 'Next page'
      }));
      pager.appendChild(makeBtn('»', pages, {
        disabled: page >= pages, title: 'Last page', aria: 'Last page'
      }));
    }

    if (search) {
      search.addEventListener('input', function () {
        query = (search.value || '').trim().toLowerCase();
        page = 1;
        render();
      });
    }
    if (sizeSel) {
      sizeSel.addEventListener('change', function () {
        pageSize = parseInt(sizeSel.value, 10) || 20;
        page = 1;
        render();
      });
    }

    // Warn when submitting without any domain ticked (visible or not).
    form.addEventListener('submit', function (e) {
      if (!form.querySelector('input[name="domains[]"]:checked')) {
        e.preventDefault();
        window.alert('Select at least one domain to secure.');
        if (search) search.focus();
      }
    });

    render();
    void total;
  }

  // ------------------------------------------------------------- Status list
  function initStatus() {
    var list = document.querySelector('[data-ssl-status-list]');
    var search = document.querySelector('[data-ssl-status-search]');
    var count = document.querySelector('[data-ssl-status-count]');
    var empty = document.querySelector('[data-ssl-status-empty]');
    if (!list) return;

    var cards = Array.prototype.slice.call(list.querySelectorAll('.ssl-status-card'));
    var total = cards.length;

    function update() {
      var q = (search && search.value ? search.value : '').trim().toLowerCase();
      var shown = 0;
      cards.forEach(function (card) {
        var hay = (card.getAttribute('data-domain') || '') + ' ' + (card.textContent || '');
        var ok = !q || hay.toLowerCase().indexOf(q) !== -1;
        card.hidden = !ok;
        if (ok) shown++;
      });
      if (count) {
        count.innerHTML = '<strong>Showing</strong> ' + shown + ' of ' + total + ' domains';
      }
      if (empty) empty.hidden = shown !== 0 || total === 0;
    }

    if (search) search.addEventListener('input', update);
    update();
  }

  // ---------------------------------------------------------------- Info box
  function initInfo() {
    document.querySelectorAll('[data-ssl-info-close]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var box = btn.closest('[data-ssl-info]');
        if (box) box.remove();
      });
    });
  }

  ready(function () {
    initWizard();
    initStatus();
    initInfo();
  });
})();
