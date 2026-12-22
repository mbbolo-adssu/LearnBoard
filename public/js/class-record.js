/* Class record: type scores straight into the sheet, saved as you go. Keyboard friendly, works with paste from Excel. */
(function () {
  'use strict';
  var root = document.querySelector('[data-class-record]');
  if (!root) return;
  var table = root.querySelector('[data-rc-table]');
  if (!table) return;
  var scroll = root.querySelector('[data-rc-scroll]');
  var stateEl = root.querySelector('[data-save-state]');
  var tbody = table.tBodies[0];
  var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var course = root.dataset.course;
  var pending = 0, failed = 0, lastError = '';
  var filter = 'all', query = '';

  /* ---------- status ---------- */
  function paintState() {
    var label = stateEl.querySelector('span');
    stateEl.dataset.state = pending ? 'saving' : (failed ? 'error' : 'saved');
    label.textContent = pending ? 'Saving…' : (failed ? (lastError || 'Some scores are not saved') : 'All changes saved');
    stateEl.title = failed ? 'Click to try again' : '';
  }
  stateEl.addEventListener('click', function () { if (failed && !pending) retryFailed(); });
  window.addEventListener('beforeunload', function (e) { if (pending) { e.preventDefault(); e.returnValue = ''; } });
  window.addEventListener('online', function () { if (failed) retryFailed(); });

  /* ---------- views, filters, search ---------- */
  var views = [].map.call(root.querySelectorAll('[data-rc-view]'), function (b) { return b.dataset.rcView; });
  function setView(v) {
    if (views.indexOf(v) === -1) v = root.dataset.defaultView;
    table.dataset.view = v; root.dataset.view = v;
    root.querySelectorAll('[data-rc-view]').forEach(function (b) {
      var on = b.dataset.rcView === v; b.classList.toggle('active', on); b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    try { localStorage.setItem('lb-rc-view:' + course, v); } catch (e) {}
  }
  var saved = null; try { saved = localStorage.getItem('lb-rc-view:' + course); } catch (e) {}
  setView(saved || root.dataset.defaultView);
  root.addEventListener('click', function (e) {
    var b = e.target.closest('[data-rc-view]'); if (b) { setView(b.dataset.rcView); scroll.scrollLeft = 0; }
    var f = e.target.closest('[data-rc-filter]');
    if (f) {
      filter = f.dataset.rcFilter;
      root.querySelectorAll('[data-rc-filter]').forEach(function (x) { x.classList.toggle('active', x === f); });
      applyFilter();
    }
  });
  var search = root.querySelector('[data-rc-search]');
  search.addEventListener('input', function () { query = search.value.trim().toLowerCase(); applyFilter(); });

  function rows() { return [].slice.call(tbody.querySelectorAll('tr[data-uid]')); }
  function applyFilter() {
    var shown = 0;
    rows().forEach(function (tr) {
      var ok = (!query || tr.dataset.name.indexOf(query) !== -1) &&
        (filter === 'all' || (filter === 'attention' && tr.dataset.state !== 'ok') || (filter === 'missing' && +tr.dataset.missing > 0));
      tr.hidden = !ok; if (ok) shown++;
    });
    tbody.querySelector('.rc-empty-row').hidden = shown > 0;
    // Row numbers follow what is shown
    var n = 0; rows().forEach(function (tr) { if (!tr.hidden) tr.querySelector('.rc-num').textContent = ++n; });
  }
  function recount() {
    var all = rows();
    var att = root.querySelector('[data-count="attention"]'), mis = root.querySelector('[data-count="missing"]');
    if (att) att.textContent = all.filter(function (t) { return t.dataset.state !== 'ok'; }).length;
    if (mis) mis.textContent = all.filter(function (t) { return +t.dataset.missing > 0; }).length;
  }

  /* ---------- moving around ---------- */
  function visibleInputs(tr) { return [].filter.call(tr.querySelectorAll('input.rc-in'), function (i) { return i.offsetParent !== null; }); }
  function move(input, dRow, dCol) {
    var tr = input.closest('tr'), cells = visibleInputs(tr), at = cells.indexOf(input), target = null;
    if (dCol) { target = cells[at + dCol]; }
    if (dRow) {
      var r = tr; do { r = dRow > 0 ? r.nextElementSibling : r.previousElementSibling; } while (r && (r.hidden || !r.dataset.uid));
      if (r) { var rc = visibleInputs(r); target = rc[at] || rc[rc.length - 1]; }
    }
    if (target) { target.focus(); target.select(); target.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
    return !!target;
  }

  tbody.addEventListener('focusin', function (e) { if (e.target.classList.contains('rc-in')) { e.target.select(); e.target.closest('tr').classList.add('is-focus'); } });
  tbody.addEventListener('focusout', function (e) { if (e.target.classList.contains('rc-in')) e.target.closest('tr').classList.remove('is-focus'); });

  tbody.addEventListener('keydown', function (e) {
    var el = e.target; if (!el.classList.contains('rc-in')) return;
    var k = e.key;
    if (k === 'Enter' || k === 'ArrowDown') { e.preventDefault(); commit(el); move(el, 1, 0); }
    else if (k === 'ArrowUp') { e.preventDefault(); commit(el); move(el, -1, 0); }
    else if (k === 'ArrowRight' && (el.selectionStart === el.value.length || el.selectionStart !== el.selectionEnd)) { e.preventDefault(); commit(el); move(el, 0, 1); }
    else if (k === 'ArrowLeft' && (el.selectionEnd === 0 || el.selectionStart !== el.selectionEnd)) { e.preventDefault(); commit(el); move(el, 0, -1); }
    else if (k === 'Escape') { el.value = el.dataset.orig; el.classList.remove('is-err'); el.removeAttribute('title'); el.select(); }
  });

  /* Only numbers: digits and one decimal point */
  tbody.addEventListener('input', function (e) {
    var el = e.target; if (!el.classList.contains('rc-in')) return;
    var v = el.value.replace(/,/g, '.').replace(/[^0-9.]/g, ''), dot = v.indexOf('.');
    if (dot !== -1) v = v.slice(0, dot + 1) + v.slice(dot + 1).replace(/\./g, '');
    if (v !== el.value) el.value = v;
    el.classList.remove('is-err'); el.removeAttribute('title');
    var max = parseFloat(el.dataset.max); el.classList.toggle('is-over', v !== '' && parseFloat(v) > max);
  });
  tbody.addEventListener('change', function (e) { if (e.target.classList.contains('rc-in')) commit(e.target); });
  tbody.addEventListener('blur', function (e) { if (e.target.classList && e.target.classList.contains('rc-in')) commit(e.target); }, true);

  /* Paste a block from Excel: it fills down and across from the cell you are on */
  tbody.addEventListener('paste', function (e) {
    var el = e.target; if (!el.classList.contains('rc-in')) return;
    var text = (e.clipboardData || window.clipboardData).getData('text');
    if (!/[\n\t]/.test(text.replace(/\r?\n$/, ''))) return; // a single value pastes normally
    e.preventDefault();
    var grid = text.replace(/\r/g, '').replace(/\n$/, '').split('\n').map(function (l) { return l.split('\t'); });
    var tr = el.closest('tr'), col = visibleInputs(tr).indexOf(el), count = 0;
    grid.forEach(function (line) {
      if (!tr) return;
      var cells = visibleInputs(tr);
      line.forEach(function (val, i) {
        var c = cells[col + i]; if (!c) return;
        c.value = val.trim().replace(/,/g, '.').replace(/[^0-9.]/g, ''); count++; commit(c);
      });
      do { tr = tr.nextElementSibling; } while (tr && (tr.hidden || !tr.dataset.uid));
    });
    announce(count + ' score' + (count === 1 ? '' : 's') + ' pasted');
  });

  /* ---------- saving ---------- */
  function announce(msg) { var l = stateEl.querySelector('span'); var prev = l.textContent; l.textContent = msg; setTimeout(function () { if (!pending && !failed) paintState(); else if (l.textContent === msg) paintState(); }, 1800); }

  function commit(el) {
    var val = el.value.trim();
    if (val === el.dataset.orig && !el.classList.contains('is-err')) return;
    var max = parseFloat(el.dataset.max);
    if (val !== '' && (isNaN(parseFloat(val)) || parseFloat(val) > max)) {
      el.classList.add('is-err'); el.title = 'The highest possible score is ' + el.dataset.max + '.';
      failed = Math.max(failed, 1); lastError = 'Score is above the highest possible'; paintState(); recountFailed(); return;
    }
    save(el, val);
  }
  function recountFailed() { failed = root.querySelectorAll('.rc-in.is-err').length; if (!failed) lastError = ''; paintState(); }

  function save(el, val) {
    if (el.dataset.busy) { el.dataset.again = '1'; return; }
    el.dataset.busy = '1'; pending++; el.classList.add('is-saving'); paintState();
    var sent = val;
    fetch(root.dataset.url, {
      method: 'PUT', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(Object.assign(el.dataset.q ? { quiz_id: +el.dataset.q } : { assignment_id: +el.dataset.a }, { user_id: +el.dataset.u, score: sent === '' ? null : sent }))
    }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (b) { return { ok: r.ok && b.ok, status: r.status, body: b }; }); })
      .then(function (res) {
        if (!res.ok) throw new Error(res.status === 419 ? 'Session expired. Reload the page.' : (res.body.message || (res.body.errors && Object.values(res.body.errors)[0][0]) || 'Could not save'));
        el.dataset.orig = res.body.value; if (el.value.trim() === sent) el.value = res.body.value;
        el.classList.remove('is-err', 'is-over'); el.removeAttribute('title'); flash(el);
        apply(el.closest('tr'), res.body);
      })
      .catch(function (err) {
        el.classList.add('is-err'); el.title = navigator.onLine ? err.message : 'You are offline. It will be saved when you reconnect.';
        lastError = navigator.onLine ? err.message : 'Offline. Not saved yet';
      })
      .then(function () {
        pending--; delete el.dataset.busy; el.classList.remove('is-saving'); recountFailed();
        if (el.dataset.again) { delete el.dataset.again; commit(el); }
      });
  }
  function retryFailed() { root.querySelectorAll('.rc-in.is-err').forEach(function (el) { commit(el); }); }
  function flash(el) { var td = el.closest('td'); td.classList.add('is-saved'); setTimeout(function () { td.classList.remove('is-saved'); }, 900); }

  /* Fresh totals and grades from the server for that student, and the class figures */
  function apply(tr, data) {
    if (!tr || !data) return;
    var active = document.activeElement;
    tr.querySelectorAll('[data-k]').forEach(function (n) {
      var v = data.v[n.dataset.k]; if (v === undefined) return;
      if (n.tagName === 'INPUT') { if (n !== active) { n.value = v; n.dataset.orig = v; } }
      else n.textContent = (v === '' && n.hasAttribute('data-dash')) ? '–' : v;
    });
    tr.dataset.state = data.state; tr.dataset.missing = data.missing;
    root.querySelectorAll('[data-s]').forEach(function (n) { var s = data.stats[n.dataset.s]; if (s !== undefined) n.textContent = s; });
    var mk = tr.querySelector('select[data-rc-mark]'); // keep the selects in step
    recount(); if (filter !== 'all') applyFilter();
  }

  /* ---------- INC / IP ---------- */
  root.addEventListener('change', function (e) {
    var s = e.target.closest('[data-rc-mark]'); if (!s) return;
    var tr = s.closest('tr'); pending++; paintState();
    fetch(root.dataset.markUrl, {
      method: 'PUT', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ user_id: +s.dataset.u, mark: s.value || null })
    }).then(function (r) { if (!r.ok) throw new Error('Could not save the mark'); return r.json(); })
      .then(function (d) { tr.querySelectorAll('select[data-rc-mark]').forEach(function (x) { x.value = s.value; }); apply(tr, d); })
      .catch(function (err) { lastError = err.message; failed = Math.max(failed, 1); s.value = s.dataset.was || ''; })
      .then(function () { pending--; paintState(); });
  });
  root.addEventListener('focusin', function (e) { var s = e.target.closest('[data-rc-mark]'); if (s) s.dataset.was = s.value; });

  /* ---------- add / remove a column ---------- */
  var dlg = document.querySelector('[data-rc-dialog]');
  function jsonFetch(url, method, body) {
    return fetch(url, { method: method, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, body: body ? JSON.stringify(body) : undefined })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (b) { if (!r.ok) { var e = new Error(b.message || (b.errors && Object.values(b.errors)[0][0]) || 'Something went wrong'); throw e; } return b; }); });
  }
  if (dlg) {
    var form = dlg.querySelector('[data-rc-form]'), err = dlg.querySelector('[data-rc-form-error]');
    root.querySelector('[data-rc-add]').addEventListener('click', function () { err.hidden = true; if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', ''); form.title.focus(); });
    dlg.querySelector('[data-rc-cancel]').addEventListener('click', function () { dlg.close(); });
    form.addEventListener('submit', function (e) {
      e.preventDefault(); err.hidden = true;
      var d = {}; new FormData(form).forEach(function (v, k) { d[k] = v; });
      var btn = form.querySelector('[type=submit]'); btn.disabled = true;
      jsonFetch(root.dataset.columnUrl, 'POST', d).then(function () { location.reload(); })
        .catch(function (x) { err.textContent = x.message; err.hidden = false; btn.disabled = false; });
    });
  }
  root.addEventListener('click', function (e) {
    var b = e.target.closest('[data-rc-del]'); if (!b) return;
    if (!confirm('Remove the column "' + b.dataset.title + '"? The scores typed into it are deleted too.')) return;
    jsonFetch(b.dataset.rcDel, 'DELETE').then(function () { location.reload(); }).catch(function (x) { alert(x.message); });
  });

  paintState();
  applyFilter();
})();
