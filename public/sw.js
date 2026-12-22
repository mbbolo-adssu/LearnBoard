/* LearnBoard service worker: keeps the app usable on weak or no connection.
   - App files (CSS, JS, icons, fonts): served from this device, refreshed in the background.
   - Pages: always tried online first; when offline or very slow, the copy saved on this device is shown.
   - Course files: only those the person chose to "Save for offline" are kept, and are opened from the device.
   - Submissions and "mark complete" sent while offline are kept and sent later (see offline-db.js).
   Nothing is kept for other people: everything is deleted when the person signs out. */
'use strict';
importScripts('js/offline-db.js?v=1');

var VERSION = 'v1';
var STATIC = 'lb-static-' + VERSION, PAGES = 'lb-pages', SAVED = 'lb-saved';
var SCOPE = new URL(self.registration.scope);
var BASE = SCOPE.pathname.replace(/\/$/, '');
var MAX_PAGES = 60, SLOW_MS = 5000;
var SHELL = ['offline.html', 'manifest.webmanifest', 'favicon.svg', 'js/offline-db.js?v=1',
  'img/icons/icon-192.png', 'img/icons/icon-512.png', 'img/icons/apple-touch-icon.png'];

/* Pages that are never kept on the device: sign-in, account security, privacy requests and administration. */
var PRIVATE = /^\/(login|logout|register|password|forgot|reset|two-factor|auth|email|profile|privacy|admin|notifications\/[^/]+\/open|check-in|up$)/;

self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(STATIC).then(function (c) {
    return c.addAll(SHELL.map(function (p) { return new Request(SCOPE.href + p, { cache: 'reload' }); }));
  }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k.indexOf('lb-static-') === 0 && k !== STATIC; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});

/* The page sends the files it loaded and its own address, so even the first visit works offline later. */
self.addEventListener('message', function (e) {
  var d = e.data || {};
  if (d.type === 'precache' && Array.isArray(d.urls)) {
    e.waitUntil(caches.open(STATIC).then(function (c) {
      return Promise.all(d.urls.filter(isStatic).map(function (u) {
        return c.match(u).then(function (hit) { return hit || fetch(u, { mode: sameOrigin(u) ? 'same-origin' : 'cors', credentials: 'same-origin' }).then(function (r) { if (r.ok) return c.put(u, r); }).catch(function () {}); });
      }));
    }).then(function () {
      if (d.page && isKeepablePage(new URL(d.page))) {
        return fetch(d.page, { credentials: 'same-origin' }).then(function (r) { return keepPage(new Request(d.page), r); }).catch(function () {});
      }
    }));
  }
  if (d.type === 'skipWaiting') self.skipWaiting();
});

self.addEventListener('fetch', function (e) {
  var req = e.request, url = new URL(req.url);

  if (req.method === 'POST' && sameOrigin(req.url) && LBOffline.queueable.test(path(url))) {
    e.respondWith(sendOrKeep(req));
    return;
  }
  if (req.method !== 'GET' || url.pathname === BASE + '/sw.js') return;
  if (isStatic(req.url)) { e.respondWith(staleWhileRevalidate(req)); return; }
  if (!sameOrigin(req.url)) return;
  if (/^\/files\//.test(path(url))) { e.respondWith(savedFirst(req)); return; }
  if (req.mode === 'navigate' || (req.headers.get('accept') || '').indexOf('text/html') !== -1) {
    e.respondWith(pageNetworkFirst(req, e));
  }
});

function sameOrigin(u) { return new URL(u, SCOPE).origin === SCOPE.origin; }
function path(url) { return url.pathname.slice(BASE.length) || '/'; }
function isStatic(u) {
  var url = new URL(u, SCOPE);
  if (url.origin === 'https://fonts.googleapis.com' || url.origin === 'https://fonts.gstatic.com') return true;
  return url.origin === SCOPE.origin && /^\/(css|js|img)\/|^\/(favicon\.svg|manifest\.webmanifest|offline\.html)$/.test(path(url));
}
function isKeepablePage(url) { return url.origin === SCOPE.origin && !PRIVATE.test(path(url)) && !/^\/files\//.test(path(url)); }

function staleWhileRevalidate(req) {
  return caches.open(STATIC).then(function (c) {
    return c.match(req).then(function (hit) {
      var net = fetch(req).then(function (r) { if (r.ok || r.type === 'opaque') c.put(req, r.clone()); return r; });
      return hit ? (net.catch(function () {}), hit) : net.catch(function () { return new Response('', { status: 504 }); });
    });
  });
}

function savedFirst(req) {
  return caches.open(SAVED).then(function (c) {
    return c.match(req, { ignoreVary: true }).then(function (hit) {
      return hit || fetch(req).catch(function () {
        return new Response('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Not saved</title>' +
          '<body style="font:16px system-ui;padding:2rem;color:#1d2b22"><h1 style="font-size:1.2rem">This file is not saved on this device</h1>' +
          '<p>You are offline. Open the course when you are back online and tap <b>Save for offline</b> to keep its files.</p></body>',
          { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
      });
    });
  });
}

/* Keep a copy of a page, with the time it was saved. Redirects (e.g. to sign-in) and errors are never kept. */
function keepPage(req, res) {
  var type = res.headers.get('content-type') || '';
  if (!res.ok || res.redirected || res.type !== 'basic' || type.indexOf('text/html') === -1 || !isKeepablePage(new URL(res.url || req.url))) return Promise.resolve();
  return res.clone().blob().then(function (body) {
    var headers = new Headers({ 'Content-Type': type, 'X-LB-Saved-At': new Date().toISOString() });
    var copy = function () { return new Response(body, { status: 200, headers: headers }); };
    var key = new Request(req.url.split('#')[0]);
    return Promise.all([
      caches.open(PAGES).then(function (c) {
        return c.put(key, copy()).then(function () { return c.keys(); }).then(function (keys) {
          return Promise.all(keys.slice(0, Math.max(0, keys.length - MAX_PAGES)).map(function (k) { return c.delete(k); }));
        });
      }),
      // A page saved with its course is refreshed whenever it is opened online
      caches.open(SAVED).then(function (c) { return c.match(key).then(function (hit) { if (hit) return c.put(key, copy()); }); })
    ]);
  });
}

function fromDevice(req) {
  var key = req.url.split('#')[0];
  return caches.match(key, { ignoreVary: true, cacheName: SAVED }).then(function (hit) {
    return hit || caches.match(key, { ignoreVary: true, cacheName: PAGES });
  }).then(function (hit) {
    if (!hit) return null;
    var when = hit.headers.get('X-LB-Saved-At') || '';
    return hit.text().then(function (html) {
      // Mark the page so it can say "You're offline. Saved on <time>."
      return new Response(html.replace('<body', '<body data-lb-saved-at="' + when + '"'), { status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
    });
  });
}

function offlinePage() {
  return caches.match(SCOPE.href + 'offline.html', { cacheName: STATIC }).then(function (r) {
    // Links in the page are relative to the app, whatever address was asked for
    if (r) return r.text().then(function (h) { return new Response(h.replace('<head>', '<head><base href="' + SCOPE.href + '">'), { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }); });
    return new Response('<h1>You are offline</h1>', { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
  });
}

function pageNetworkFirst(req, e) {
  var net = fetch(req).then(function (res) {
    e.waitUntil(keepPage(req, res.clone()).catch(function () {}));
    return res;
  });
  return fromDevice(req).then(function (saved) {
    if (!saved) return net.catch(offlinePage);
    // A saved copy exists: use it if the network fails, or is too slow
    return new Promise(function (resolve) {
      var done = false, timer = setTimeout(function () { if (!done) { done = true; resolve(saved); } }, SLOW_MS);
      net.then(function (r) { if (!done) { done = true; clearTimeout(timer); resolve(r); } })
        .catch(function () { if (!done) { done = true; clearTimeout(timer); resolve(saved); } });
    });
  });
}

/* Try to send a submission now; if there is no connection, keep it on the device and go back to the page. */
function sendOrKeep(req) {
  var copy = req.clone();
  return fetch(req).catch(function () {
    return copy.formData().then(function (fd) {
      return LBOffline.getMeta('owner').then(function (owner) {
        var label = fd.get('_offline_label') || 'Saved work';
        fd.delete('_offline_label');
        return LBOffline.add({ owner: owner || null, url: req.url, label: String(label), rows: LBOffline.fromFormData(fd), via: 'worker' });
      });
    }).then(function () {
      return Response.redirect(req.url.replace(/\/(submit|complete)$/, '') + '#lb-queued', 303);
    });
  });
}
