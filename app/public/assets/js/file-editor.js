/* FPanel File Manager — cPanel-style full-page code editor.
   Uses CodeMirror 5 (MIT, vendored under /assets/vendor/codemirror/) and
   degrades to a plain textarea if CodeMirror fails to load. */
(function () {
  'use strict';

  var root = document.getElementById('fm-editor');
  if (!root) { return; }
  var form = document.getElementById('fm-editor-form');
  var ta = document.getElementById('fm-editor-source');
  if (!form || !ta) { return; }

  document.body.classList.add('fp-fm-editing');

  var extMode = root.getAttribute('data-mode') || 'plain';
  var modeSel = document.getElementById('fm-ed-mode');
  var fontSel = document.getElementById('fm-ed-fontsize');
  var wrapBtn = document.getElementById('fm-ed-wrap-btn');
  var legacyBtn = document.getElementById('fm-ed-legacy');
  var encSel = document.getElementById('fm-ed-encoding');
  var encInput = document.getElementById('fm-editor-encoding-input');
  var findBar = document.getElementById('fm-ed-find');
  var findInput = document.getElementById('fm-ed-find-q');
  var findCount = document.getElementById('fm-ed-find-count');
  var shorts = document.getElementById('fm-ed-shorts');
  var saveBtn = document.getElementById('fm-ed-save');

  var initial = ta.value;
  var lastSynced = ta.value;
  var cm = null;
  var legacy = false;
  var wrapOn = true;
  var findMatches = [];
  var findPos = -1;
  var currentMark = null;

  if (modeSel) { modeSel.value = extMode; }

  function cmMode(key) {
    if (key === 'php') {
      return { name: 'php', startOpen: !/<\?(php|=)/i.test(ta.value) };
    }
    if (key === 'html') { return 'htmlmixed'; }
    if (key === 'javascript') { return 'javascript'; }
    if (key === 'css') { return 'css'; }
    if (key === 'sql') { return 'sql'; }
    if (key === 'xml') { return 'xml'; }
    return 'text/plain';
  }

  if (window.CodeMirror) {
    try {
      cm = window.CodeMirror.fromTextArea(ta, {
        mode: cmMode(extMode),
        theme: 'default',
        lineNumbers: true,
        lineWrapping: true,
        indentUnit: 4,
        tabSize: 4,
        indentWithTabs: false,
        matchBrackets: true,
        autoCloseBrackets: true,
        extraKeys: {
          'Tab': function (editor) {
            if (editor.somethingSelected()) { editor.execCommand('indentMore'); }
            else { editor.replaceSelection('    ', 'end'); }
          },
          'Shift-Tab': function (editor) { editor.execCommand('indentLess'); }
        }
      });
      root.classList.add('has-cm');
      cm.on('change', function () {
        var v = cm.getValue();
        lastSynced = v;
        ta.value = v;
      });
    } catch (err) {
      cm = null;
    }
  }

  // ---------------------------------------------------------------- save
  function getValue() {
    return (cm && !legacy) ? cm.getValue() : ta.value;
  }

  // CodeMirror's fromTextArea installs its own submit listener that copies
  // cm.getValue() into the textarea. Capture whether the textarea was written
  // directly before that runs (fallback/automation), so the submitted body is
  // not overwritten by the CodeMirror copy.
  var externalValue = null;
  form.addEventListener('submit', function () {
    if (!cm) { externalValue = null; return; }
    if (legacy) {
      // Legacy textarea: browser submits its value, but CodeMirror's own submit
      // listener would overwrite it with the (hidden) CodeMirror value.
      externalValue = ta.value;
    } else if (ta.value !== lastSynced) {
      externalValue = ta.value;
    } else {
      externalValue = null;
    }
  }, true);

  function syncBeforeSubmit() {
    if (cm) {
      if (externalValue !== null) {
        ta.value = externalValue;
        externalValue = null;
      } else if (!legacy && ta.value === lastSynced) {
        // Normal case: user typed in CodeMirror, mirror it into the form field.
        ta.value = cm.getValue();
      }
    }
    if (encInput && encSel) { encInput.value = encSel.value; }
  }

  function save() {
    syncBeforeSubmit();
    if (typeof form.requestSubmit === 'function') { form.requestSubmit(); }
    else { form.submit(); }
  }

  form.addEventListener('submit', syncBeforeSubmit);

  // ---------------------------------------------------------------- find
  function clearMark() {
    if (currentMark) {
      try { currentMark.clear(); } catch (err) {}
      currentMark = null;
    }
  }

  function computeMatches(q) {
    var val = getValue();
    var out = [];
    if (!q) { return out; }
    var hay = val.toLowerCase();
    var needle = q.toLowerCase();
    var i = 0;
    while ((i = hay.indexOf(needle, i)) !== -1) {
      out.push({ from: i, to: i + q.length });
      i += Math.max(1, needle.length);
      if (out.length >= 5000) { break; }
    }
    return out;
  }

  function highlightMatch(idx) {
    clearMark();
    if (!findMatches.length) {
      findCount.textContent = '0/0';
      return;
    }
    if (idx < 0) { idx = findMatches.length - 1; }
    if (idx >= findMatches.length) { idx = 0; }
    findPos = idx;
    var m = findMatches[idx];
    findCount.textContent = (idx + 1) + '/' + findMatches.length;

    if (cm && !legacy) {
      var from = cm.posFromIndex(m.from);
      var to = cm.posFromIndex(m.to);
      currentMark = cm.markText(from, to, { className: 'fp-fm-ed-match' });
      cm.setSelection(from, to);
      cm.scrollIntoView({ from: from, to: to }, 90);
    } else {
      ta.focus();
      ta.setSelectionRange(m.from, m.to);
      var linesBefore = ta.value.slice(0, m.from).split('\n').length - 1;
      var lh = parseFloat(window.getComputedStyle(ta).lineHeight) || 20;
      var top = linesBefore * lh - ta.clientHeight / 2;
      ta.scrollTop = Math.max(0, top);
    }
  }

  function refreshFind(selectFirst) {
    findMatches = computeMatches(findInput ? findInput.value : '');
    findPos = -1;
    clearMark();
    if (!findMatches.length) {
      findCount.textContent = '0/0';
      return;
    }
    findCount.textContent = '1/' + findMatches.length;
    if (selectFirst) { highlightMatch(0); }
  }

  function openFind() {
    if (!findBar || !findInput) { return; }
    if (findBar.hidden) {
      var sel = '';
      if (cm && !legacy) { sel = cm.getSelection(); }
      else { sel = ta.value.substring(ta.selectionStart, ta.selectionEnd); }
      if (sel && sel.length <= 120 && sel.indexOf('\n') === -1) { findInput.value = sel; }
      findBar.hidden = false;
    }
    findInput.focus();
    findInput.select();
    refreshFind(true);
  }

  function closeFind() {
    if (!findBar || findBar.hidden) { return; }
    findBar.hidden = true;
    clearMark();
    if (cm && !legacy) { cm.focus(); } else { ta.focus(); }
  }

  function findStep(delta) {
    if (!findMatches.length) { refreshFind(false); }
    if (!findMatches.length) { return; }
    highlightMatch(findPos + delta);
  }

  // ---------------------------------------------------------------- go to line
  function goToLine() {
    if (typeof window.fpConfirm !== 'function') { return; }
    var total = cm && !legacy ? cm.lineCount() : ta.value.split('\n').length;
    window.fpConfirm('Enter a line number (1 – ' + total + ').', function (val) {
      var n = parseInt(val, 10);
      if (isNaN(n) || n < 1) { return; }
      if (cm && !legacy) {
        var line = Math.min(n - 1, cm.lineCount() - 1);
        cm.setCursor({ line: line, ch: 0 });
        cm.focus();
        cm.scrollIntoView({ line: line, ch: 0 }, 120);
      } else {
        var lines = ta.value.split('\n');
        var target = Math.min(n, lines.length);
        var idx = 0;
        for (var i = 0; i < target - 1; i++) { idx += lines[i].length + 1; }
        ta.focus();
        ta.setSelectionRange(idx, idx);
        var lh = parseFloat(window.getComputedStyle(ta).lineHeight) || 20;
        ta.scrollTop = Math.max(0, (target - 2) * lh);
      }
    }, { title: 'Go to Line', okText: 'Go', input: true, inputType: 'number' });
  }

  // ---------------------------------------------------------------- undo / redo
  function undo() {
    if (cm && !legacy) { cm.undo(); cm.focus(); return; }
    ta.focus();
    try { document.execCommand('undo'); } catch (err) {}
  }
  function redo() {
    if (cm && !legacy) { cm.redo(); cm.focus(); return; }
    ta.focus();
    try { document.execCommand('redo'); } catch (err) {}
  }

  // ---------------------------------------------------------------- word wrap / font / mode
  function applyWrap() {
    if (cm && !legacy) { cm.setOption('lineWrapping', wrapOn); }
    ta.classList.toggle('is-wrap', wrapOn);
    if (wrapBtn) {
      wrapBtn.classList.toggle('is-on', wrapOn);
      wrapBtn.setAttribute('aria-pressed', wrapOn ? 'true' : 'false');
    }
  }
  if (wrapBtn) {
    wrapBtn.addEventListener('click', function () {
      wrapOn = !wrapOn;
      applyWrap();
      if (cm && !legacy) { cm.refresh(); }
    });
  }

  if (fontSel) {
    fontSel.addEventListener('change', function () {
      var size = fontSel.value;
      ta.style.fontSize = size;
      if (cm) {
        cm.getWrapperElement().style.fontSize = size;
        cm.refresh();
      }
    });
  }

  if (modeSel) {
    modeSel.addEventListener('change', function () {
      if (cm && !legacy) { cm.setOption('mode', cmMode(modeSel.value)); }
    });
  }

  // ---------------------------------------------------------------- legacy editor toggle
  if (legacyBtn) {
    legacyBtn.addEventListener('click', function () {
      legacy = !legacy;
      root.classList.toggle('is-legacy', legacy);
      legacyBtn.textContent = legacy ? 'Use syntax editor' : 'Use legacy editor';
      legacyBtn.setAttribute('aria-pressed', legacy ? 'true' : 'false');
      closeFind();
      if (legacy) {
        if (cm) {
          ta.value = cm.getValue();
          lastSynced = ta.value;
        }
        if (modeSel) { modeSel.disabled = true; }
        ta.focus();
      } else {
        if (cm) {
          cm.setValue(ta.value);
          cm.setOption('mode', cmMode(modeSel ? modeSel.value : extMode));
          if (modeSel) { modeSel.disabled = false; }
          cm.refresh();
          cm.focus();
        }
      }
    });
  }

  // ---------------------------------------------------------------- encoding / re-open
  if (encSel) {
    encSel.addEventListener('change', function () {
      if (encInput) { encInput.value = encSel.value; }
    });
  }

  var reopenBtn = document.getElementById('fm-ed-reopen');
  if (reopenBtn) {
    reopenBtn.addEventListener('click', function () {
      var dirty = getValue() !== initial;
      if (!dirty || typeof window.fpConfirm !== 'function') {
        window.location.reload();
        return;
      }
      window.fpConfirm('Reload this file from disk? Unsaved changes will be lost.', function () {
        window.location.reload();
      }, { title: 'Re-open File', okText: 'Re-open', danger: true });
    });
  }

  // ---------------------------------------------------------------- toolbar wiring
  var bind = function (id, fn) {
    var el = document.getElementById(id);
    if (el) { el.addEventListener('click', fn); }
  };
  bind('fm-ed-find-btn', openFind);
  bind('fm-ed-goto-btn', goToLine);
  bind('fm-ed-undo-btn', undo);
  bind('fm-ed-redo-btn', redo);
  bind('fm-ed-find-prev', function () { findStep(-1); });
  bind('fm-ed-find-next', function () { findStep(1); });
  bind('fm-ed-find-close', closeFind);

  if (findInput) {
    findInput.addEventListener('input', function () { refreshFind(true); });
    findInput.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter') {
        ev.preventDefault();
        findStep(ev.shiftKey ? -1 : 1);
      } else if (ev.key === 'Escape') {
        ev.preventDefault();
        closeFind();
      }
    });
  }

  // keyboard shortcuts dialog
  if (shorts) {
    bind('fm-ed-shortcuts-btn', function () { shorts.hidden = false; });
    bind('fm-ed-shorts-close', function () { shorts.hidden = true; });
    shorts.addEventListener('mousedown', function (ev) {
      if (ev.target === shorts) { shorts.hidden = true; }
    });
  }

  // ---------------------------------------------------------------- keyboard shortcuts
  document.addEventListener('keydown', function (ev) {
    if (ev.defaultPrevented) { return; }
    var mod = ev.ctrlKey || ev.metaKey;
    if (mod && !ev.altKey && (ev.key === 's' || ev.key === 'S')) {
      ev.preventDefault();
      ev.stopPropagation();
      save();
      return;
    }
    if (mod && !ev.altKey && (ev.key === 'f' || ev.key === 'F')) {
      ev.preventDefault();
      ev.stopPropagation();
      openFind();
      return;
    }
    if (mod && !ev.altKey && (ev.key === 'g' || ev.key === 'G')) {
      ev.preventDefault();
      ev.stopPropagation();
      goToLine();
      return;
    }
    if (ev.key === 'Escape') {
      if (shorts && !shorts.hidden) {
        ev.preventDefault();
        ev.stopPropagation();
        shorts.hidden = true;
        return;
      }
      if (findBar && !findBar.hidden && document.activeElement !== findInput) {
        ev.preventDefault();
        ev.stopPropagation();
        closeFind();
      }
    }
  }, true);

  // init
  applyWrap();
  if (cm && !legacy) {
    try { cm.setCursor(0, 0); cm.focus(); } catch (err) {}
  } else {
    try { ta.focus(); } catch (err) {}
  }
})();
