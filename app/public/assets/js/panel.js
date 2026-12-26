(function () {
  function ready(f) { document.readyState !== 'loading' ? f() : document.addEventListener('DOMContentLoaded', f); }
  ready(function () {
    // theme
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-theme-toggle]');
      if (!b) return;
      var dark = document.documentElement.classList.toggle('dark');
      localStorage.setItem('fpanel.theme', dark ? 'dark' : 'light');
    });
    // dropdown
    document.addEventListener('click', function (e) {
      var t = e.target.closest('[data-dd]');
      document.querySelectorAll('[data-dd-menu]').forEach(function (m) {
        if (!t || m !== t.nextElementSibling) m.hidden = true;
      });
      if (t) { var m = t.nextElementSibling; if (m && m.hasAttribute('data-dd-menu')) m.hidden = !m.hidden; }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') document.querySelectorAll('[data-dd-menu]').forEach(function (m) { m.hidden = true; });
    });
    // confirmation for destructive actions — in-page modal (never window.confirm)
    var fpModal = null;
    function fpConfirm(message, onOk, opts) {
      opts = opts || {};
      if (fpModal) { fpModal.remove(); fpModal = null; }
      fpModal = document.createElement('div');
      fpModal.id = 'fp-confirm-modal';
      fpModal.style.cssText = 'position:fixed;inset:0;z-index:9999;display:grid;place-items:center;padding:16px;background:rgba(15,25,35,.45)';
      var box = document.createElement('div');
      box.style.cssText = 'width:100%;max-width:420px;background:#fff;border:1px solid #d9e1e8;border-radius:4px;box-shadow:0 24px 48px -18px rgba(12,24,36,.45);font-family:inherit';
      var head = document.createElement('div');
      head.style.cssText = 'display:flex;align-items:center;padding:10px 14px;background:#f7f9fb;border-bottom:1px solid #e8eef3;font-weight:700;font-size:13px;color:#2f3f4d';
      head.textContent = opts.title || 'Please confirm';
      var body = document.createElement('div');
      body.style.cssText = 'padding:14px;font-size:13px;color:#33414e;line-height:1.5;white-space:pre-wrap;word-break:break-word';
      body.textContent = message || '';
      var input = null;
      if (opts.input) {
        input = document.createElement('input');
        input.type = opts.inputType || 'text';
        input.className = 'input';
        input.style.cssText = 'width:100%;margin-top:10px;padding:6px 8px;border:1px solid #c8d4de;border-radius:3px;font-size:13px';
        input.placeholder = opts.inputPlaceholder || '';
        body.appendChild(input);
      }
      var err = document.createElement('div');
      err.style.cssText = 'display:none;padding:0 14px 8px;color:#b91c1c;font-size:12px';
      var foot = document.createElement('div');
      foot.style.cssText = 'display:flex;justify-content:flex-end;gap:8px;padding:12px 14px;border-top:1px solid #e8eef3;background:#fbfcfd';
      var cancel = document.createElement('button');
      cancel.type = 'button'; cancel.className = 'fp-btn-plain'; cancel.textContent = opts.cancelText || 'Cancel';
      cancel.style.cssText = 'padding:6px 12px;border:1px solid #ccd7e0;border-radius:3px;background:#fff;color:#45596b;font-size:12px;font-weight:600;cursor:pointer';
      var okb = document.createElement('button');
      okb.type = 'button'; okb.textContent = opts.okText || 'OK';
      okb.style.cssText = 'padding:6px 12px;border:0;border-radius:3px;background:' + (opts.danger ? '#c0392b' : '#0d9488') + ';color:#fff;font-size:12px;font-weight:600;cursor:pointer';
      foot.appendChild(cancel); foot.appendChild(okb);
      box.appendChild(head); box.appendChild(body); box.appendChild(err); box.appendChild(foot);
      fpModal.appendChild(box);
      document.body.appendChild(fpModal);
      function close() { if (fpModal) { fpModal.remove(); fpModal = null; } }
      cancel.addEventListener('click', close);
      fpModal.addEventListener('click', function (ev) { if (ev.target === fpModal) close(); });
      document.addEventListener('keydown', function esc(ev) { if (ev.key === 'Escape') { document.removeEventListener('keydown', esc); close(); } });
      okb.addEventListener('click', function () {
        if (opts.input && input && input.value.trim() === '') {
          err.style.display = 'block'; err.textContent = opts.inputRequiredText || 'This field is required.';
          input.focus(); return;
        }
        var val = input ? input.value : '';
        close();
        onOk(val);
      });
      if (input) { input.focus(); }
    }
    window.fpConfirm = fpConfirm;

    document.addEventListener('submit', function (e) {
      var f = e.target;
      if (!f.dataset || !f.dataset.confirm) return;
      if (f.dataset.confirmed === '1') { f.dataset.confirmed = ''; return; }
      e.preventDefault();
      fpConfirm(f.dataset.confirm, function () {
        f.dataset.confirmed = '1';
        if (typeof f.requestSubmit === 'function') { f.requestSubmit(); } else { f.submit(); }
      }, { title: f.dataset.confirmTitle || 'Please confirm', okText: f.dataset.confirmOk || 'Continue', danger: f.dataset.confirmDanger === '1' });
    });
    // any button/link with data-confirm-click asks through the same modal
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-confirm-click]');
      if (!b) return;
      e.preventDefault();
      fpConfirm(b.getAttribute('data-confirm-click'), function () {
        var f = b.form || (b.closest && b.closest('form'));
        if (f) { f.dataset.confirmed = '1'; if (typeof f.requestSubmit === 'function') f.requestSubmit(); else f.submit(); }
        else if (b.href) { location.href = b.href; }
      }, { title: b.getAttribute('data-confirm-title') || 'Please confirm', danger: b.getAttribute('data-confirm-danger') === '1' });
    });
    // show/hide password
    var pwBtn = document.querySelector('[data-pw-toggle]');
    if (pwBtn) {
      pwBtn.addEventListener('click', function () {
        var input = document.querySelector('[data-pw]');
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        pwBtn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      });
    }

    // global search: features, domains, and the user's own databases
    var sForm = document.querySelector('[data-search]');
    if (sForm) {
      var sInput = sForm.querySelector('[data-search-input]');
      var sMenu  = sForm.querySelector('[data-search-menu]');
      var sList  = sForm.querySelector('[data-search-results]');
      var sEmpty = sForm.querySelector('[data-search-empty]');
      var timer = null, seq = 0, items = [];

      var esc = function (t) {
        return String(t).replace(/[&<>"']/g, function (c) {
          return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
      };

      var close = function () { sMenu.hidden = true; };

      var paint = function (list) {
        items = list;
        if (!list.length) {
          sList.innerHTML = '';
          sEmpty.hidden = false;
          sMenu.hidden = false;
          return;
        }
        sEmpty.hidden = true;
        sList.innerHTML = list.map(function (r, i) {
          return '<li><a href="' + esc(r.href) + '" data-si="' + i + '" class="flex items-center gap-3 px-3 py-2 hover:bg-slate-50 dark:hover:bg-slate-800">' +
            '<span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">' +
            '<i data-lucide="' + esc(r.icon) + '" class="h-4 w-4"></i></span>' +
            '<span class="min-w-0"><span class="block truncate text-sm font-medium">' + esc(r.title) + '</span>' +
            '<span class="block truncate text-xs text-slate-500">' + esc(r.sub) + '</span></span></a></li>';
        }).join('');
        sMenu.hidden = false;
        if (window.lucide && window.lucide.createIcons) window.lucide.createIcons();
      };

      sInput.addEventListener('input', function () {
        var q = sInput.value.trim();
        clearTimeout(timer);
        if (q.length < 2) { close(); return; }
        var mine = ++seq;
        timer = setTimeout(function () {
          fetch('/api/search?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (mine === seq) paint(d.results || []); })
            .catch(function () { close(); });
        }, 140);
      });

      sInput.addEventListener('focus', function () { if (sInput.value.trim().length >= 2) sMenu.hidden = false; });
      sInput.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { close(); sInput.blur(); return; }
        if (!items.length) return;
        var cur = sForm.querySelector('[data-si].bg-slate-100, [data-si].dark\:bg-slate-800');
        var idx = cur ? parseInt(cur.getAttribute('data-si'), 10) : -1;
        var next = null;
        if (e.key === 'ArrowDown') next = Math.min(items.length - 1, idx + 1);
        if (e.key === 'ArrowUp')   next = Math.max(0, idx - 1);
        if (next === null) return;
        e.preventDefault();
        var links = sForm.querySelectorAll('[data-si]');
        links.forEach(function (a) { a.className = 'flex items-center gap-3 px-3 py-2 hover:bg-slate-50 dark:hover:bg-slate-800'; });
        links[next].className = 'flex items-center gap-3 px-3 py-2 bg-slate-100 dark:bg-slate-800';
        links[next].scrollIntoView({ block: 'nearest' });
      });

      document.addEventListener('click', function (e) { if (!sForm.contains(e.target)) close(); });
      document.addEventListener('keydown', function (e) {
        if (e.key === '/' && !/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName)) {
          e.preventDefault();
          sInput.focus();
        }
      });
    }

    // navigation sidebar (mobile)
    var nav = document.getElementById('fp-nav');
    var backdrop = document.querySelector('[data-nav-backdrop]');
    if (nav && backdrop) {
      var setNav = function (open) {
        nav.classList.toggle('-translate-x-full', !open);
        backdrop.hidden = !open;
        document.body.classList.toggle('overflow-hidden', open);
        var btn = document.querySelector('[data-nav-open]');
        if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      };
      var openBtn = document.querySelector('[data-nav-open]');
      var closeBtn = document.querySelector('[data-nav-close]');
      if (openBtn) openBtn.addEventListener('click', function () { setNav(true); });
      if (closeBtn) closeBtn.addEventListener('click', function () { setNav(false); });
      backdrop.addEventListener('click', function () { setNav(false); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setNav(false); });
    }
    // hide the "PHP version" row when the type is not php
    var sel = document.querySelector('[data-type-select]');
    var phpRow = document.querySelector('[data-php-row]');
    if (sel && phpRow) {
      var sync = function () { phpRow.style.display = sel.value === 'php' ? '' : 'none'; };
      sel.addEventListener('change', sync);
      sync();
    }

    // collapsible dashboard group (Exclusive)
    document.querySelectorAll('[data-fp-collapse]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var sec = btn.closest('.fp-cat-exclusive');
        if (!sec) return;
        var collapsed = sec.classList.toggle('is-collapsed');
        btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
      });
    });
  });
})();
