const CACHE_NAME = "itso-system-v3"; // ✅ UPDATED: v3 - complete drag-hang fix

const urlsToCache = [
  "login.php",
  "assets/css/style.css",
];

self.addEventListener('install', e => {
  self.skipWaiting(); // agad i-activate yung bagong SW
  e.waitUntil(
    caches.open(CACHE_NAME).then(cache => {
      return Promise.all(
        urlsToCache.map(u =>
          fetch(u)
            .then(r => {
              if (!r.ok) throw new Error(u + ' → ' + r.status);
              return cache.put(u, r);
            })
            .catch(err => console.warn('Failed to cache:', u, err))
        )
      );
    })
  );
});

self.addEventListener('activate', e => {
  e.waitUntil(
    caches.keys().then(keys =>
      Promise.all(
        keys.map(key => {
          if (key !== CACHE_NAME) return caches.delete(key); // burahin lumang cache
        })
      )
    ).then(() => self.clients.claim()) // kontrolin agad yung open tabs
  );
});

self.addEventListener("fetch", event => {
  // ✅ FIX: Skip POST requests (can't be cached)
  if (event.request.method !== 'GET') {
    return; // Let browser handle POST/PUT/DELETE
  }

  event.respondWith(
    fetch(event.request)
      .then(response => {
        // i-update yung cache ng fresh copy
        const resClone = response.clone();
        caches.open(CACHE_NAME).then(cache => cache.put(event.request, resClone));
        return response;
      })
      .catch(() => caches.match(event.request)) // offline fallback na lang
  );
});
