/* WordPress Manager (Softaculous-style) interactions:
   installer URL preview + password strength, progress polling, management
   collapse/auto-save, modal tables (search/pagination), dropzone file pick. */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') fn();
    else document.addEventListener('DOMContentLoaded', fn);
  }

  function scorePassword(pw) {
    if (!pw) return 0;
    var score = 0;
    if (pw.length >= 6) score += 10;
    if (pw.length >= 8) score += 15;
    if (pw.length >= 12) score += 15;
    if (/[a-z]/.test(pw)) score += 10;
    if (/[A-Z]/.test(pw)) score += 15;
    if (/[0-9]/.test(pw)) score += 15;
    if (/[^A-Za-z0-9]/.test(pw)) score += 20;
    var unique = {};
    for (var i = 0; i < pw.length; i++) unique[pw[i]] = 1;
    score += Math.min(10, Object.keys(unique).length);
    return Math.max(1, Math.min(100, score));
  }

  function labelFor(score) {
    if (score < 35) return 'Bad';
    if (score < 60) return 'Weak';
    if (score < 80) return 'Good';
    return 'Strong';
  }

  function initPassword(scope) {
    scope.querySelectorAll('[data-wps-pw]').forEach(function (input) {
      var wrap = input.closest('.wps-pw-wrap');
      if (!wrap) return;
      var meter = wrap.parentElement.querySelector('[data-wps-pw-meter]');
      var text = wrap.parentElement.querySelector('[data-wps-pw-text]');
      var toggle = wrap.querySelector('[data-wps-pw-toggle]');
      var keyBtn = wrap.querySelector('[data-wps-pw-gen]');
      var update = function () {
        var s = scorePassword(input.value);
        if (meter) {
          meter.style.width = s + '%';
          meter.style.background = s < 35 ? '#e74c3c' : (s < 60 ? '#e08a2f' : (s < 80 ? '#e0b400' : '#2f9e62'));
        }
        if (text) {
          text.textContent = labelFor(s) + ' (' + (input.value ? s : 0) + '/100)';
        }
      };
      input.addEventListener('input', update);
      update();
      if (toggle) toggle.addEventListener('click', function () {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        toggle.textContent = show ? 'Hide' : 'Show';
      });
      if (keyBtn) keyBtn.addEventListener('click', function () {
        var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%';
        var out = '';
        var arr = new Uint32Array(18);
        if (window.crypto && window.crypto.getRandomValues) window.crypto.getRandomValues(arr);
        else for (var i = 0; i < arr.length; i++) arr[i] = Math.floor(Math.random() * 4294967296);
        for (var j = 0; j < 18; j++) out += chars[arr[j] % chars.length];
        input.value = out;
        input.type = 'text';
        if (toggle) toggle.textContent = 'Hide';
        update();
      });
    });
  }

  ready(function () {
    // ---- installer: password meter + URL preview --------------------------
    document.querySelectorAll('.wps-pw-group').forEach(initPassword);
    document.querySelectorAll('[data-wps-users-form]').forEach(initPassword);

    var urlProto = document.querySelector('[data-wps-proto]');
    var urlDomain = document.querySelector('[data-wps-domain]');
    var urlDir = document.querySelector('[data-wps-indir]');
    var urlOut = document.querySelector('[data-wps-url-preview]');
    function updatePreview() {
      if (!urlOut) return;
      var proto = urlProto ? urlProto.value : (urlOut.getAttribute('data-default-proto') || 'https://');
      var dom = urlDomain ? urlDomain.value : (urlOut.getAttribute('data-domain') || '');
      var dir = urlDir ? urlDir.value.trim().replace(/^\/+|\/+$/g, '') : '';
      urlOut.textContent = proto + dom + (dir ? '/' + dir : '');
    }
    if (urlProto) urlProto.addEventListener('change', updatePreview);
    if (urlDomain) urlDomain.addEventListener('change', updatePreview);
    if (urlDir) urlDir.addEventListener('input', updatePreview);

    // ---- plugin/theme tile checkboxes ------------------------------------
    document.querySelectorAll('.wps-ptile input[type="checkbox"], .wps-tile-check input[type="checkbox"]').forEach(function (cb) {
      var tile = cb.closest('.wps-ptile') || cb.closest('.wps-tile-check');
      if (!tile) return;
      var sync = function () { tile.classList.toggle('is-checked', cb.checked); };
      cb.addEventListener('change', sync);
      sync();
    });

    // ---- install progress polling ----------------------------------------
    var prog = document.querySelector('[data-wps-progress]');
    if (prog) {
      var jobId = parseInt(prog.getAttribute('data-job') || '0', 10);
      var domain = prog.getAttribute('data-domain') || '';
      var started = parseInt(prog.getAttribute('data-started') || '0', 10) || Math.floor(Date.now() / 1000);
      var titleEl = prog.querySelector('[data-wps-step-label]');
      var pctEl = prog.querySelector('[data-wps-pct]');
      var barEl = prog.querySelector('[data-wps-bar]');
      var timeEl = prog.querySelector('[data-wps-time]');
      var stepsEl = prog.querySelector('[data-wps-steps]');
      var spinner = prog.querySelector('.wps-spinner');
      var start = Math.floor(Date.now() / 1000);
      var tickTimer = setInterval(function () {
        if (timeEl) {
          var el = Math.max(0, Math.floor(Date.now() / 1000) - start + (Math.floor(Date.now() / 1000) - started > 0 ? 0 : 0));
          timeEl.textContent = Math.floor(el / 60) + ':' + ('0' + (el % 60)).slice(-2);
        }
      }, 1000);
      function mmss(sec) {
        sec = Math.max(0, sec);
        return Math.floor(sec / 60) + ':' + ('0' + (sec % 60)).slice(-2);
      }
      function paintSteps(j) {
        if (!stepsEl) return;
        var steps = j.steps || [];
        var html = '';
        var lastAt = 0;
        for (var i = 0; i < steps.length; i++) {
          var s = steps[i];
          var next = (i + 1 < steps.length) ? steps[i + 1].at : (j.running ? Math.floor(Date.now() / 1000) : s.at);
          var dur = Math.max(0, next - s.at);
          var done = i < steps.length - 1 || !j.running || j.state === 'done';
          var icon = done ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>'
                          : '<span class="wps-spinner" style="width:12px;height:12px;border-width:2px"></span>';
          html += '<li><span class="wps-step-ico">' + icon + '</span><span>' + escapeHtml(s.label) + '</span><span class="wps-step-time">' + mmss(dur) + '</span></li>';
        }
        if (!html) {
          html = '<li><span class="wps-step-ico"><span class="wps-spinner" style="width:12px;height:12px;border-width:2px"></span></span><span>' + escapeHtml(j.step_label || 'Checking the submitted data') + '</span><span class="wps-step-time">' + mmss(Math.floor(Date.now() / 1000) - start) + '</span></li>';
        }
        stepsEl.innerHTML = html;
      }
      function escapeHtml(t) {
        return String(t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
      }
      function paint(j) {
        if (titleEl) titleEl.textContent = j.step_label || j.step || 'Installing…';
        if (pctEl) pctEl.textContent = (j.percent || 0) + '%';
        if (barEl) barEl.style.width = (j.percent || 0) + '%';
        paintSteps(j);
        if (j.state === 'done') {
          clearInterval(tickTimer);
          if (spinner) spinner.style.display = 'none';
          window.location.href = '/wordpress/install/done?job=' + encodeURIComponent(j.job || jobId);
        } else if (j.state === 'error') {
          clearInterval(tickTimer);
          if (spinner) spinner.style.display = 'none';
          if (titleEl) titleEl.textContent = 'Installation failed';
          if (pctEl) pctEl.style.color = '#c0392b';
          if (barEl) barEl.style.background = '#c0392b';
          var note = prog.querySelector('[data-wps-progress-note]');
          if (note) {
            note.innerHTML = '<span style="color:#b03030">' + escapeHtml(j.step || 'Installation failed') + '</span> — <a href="/wordpress/install" style="color:#0a86c8">Back to installer</a>';
          }
        }
      }
      var poll = function () {
        fetch('/wordpress/job?id=' + encodeURIComponent(jobId), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (!j || !j.ok) return;
            paint(j);
            if (j.running) window.setTimeout(poll, 700);
          })
          .catch(function () { window.setTimeout(poll, 1400); });
      };
      window.setTimeout(poll, 400);
    }

    // ---- management page: collapse / bulk / auto-save --------------------
    document.querySelectorAll('[data-wps-collapse]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var site = btn.closest('.wps-site');
        if (site) site.classList.toggle('is-collapsed');
      });
    });
    var bulkAll = document.querySelector('[data-wps-check-all]');
    if (bulkAll) {
      bulkAll.addEventListener('change', function () {
        document.querySelectorAll('input[name="ids[]"]').forEach(function (cb) { cb.checked = bulkAll.checked; });
      });
    }
    document.querySelectorAll('form[data-wps-autosave]').forEach(function (form) {
      form.querySelectorAll('input[type="radio"], select').forEach(function (el) {
        el.addEventListener('change', function () {
          form.submit();
        });
      });
    });
    document.querySelectorAll('form.wps-site-name-form input[name="blogname"]').forEach(function (input) {
      var orig = input.value;
      input.addEventListener('change', function () {
        if (input.value.trim() !== '' && input.value !== orig) input.form.submit();
      });
    });

    // ---- confirmations ---------------------------------------------------
    document.querySelectorAll('[data-wps-confirm]').forEach(function (form) {
      form.addEventListener('submit', function (ev) {
        if (!window.confirm(form.getAttribute('data-wps-confirm'))) ev.preventDefault();
      });
    });
    document.querySelectorAll('button[data-wps-confirm-btn]').forEach(function (btn) {
      btn.addEventListener('click', function (ev) {
        if (!window.confirm(btn.getAttribute('data-wps-confirm-btn'))) ev.preventDefault();
      });
    });

    // ---- modal upload dropzone ------------------------------------------
    document.querySelectorAll('.wps-dropzone').forEach(function (zone) {
      var input = zone.querySelector('input[type="file"]');
      var label = zone.querySelector('[data-wps-file]');
      var paint = function () {
        if (label) label.textContent = (input && input.files && input.files.length) ? input.files[0].name : '';
      };
      if (input) input.addEventListener('change', paint);
      zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.style.borderColor = '#0aa0e6'; });
      zone.addEventListener('dragleave', function () { zone.style.borderColor = ''; });
      zone.addEventListener('drop', function (e) {
        e.preventDefault();
        zone.style.borderColor = '';
        if (input && e.dataTransfer && e.dataTransfer.files.length) {
          input.files = e.dataTransfer.files;
          paint();
        }
      });
    });

    // ---- modal tables: search / page size / pagination -------------------
    document.querySelectorAll('[data-wps-table]').forEach(function (root) {
      var table = root.querySelector('table');
      if (!table) return;
      var tbody = table.querySelector('tbody');
      var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
      var sizeSel = root.querySelector('[data-wps-size]');
      var search = root.querySelector('[data-wps-search]');
      var info = root.querySelector('[data-wps-info]');
      var pagesEl = root.querySelector('[data-wps-pages]');
      var size = sizeSel ? parseInt(sizeSel.value, 10) || 10 : 10;
      var page = 1;
      function filtered() {
        var q = (search && search.value || '').trim().toLowerCase();
        return rows.filter(function (tr) {
          return !q || tr.textContent.toLowerCase().indexOf(q) !== -1;
        });
      }
      function render() {
        var list = filtered();
        var totalPages = Math.max(1, Math.ceil(list.length / size));
        if (page > totalPages) page = totalPages;
        var start = (page - 1) * size;
        var slice = list.slice(start, start + size);
        rows.forEach(function (tr) { tr.style.display = 'none'; });
        slice.forEach(function (tr) { tr.style.display = ''; });
        var from = list.length ? start + 1 : 0;
        var to = Math.min(list.length, start + size);
        if (info) info.textContent = 'Showing ' + from + ' to ' + to + ' of ' + list.length + ' entries';
        if (pagesEl) {
          var html = '<button type="button" data-wps-page="prev"' + (page <= 1 ? ' disabled' : '') + '>Previous</button>';
          for (var p = 1; p <= totalPages; p++) {
            html += '<button type="button" data-wps-page="' + p + '"' + (p === page ? ' class="is-current"' : '') + '>' + p + '</button>';
          }
          html += '<button type="button" data-wps-page="next"' + (page >= totalPages ? ' disabled' : '') + '>Next</button>';
          pagesEl.innerHTML = html;
          pagesEl.querySelectorAll('button').forEach(function (b) {
            b.addEventListener('click', function () {
              var v = b.getAttribute('data-wps-page');
              if (v === 'prev') page = Math.max(1, page - 1);
              else if (v === 'next') page = Math.min(totalPages, page + 1);
              else page = parseInt(v, 10) || 1;
              render();
            });
          });
        }
      }
      if (sizeSel) sizeSel.addEventListener('change', function () { size = parseInt(sizeSel.value, 10) || 10; page = 1; render(); });
      if (search) search.addEventListener('input', function () { page = 1; render(); });
      render();
    });
  });
})();
