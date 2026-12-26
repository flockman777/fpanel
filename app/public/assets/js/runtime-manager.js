/* Runtime Manager: tab switcher and copy-to-clipboard for code blocks. */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') fn();
    else document.addEventListener('DOMContentLoaded', fn);
  }

  ready(function () {
    // Tabs: every [data-rtm-tabs] root contains [data-rtm-tab] buttons and
    // [data-rtm-panel] panels.
    document.querySelectorAll('[data-rtm-tabs]').forEach(function (root) {
      var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-rtm-tab]'));
      var panels = Array.prototype.slice.call(root.querySelectorAll('[data-rtm-panel]'));
      if (!tabs.length || !panels.length) return;

      function activate(name) {
        tabs.forEach(function (t) {
          var on = t.getAttribute('data-rtm-tab') === name;
          t.classList.toggle('is-active', on);
          t.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        panels.forEach(function (p) {
          p.hidden = p.getAttribute('data-rtm-panel') !== name;
        });
      }

      tabs.forEach(function (t) {
        t.addEventListener('click', function () {
          activate(t.getAttribute('data-rtm-tab'));
        });
      });

      var params = new URLSearchParams(window.location.search);
      var wanted = params.get('tab') || root.getAttribute('data-rtm-default-tab') || '';
      if (wanted && root.querySelector('[data-rtm-tab="' + wanted.replace(/"/g, '\\"') + '"]')) {
        activate(wanted);
      } else if (params.get('verify') === '1' && root.querySelector('[data-rtm-tab="verify"]')) {
        activate('verify');
      }
    });

    // Copy buttons.
    document.querySelectorAll('[data-rtm-copy]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var target = document.getElementById(btn.getAttribute('data-rtm-copy'));
        if (!target) return;
        var text = target.innerText || target.textContent || '';
        var label = btn.querySelector('span');
        var old = label ? label.textContent : '';
        var done = function () {
          if (label) label.textContent = 'Copied';
          setTimeout(function () { if (label) label.textContent = old; }, 1500);
        };
        if (navigator.clipboard && window.isSecureContext) {
          navigator.clipboard.writeText(text).then(done, function () {});
        } else {
          var ta = document.createElement('textarea');
          ta.value = text;
          ta.setAttribute('readonly', '');
          ta.style.position = 'fixed';
          ta.style.opacity = '0';
          document.body.appendChild(ta);
          ta.select();
          try { document.execCommand('copy'); done(); } catch (e) {}
          ta.remove();
        }
      });
    });
  });
})();
