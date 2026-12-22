/* LearnBoard offline store, shared by the page and the service worker.
   - "queue": work done offline (submissions, "mark complete") waiting to be sent, with any files as Blobs.
   - "meta":  small values, e.g. which account owns what is stored on this device. */
(function (root) {
  'use strict';
  var DB = 'learnboard-offline', VERSION = 1;

  function open() {
    return new Promise(function (resolve, reject) {
      var req = indexedDB.open(DB, VERSION);
      req.onupgradeneeded = function () {
        var db = req.result;
        if (!db.objectStoreNames.contains('queue')) db.createObjectStore('queue', { keyPath: 'id', autoIncrement: true });
        if (!db.objectStoreNames.contains('meta')) db.createObjectStore('meta');
      };
      req.onsuccess = function () { resolve(req.result); };
      req.onerror = function () { reject(req.error); };
    });
  }

  function tx(store, mode, fn) {
    return open().then(function (db) {
      return new Promise(function (resolve, reject) {
        var t = db.transaction(store, mode), req = fn(t.objectStore(store));
        t.oncomplete = function () { db.close(); resolve(req ? req.result : undefined); };
        t.onerror = t.onabort = function () { db.close(); reject(t.error); };
      });
    });
  }

  function all(store) {
    return open().then(function (db) {
      return new Promise(function (resolve, reject) {
        var req = db.transaction(store).objectStore(store).getAll();
        req.onsuccess = function () { db.close(); resolve(req.result || []); };
        req.onerror = function () { db.close(); reject(req.error); };
      });
    });
  }

  /* FormData -> storable rows. Files keep their name and type; empty file inputs are skipped. */
  function fromFormData(fd) {
    var rows = [];
    fd.forEach(function (value, name) {
      if (name === '_token') return; // a fresh token is fetched when sending
      if (typeof value === 'string') rows.push({ n: name, v: value });
      else if (value && value.size) rows.push({ n: name, f: value, name: value.name, type: value.type });
    });
    return rows;
  }

  function toFormData(rows) {
    var fd = new FormData();
    rows.forEach(function (r) {
      if (r.f) fd.append(r.n, new File([r.f], r.name || 'file', { type: r.type || r.f.type || 'application/octet-stream' }));
      else fd.append(r.n, r.v);
    });
    return fd;
  }

  root.LBOffline = {
    add: function (item) {
      item.savedAt = item.savedAt || Date.now();
      return tx('queue', 'readwrite', function (s) { return s.add(item); });
    },
    list: function () { return all('queue'); },
    update: function (item) { return tx('queue', 'readwrite', function (s) { return s.put(item); }); },
    remove: function (id) { return tx('queue', 'readwrite', function (s) { return s.delete(id); }); },
    getMeta: function (key) {
      return open().then(function (db) {
        return new Promise(function (resolve) {
          var req = db.transaction('meta').objectStore('meta').get(key);
          req.onsuccess = function () { db.close(); resolve(req.result); };
          req.onerror = function () { db.close(); resolve(undefined); };
        });
      });
    },
    setMeta: function (key, value) { return tx('meta', 'readwrite', function (s) { return s.put(value, key); }); },
    wipe: function () {
      return new Promise(function (resolve) {
        var req = indexedDB.deleteDatabase(DB);
        req.onsuccess = req.onerror = req.onblocked = function () { resolve(); };
      });
    },
    fromFormData: fromFormData,
    toFormData: toFormData,
    /* Forms that may be saved and sent later: an assignment submission and "mark lesson complete". */
    queueable: /\/courses\/\d+\/(assignments\/\d+\/submit|lessons\/\d+\/complete)$/
  };
})(typeof self !== 'undefined' ? self : this);
