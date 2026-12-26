/* FPanel — Files / Databases / Security / Metrics / Preferences page helpers. */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
    else fn();
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }

  // ---- password strength + generator --------------------------------------
  function scorePassword(pw) {
    if (!pw) return 0;
    var score = 0;
    if (pw.length >= 6) score += 10;
    if (pw.length >= 8) score += 15;
    if (pw.length >= 12) score += 15;
    if (pw.length >= 16) score += 15;
    if (pw.length >= 20) score += 10;
    if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) score += 10;
    if (/\d/.test(pw)) score += 10;
    if (/[^A-Za-z0-9]/.test(pw)) score += 15;
    if (!/^(.)\1+$/.test(pw) && !/^(?:0123|1234|abcd|qwerty|password)/i.test(pw)) score += 5;
    return Math.max(0, Math.min(100, score));
  }
  function strengthLabel(score) {
    if (score < 20) return 'Very Weak';
    if (score < 40) return 'Weak';
    if (score < 60) return 'Fair';
    if (score < 80) return 'Strong';
    return 'Very Strong';
  }
  function genPassword() {
    var sets = ['abcdefghijkmnopqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '!@#%*?-_'];
    var all = sets.join('');
    var out = sets.map(function (s) { return s[Math.floor(Math.random() * s.length)]; });
    for (var i = out.length; i < 18; i++) out.push(all[Math.floor(Math.random() * all.length)]);
    for (var j = out.length - 1; j > 0; j--) {
      var k = Math.floor(Math.random() * (j + 1));
      var t = out[j]; out[j] = out[k]; out[k] = t;
    }
    return out.join('');
  }
  function initPw(root) {
    var input = root.querySelector('[data-pw-input]');
    if (!input) return;
    var again = root.querySelector('[data-pw-again]');
    var meter = root.querySelector('[data-pw-meter]');
    var text = root.querySelector('[data-pw-text]');
    var btn = root.querySelector('[data-pw-btn]');
    function update() {
      var score = scorePassword(input.value);
      if (meter) {
        meter.style.width = score + '%';
        meter.className = score >= 70 ? 'fpcp-strong' : (score >= 40 ? 'fpcp-fair' : 'fpcp-weak');
      }
      if (text) {
        text.textContent = strengthLabel(score) + ' (' + score + '/100)';
        text.className = 'fpcp-metertext ' + (score >= 70 ? 'fpcp-strong-text' : (score >= 40 ? 'fpcp-fair-text' : 'fpcp-weak-text'));
      }
    }
    input.addEventListener('input', update);
    if (btn) {
      btn.addEventListener('click', function () {
        var pw = genPassword();
        input.value = pw;
        if (again) again.value = pw;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        update();
      });
    }
    update();
  }
  ready(function () {
    var seen = [];
    document.querySelectorAll('[data-pw]').forEach(function (el) {
      // If a field is nested inside a form already handled, skip the field.
      if (el.matches('.fpcp-field') && el.closest('form[data-pw]')) return;
      if (seen.indexOf(el) === -1) { seen.push(el); initPw(el); }
    });
  });

  // ---- directory privacy ------------------------------------------------
  ready(function () {
    document.querySelectorAll('[data-dir-protect-toggle]').forEach(function (cb) {
      function sync() {
        document.querySelectorAll('[data-dir-protect-fields]').forEach(function (f) {
          f.hidden = !cb.checked;
        });
      }
      cb.addEventListener('change', sync);
      sync();
    });
    document.querySelectorAll('[data-dir-settings]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var show = btn.getAttribute('data-show-hidden') !== '1';
        btn.setAttribute('data-show-hidden', show ? '1' : '0');
        document.querySelectorAll('.fpcp-dotrow').forEach(function (row) {
          row.classList.toggle('is-hidden', !show);
        });
      });
      // Hidden folders start hidden.
      document.querySelectorAll('.fpcp-dotrow').forEach(function (row) { row.classList.add('is-hidden'); });
    });
  });

  // ---- table filter + page size -----------------------------------------
  function applyFilter(tableSel) {
    var table = document.querySelector(tableSel);
    if (!table) return;
    var wrap = table.closest('.fpcp-searchrow') || document;
    var input = document.querySelector('[data-table-filter="' + tableSel + '"]');
    var q = (input ? input.value : '').trim().toLowerCase();
    var sizeSel = document.querySelector('[data-table-pagesize="' + tableSel + '"]');
    var limit = sizeSel ? parseInt(sizeSel.value, 10) : 0;
    var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr'));
    var shown = 0;
    rows.forEach(function (tr) {
      if (tr.classList.contains('fpcp-emptyrow')) return;
      var hay = (tr.getAttribute('data-search') || tr.textContent || '').toLowerCase();
      var match = !q || hay.indexOf(q) !== -1;
      var visible = match && (!limit || shown < limit);
      tr.style.display = visible ? '' : 'none';
      if (visible) shown++;
    });
    var empty = table.querySelector('.fpcp-emptyrow');
    if (empty) {
      var total = rows.filter(function (r) { return !r.classList.contains('fpcp-emptyrow'); }).length;
      empty.style.display = (total === 0 || (q && shown === 0)) ? '' : 'none';
      if (q && shown === 0 && total > 0) {
        var td = empty.querySelector('td');
        if (td) td.textContent = 'No matching entries.';
      }
    }
  }
  ready(function () {
    document.querySelectorAll('[data-table-filter]').forEach(function (input) {
      var sel = input.getAttribute('data-table-filter');
      input.addEventListener('input', function () { applyFilter(sel); });
      input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); applyFilter(sel); }
      });
      applyFilter(sel);
    });
    document.querySelectorAll('[data-table-filter-go]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        applyFilter(btn.getAttribute('data-table-filter-go'));
      });
    });
    document.querySelectorAll('[data-table-pagesize]').forEach(function (sel) {
      sel.addEventListener('change', function () { applyFilter(sel.getAttribute('data-table-pagesize')); });
      applyFilter(sel.getAttribute('data-table-pagesize'));
    });
  });

  // ---- Disk Usage lazy tree ---------------------------------------------
  function fmtMb(bytes) { return (bytes / 1048576).toFixed(2); }
  function duEscape(s) { return escapeHtml(s); }
  function duLoad(toggle) {
    var row = toggle.closest('tr');
    var path = toggle.getAttribute('data-du-toggle');
    var depth = parseInt(row.getAttribute('data-depth') || '0', 10);
    var loaded = row.getAttribute('data-loaded') === '1';
    if (loaded) {
      var open = !row.classList.contains('is-du-open');
      row.classList.toggle('is-du-open', open);
      toggle.classList.toggle('is-open', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      var next = row.nextElementSibling;
      while (next && parseInt(next.getAttribute('data-depth') || '0', 10) > depth) {
        next.style.display = open ? '' : 'none';
        next = next.nextElementSibling;
      }
      return;
    }
    toggle.disabled = true;
    fetch('/disk-usage/children?path=' + encodeURIComponent(path), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        toggle.disabled = false;
        if (!data || !data.ok) {
          toggle.textContent = '›';
          toggle.title = (data && data.error) || 'Cannot load folder';
          return;
        }
        row.setAttribute('data-loaded', '1');
        row.classList.add('is-du-open');
        toggle.classList.add('is-open');
        toggle.setAttribute('aria-expanded', 'true');
        var tbody = row.parentNode;
        var after = row;
        data.items.forEach(function (it) {
          var tr = document.createElement('tr');
          tr.className = 'fpcp-du-child';
          tr.setAttribute('data-depth', String(depth + 1));
          var arrow = it.is_dir
            ? '<button type="button" class="fpcp-tree-toggle" data-du-toggle="' + duEscape(it.path) + '" aria-expanded="false" aria-label="Expand ' + duEscape(it.name) + '">›</button>'
            : '<span class="fpcp-tree-toggle is-leaf">›</span>';
          tr.innerHTML = '<td><span class="fpcp-du-indent" style="padding-left:' + ((depth + 1) * 16) + 'px">' + arrow +
            '<a href="/files?path=' + encodeURIComponent(it.path) + '" target="_blank" rel="noopener">' + duEscape(it.name) + '</a></span></td>' +
            '<td class="fpcp-num">' + fmtMb(it.bytes) + '</td><td class="fpcp-num">' + it.bytes + '</td>';
          tbody.insertBefore(tr, after.nextSibling);
          after = tr;
          var t = tr.querySelector('[data-du-toggle]');
          if (t) t.addEventListener('click', function () { duLoad(t); });
        });
        // Custom sort: usage descending if selected.
        var tree = row.closest('[data-du-tree]');
        if (tree && tree.getAttribute('data-sort') === 'usage') {
          // Only direct children added now; sort them by bytes desc while keeping subtrees intact.
          var kids = Array.prototype.slice.call(tbody.querySelectorAll('tr[data-depth="' + (depth + 1) + '"]'));
          kids.sort(function (a, b) {
            var ba = parseInt(a.getAttribute('data-bytes') || (a.lastElementChild ? a.lastElementChild.textContent : '0'), 10) || 0;
            var bb = parseInt(b.getAttribute('data-bytes') || (b.lastElementChild ? b.lastElementChild.textContent : '0'), 10) || 0;
            return bb - ba;
          });
          if (kids.length > 1) {
            var marker = row.nextSibling;
            kids.forEach(function (k) { tbody.insertBefore(k, marker); });
          }
        }
      })
      .catch(function () {
        toggle.disabled = false;
        toggle.title = 'Cannot load folder';
      });
  }
  ready(function () {
    document.querySelectorAll('[data-du-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () { duLoad(btn); });
    });
  });

  // ---- FTP / Web Disk default directory ----------------------------------
  ready(function () {
    function initDirForm(form, userSel, domainSel, dirSel, prefix) {
      var user = form.querySelector(userSel);
      var dom = form.querySelector(domainSel);
      var dir = form.querySelector(dirSel);
      if (!user || !dom || !dir) return;
      var dirty = false;
      dir.addEventListener('input', function () { dirty = true; });
      function sync() {
        if (dirty) return;
        var opt = dom.options[dom.selectedIndex];
        var docroot = opt ? (opt.getAttribute('data-docroot') || '') : '';
        var u = user.value.trim();
        var baseRel = prefix ? (docroot || 'public_html') : (docroot || '');
        if (!u) { dir.value = ''; return; }
        dir.value = (baseRel.replace(/^\/+|\/+$/g, '') + '/' + u).replace(/^\/+/, '');
      }
      user.addEventListener('input', sync);
      dom.addEventListener('change', sync);
      sync();
    }
    document.querySelectorAll('[data-ftp-form]').forEach(function (f) {
      initDirForm(f, '[data-ftp-user]', '[data-ftp-domain]', '[data-ftp-dir]', false);
    });
    document.querySelectorAll('[data-wd-form]').forEach(function (f) {
      initDirForm(f, '[data-wd-user]', '[data-wd-domain]', '[data-wd-dir]', true);
    });
  });

  // ---- password visibility toggles (generic, used by preferences/DB) ----
  ready(function () {
    document.querySelectorAll('[data-pw-view]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var target = document.querySelector(btn.getAttribute('data-pw-view'));
        if (!target) return;
        target.type = target.type === 'password' ? 'text' : 'password';
        btn.classList.toggle('is-on', target.type === 'text');
        var i = btn.querySelector('i');
        if (i) i.setAttribute('data-lucide', target.type === 'text' ? 'eye-off' : 'eye');
        if (window.lucide && lucide.createIcons) lucide.createIcons();
      });
    });
  });
})();

/* Privileges checkbox grid */
(function () {
  function ready(fn) { if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn); else fn(); }
  ready(function () {
    document.querySelectorAll('[data-priv-all]').forEach(function (all) {
      var form = all.closest('form');
      if (!form) return;
      var boxes = Array.prototype.slice.call(form.querySelectorAll('[data-priv-check]'));
      function syncFromBoxes() {
        all.checked = boxes.length > 0 && boxes.every(function (b) { return b.checked; });
      }
      all.addEventListener('change', function () {
        boxes.forEach(function (b) { b.checked = all.checked; });
      });
      boxes.forEach(function (b) { b.addEventListener('change', syncFromBoxes); });
      var reset = form.querySelector('[data-priv-reset]');
      if (reset) reset.addEventListener('click', function () { setTimeout(syncFromBoxes, 0); });
      syncFromBoxes();
    });
  });
})();

/* Security helpers: select-all checkbox, dialogs, leech alert field */
(function () {
  function ready(fn) { if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn); else fn(); }
  ready(function () {
    document.querySelectorAll('[data-check-all]').forEach(function (all) {
      var table = document.querySelector(all.getAttribute('data-check-all'));
      if (!table) return;
      var boxes = function () { return Array.prototype.slice.call(table.querySelectorAll('input[type=checkbox][name="ids[]"]')); };
      all.addEventListener('change', function () { boxes().forEach(function (b) { b.checked = all.checked; }); });
      table.addEventListener('change', function (e) {
        if (e.target && e.target.name === 'ids[]') {
          var bs = boxes();
          all.checked = bs.length > 0 && bs.every(function (b) { return b.checked; });
        }
      });
    });
    document.querySelectorAll('[data-dialog-open]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var d = document.getElementById(btn.getAttribute('data-dialog-open'));
        if (d && typeof d.showModal === 'function') d.showModal();
        else if (d) d.setAttribute('open', '');
      });
    });
    document.querySelectorAll('[data-dialog-close]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var d = btn.closest('dialog');
        if (!d) return;
        if (typeof d.close === 'function') d.close(); else d.removeAttribute('open');
      });
    });
    document.querySelectorAll('[data-leech-alert-toggle]').forEach(function (cb) {
      function sync() {
        var form = cb.closest('form');
        var field = form ? form.querySelector('[data-leech-alert-field]') : null;
        if (field) field.hidden = !cb.checked;
      }
      cb.addEventListener('change', sync);
      sync();
    });
  });
})();
