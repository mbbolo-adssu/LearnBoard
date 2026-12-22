/* LearnBoard front-end: small, dependency-free helpers. */
(function () {
  'use strict';
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

  function send(url, method, body) {
    return fetch(url, {
      method,
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(body),
      credentials: 'same-origin',
    }).then(async (r) => {
      const data = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(data.message || data.error || 'Could not save. Reload the page and try again.');
      return data;
    });
  }
  window.lbSend = send;

  function toast(message, ok = true) {
    const el = document.createElement('div');
    el.className = 'flash ' + (ok ? 'flash-ok' : 'flash-err');
    el.setAttribute('role', 'status');
    el.style.cssText = 'position:fixed;bottom:1rem;right:1rem;z-index:60;max-width:360px;box-shadow:var(--shadow-lg)';
    el.textContent = message;
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 3500);
  }

  // Mobile sidebar: opens over the page with a backdrop; closes on backdrop tap, Escape or link
  const sidebar = document.querySelector('.sidebar');
  const menuBtn = document.querySelector('.menu-btn');
  const backdrop = document.querySelector('.nav-backdrop');
  function setNav(open) {
    sidebar?.classList.toggle('open', open);
    backdrop?.classList.toggle('show', open);
    menuBtn?.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) sidebar?.querySelector('a')?.focus();
  }
  menuBtn?.addEventListener('click', () => setNav(!sidebar.classList.contains('open')));
  backdrop?.addEventListener('click', () => setNav(false));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && sidebar?.classList.contains('open')) { setNav(false); menuBtn?.focus(); } });

  // Press "/" to jump to search (not while typing somewhere)
  document.addEventListener('keydown', (e) => {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
    const t = e.target;
    if (t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName)) return;
    const q = document.getElementById('q');
    if (q) { e.preventDefault(); q.focus(); q.select(); }
  });

  // Confirm before destructive actions
  document.addEventListener('submit', (e) => {
    const msg = e.target.dataset.confirm;
    if (msg && !confirm(msg)) e.preventDefault();
  });

  // Show that a form is being sent and stop double submits (POST forms only)
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (e.defaultPrevented || form.method.toLowerCase() !== 'post' || form.target || form.hasAttribute('data-no-busy')) return;
    if (form.dataset.busy) { e.preventDefault(); return; }
    form.dataset.busy = '1';
    const btn = e.submitter || form.querySelector('button:not([type=button]), [type=submit]');
    btn?.classList.add('is-busy');
    btn?.setAttribute('aria-busy', 'true');
    // Safety net, e.g. when the response is a file download and the page stays
    setTimeout(() => { delete form.dataset.busy; btn?.classList.remove('is-busy'); btn?.removeAttribute('aria-busy'); }, 8000);
  });
  window.addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    document.querySelectorAll('form[data-busy]').forEach((f) => delete f.dataset.busy);
    document.querySelectorAll('.is-busy').forEach((b) => b.classList.remove('is-busy'));
  });

  // Flash messages: close button; success messages fade after a few seconds
  document.querySelectorAll('.flash').forEach((el) => {
    const hide = () => { el.classList.add('hide'); setTimeout(() => el.remove(), 300); };
    el.querySelector('.flash-close')?.addEventListener('click', hide);
    if (el.hasAttribute('data-autohide')) {
      let timer = setTimeout(hide, 6000);
      el.addEventListener('mouseenter', () => clearTimeout(timer));
      el.addEventListener('focusin', () => clearTimeout(timer));
    }
  });

  // Tabs that overflow: bring the active tab into view and fade the edge while more is hidden
  document.querySelectorAll('.tabs').forEach((tabs) => {
    const active = tabs.querySelector('.active');
    if (active && tabs.scrollWidth > tabs.clientWidth) tabs.scrollLeft = active.offsetLeft - tabs.clientWidth / 2 + active.offsetWidth / 2;
    const update = () => tabs.classList.toggle('more-right', tabs.scrollLeft + tabs.clientWidth < tabs.scrollWidth - 4);
    update();
    tabs.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
  });

  // Auto-submit selects (filters)
  document.querySelectorAll('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));

  // Inline cell editing on boards: any input/select with data-value-url saves on change.
  function paintStatus(select, color) {
    select.style.setProperty('--dot', color);
    select.style.setProperty('--tint', color + '33');
  }
  document.querySelectorAll('[data-value-url]').forEach((el) => {
    let saved = el.value;
    el.addEventListener('change', () => {
      el.disabled = true;
      send(el.dataset.valueUrl, 'PATCH', { column_id: el.dataset.column, value: el.value })
        .then((data) => {
          if (data.color && el.classList.contains('status-select')) paintStatus(el, data.color);
          if (el.type !== 'select-one' && data.value !== undefined && data.value !== null) el.value = data.value;
          saved = el.value;
        })
        .catch((err) => { el.value = saved; toast(err.message, false); })
        .finally(() => { el.disabled = false; });
    });
  });

  // Inline title editing
  document.querySelectorAll('[data-title-url]').forEach((el) => {
    let original = el.value;
    const save = () => {
      if (el.value.trim() === '' || el.value === original) { el.value = original; return; }
      send(el.dataset.titleUrl, 'PUT', { title: el.value }).then(() => { original = el.value; }).catch((err) => { toast(err.message, false); el.value = original; });
    };
    el.addEventListener('blur', save);
    el.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); el.blur(); } if (e.key === 'Escape') { el.value = original; el.blur(); } });
  });

  // Bulk selection
  const bulkBar = document.querySelector('.bulk-bar');
  if (bulkBar) {
    const boxes = () => [...document.querySelectorAll('.row-check:checked')];
    const refresh = () => {
      const picked = boxes();
      bulkBar.classList.toggle('show', picked.length > 0);
      bulkBar.querySelector('.bulk-count').textContent = picked.length + ' selected';
      bulkBar.querySelector('.bulk-ids').innerHTML = picked.map((b) => `<input type="hidden" name="ids[]" value="${Number(b.value)}">`).join('');
    };
    document.addEventListener('change', (e) => {
      if (e.target.matches('.row-check')) refresh();
      if (e.target.matches('.group-check')) {
        e.target.closest('table').querySelectorAll('.row-check').forEach((b) => { b.checked = e.target.checked; });
        refresh();
      }
    });
    const actionSel = bulkBar.querySelector('[name=action]');
    const syncValue = () => bulkBar.querySelectorAll('[data-for]').forEach((el) => {
      const on = el.dataset.for === actionSel.value;
      el.hidden = !on; el.disabled = !on;
    });
    actionSel?.addEventListener('change', syncValue);
    syncValue();
  }

  // Drag and drop: table rows between groups, kanban cards between status lanes.
  let dragged = null;
  document.querySelectorAll('[draggable=true][data-move-url]').forEach((el) => {
    el.addEventListener('dragstart', (e) => { dragged = el; el.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', el.dataset.id); });
    el.addEventListener('dragend', () => { el.classList.remove('dragging'); dragged = null; document.querySelectorAll('.over,.drop-target').forEach((x) => x.classList.remove('over', 'drop-target')); });
  });
  document.querySelectorAll('[data-drop-group]').forEach((tbody) => {
    tbody.addEventListener('dragover', (e) => {
      if (!dragged || !dragged.matches('tr')) return;
      e.preventDefault();
      const row = e.target.closest('tr[data-id]');
      document.querySelectorAll('.drop-target').forEach((x) => x.classList.remove('drop-target'));
      if (row && row !== dragged) row.classList.add('drop-target');
    });
    tbody.addEventListener('drop', (e) => {
      if (!dragged || !dragged.matches('tr')) return;
      e.preventDefault();
      const row = e.target.closest('tr[data-id]');
      const addRow = tbody.querySelector('.add-row');
      if (row && row !== dragged) tbody.insertBefore(dragged, row); else tbody.insertBefore(dragged, addRow);
      dragged.querySelector('td.title-cell')?.style.setProperty('--gc', tbody.dataset.color);
      const order = [...tbody.querySelectorAll('tr[data-id]')].map((r) => Number(r.dataset.id));
      send(dragged.dataset.moveUrl, 'PATCH', { board_group_id: Number(tbody.dataset.dropGroup), order }).catch((err) => toast(err.message, false));
    });
  });
  document.querySelectorAll('[data-drop-status]').forEach((lane) => {
    lane.addEventListener('dragover', (e) => { if (dragged && dragged.matches('.kcard')) { e.preventDefault(); lane.classList.add('over'); } });
    lane.addEventListener('dragleave', () => lane.classList.remove('over'));
    lane.addEventListener('drop', (e) => {
      if (!dragged || !dragged.matches('.kcard')) return;
      e.preventDefault();
      lane.classList.remove('over');
      lane.querySelector('.lane-cards').appendChild(dragged);
      lane.closest('.kanban').querySelectorAll('.lane').forEach((l) => { const c = l.querySelector('.lane-count'); if (c) c.textContent = l.querySelectorAll('.kcard').length; });
      send(dragged.dataset.moveUrl, 'PATCH', { status: lane.dataset.dropStatus }).then(() => toast('Moved to ' + (lane.dataset.dropStatus || 'No status'))).catch((err) => toast(err.message, false));
    });
  });

  // Keyboard-accessible alternative to drag: move menus
  document.querySelectorAll('[data-move-select]').forEach((sel) => sel.addEventListener('change', () => {
    const body = sel.dataset.moveSelect === 'status' ? { status: sel.value } : { board_group_id: Number(sel.value) };
    send(sel.dataset.url, 'PATCH', body).then(() => location.reload()).catch((err) => toast(err.message, false));
  }));

  // Quiz timer with auto-submit
  const timer = document.querySelector('[data-deadline]');
  if (timer) {
    const deadline = new Date(timer.dataset.deadline).getTime();
    const form = document.getElementById(timer.dataset.form);
    let submitted = false;
    const tick = () => {
      const left = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
      const m = Math.floor(left / 60), s = left % 60;
      timer.querySelector('span').textContent = `${m}:${String(s).padStart(2, '0')}`;
      timer.classList.toggle('low', left <= 60);
      if (left === 0 && !submitted) { submitted = true; form.submit(); }
    };
    tick();
    setInterval(tick, 1000);
    form?.addEventListener('submit', () => { submitted = true; });
  }

  // AI drafting into a textarea
  document.querySelectorAll('[data-ai-draft]').forEach((btn) => btn.addEventListener('click', () => {
    const target = document.querySelector(btn.dataset.aiDraft);
    const topic = prompt('What should the announcement say? (a few words)');
    if (!topic) return;
    const course = btn.form?.querySelector('[name=course_id]')?.value || null;
    btn.disabled = true; btn.textContent = 'Drafting…';
    send(btn.dataset.url, 'POST', { topic, course_id: course ? Number(course) : null })
      .then((d) => {
        target.value = d.text;
        target.dispatchEvent(new Event('input', { bubbles: true }));
        const flag = btn.form?.querySelector('[name=ai_generated]');
        if (flag) flag.value = '1';
        toast('AI draft added. Edit it before you post.');
      })
      .catch((err) => toast(err.message, false))
      .finally(() => { btn.disabled = false; btn.textContent = '✦ Draft with AI'; });
  }));

  // Close the item drawer with Escape
  const drawer = document.querySelector('.drawer');
  if (drawer) {
    drawer.querySelector('h2, input, a')?.focus();
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { const close = drawer.querySelector('[data-close]'); if (close) location.href = close.href; } });
  }

  // Copy-to-clipboard buttons
  document.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', () => {
    navigator.clipboard?.writeText(b.dataset.copy).then(() => toast('Copied.'));
  }));
})();

// Buttons that fill a field with a preset value (e.g. a grading scale).
document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-fill]');
    if (!b) return;
    const field = document.querySelector(b.dataset.fill);
    if (field) { field.value = b.dataset.value; field.focus(); }
});

// A select that shows a block only for one value (e.g. term weights for "Midterm and final term").
document.addEventListener('change', (e) => {
    const s = e.target.closest('[data-toggle-target]');
    if (!s) return;
    const block = document.querySelector(s.dataset.toggleTarget);
    if (block) block.hidden = s.value !== (s.dataset.toggleValue || 'term');
});


// ---------- Design system v2 ----------
(function () {
  'use strict';
  const root = document.documentElement;
  const store = { get: (k) => { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: (k, v) => { try { localStorage.setItem(k, v); } catch (e) { /* private mode */ } } };

  // Dark mode: follows the system until the user picks; the choice is remembered on this device
  const toggle = document.querySelector('[data-theme-toggle]');
  const label = () => { if (!toggle) return; const dark = root.dataset.theme === 'dark'; toggle.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode'); toggle.title = dark ? 'Light mode' : 'Dark mode'; };
  label();
  toggle?.addEventListener('click', () => { root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark'; store.set('lb-theme', root.dataset.theme); label(); });
  matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change', (e) => { if (!store.get('lb-theme')) { root.dataset.theme = e.matches ? 'dark' : 'light'; label(); } });

  // Modules: collapse/expand, remembered per course
  const box = document.querySelector('.modules[data-course]');
  if (box) {
    const key = 'lb-collapsed-' + box.dataset.course;
    let closed = new Set(JSON.parse(store.get(key) || '[]'));
    const apply = (mod, collapse) => {
      mod.classList.toggle('collapsed', collapse);
      mod.querySelector('.module-toggle')?.setAttribute('aria-expanded', collapse ? 'false' : 'true');
    };
    box.querySelectorAll('.module').forEach((m) => apply(m, closed.has(m.dataset.module) && !m.classList.contains('is-current')));
    const save = () => store.set(key, JSON.stringify([...closed]));
    box.addEventListener('click', (e) => {
      const t = e.target.closest('.module-toggle');
      if (!t) return;
      const m = t.closest('.module');
      const collapse = !m.classList.contains('collapsed');
      apply(m, collapse);
      collapse ? closed.add(m.dataset.module) : closed.delete(m.dataset.module);
      save();
    });
    document.querySelectorAll('[data-modules]').forEach((b) => b.addEventListener('click', () => {
      const collapse = b.dataset.modules === 'collapse';
      box.querySelectorAll('.module').forEach((m) => { apply(m, collapse); collapse ? closed.add(m.dataset.module) : closed.delete(m.dataset.module); });
      save();
    }));
  }

  // "Read more" for long text
  document.querySelectorAll('[data-read-more]').forEach((rm) => {
    const body = rm.querySelector('.read-more-body');
    const btn = rm.querySelector('.read-more-btn');
    if (body.scrollHeight > body.clientHeight + 4) rm.classList.add('is-long');
    btn?.addEventListener('click', () => { const open = rm.classList.toggle('open'); btn.textContent = open ? 'Show less' : 'Read more'; btn.setAttribute('aria-expanded', open ? 'true' : 'false'); });
  });

  // ⌘K / Ctrl+K quick-jump palette
  const dlg = document.querySelector('dialog.cmdk');
  const dataEl = document.getElementById('cmdk-data');
  if (!dlg || !dataEl || typeof dlg.showModal !== 'function') return;
  const isMac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
  document.querySelectorAll('[data-kbd-mod]').forEach((k) => { k.textContent = isMac ? '⌘K' : 'Ctrl K'; });
  const items = JSON.parse(dataEl.textContent || '[]');
  const searchUrl = dataEl.dataset.search;
  const input = dlg.querySelector('#cmdk-q');
  const list = dlg.querySelector('#cmdk-list');
  let shown = [];
  let sel = 0;
  const esc = (s) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const norm = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const highlight = (title, words) => {
    let html = esc(title);
    words.forEach((w) => { if (w.length > 1) html = html.replace(new RegExp('(' + w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'ig'), '<mark>$1</mark>'); });
    return html;
  };
  const initials = (it) => it.g === 'Courses' ? (it.t.match(/^[A-Z]+/)?.[0] || '•').slice(0, 3) : it.t.slice(0, 1);

  function render() {
    const q = norm(input.value.trim());
    const words = q.split(/\s+/).filter(Boolean);
    if (!words.length) {
      shown = items.filter((it) => it.g !== 'Courses' || /·/.test(it.t)).slice(0, 14);
    } else {
      shown = items
        .map((it) => {
          const t = norm(it.t), hay = t + ' ' + norm(it.k || '') + ' ' + norm(it.g);
          if (!words.every((w) => hay.includes(w))) return null;
          let score = 0;
          words.forEach((w) => { if (t.startsWith(w)) score += 6; else if (t.includes(' ' + w)) score += 4; else if (t.includes(w)) score += 2; });
          if (it.g === 'Go to') score += 1;
          return [score, it];
        })
        .filter(Boolean)
        .sort((a, b) => b[0] - a[0])
        .slice(0, 12)
        .map((x) => x[1]);
      shown.push({ t: 'Search everything for “' + input.value.trim() + '”', g: 'Search', u: searchUrl + '?q=' + encodeURIComponent(input.value.trim()), search: true });
    }
    sel = 0;
    let group = null;
    list.innerHTML = shown.map((it, i) => {
      const head = it.g !== group ? '<li class="cmdk-group" role="presentation">' + esc(it.g) + '</li>' : '';
      group = it.g;
      return head + '<li class="cmdk-item" role="option" id="cmdk-' + i + '" data-i="' + i + '" aria-selected="' + (i === 0) + '"><span class="ci-ico">' + (it.search ? '⌕' : esc(initials(it))) + '</span><span class="ci-t">' + highlight(it.t, words) + '</span><span class="ci-go">↵</span></li>';
    }).join('') || '<li class="cmdk-empty">No matches.</li>';
    input.setAttribute('aria-activedescendant', shown.length ? 'cmdk-0' : '');
  }
  function move(d) {
    if (!shown.length) return;
    list.querySelector('[aria-selected="true"]')?.setAttribute('aria-selected', 'false');
    sel = (sel + d + shown.length) % shown.length;
    const el = list.querySelector('#cmdk-' + sel);
    el.setAttribute('aria-selected', 'true');
    el.scrollIntoView({ block: 'nearest' });
    input.setAttribute('aria-activedescendant', el.id);
  }
  const go = (i) => { const it = shown[i]; if (it) { dlg.close(); window.location.href = it.u; } };
  function open() { if (dlg.open) return; input.value = ''; render(); dlg.showModal(); input.focus(); }

  document.addEventListener('keydown', (e) => {
    if ((e.metaKey || e.ctrlKey) && !e.altKey && e.key.toLowerCase() === 'k') { e.preventDefault(); dlg.open ? dlg.close() : open(); }
  });
  document.querySelectorAll('[data-cmdk-open]').forEach((b) => b.addEventListener('click', open));
  input.addEventListener('input', render);
  input.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
    else if (e.key === 'Enter') { e.preventDefault(); go(sel); }
  });
  list.addEventListener('click', (e) => { const li = e.target.closest('.cmdk-item'); if (li) go(Number(li.dataset.i)); });
  list.addEventListener('mousemove', (e) => { const li = e.target.closest('.cmdk-item'); if (li && Number(li.dataset.i) !== sel) move(Number(li.dataset.i) - sel); });
  dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
})();

/* ---------------------------------------------------------------------
   File preview dialog: stored files open in place (PDF, images, audio, Office files as text);
   files picked for upload can be looked at before saving, straight from the computer.
   Arrow keys / buttons move between the files of the same list.
   --------------------------------------------------------------------- */
window.lbPreview = (function () {
  'use strict';
  const LOCAL = /\.(pdf|png|jpe?g|gif|webp|mp3|wav|m4a|ogg|oga|txt|md|csv)$/i;
  let dlg, frame, title, ext, openTab, dl, prevB, nextB, count, list = [], at = 0, blobUrl = null;
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icon = (p) => '<svg viewBox="0 0 24 24" aria-hidden="true">' + p + '</svg>';

  function build() {
    if (dlg) return;
    dlg = document.createElement('dialog');
    dlg.className = 'fp-dlg';
    dlg.setAttribute('aria-label', 'File preview');
    dlg.innerHTML = '<div class="fp-dlg-head">'
      + '<span class="file-ico sm" data-ext aria-hidden="true"></span><strong class="fp-dlg-title" data-title></strong><span class="fp-dlg-count small muted" data-count></span>'
      + '<span class="spacer"></span>'
      + '<button type="button" class="icon-btn" data-prev aria-label="Previous file">' + icon('<path d="M15 6l-6 6 6 6"/>') + '</button>'
      + '<button type="button" class="icon-btn" data-next aria-label="Next file">' + icon('<path d="M9 6l6 6-6 6"/>') + '</button>'
      + '<a class="btn btn-sm btn-ghost fp-tab" data-tab target="_blank" rel="noopener">' + icon('<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>') + '<span>New tab</span></a>'
      + '<a class="btn btn-sm" data-dl>' + icon('<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>') + '<span>Download</span></a>'
      + '<button type="button" class="icon-btn" data-close aria-label="Close preview">' + icon('<path d="M6 6l12 12M18 6L6 18"/>') + '</button>'
      + '</div><div class="fp-dlg-body"><div class="fp-dlg-load" aria-hidden="true"><span></span></div><iframe title="File preview"></iframe></div>';
    document.body.appendChild(dlg);
    frame = dlg.querySelector('iframe'); title = dlg.querySelector('[data-title]'); ext = dlg.querySelector('[data-ext]');
    openTab = dlg.querySelector('[data-tab]'); dl = dlg.querySelector('[data-dl]'); prevB = dlg.querySelector('[data-prev]'); nextB = dlg.querySelector('[data-next]'); count = dlg.querySelector('[data-count]');
    dlg.querySelector('[data-close]').addEventListener('click', () => dlg.close());
    prevB.addEventListener('click', () => go(-1));
    nextB.addEventListener('click', () => go(1));
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    dlg.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowLeft' && list.length > 1) { e.preventDefault(); go(-1); }
      if (e.key === 'ArrowRight' && list.length > 1) { e.preventDefault(); go(1); }
    });
    frame.addEventListener('load', () => dlg.classList.remove('loading'));
    dlg.addEventListener('close', () => { frame.src = 'about:blank'; if (blobUrl) { URL.revokeObjectURL(blobUrl); blobUrl = null; } document.documentElement.classList.remove('fp-open'); });
  }

  function show(item) {
    const e = (item.name.split('.').pop() || '').slice(0, 4).toUpperCase();
    ext.textContent = e || 'FILE';
    title.textContent = item.name;
    dlg.classList.add('loading');
    frame.src = item.local ? item.url : item.url + (item.url.includes('?') ? '&' : '?') + 'embed=1';
    openTab.hidden = !!item.local; openTab.href = item.local ? '#' : item.url;
    dl.hidden = !item.download; if (item.download) dl.href = item.download;
    const many = list.length > 1;
    prevB.hidden = nextB.hidden = !many;
    count.textContent = many ? (at + 1) + ' of ' + list.length : (item.local ? 'Not saved yet' : '');
  }
  function go(d) { at = (at + d + list.length) % list.length; show(list[at]); }
  function open(items, index) {
    build();
    list = items; at = index || 0;
    show(list[at]);
    if (!dlg.open) { dlg.showModal(); document.documentElement.classList.add('fp-open'); }
    dlg.querySelector('[data-close]').focus();
  }

  // Stored files: any link or button with data-preview
  document.addEventListener('click', (e) => {
    const a = e.target.closest('[data-preview]');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1 || typeof HTMLDialogElement === 'undefined') return;
    e.preventDefault();
    const scope = a.closest('.attach-list, .attach-edit, .fp-group') || document;
    const seen = new Set(), items = [];
    scope.querySelectorAll('[data-preview]').forEach((el) => {
      if (seen.has(el.dataset.preview)) return;
      seen.add(el.dataset.preview);
      items.push({ url: el.dataset.preview, name: el.dataset.previewName || el.textContent.trim(), download: el.dataset.previewDownload });
    });
    open(items, Math.max(0, items.findIndex((i) => i.url === a.dataset.preview)));
  });

  return {
    local: (f) => LOCAL.test(f.name),
    openLocal(f) {
      if (!f || !LOCAL.test(f.name)) return;
      build();
      if (blobUrl) URL.revokeObjectURL(blobUrl);
      // Text files are shown as UTF-8 text; everything else in the browser's own viewer
      const blob = /\.(txt|md|csv)$/i.test(f.name) ? new Blob([f], { type: 'text/plain;charset=utf-8' }) : f;
      blobUrl = URL.createObjectURL(blob);
      open([{ url: blobUrl, name: f.name, local: true }], 0);
    },
    esc,
  };
})();
/* ---------------------------------------------------------------------
   Course planner: filter chips, open all weeks, tick to-dos without reloading
   --------------------------------------------------------------------- */
(function () {
  'use strict';
  const root = document.querySelector('[data-planner]');
  if (!root) return;
  const chips = [...document.querySelectorAll('[data-pl-filter]')];
  const weeks = [...root.querySelectorAll('.pl-week')];
  const apply = (f) => {
    chips.forEach((c) => { const on = c.dataset.plFilter === f; c.classList.toggle('active', on); c.setAttribute('aria-pressed', String(on)); });
    weeks.forEach((w) => {
      let shown = 0;
      w.querySelectorAll('.pl-card').forEach((card) => {
        const ok = f === 'all' || (f === 'attention' ? card.dataset.attn === '1' : card.dataset.type === f);
        card.hidden = !ok;
        if (ok) shown++;
      });
      const none = w.querySelector('.pl-none');
      if (none) none.hidden = f === 'all' || shown > 0;
      // While filtering, hide weeks with nothing to show and open the ones that do
      w.hidden = f !== 'all' && shown === 0;
      if (f !== 'all' && shown) w.open = true;
    });
    try { sessionStorage.setItem('pl-filter', f); } catch (e) {}
  };
  chips.forEach((c) => c.addEventListener('click', () => apply(c.dataset.plFilter)));
  try { const saved = sessionStorage.getItem('pl-filter'); if (saved && chips.some((c) => c.dataset.plFilter === saved)) apply(saved); } catch (e) {}

  const expand = document.querySelector('[data-pl-expand]');
  expand?.addEventListener('click', () => {
    const open = !weeks.every((w) => w.open);
    weeks.forEach((w) => { w.open = open; });
    expand.textContent = open ? 'Fold all weeks' : 'Open all weeks';
  });
  document.querySelector('[data-pl-jump]')?.addEventListener('click', (e) => {
    const target = document.querySelector(e.currentTarget.getAttribute('href'));
    if (target) { target.open = true; }
  });

  // To-do tick: PATCH in the background, fall back to a normal form post
  root.addEventListener('submit', async (e) => {
    const form = e.target.closest('[data-pl-tick]');
    if (!form || !window.fetch) return;
    e.preventDefault();
    const card = form.closest('.pl-card');
    const btn = form.querySelector('.pl-tick');
    try {
      const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
      if (!res.ok) throw new Error(res.status);
      const { done } = await res.json();
      card.classList.toggle('is-done', done);
      btn.setAttribute('aria-checked', String(done));
      const state = card.querySelector('.pl-state');
      if (state) { state.textContent = done ? 'Done' : 'Not started'; state.style.setProperty('--sc', done ? '#22A06B' : '#9AA3B2'); }
      card.dataset.attn = '0';
    } catch (err) { form.submit(); }
  });
})();

// Drag-and-drop file uploads: files can be added in several goes and removed before saving
document.querySelectorAll('[data-dropzone]').forEach((zone) => {
  const input = zone.querySelector('input[type=file]');
  const list = zone.parentElement.querySelector('.dz-list');
  const maxBytes = Number(zone.dataset.maxKb || 20480) * 1024;
  const maxFiles = Number(zone.dataset.maxFiles || 20);
  let files = [];
  const isVideo = (f) => (f.type || '').startsWith('video/') || /\.(mp4|m4v|mov|qt|webm|avi|mkv|wmv|flv|mpe?g|3gp)$/i.test(f.name);
  const fmt = (b) => b < 1048576 ? Math.max(1, Math.round(b / 1024)) + ' KB' : (b / 1048576).toFixed(1) + ' MB';
  const esc = (s) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  function sync() {
    const dt = new DataTransfer();
    files.filter((f) => f.size <= maxBytes && !isVideo(f)).slice(0, maxFiles).forEach((f) => dt.items.add(f));
    input.files = dt.files;
    list.innerHTML = files.map((f, i) => {
      const video = isVideo(f);
      const big = video || f.size > maxBytes;
      const ext = (f.name.split('.').pop() || '').slice(0, 4).toUpperCase();
      const peek = !big && window.lbPreview && window.lbPreview.local(f) ? '<button type="button" class="btn btn-sm btn-ghost dz-peek" data-i="' + i + '" aria-label="Preview ' + esc(f.name) + '">Preview</button>' : '';
      return '<li class="' + (big ? 'too-big' : '') + '"><span class="file-ico sm">' + esc(ext) + '</span><span class="grow">' + esc(f.name) + ' <span class="muted small">' + fmt(f.size) + (video ? ' · videos are added as a link (YouTube, Vimeo, Google Drive), not uploaded' : (big ? ' · too large, will not upload' : '')) + '</span></span>' + peek + '<button type="button" class="dz-x" data-i="' + i + '" aria-label="Remove ' + esc(f.name) + '">×</button></li>';
    }).join('') + (files.length > maxFiles ? '<li class="too-big">Only the first ' + maxFiles + ' files will upload. Save, then add the rest.</li>' : '');
    const total = files.filter((f) => f.size <= maxBytes && !isVideo(f)).reduce((s, f) => s + f.size, 0);
    if (total > 38 * 1048576) list.insertAdjacentHTML('beforeend', '<li class="too-big">These files add up to ' + fmt(total) + '. Save in smaller batches (under about 38 MB at a time).</li>');
  }
  const add = (newFiles) => { files = files.concat([...newFiles].filter((nf) => !files.some((f) => f.name === nf.name && f.size === nf.size))); sync(); };
  if (typeof DataTransfer === 'undefined') return; // very old browsers: the plain file input still works
  input.addEventListener('change', () => { const picked = [...input.files]; add(picked); });
  ['dragenter', 'dragover'].forEach((ev) => zone.addEventListener(ev, (e) => { e.preventDefault(); zone.classList.add('over'); }));
  ['dragleave', 'drop'].forEach((ev) => zone.addEventListener(ev, (e) => { e.preventDefault(); zone.classList.remove('over'); }));
  zone.addEventListener('drop', (e) => add(e.dataTransfer.files));
  list.addEventListener('click', (e) => {
    const p = e.target.closest('.dz-peek');
    if (p) { window.lbPreview.openLocal(files[Number(p.dataset.i)]); return; }
    const b = e.target.closest('.dz-x'); if (b) { files.splice(Number(b.dataset.i), 1); sync(); }
  });
});

// Deadline pickers: keep "min" at the current minute while the page stays open
document.querySelectorAll('input[data-min-now="1"]').forEach((el) => {
  const pad = (n) => String(n).padStart(2, '0');
  const refresh = () => { const d = new Date(); el.min = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); };
  el.addEventListener('focus', refresh);
});

/* ---------------------------------------------------------------------
   Quizzes: player, builder, tabs, results
   --------------------------------------------------------------------- */
(function () {
  'use strict';
  const qs = (s, el = document) => el.querySelector(s);
  const qsa = (s, el = document) => [...el.querySelectorAll(s)];

  // "+ New quiz" toggle
  qsa('[data-toggle-new]').forEach((b) => b.addEventListener('click', () => {
    const form = document.getElementById('new-quiz');
    if (!form) return;
    form.hidden = !form.hidden;
    qsa('[data-toggle-new]').forEach((x) => x.setAttribute('aria-expanded', String(!form.hidden)));
    if (!form.hidden) form.querySelector('input[name=title]')?.focus();
  }));

  // Result filter
  qsa('[data-qr-filter]').forEach((b) => b.addEventListener('click', () => {
    qsa('[data-qr-filter]').forEach((x) => x.classList.toggle('active', x === b));
    const f = b.dataset.qrFilter;
    qsa('.qr-q').forEach((q) => { q.hidden = f === 'ok' ? q.dataset.state !== 'ok' : f === 'wrong' ? q.dataset.state === 'ok' : false; });
  }));

  // Quiz page tabs (Questions / Results / Settings), driven by the URL hash
  const tabs = qs('[data-qz-tabs]');
  if (tabs) {
    const names = qsa('[data-tab]', tabs).map((a) => a.dataset.tab);
    const show = (name, scroll) => {
      if (!names.includes(name)) name = names[0];
      qsa('[data-tab]', tabs).forEach((a) => { a.classList.toggle('active', a.dataset.tab === name); a.setAttribute('aria-current', a.dataset.tab === name ? 'page' : 'false'); });
      qsa('[data-panel]').forEach((p) => p.classList.toggle('active', p.dataset.panel === name));
      if (scroll) tabs.scrollIntoView({ block: 'nearest' });
    };
    const fromHash = () => {
      const h = location.hash.slice(1);
      if (/^q\d+$/.test(h)) { show('questions'); document.getElementById(h)?.scrollIntoView({ block: 'center' }); return; }
      show(h);
    };
    tabs.addEventListener('click', (e) => {
      const a = e.target.closest('[data-tab]');
      if (!a) return;
      e.preventDefault();
      history.replaceState(null, '', '#' + a.dataset.tab);
      show(a.dataset.tab);
    });
    window.addEventListener('hashchange', fromHash);
    fromHash();
  }

  // Question builder: type switching, add/remove choices
  qsa('[data-builder]').forEach((form) => {
    const parts = qsa('.qb-part', form);
    const setType = () => {
      const type = qs('input[name=type]:checked', form)?.value || 'multiple_choice';
      parts.forEach((p) => {
        const on = p.dataset.for === type;
        p.classList.add('qb-ready');
        p.classList.toggle('active', on);
        qsa('input, textarea, select', p).forEach((i) => { i.disabled = !on; });
      });
    };
    form.addEventListener('change', (e) => { if (e.target.name === 'type') setType(); });
    setType();
    const box = qs('[data-choices]', form);
    if (!box) return;
    const renumber = () => qsa('.qb-choice', box).forEach((row, j) => {
      row.className = 'qb-choice c' + (j % 6);
      const L = String.fromCharCode(65 + j);
      qs('.qb-letter', row).textContent = L;
      qs('input[type=radio]', row).value = j;
      const t = qs('input[type=text]', row);
      t.placeholder = 'Choice ' + L; t.setAttribute('aria-label', 'Choice ' + L);
      qs('[data-remove-choice]', row).hidden = qsa('.qb-choice', box).length <= 2;
    });
    qs('[data-add-choice]', form)?.addEventListener('click', () => {
      if (qsa('.qb-choice', box).length >= 6) return;
      const row = qs('.qb-choice', box).cloneNode(true);
      qs('input[type=text]', row).value = '';
      qs('input[type=radio]', row).checked = false;
      box.appendChild(row);
      renumber();
      qs('input[type=text]', row).focus();
      qs('[data-add-choice]', form).hidden = qsa('.qb-choice', box).length >= 6;
    });
    box.addEventListener('click', (e) => {
      const x = e.target.closest('[data-remove-choice]');
      if (!x || qsa('.qb-choice', box).length <= 2) return;
      const row = x.closest('.qb-choice');
      const wasCorrect = qs('input[type=radio]', row).checked;
      row.remove();
      renumber();
      if (wasCorrect) qs('input[type=radio]', box).checked = true;
      qs('[data-add-choice]', form).hidden = false;
    });
    // Enter in a choice adds the next one instead of submitting
    box.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter' || e.target.type !== 'text') return;
      e.preventDefault();
      const rows = qsa('.qb-choice', box);
      const i = rows.indexOf(e.target.closest('.qb-choice'));
      if (i < rows.length - 1) qs('input[type=text]', rows[i + 1]).focus(); else qs('[data-add-choice]', form)?.click();
    });
    form.addEventListener('submit', (e) => {
      if (qs('input[name=type]:checked', form)?.value !== 'multiple_choice') return;
      const filled = qsa('input[name="choices[]"]', box).filter((i) => i.value.trim());
      const picked = qs('input[name=correct]:checked', box);
      if (filled.length < 2) { e.preventDefault(); e.stopImmediatePropagation(); alert('Give at least two choices.'); return; }
      if (!picked || !qsa('input[name="choices[]"]', box)[Number(picked.value)]?.value.trim()) { e.preventDefault(); e.stopImmediatePropagation(); alert('Click the circle next to the correct choice.'); }
    }, true);
    renumber();
  });

  // Player
  const player = qs('[data-quiz-player]');
  if (!player) return;
  const form = qs('#quiz-form', player);
  const qsEls = qsa('.qp-q', player);
  const review = qs('[data-review]', player);
  const map = qs('#qp-map', player);
  const mapBtns = qsa('[data-goto]', map);
  const prevBtn = qs('[data-prev]', player), nextBtn = qs('[data-next]', player);
  const saved = qs('[data-saved]', player);
  const instant = player.dataset.instant === '1', preview = player.dataset.preview === '1';
  const saveUrl = player.dataset.saveUrl;
  const store = player.dataset.key;
  let flags = [];
  try { flags = JSON.parse(localStorage.getItem(store) || '[]'); } catch (e) { flags = []; }
  let cur = 0;
  const total = qsEls.length;
  const norm = (s) => String(s || '').trim().toLowerCase().replace(/\s+/g, ' ');

  const valueOf = (q) => {
    const r = qs('input[type=radio]:checked', q);
    if (r) return r.value;
    const t = qs('input[type=text]', q);
    return t ? t.value.trim() : '';
  };
  const answered = (q) => valueOf(q) !== '';

  function paint() {
    let n = 0;
    qsEls.forEach((q, i) => {
      const a = answered(q);
      if (a) n++;
      const b = mapBtns[i];
      b.classList.toggle('answered', a && !q.dataset.locked);
      b.classList.toggle('right', q.dataset.locked === '1' && q.dataset.correct === '1');
      b.classList.toggle('wrong', q.dataset.locked === '1' && q.dataset.correct === '0');
      b.classList.toggle('flagged', flags.includes(q.dataset.q));
      b.classList.toggle('current', i === cur);
      const f = qs('[data-flag]', q);
      f.setAttribute('aria-pressed', String(flags.includes(q.dataset.q)));
      qs('span', f).textContent = flags.includes(q.dataset.q) ? 'Flagged' : 'Flag';
    });
    mapBtns[total]?.classList.toggle('current', cur === total);
    qs('[data-answered-count]', player).textContent = n;
    qs('[data-progress]', player).style.width = (total ? (cur === total ? 100 : (cur / total) * 100) : 0) + '%';
    const missing = qsEls.filter((q) => !answered(q)).map((q) => Number(q.dataset.index));
    const flagged = qsEls.filter((q) => flags.includes(q.dataset.q)).map((q) => Number(q.dataset.index));
    const chips = (list) => list.map((i) => '<button type="button" data-goto="' + i + '">' + (i + 1) + '</button>').join('');
    qs('[data-unanswered]', review).innerHTML = chips(missing);
    qs('[data-flagged]', review).innerHTML = chips(flagged);
    qs('[data-unanswered-box]', review).hidden = !missing.length;
    qs('[data-flagged-box]', review).hidden = !flagged.length;
    qs('[data-review-summary]', review).textContent = missing.length
      ? 'You answered ' + n + ' of ' + total + '. Unanswered questions score zero.'
      : 'All ' + total + ' questions answered.' + (flagged.length ? ' You flagged some to double-check.' : ' Nice work.');
    form.dataset.confirm = missing.length ? missing.length + ' question' + (missing.length > 1 ? 's are' : ' is') + ' unanswered. Submit anyway?' : '';
  }

  function go(i, focus = true) {
    const back = i < cur;
    cur = Math.max(0, Math.min(total, i));
    qsEls.forEach((q, j) => { q.classList.toggle('active', j === cur); q.classList.toggle('back', back); });
    review.classList.toggle('active', cur === total);
    review.classList.toggle('back', back);
    prevBtn.disabled = cur === 0;
    nextBtn.hidden = cur === total;
    nextBtn.textContent = cur === total - 1 ? 'Review →' : 'Next →';
    paint();
    if (focus) {
      const el = cur === total ? qs('h2', review) : qs('.qp-prompt', qsEls[cur]);
      el?.setAttribute('tabindex', '-1');
      el?.focus({ preventScroll: true });
      if (player.getBoundingClientRect().top < 0) player.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  // Autosave
  let pending = 0;
  const timers = {};
  function setSaved(text, cls) { saved.textContent = text; saved.className = 'qp-saved ' + (cls || ''); }
  function save(q) {
    if (preview || !saveUrl) return Promise.resolve({});
    pending++;
    setSaved('Saving…');
    return window.lbSend(saveUrl, 'PATCH', { question_id: Number(q.dataset.q), answer: valueOf(q) })
      .then((r) => { pending--; if (!pending) setSaved('Saved', 'ok'); return r; })
      .catch((err) => {
        pending--;
        if (/closed/i.test(err.message)) { setSaved('Time is up. Submitting…', 'err'); form.dataset.confirm = ''; form.submit(); throw err; }
        setSaved('Not saved: check your connection. Your answers are still sent when you submit.', 'err');
        throw err;
      });
  }
  function queueSave(q, delay) {
    clearTimeout(timers[q.dataset.q]);
    return new Promise((res, rej) => { timers[q.dataset.q] = setTimeout(() => save(q).then(res, rej), delay); });
  }

  // Feedback (practice mode and preview)
  function lock(q, correct, given, answerLabel, points) {
    q.dataset.locked = '1';
    q.dataset.correct = correct ? '1' : '0';
    q.classList.add('locked');
    const key = q.dataset.type === 'short_answer' ? null : answerLabel;
    qsa('.qp-opt', q).forEach((o) => {
      const v = qs('input', o).value;
      o.classList.toggle('is-right', v === key);
      o.classList.toggle('is-wrong', !correct && v === given);
    });
    if (q.dataset.type === 'short_answer') {
      const t = qs('input[type=text]', q);
      t.readOnly = true;
      const c = qs('[data-check]', q); if (c) c.hidden = true;
    }
    const fb = qs('.qp-feedback', q);
    fb.className = 'qp-feedback ' + (correct ? 'ok' : 'bad');
    fb.textContent = correct ? '✓ Correct' + (points ? ', +' + points + ' ' + (points > 1 ? 'points' : 'point') : '') + '!' : '✕ Not quite. Correct answer: ' + answerLabel;
    paint();
  }
  function check(q) {
    if (q.dataset.locked === '1' || !answered(q)) return;
    if (preview) {
      const key = q.dataset.keyAnswer || '';
      const v = valueOf(q);
      const ok = q.dataset.type === 'short_answer' ? key.split('|').map(norm).includes(norm(v)) : v === key;
      lock(q, ok, v, q.dataset.type === 'short_answer' ? key.split('|').map((s) => s.trim()).join(' / ') : key, 0);
      return;
    }
    clearTimeout(timers[q.dataset.q]);
    save(q).then((r) => { if (r.locked) lock(q, r.correct, r.given, r.answer, r.correct ? r.points : 0); }).catch(() => {});
  }

  // Restore practice-mode feedback after a reload
  qsEls.forEach((q) => {
    if (q.dataset.locked === '1') {
      const v = valueOf(q);
      lock(q, q.dataset.correct === '1', v, q.dataset.answer, 0);
      qs('.qp-feedback', q).textContent = q.dataset.correct === '1' ? '✓ Correct!' : '✕ Not quite. Correct answer: ' + q.dataset.answer;
    }
  });

  form.addEventListener('change', (e) => {
    const q = e.target.closest('.qp-q');
    if (!q || q.dataset.locked === '1') return;
    if (e.target.type === 'radio') {
      paint();
      if (instant || preview) check(q); else queueSave(q, 150).catch(() => {});
    }
  });
  form.addEventListener('input', (e) => {
    const q = e.target.closest('.qp-q');
    if (!q || e.target.type !== 'text') return;
    paint();
    if (!instant && !preview) queueSave(q, 700).catch(() => {});
  });
  form.addEventListener('click', (e) => {
    const f = e.target.closest('[data-flag]');
    if (f) {
      const id = f.closest('.qp-q').dataset.q;
      flags = flags.includes(id) ? flags.filter((x) => x !== id) : flags.concat(id);
      try { localStorage.setItem(store, JSON.stringify(flags)); } catch (err) { /* private mode */ }
      paint();
    }
    const c = e.target.closest('[data-check]');
    if (c) check(c.closest('.qp-q'));
  });
  player.addEventListener('click', (e) => {
    const g = e.target.closest('[data-goto]');
    if (!g) return;
    go(g.dataset.goto === 'review' ? total : Number(g.dataset.goto));
    if (!map.hidden && g.closest('#qp-map')) { map.hidden = true; qs('[data-map-toggle]', player).setAttribute('aria-expanded', 'false'); }
  });
  qs('[data-map-toggle]', player).addEventListener('click', (e) => {
    map.hidden = !map.hidden;
    e.currentTarget.setAttribute('aria-expanded', String(!map.hidden));
  });
  prevBtn.addEventListener('click', () => go(cur - 1));
  nextBtn.addEventListener('click', () => go(cur + 1));

  // Make sure typed answers are saved before leaving or submitting
  form.addEventListener('submit', () => { try { localStorage.removeItem(store); } catch (e) { /* ignore */ } });
  qs('[data-exit]', player)?.addEventListener('click', (e) => {
    const typing = qsEls.filter((q) => timers[q.dataset.q]);
    if (!typing.length || preview) return;
    e.preventDefault();
    Promise.allSettled(typing.map((q) => { clearTimeout(timers[q.dataset.q]); return save(q); })).then(() => { location.href = e.target.closest('a').href; });
  });

  // Keyboard
  document.addEventListener('keydown', (e) => {
    if (e.ctrlKey || e.metaKey || e.altKey || document.querySelector('dialog[open]')) return;
    const inText = e.target.matches('input[type=text], textarea');
    if (inText) {
      if (e.key === 'Enter') { e.preventDefault(); const q = e.target.closest('.qp-q'); if ((instant || preview) && q && q.dataset.locked !== '1' && answered(q)) check(q); else go(cur + 1); }
      return;
    }
    if (e.key === 'ArrowRight') { e.preventDefault(); go(cur + 1); return; }
    if (e.key === 'ArrowLeft') { e.preventDefault(); go(cur - 1); return; }
    const q = qsEls[cur];
    if (!q) return;
    if (e.key === 'Enter' && !e.target.closest('button, a')) { e.preventDefault(); go(cur + 1); return; }
    const k = e.key.toUpperCase();
    let idx = -1;
    if (/^[1-6]$/.test(k)) idx = Number(k) - 1; else if (/^[A-F]$/.test(k)) idx = k.charCodeAt(0) - 65;
    if (idx < 0) return;
    if (q.dataset.type === 'true_false' && /^[TF]$/.test(k)) idx = k === 'T' ? 0 : 1;
    const opt = qsa('.qp-opt input', q)[idx];
    if (opt && q.dataset.locked !== '1') { e.preventDefault(); opt.checked = true; opt.dispatchEvent(new Event('change', { bubbles: true })); opt.focus(); }
  });

  // Timer ring
  const timer = qs('.qp-timer', player);
  if (timer) {
    const start = new Date(timer.dataset.started).getTime(), end = new Date(timer.dataset.deadline).getTime();
    const ring = qs('.qp-ring', timer);
    const tick = () => { const left = Math.max(0, end - Date.now()); ring.style.strokeDashoffset = String(100 - (left / Math.max(1, end - start)) * 100); };
    tick();
    setInterval(tick, 1000);
  }

  // Start at the first unanswered question
  const first = qsEls.findIndex((q) => !answered(q));
  go(first < 0 ? total : first, false);
  setSaved(preview ? '' : (qsEls.some(answered) ? 'Answers saved' : ''), qsEls.some(answered) ? 'ok' : '');
})();

/* ---------------------------------------------------------------------
   Attendance: QR check-in projector, class list, student scanner
   --------------------------------------------------------------------- */
(function () {
  'use strict';
  const qs = (s, el = document) => el.querySelector(s);
  const qsa = (s, el = document) => [...el.querySelectorAll(s)];
  const STATUSES = ['present', 'late', 'absent', 'excused'];

  // "Take attendance": show the QR options only for QR check-in
  const start = qs('[data-att-start]');
  if (start) {
    const sync = () => start.classList.toggle('is-qr', qs('input[name=mode]:checked', start)?.value === 'qr');
    start.addEventListener('change', sync);
    sync();
  }

  // Students table: everyone / below the threshold
  qsa('[data-att-filter]').forEach((b) => b.addEventListener('click', () => {
    qsa('[data-att-filter]').forEach((x) => x.classList.toggle('active', x === b));
    qsa('tr[data-risk]').forEach((tr) => { tr.hidden = b.dataset.attFilter === 'risk' && tr.dataset.risk !== '1'; });
  }));

  // Class list on a meeting page
  const roster = qs('[data-roster]');
  let filter = 'all';
  const rows = roster ? qsa('.att-row', roster) : [];
  const statusOf = (row) => qs('input[type=radio]:checked', row)?.value || 'none';
  function tally() {
    const c = { present: 0, late: 0, absent: 0, excused: 0, none: 0 };
    rows.forEach((r) => { const s = statusOf(r); r.dataset.status = s; c[s]++; });
    Object.entries(c).forEach(([k, n]) => { const el = qs('[data-count="' + k + '"]', roster); if (el) el.textContent = n; });
    applyFilter();
  }
  function applyFilter() {
    const q = (qs('[data-roster-search]', roster)?.value || '').trim().toLowerCase();
    rows.forEach((r) => { r.hidden = (filter !== 'all' && r.dataset.status !== filter) || (q && !r.dataset.name.includes(q)); });
  }
  if (roster) {
    let dirty = false;
    const markDirty = (row) => { row.dataset.dirty = '1'; dirty = true; qs('[data-dirty-note]', roster).textContent = 'Unsaved changes'; };
    roster.addEventListener('change', (e) => { const row = e.target.closest('.att-row'); if (row) { markDirty(row); tally(); } });
    roster.addEventListener('input', (e) => { if (e.target.matches('[data-roster-search]')) applyFilter(); else if (e.target.closest('.att-row')) markDirty(e.target.closest('.att-row')); });
    qsa('[data-filter]', roster).forEach((b) => b.addEventListener('click', () => {
      filter = b.dataset.filter;
      qsa('[data-filter]', roster).forEach((x) => x.classList.toggle('active', x === b));
      applyFilter();
    }));
    qsa('[data-mark-rest]', roster).forEach((b) => b.addEventListener('click', () => {
      rows.filter((r) => statusOf(r) === 'none').forEach((r) => { const i = qs('input[value="' + b.dataset.markRest + '"]', r); if (i) { i.checked = true; markDirty(r); } });
      tally();
    }));
    roster.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    // Keyboard: P / L / A / E marks the student whose row has focus
    roster.addEventListener('keydown', (e) => {
      if (e.target.matches('input[type=text], input[type=search]') || e.ctrlKey || e.metaKey || e.altKey) return;
      const row = e.target.closest('.att-row');
      const k = { p: 'present', l: 'late', a: 'absent', e: 'excused' }[e.key.toLowerCase()];
      if (!row || !k) return;
      e.preventDefault();
      const i = qs('input[value="' + k + '"]', row);
      i.checked = true; i.focus(); markDirty(row); tally();
    });
  }

  // Live check-in panel
  const live = qs('[data-att-live]');
  if (live) {
    const qr = qs('[data-qr]', live), codeEl = qs('[data-code]', live), bar = qs('[data-window-bar]', live), leftEl = qs('[data-window-left]', live);
    const closesEl = qs('[data-closes-left]', live), ring = qs('[data-ring]', live), recentEl = qs('[data-recent]', live);
    let windowLeft = Number(bar.style.getPropertyValue('--left')) || 30;
    let closesLeft = Number(closesEl.dataset.seconds) || 0;
    let code = codeEl.textContent.replace(/\s/g, '');
    let lastIn = Number(qs('[data-in]', live).textContent);
    let busy = false;
    const fmt = (s) => { const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60; return (h ? h + ':' + String(m).padStart(2, '0') : String(m).padStart(2, '0')) + ':' + String(x).padStart(2, '0'); };
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function render(d) {
      if (!d.open) { location.reload(); return; }
      if (d.code !== code) {
        code = d.code;
        qr.innerHTML = d.svg;
        qr.classList.remove('swap'); void qr.offsetWidth; qr.classList.add('swap');
        codeEl.innerHTML = esc(code.slice(0, 3)) + '<span></span>' + esc(code.slice(3));
      }
      windowLeft = d.windowLeft; closesLeft = d.closesLeft;
      bar.style.setProperty('--win', d.window);
      qs('[data-in]', live).textContent = d.in;
      qs('[data-total]', live).textContent = d.total;
      qs('[data-c-present]', live).textContent = d.counts.present;
      qs('[data-c-late]', live).textContent = d.counts.late;
      ring.style.setProperty('--p', d.total ? Math.round((d.in / d.total) * 100) : 0);
      if (d.in > lastIn) { ring.classList.remove('bump'); void ring.offsetWidth; ring.classList.add('bump'); }
      const seen = new Set(qsa('li', recentEl).map((li) => li.dataset.key));
      recentEl.innerHTML = d.recent.map((r) => {
        const key = r.name + r.time;
        return '<li class="s-' + esc(r.status) + (seen.has(key) ? '' : ' new') + '" data-key="' + esc(key) + '">' + esc(r.name) + ' <small>' + esc(r.time) + '</small></li>';
      }).join('');
      lastIn = d.in;
      // Update the class list for students who checked in, unless the instructor is editing that row
      if (roster) {
        let changed = false;
        Object.entries(d.records).forEach(([uid, rec]) => {
          const row = qs('.att-row[data-uid="' + uid + '"]', roster);
          if (!row || row.dataset.dirty) return;
          const input = qs('input[value="' + rec.status + '"]', row);
          if (input && !input.checked) {
            input.checked = true; changed = true;
            row.classList.remove('flash-in'); void row.offsetWidth; row.classList.add('flash-in');
            if (rec.time) qs('[data-meta]', row).textContent = rec.time + ' · ' + (rec.method === 'qr' ? 'QR scan' : rec.method === 'code' ? 'Code' : 'Checked in');
          }
        });
        if (changed) tally();
      }
    }
    function poll() {
      if (busy || document.hidden) return;
      busy = true;
      fetch(live.dataset.url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' })
        .then((r) => (r.ok ? r.json() : Promise.reject(r)))
        .then(render).catch(() => {}).finally(() => { busy = false; });
    }
    setInterval(() => {
      windowLeft = Math.max(0, windowLeft - 1);
      closesLeft = Math.max(0, closesLeft - 1);
      bar.style.setProperty('--left', windowLeft);
      leftEl.textContent = windowLeft;
      closesEl.textContent = fmt(closesLeft);
      if (windowLeft === 0) poll();
      if (closesLeft === 0) setTimeout(() => location.reload(), 1500);
    }, 1000);
    setInterval(poll, 3000);
    document.addEventListener('visibilitychange', poll);

    // Projector mode, and keep the screen awake while it shows
    const fsBtn = qs('[data-fullscreen]', live);
    if (!live.requestFullscreen) fsBtn.hidden = true;
    fsBtn.addEventListener('click', () => (document.fullscreenElement ? document.exitFullscreen() : live.requestFullscreen()).catch(() => {}));
    document.addEventListener('fullscreenchange', () => { fsBtn.lastChild.textContent = document.fullscreenElement ? ' Exit full screen' : ' Full screen'; });
    let lock = null;
    const wake = () => navigator.wakeLock?.request('screen').then((l) => { lock = l; }).catch(() => {});
    wake();
    document.addEventListener('visibilitychange', () => { if (!document.hidden && (!lock || lock.released)) wake(); });
  }

  // Student: type the code (uppercase, no spaces) or scan with the in-app camera
  qsa('.att-code-form input[name=code]').forEach((i) => i.addEventListener('input', () => { i.value = i.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 6); }));
  const dlg = qs('[data-scanner]');
  if (dlg && 'BarcodeDetector' in window && navigator.mediaDevices?.getUserMedia) {
    const video = qs('video', dlg), note = qs('p', dlg);
    let stream = null, timer = null;
    const stop = () => { clearInterval(timer); stream?.getTracks().forEach((t) => t.stop()); stream = null; if (dlg.open) dlg.close(); };
    qs('[data-scanner-close]', dlg).addEventListener('click', stop);
    dlg.addEventListener('close', stop);
    qsa('[data-qr-scan]').forEach((b) => {
      b.hidden = false;
      b.addEventListener('click', async () => {
        const detector = new BarcodeDetector({ formats: ['qr_code'] });
        try { stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }); } catch (e) { alert('The camera could not be opened. Type the code instead.'); return; }
        video.srcObject = stream; await video.play();
        note.textContent = 'Point at the QR code on the screen';
        dlg.showModal();
        timer = setInterval(async () => {
          const found = (await detector.detect(video).catch(() => []))[0]?.rawValue;
          if (!found) return;
          let url = null;
          try { url = new URL(found); } catch (e) { /* not a link */ }
          if (url && url.origin === location.origin && /^\/a\/\d+\/[a-f0-9]{12}$/.test(url.pathname)) { stop(); location.href = url.href; }
          else note.textContent = 'That is not a LearnBoard check-in code.';
        }, 300);
      });
    });
  }
})();

/* ---------------------------------------------------------------------
   Landing page: sticky nav, count-up numbers, role tabs, reveal on scroll
   --------------------------------------------------------------------- */
(function () {
  'use strict';
  if (!document.body.classList.contains('lp')) return;
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

  const nav = document.querySelector('[data-lp-nav]');
  const onScroll = () => nav.classList.toggle('scrolled', window.scrollY > 24);
  onScroll();
  window.addEventListener('scroll', onScroll, { passive: true });

  // Count up the school totals when they come into view
  const counters = [...document.querySelectorAll('[data-count]')];
  const fmt = new Intl.NumberFormat();
  const run = (el) => {
    const end = Number(el.dataset.count) || 0;
    if (reduce || end < 5) { el.textContent = fmt.format(end); return; }
    const t0 = performance.now(), dur = 1200;
    const step = (t) => { const p = Math.min(1, (t - t0) / dur); el.textContent = fmt.format(Math.round(end * (1 - Math.pow(1 - p, 3)))); if (p < 1) requestAnimationFrame(step); };
    requestAnimationFrame(step);
    setTimeout(() => { el.textContent = fmt.format(end); }, dur + 150); // background tabs pause animation frames
  };

  // Reveal sections as they scroll in
  if ('IntersectionObserver' in window) {
    const io = new IntersectionObserver((entries) => entries.forEach((e) => {
      if (!e.isIntersecting) return;
      e.target.classList.add('in');
      if (e.target.matches('[data-count]')) run(e.target);
      io.unobserve(e.target);
    }), { threshold: 0.15 });
    document.querySelectorAll('.lp-reveal').forEach((el) => io.observe(el));
    counters.forEach((el) => io.observe(el)); // server-rendered totals stay if the count-up never runs
  } else {
    document.querySelectorAll('.lp-reveal').forEach((el) => el.classList.add('in'));
  }

  // Role tabs (arrow keys move between them)
  const tabs = [...document.querySelectorAll('[data-lp-tabs] [role=tab]')];
  const select = (tab, focus) => {
    tabs.forEach((t) => {
      const on = t === tab;
      t.classList.toggle('active', on);
      t.setAttribute('aria-selected', String(on));
      t.tabIndex = on ? 0 : -1;
      const panel = document.getElementById(t.getAttribute('aria-controls'));
      if (on) { panel.removeAttribute('data-hidden'); panel.classList.add('in'); panel.classList.remove('swap'); void panel.offsetWidth; panel.classList.add('swap'); } else panel.setAttribute('data-hidden', '');
    });
    if (focus) tab.focus();
  };
  tabs.forEach((t, i) => {
    t.tabIndex = i ? -1 : 0;
    t.addEventListener('click', () => select(t));
    t.addEventListener('keydown', (e) => {
      const d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
      if (d) { e.preventDefault(); select(tabs[(i + d + tabs.length) % tabs.length], true); }
    });
  });

  // Gentle tilt of the preview window following the pointer
  const stage = document.querySelector('[data-lp-stage]');
  const win = stage?.querySelector('.lp-window');
  if (stage && win && !reduce && matchMedia('(pointer: fine)').matches) {
    stage.addEventListener('pointermove', (e) => {
      const r = stage.getBoundingClientRect();
      const x = (e.clientX - r.left) / r.width - 0.5, y = (e.clientY - r.top) / r.height - 0.5;
      win.style.transform = 'rotateY(' + (-8 + x * 10) + 'deg) rotateX(' + (4 - y * 8) + 'deg)';
    });
    stage.addEventListener('pointerleave', () => { win.style.transform = ''; });
  }
})();

/* ==========================================================================
   Calendar: pick a day for the side panel, type and course filters (remembered),
   arrow-key navigation, [ ] for months, T for today, month picker
   ========================================================================== */
(function () {
  const filters = document.querySelector('.cal-filters');
  if (!filters) return;
  const KEY = 'lb-cal-filter';
  const grid = document.querySelector('[data-cal-grid]');
  const panel = document.querySelector('[data-cal-panel]');
  const agenda = document.querySelector('[data-cal-agenda]');
  const courseSel = document.querySelector('[data-cal-course]');
  let state = { off: [], course: '' };
  try { state = Object.assign(state, JSON.parse(localStorage.getItem(KEY) || '{}')); } catch (e) {}

  const shown = (el) => !state.off.includes(el.dataset.type) && (!state.course || el.dataset.course === state.course);

  function apply() {
    filters.querySelectorAll('[data-cal-type]').forEach((b) => b.setAttribute('aria-pressed', state.off.includes(b.dataset.calType) ? 'false' : 'true'));
    if (courseSel) courseSel.value = [...courseSel.options].some((o) => o.value === state.course) ? state.course : '';
    if (courseSel && courseSel.value !== state.course) state.course = '';
    // Month grid: up to 3 visible per day, then "+N more"
    document.querySelectorAll('.cal-day').forEach((day) => {
      let n = 0;
      day.querySelectorAll('.cal-ev').forEach((ev) => { const ok = shown(ev); ev.hidden = !ok || n >= 3; if (ok) n++; });
      const more = day.querySelector('.cal-more');
      if (more) { more.hidden = n <= 3; more.textContent = '+' + (n - 3) + ' more'; }
      day.querySelectorAll('.cal-dots i').forEach((d) => { d.hidden = !shown(d); });
    });
    // Lists: the side panel, coming up, agenda
    document.querySelectorAll('.cal-item').forEach((it) => { it.hidden = !shown(it); });
    document.querySelectorAll('.cal-daylist').forEach((dl) => {
      const items = dl.querySelectorAll('.cal-item');
      const hiddenCount = [...items].filter((i) => i.hidden).length;
      const note = dl.querySelector('.cal-filtered');
      if (note) note.hidden = hiddenCount === 0;
    });
    if (agenda) {
      let any = false;
      agenda.querySelectorAll('.ag-day').forEach((d) => { const vis = [...d.querySelectorAll('.cal-item')].some((i) => !i.hidden); d.hidden = !vis; any = any || vis; });
      const none = agenda.querySelector('[data-cal-none]');
      if (none) none.hidden = any || !agenda.querySelector('.ag-day');
    }
    try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
  }
  filters.addEventListener('click', (e) => {
    const b = e.target.closest('[data-cal-type]');
    if (!b) return;
    const t = b.dataset.calType;
    state.off = state.off.includes(t) ? state.off.filter((x) => x !== t) : state.off.concat(t);
    apply();
  });
  courseSel?.addEventListener('change', () => { state.course = courseSel.value; apply(); });
  apply();

  // Month picker: go as soon as a month is chosen
  const jump = document.querySelector('[data-cal-jump]');
  jump?.querySelector('input[type=month]')?.addEventListener('change', (e) => { if (/^\d{4}-\d{2}$/.test(e.target.value)) jump.submit(); });

  if (grid && panel) {
    const nums = [...grid.querySelectorAll('.cal-dnum')];
    function select(date, focus) {
      const cell = grid.querySelector('.cal-day[data-date="' + date + '"]');
      if (!cell || cell.classList.contains('other')) return false;
      grid.querySelectorAll('.cal-day.selected').forEach((c) => { c.classList.remove('selected'); c.removeAttribute('aria-selected'); });
      cell.classList.add('selected'); cell.setAttribute('aria-selected', 'true');
      nums.forEach((n) => n.tabIndex = -1);
      const num = cell.querySelector('.cal-dnum'); num.tabIndex = 0; if (focus) num.focus();
      let found = false;
      panel.querySelectorAll('.cal-daylist').forEach((dl) => { const me = dl.dataset.day === date; dl.hidden = !me; found = found || me; });
      if (!found) {
        const empty = panel.querySelector('.cal-empty-day');
        const d = new Date(date + 'T00:00:00');
        const today = new Date(); today.setHours(0, 0, 0, 0);
        empty.querySelector('[data-empty-kicker]').textContent = d.getTime() === today.getTime() ? 'Today' : d.toLocaleDateString(undefined, { weekday: 'long' });
        empty.querySelector('[data-empty-title]').textContent = d.toLocaleDateString(undefined, { month: 'long', day: 'numeric' });
        empty.hidden = false;
      }
      const url = new URL(location.href); url.searchParams.set('day', date); history.replaceState(null, '', url);
      if (window.matchMedia('(max-width: 1180px)').matches && !focus) panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      return true;
    }
    grid.addEventListener('click', (e) => {
      if (e.target.closest('.cal-ev')) return; // open the event itself
      const link = e.target.closest('[data-cal-day]');
      const cell = e.target.closest('.cal-day');
      const date = link ? link.dataset.calDay : cell?.dataset.date;
      if (date && select(date, false)) e.preventDefault();
    });
    grid.addEventListener('keydown', (e) => {
      const num = e.target.closest('.cal-dnum');
      if (!num) return;
      const i = nums.indexOf(num);
      const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
      if (step !== undefined) {
        const target = nums[i + step];
        e.preventDefault();
        if (!target) { const a = document.querySelector(step < 0 ? '[data-cal-prev]' : '[data-cal-next]'); if (a) location.href = a.href; return; }
        if (target.closest('.cal-day').classList.contains('other')) { location.href = target.href; return; }
        select(target.dataset.calDay, true);
      } else if (e.key === 'Home' || e.key === 'End') {
        e.preventDefault();
        const row = [...num.closest('.cal-row').querySelectorAll('.cal-day:not(.other) .cal-dnum')];
        const t = e.key === 'Home' ? row[0] : row[row.length - 1];
        if (t) select(t.dataset.calDay, true);
      }
    });
  }

  document.addEventListener('keydown', (e) => {
    if (e.target.closest('input, select, textarea, [contenteditable]') || e.metaKey || e.ctrlKey || e.altKey) return;
    if (e.key === '[') document.querySelector('[data-cal-prev]')?.click();
    else if (e.key === ']') document.querySelector('[data-cal-next]')?.click();
    else if (e.key === 't' || e.key === 'T') {
      const now = new Date();
      const m = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0');
      const url = new URL(location.href); url.searchParams.set('month', m); url.searchParams.delete('day');
      location.href = url;
    }
  });
})();

/* ==========================================================================
   Announcements: who it reaches, post now or schedule, character count, preview,
   "Read more" in place, "New announcement" opens the form
   ========================================================================== */
(function () {
  const esc = (s) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const linkify = (s) => esc(s).replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>').replace(/\n/g, '<br>');

  document.querySelectorAll('[data-ann-form]').forEach((form) => {
    const audience = form.querySelector('[data-ann-audience]');
    const reach = form.querySelector('[data-ann-reach]');
    const submit = form.querySelector('[data-ann-submit]');
    const later = form.querySelector('[data-ann-later]');
    const title = form.querySelector('[data-ann-title]');
    const body = form.querySelector('[data-ann-body]');

    function updateReach() {
      if (!audience || !reach) return;
      const n = +(audience.selectedOptions[0]?.dataset.count || 0);
      const scheduled = form.querySelector('[data-ann-when][value="later"]')?.checked;
      reach.textContent = (scheduled ? 'Will notify ' : 'Notifies ') + n + (n === 1 ? ' person' : ' people');
    }
    function updateWhen() {
      const scheduled = form.querySelector('[data-ann-when][value="later"]')?.checked;
      if (later) {
        later.hidden = !scheduled;
        const input = later.querySelector('input');
        if (input) input.required = !!scheduled;
        if (scheduled && input && !input.value) input.focus();
      }
      if (submit) submit.textContent = scheduled ? submit.dataset.labelLater : submit.dataset.labelNow;
      updateReach();
    }
    audience?.addEventListener('change', updateReach);
    form.querySelectorAll('[data-ann-when]').forEach((r) => r.addEventListener('change', updateWhen));
    if (form.querySelector('[data-ann-when]')) updateWhen();

    // Character count for the title
    form.querySelectorAll('[data-count-for]').forEach((c) => {
      const input = document.getElementById(c.dataset.countFor);
      const max = +c.dataset.max;
      const tick = () => { const left = max - input.value.length; c.textContent = input.value.length ? left + ' left' : ''; c.classList.toggle('warn', left < 20); };
      input.addEventListener('input', tick); tick();
    });

    // Live preview
    const pv = form.querySelector('[data-ann-preview]');
    function preview() {
      if (!pv) return;
      pv.querySelector('[data-pv-title]').textContent = title.value.trim() || 'Your title';
      pv.querySelector('[data-pv-body]').innerHTML = body.value.trim() ? linkify(body.value) : '<span class="muted">Your message…</span>';
      const imp = form.querySelector('input[name="priority"][value="important"]')?.checked;
      const pin = form.querySelector('input[name="pinned"]')?.checked;
      pv.classList.toggle('is-important', !!imp);
      pv.classList.toggle('is-pinned', !!pin);
      pv.querySelector('[data-pv-flags]').innerHTML = (pin ? '<span class="ann-flag f-pin">Pinned</span>' : '') + (imp ? '<span class="ann-flag f-imp">Important</span>' : '');
    }
    form.addEventListener('input', preview); form.addEventListener('change', preview); preview();

  });

  // "Read more" expands in place
  document.querySelectorAll('[data-ann-more]').forEach((a) => {
    const bodyEl = a.previousElementSibling;
    if (!bodyEl || !bodyEl.hasAttribute('data-ann-clamp')) return;
    if (bodyEl.scrollHeight <= bodyEl.clientHeight + 4) { bodyEl.classList.remove('is-clamped'); a.hidden = true; return; }
    a.setAttribute('role', 'button'); a.setAttribute('aria-expanded', 'false');
    a.addEventListener('click', (e) => {
      e.preventDefault();
      const open = bodyEl.classList.toggle('is-clamped') === false;
      a.textContent = open ? 'Show less' : 'Read more';
      a.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  });

  // "New announcement" opens the form and puts the cursor in it
  document.querySelectorAll('[data-ann-compose]').forEach((btn) => btn.addEventListener('click', (e) => {
    const box = document.querySelector('[data-ann-compose-box]');
    if (!box) return;
    e.preventDefault();
    box.open = true;
    box.scrollIntoView({ behavior: 'smooth', block: 'start' });
    setTimeout(() => box.querySelector('[data-ann-title]')?.focus({ preventScroll: true }), 250);
  }));
})();
