/* Exclusive pages interactions: table filters, tabs, switches, copy-to-clipboard,
   security header helper buttons. Progressive: every action also works as a
   normal form/link without JavaScript. */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') fn();
    else document.addEventListener('DOMContentLoaded', fn);
  }

  ready(function () {
    // ---- client-side table filter -------------------------------------
    document.querySelectorAll('[data-ex-filter]').forEach(function (input) {
      var table = document.querySelector(input.getAttribute('data-ex-filter'));
      if (!table) return;
      var apply = function () {
        var q = input.value.trim().toLowerCase();
        var extra = [];
        table.querySelectorAll('tbody tr[data-ex-row]').forEach(function (tr) {
          var hit = q === '' || tr.textContent.toLowerCase().indexOf(q) !== -1;
          tr.classList.toggle('is-filtered', !hit);
          extra.push({ name: tr.getAttribute('data-ex-row'), hit: hit });
        });
        if (extra.length) {
          table.querySelectorAll('tbody tr[data-ex-for]').forEach(function (tr) {
            var name = tr.getAttribute('data-ex-for');
            var rec = extra.find(function (x) { return x.name === name; });
            if (rec && !rec.hit) tr.hidden = true;
          });
        }
      };
      input.addEventListener('input', apply);
    });

    // ---- tab strips ----------------------------------------------------
    document.querySelectorAll('[data-ex-tabs]').forEach(function (bar) {
      var scope = bar.getAttribute('data-ex-tabs');
      var root = scope ? document.querySelector(scope) : document;
      if (!root) root = document;
      bar.querySelectorAll('[data-ex-tab]').forEach(function (btn) {
        btn.addEventListener('click', function (ev) {
          if (btn.tagName === 'A' && btn.getAttribute('href')) return;
          ev.preventDefault();
          var key = btn.getAttribute('data-ex-tab');
          bar.querySelectorAll('[data-ex-tab]').forEach(function (b) {
            b.classList.toggle('is-active', b === btn);
            b.setAttribute('aria-selected', b === btn ? 'true' : 'false');
          });
          root.querySelectorAll('[data-ex-pane]').forEach(function (p) {
            p.hidden = p.getAttribute('data-ex-pane') !== key;
          });
          try {
            var url = new URL(window.location.href);
            url.searchParams.set('tab', key);
            window.history.replaceState(null, '', url.toString());
          } catch (e) { /* ignore */ }
        });
      });
    });

    // ---- switches: keep the Enabled/Disabled label in sync ------------
    var syncSwitch = function (cb) {
      var wrap = cb.closest('.ex-hdr-switch');
      if (!wrap) return;
      var state = wrap.querySelector('.ex-switch-state');
      if (!state) return;
      state.textContent = cb.checked ? 'Enabled' : 'Disabled';
      state.classList.toggle('is-on', cb.checked);
    };
    document.querySelectorAll('.ex-switch input[type="checkbox"]').forEach(function (cb) {
      syncSwitch(cb);
      cb.addEventListener('change', function () { syncSwitch(cb); });
    });

    // ---- copy-to-clipboard --------------------------------------------
    document.querySelectorAll('[data-ex-copy]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var sel = btn.getAttribute('data-ex-copy');
        var el = document.querySelector(sel);
        if (!el) return;
        var text = ('value' in el && el.tagName !== 'PRE') ? el.value : el.textContent;
        var done = function () {
          var old = btn.innerHTML;
          btn.textContent = '✓';
          btn.setAttribute('title', 'Copied');
          window.setTimeout(function () { btn.innerHTML = old; btn.setAttribute('title', 'Copy'); }, 1200);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(done).catch(function () { fallbackCopy(text, done); });
        } else {
          fallbackCopy(text, done);
        }
      });
    });
    function fallbackCopy(text, done) {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); done(); } catch (e) { /* ignore */ }
      document.body.removeChild(ta);
    }

    // ---- Security Headers helper buttons ------------------------------
    var setToggle = function (cb, on) {
      cb.checked = !!on;
      syncSwitch(cb);
    };
    document.querySelectorAll('.ex-hdr-form').forEach(function (form) {
      var boxes = function () { return form.querySelectorAll('.ex-switch input[type="checkbox"]'); };
      var rec = form.querySelector('[data-ex-hdr-rec]');
      if (rec) rec.addEventListener('click', function () {
        var wanted = { x_frame_options: true, x_content_type_options: true, referrer_policy: true, permissions_policy: true };
        boxes().forEach(function (cb) { setToggle(cb, !!wanted[cb.getAttribute('data-hdr')]); });
      });
      var all = form.querySelector('[data-ex-hdr-all]');
      if (all) all.addEventListener('click', function () {
        boxes().forEach(function (cb) { setToggle(cb, true); });
      });
      var none = form.querySelector('[data-ex-hdr-none]');
      if (none) none.addEventListener('click', function () {
        boxes().forEach(function (cb) { setToggle(cb, false); });
      });
    });
  });
})();
