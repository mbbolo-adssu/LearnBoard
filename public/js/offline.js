/* LearnBoard offline mode (page side): installs the app, shows when you are offline, saves courses to this
   device, keeps work done offline and sends it when the connection is back. Needs offline-db.js first. */
(function () {
  'use strict';
  var doc = document, html = doc.documentElement;
  var meta = function (n) { var m = doc.querySelector('meta[name="' + n + '"]'); return m ? m.content : ''; };
  var OWNER = meta('lb-user'), SW = meta('lb-sw'), PING = meta('lb-ping');
  var INDEX_KEY = 'lb-offline', OWNER_KEY = 'lb-offline-owner', SAVED = 'lb-saved', PAGES = 'lb-pages';
  var hasCaches = 'caches' in window, hasIdb = 'indexedDB' in window && window.LBOffline;
  if (!OWNER) return;

  /* ---------- small helpers ---------- */
  var store = {
    get: function (k, d) { try { var v = localStorage.getItem(k); return v ? JSON.parse(v) : d; } catch (e) { return d; } },
    set: function (k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} },
    del: function (k) { try { localStorage.removeItem(k); } catch (e) {} }
  };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function bytes(n) { n = +n || 0; if (n < 1024) return n + ' B'; if (n < 1048576) return Math.round(n / 1024) + ' KB'; return (n / 1048576).toFixed(n < 10485760 ? 1 : 0) + ' MB'; }
  function when(t) {
    var d = new Date(t); if (isNaN(d)) return '';
    var today = new Date(), same = d.toDateString() === today.toDateString();
    return (same ? 'today' : d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' })) + ', ' + d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
  }
  function toast(msg, kind) {
    var host = doc.querySelector('.lb-toasts');
    if (!host) { host = doc.createElement('div'); host.className = 'lb-toasts'; host.setAttribute('role', 'status'); host.setAttribute('aria-live', 'polite'); doc.body.appendChild(host); }
    var t = doc.createElement('div'); t.className = 'lb-toast' + (kind ? ' t-' + kind : ''); t.innerHTML = msg; host.appendChild(t);
    setTimeout(function () { t.classList.add('out'); setTimeout(function () { t.remove(); }, 400); }, 5200);
  }
  function index() { var i = store.get(INDEX_KEY, null); return i && i.owner === OWNER ? i : { owner: OWNER, courses: {} }; }
  function saveIndex(i) { i.owner = OWNER; store.set(INDEX_KEY, i); doc.dispatchEvent(new CustomEvent('lb:saved-changed')); }

  /* ---------- everything stored on this device belongs to one account ---------- */
  function wipeDevice() {
    var jobs = [];
    if (hasCaches) jobs.push(caches.keys().then(function (ks) { return Promise.all(ks.filter(function (k) { return k.indexOf('lb-') === 0 && k.indexOf('lb-static-') !== 0; }).map(function (k) { return caches.delete(k); })); }));
    if (hasIdb) jobs.push(LBOffline.wipe());
    Object.keys(localStorage).forEach(function (k) { if (k.indexOf('lb-offline') === 0 || k.indexOf('lb-draft:') === 0) store.del(k); });
    return Promise.all(jobs).catch(function () {});
  }
  var ready = Promise.resolve();
  var prevOwner = store.get(OWNER_KEY, null);
  if (prevOwner && prevOwner !== OWNER) ready = wipeDevice(); // someone else used this device before
  ready = ready.then(function () { store.set(OWNER_KEY, OWNER); if (hasIdb) return LBOffline.setMeta('owner', OWNER).catch(function () {}); });

  /* ---------- service worker ---------- */
  if ('serviceWorker' in navigator && window.isSecureContext && SW) {
    ready.then(function () {
      return navigator.serviceWorker.register(SW, { scope: SW.replace(/sw\.js.*$/, '') });
    }).then(function () { return navigator.serviceWorker.ready; }).then(function (reg) {
      var urls = [].map.call(doc.querySelectorAll('link[rel=stylesheet][href], script[src], link[rel=manifest], link[rel=icon]'), function (el) { return el.href || el.src; });
      (reg.active || navigator.serviceWorker.controller) && (reg.active || navigator.serviceWorker.controller).postMessage({ type: 'precache', urls: urls, page: navigator.serviceWorker.controller || doc.body.dataset.lbSavedAt ? null : location.href.split('#')[0] });
    }).catch(function () {});
  }

  /* ---------- online / offline banner ---------- */
  var banner = doc.createElement('div');
  banner.className = 'lb-net'; banner.setAttribute('role', 'status'); banner.hidden = true;
  var main = doc.querySelector('main.content');
  if (main) main.insertBefore(banner, main.firstChild);
  function showNet() {
    var savedAt = doc.body.dataset.lbSavedAt;
    if (!navigator.onLine || savedAt) {
      banner.hidden = false;
      banner.className = 'lb-net off';
      banner.innerHTML = '<span class="lb-net-dot" aria-hidden="true"></span><span><strong>' + (navigator.onLine ? 'Weak connection.' : 'You\'re offline.') + '</strong> ' +
        (savedAt ? 'This is the copy saved on this device ' + esc(when(savedAt)) + '.' : 'Pages and files you saved still open.') +
        ' Work you submit is kept and sent when you\'re back online.</span>' +
        (navigator.onLine && savedAt ? '<button type="button" class="btn btn-sm btn-secondary" data-lb-reload>Try again</button>' : '<a class="btn btn-sm btn-secondary" href="' + esc(meta('lb-downloads')) + '">What\'s saved</a>');
    } else banner.hidden = true;
  }
  banner.addEventListener('click', function (e) { if (e.target.closest('[data-lb-reload]')) location.reload(); });
  window.addEventListener('offline', function () { showNet(); toast('You\'re offline. Saved pages still open.', 'warn'); });
  window.addEventListener('online', function () {
    if (doc.body.dataset.lbSavedAt) { showNet(); toast('Back online. <a href="' + esc(location.href.split('#')[0]) + '">Refresh this page</a>', 'ok'); }
    else { banner.hidden = true; toast('Back online.', 'ok'); }
    sync();
  });
  showNet();

  /* ---------- work done offline: keep, then send ---------- */
  var pill = doc.createElement('a');
  pill.className = 'lb-pending'; pill.href = meta('lb-downloads') + '#queue'; pill.hidden = true;
  var spacer = doc.querySelector('.topbar .spacer');
  if (spacer) spacer.after(pill);

  function mine(items) { return items.filter(function (i) { return !i.owner || i.owner === OWNER; }); }
  function refreshPending() {
    if (!hasIdb) return Promise.resolve([]);
    return LBOffline.list().then(mine).then(function (items) {
      var waiting = items.length;
      pill.hidden = !waiting; pill.dataset.count = waiting;
      pill.innerHTML = '<span class="lb-spin" aria-hidden="true"></span>' + waiting + ' waiting to send';
      pill.setAttribute('aria-label', waiting + ' item' + (waiting === 1 ? '' : 's') + ' saved on this device, waiting to send');
      doc.dispatchEvent(new CustomEvent('lb:queue-changed', { detail: items }));
      markQueuedForms(items);
      return items;
    }).catch(function () { return []; });
  }

  function markQueuedForms(items) {
    doc.querySelectorAll('form').forEach(function (f) {
      if (!LBOffline.queueable.test(new URL(f.action, location.href).pathname)) return;
      var hit = items.filter(function (i) { return i.url === f.action; }).pop(), note = f.querySelector('.lb-queued-note');
      if (!hit) { if (note) note.remove(); return; }
      if (!note) { note = doc.createElement('div'); note.className = 'lb-queued-note'; f.prepend(note); }
      note.innerHTML = '<strong>' + (hit.error ? 'Not sent yet: ' + esc(hit.error) : 'Saved on this device') + '</strong><span>' +
        (hit.error ? 'Fix it below and submit again.' : 'Kept ' + esc(when(hit.savedAt)) + '. It will be sent automatically when you\'re back online.') + '</span>';
      note.classList.toggle('is-error', !!hit.error);
      // Show what was written, so it can still be read or changed
      hit.rows.forEach(function (r) { var el = f.elements[r.n]; if (!r.f && el && el.tagName === 'TEXTAREA' && !el.value.trim()) el.value = r.v; });
    });
  }

  doc.addEventListener('submit', function (e) {
    var f = e.target;
    if (!hasIdb || e.defaultPrevented || !LBOffline.queueable.test(new URL(f.action, location.href).pathname)) return;
    if (navigator.onLine) {
      // Sending it now replaces any copy of the same form kept on this device
      LBOffline.list().then(function (items) { mine(items).filter(function (i) { return i.url === f.action; }).forEach(function (i) { LBOffline.remove(i.id); }); }).catch(function () {});
      return;
    }
    e.preventDefault();
    var fd = new FormData(f), label = fd.get('_offline_label') || 'Saved work';
    fd.delete('_offline_label');
    LBOffline.list().then(function (items) {
      // Submitting again replaces the earlier copy of the same form
      return Promise.all(mine(items).filter(function (i) { return i.url === f.action; }).map(function (i) { return LBOffline.remove(i.id); }));
    }).then(function () {
      return LBOffline.add({ owner: OWNER, url: f.action, label: String(label), rows: LBOffline.fromFormData(fd), via: 'page' });
    }).then(function () {
      clearDrafts(f);
      toast('<strong>Saved on this device.</strong> It will be sent when you\'re back online.', 'ok');
      refreshPending();
    }).catch(function () { toast('Could not save on this device. Free up some space and try again.', 'err'); });
  }, true);

  var syncing = false;
  function sync() {
    if (!hasIdb || syncing || !navigator.onLine) return Promise.resolve();
    syncing = true;
    return LBOffline.list().then(function (all) {
      var items = mine(all).filter(function (i) { return !i.error; });
      if (!items.length) return;
      return fetch(PING, { headers: { Accept: 'application/json', 'X-LB-Offline': '1' }, credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
        if (r.status === 401 || r.status === 419) { toast('Sign in again to send the work saved on this device.', 'warn'); return null; }
        return r.ok ? r.json() : null;
      }).then(function (who) {
        if (!who || String(who.user) !== OWNER) return;
        return items.reduce(function (p, item) {
          return p.then(function () { return send(item, who.token); });
        }, Promise.resolve());
      });
    }).catch(function () {}).then(function () { syncing = false; return refreshPending(); });
  }

  function send(item, token) {
    var fd = LBOffline.toFormData(item.rows);
    fd.append('_token', token);
    if (/\/submit$/.test(item.url)) fd.append('offline_saved_at', new Date(item.savedAt).toISOString());
    return fetch(item.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-LB-Offline': '1' } }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (body) {
        if (r.ok && body.ok) {
          toast('<strong>Sent:</strong> ' + esc(item.label) + (body.message ? ' · ' + esc(body.message) : ''), 'ok');
          return LBOffline.remove(item.id);
        }
        if (r.status === 422 || r.status === 403 || r.status === 404) {
          item.error = body.message || 'It was not accepted.';
          toast('<strong>Not sent:</strong> ' + esc(item.label) + ' · ' + esc(item.error), 'err');
          return LBOffline.update(item);
        }
        // Server busy or connection dropped: try again later
      });
    }).catch(function () {});
  }

  /* ---------- drafts: a long answer is never lost to a dropped connection ---------- */
  function draftKey(el) { return 'lb-draft:' + OWNER + ':' + location.pathname + ':' + el.name; }
  function clearDrafts(form) { form.querySelectorAll('textarea[data-draft]').forEach(function (t) { store.del(draftKey(t)); var n = t.parentNode.querySelector('.lb-draft-note'); if (n) n.remove(); }); }
  doc.querySelectorAll('textarea[data-draft]').forEach(function (t) {
    var key = draftKey(t), saved = store.get(key, null), timer;
    if (saved && saved.v && saved.v !== t.value) {
      var server = t.value;
      t.value = saved.v;
      var n = doc.createElement('div'); n.className = 'lb-draft-note small';
      n.innerHTML = 'Restored your unsent draft from this device (' + esc(when(saved.t)) + '). <button type="button" class="btn-link small">Undo</button>';
      n.querySelector('button').addEventListener('click', function () { t.value = server; store.del(key); n.remove(); });
      t.after(n);
    }
    t.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () { if (t.value.trim()) store.set(key, { v: t.value, t: Date.now() }); else store.del(key); }, 400);
    });
    if (t.form) t.form.addEventListener('submit', function () { if (navigator.onLine) store.del(key); });
  });

  /* ---------- save a course for offline ---------- */
  function keepCopy(cache, url, res) {
    return res.blob().then(function (body) {
      var type = res.headers.get('content-type') || 'application/octet-stream', h = new Headers({ 'Content-Type': type, 'X-LB-Saved-At': new Date().toISOString() });
      ['content-disposition', 'content-security-policy', 'x-content-type-options'].forEach(function (k) { if (res.headers.get(k)) h.set(k, res.headers.get(k)); });
      return cache.put(url, new Response(body, { status: 200, headers: h })).then(function () { return body.size; });
    });
  }

  function saveCourse(btn) {
    if (!hasCaches) { toast('This browser cannot save pages for offline use.', 'err'); return; }
    if (!navigator.onLine) { toast('Connect to the internet to save this course.', 'warn'); return; }
    var label = btn.querySelector('.lb-save-label') || btn, before = label.textContent;
    btn.disabled = true; btn.setAttribute('aria-busy', 'true'); label.textContent = 'Checking…';
    fetch(btn.dataset.saveOffline, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
      if (!r.ok) throw new Error('list');
      return r.json();
    }).then(function (m) {
      if (m.total_bytes > 50 * 1048576 && !confirm('This course has about ' + bytes(m.total_bytes) + ' of files. Save it on this device?')) throw new Error('cancel');
      return caches.open(SAVED).then(function (cache) {
        var items = m.items, done = 0, size = 0, failed = 0, next = 0;
        function worker() {
          if (next >= items.length) return Promise.resolve();
          var it = items[next++];
          return fetch(it.url, { credentials: 'same-origin' }).then(function (r) {
            if (!r.ok || r.redirected) { failed++; return; }
            return keepCopy(cache, it.url, r).then(function (n) { size += n; });
          }).catch(function () { failed++; }).then(function () {
            done++; label.textContent = 'Saving ' + done + ' of ' + items.length + '…';
            btn.style.setProperty('--lb-progress', Math.round(done / items.length * 100) + '%');
            return worker();
          });
        }
        return Promise.all([worker(), worker(), worker()]).then(function () {
          var idx = index(), old = idx.courses[m.course.id];
          if (old) old.urls.filter(function (u) { return m.items.every(function (i) { return i.url !== u; }); }).forEach(function (u) { cache.delete(u); });
          idx.courses[m.course.id] = { code: m.course.code, title: m.course.title, url: m.course.url, savedAt: Date.now(), bytes: size,
            pages: m.items.filter(function (i) { return i.kind === 'page'; }).length, files: m.items.filter(function (i) { return i.kind === 'file'; }).length,
            urls: m.items.map(function (i) { return i.url; }), lessons: m.items.filter(function (i) { return i.kind === 'page'; }).map(function (i) { return { url: i.url, title: i.title }; }) };
          saveIndex(idx);
          if (navigator.storage && navigator.storage.persist) navigator.storage.persist().catch(function () {});
          toast('<strong>' + esc(m.course.code) + ' saved for offline.</strong> ' + bytes(size) + (failed ? ' · ' + failed + ' item(s) could not be saved, try Update later.' : ''), failed ? 'warn' : 'ok');
        });
      });
    }).catch(function (e) {
      if (e && e.message !== 'cancel') toast('Could not save this course. Check your connection and try again.', 'err');
      label.textContent = before;
    }).then(function () { btn.disabled = false; btn.removeAttribute('aria-busy'); btn.style.removeProperty('--lb-progress'); paintSaveButtons(); });
  }

  function removeCourse(id) {
    var idx = index(), c = idx.courses[id];
    if (!c) return Promise.resolve();
    return caches.open(SAVED).then(function (cache) { return Promise.all(c.urls.map(function (u) { return cache.delete(u); })); }).then(function () {
      delete idx.courses[id]; saveIndex(idx); paintSaveButtons();
    });
  }

  function paintSaveButtons() {
    var idx = index();
    doc.querySelectorAll('[data-save-offline]').forEach(function (btn) {
      var c = idx.courses[btn.dataset.courseId], label = btn.querySelector('.lb-save-label') || btn;
      btn.hidden = !hasCaches;
      btn.classList.toggle('is-saved', !!c);
      label.textContent = c ? (btn.dataset.savedLabel || 'Saved offline') : 'Save for offline';
      btn.title = c ? 'Saved ' + when(c.savedAt) + ' · ' + bytes(c.bytes) + '. Click to update.' : 'Keep this course\'s lessons and files on this device';
    });
    doc.querySelectorAll('[data-offline-chip]').forEach(function (el) { el.hidden = !idx.courses[el.dataset.offlineChip]; });
  }

  doc.addEventListener('click', function (e) {
    var b = e.target.closest('[data-save-offline]');
    if (b) { e.preventDefault(); saveCourse(b); return; }
    var rm = e.target.closest('[data-remove-offline]');
    if (rm) { e.preventDefault(); removeCourse(rm.dataset.removeOffline).then(function () { toast('Removed from this device.'); }); }
  });
  doc.addEventListener('lb:saved-changed', paintSaveButtons);
  paintSaveButtons();

  /* ---------- install the app ---------- */
  var installEvt = null;
  var standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  html.classList.toggle('lb-standalone', standalone);
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault(); installEvt = e;
    doc.querySelectorAll('[data-install-app]').forEach(function (b) { b.hidden = false; });
  });
  window.addEventListener('appinstalled', function () {
    installEvt = null; doc.querySelectorAll('[data-install-app]').forEach(function (b) { b.hidden = true; });
    toast('LearnBoard is installed. Open it from your home screen.', 'ok');
    doc.dispatchEvent(new CustomEvent('lb:installed'));
  });
  doc.addEventListener('click', function (e) {
    if (!e.target.closest('[data-install-app]') || !installEvt) return;
    installEvt.prompt();
    installEvt.userChoice.finally(function () { installEvt = null; });
  });

  /* ---------- signing out removes everything from this device ---------- */
  doc.addEventListener('submit', function (e) {
    var f = e.target;
    if (!/\/logout$/.test(new URL(f.action, location.href).pathname) || f.dataset.lbWiped) return;
    e.preventDefault();
    (hasIdb ? LBOffline.list().then(mine).catch(function () { return []; }) : Promise.resolve([])).then(function (items) {
      if (items.length && !confirm(items.length + ' item' + (items.length === 1 ? ' is' : 's are') + ' still waiting to send. If you sign out now ' + (items.length === 1 ? 'it' : 'they') + ' will be deleted from this device. Sign out anyway?')) return;
      try { doc.cookie = 'lb-theme=' + (html.dataset.theme || '') + '; path=/; max-age=31536000; samesite=lax'; } catch (err) {}
      return wipeDevice().then(function () { store.del(OWNER_KEY); f.dataset.lbWiped = '1'; f.submit(); });
    });
  }, true);

  /* ---------- for the Offline and downloads page ---------- */
  window.LBApp = {
    index: index, removeCourse: removeCourse, wipe: wipeDevice, sync: sync, refreshPending: refreshPending, bytes: bytes, when: when, esc: esc,
    canInstall: function () { return !!installEvt; }, standalone: standalone,
    removeQueued: function (id) { return LBOffline.remove(id).then(refreshPending); }
  };

  /* Start: show what is waiting, and send it if we are online */
  ready.then(refreshPending).then(function () {
    if (location.hash === '#lb-queued') { toast('<strong>No connection.</strong> Your work is saved on this device and will be sent when you\'re back online.', 'warn'); history.replaceState(null, '', location.pathname + location.search); }
    return sync();
  });
  setInterval(function () { if (!pill.hidden) sync(); }, 60000);
  doc.addEventListener('visibilitychange', function () { if (doc.visibilityState === 'visible') sync(); });
})();
