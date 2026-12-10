// Service worker simple : garde l'interface pour l'ouvrir hors ligne.
// Les données passent toujours par le réseau (jamais de cache pour api.php).
const CACHE = 'taches-mail-v3';
const COQUILLE = ['./', 'style.css?v=3', 'app.js?v=3', 'manifest.webmanifest', 'app-icons/icon-192.png', 'app-icons/apple-touch-icon.png',
  'app-fonts/alegreya-var-latin.woff2', 'app-fonts/alegreyasans-regular-latin.woff2', 'app-fonts/alegreyasans-bold-latin.woff2'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(COQUILLE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== self.location.origin || url.pathname.endsWith('api.php')) {
    return; // réseau direct
  }
  // Réseau d'abord, cache en secours.
  e.respondWith(
    fetch(e.request)
      .then((r) => {
        if (r.ok) {
          const copie = r.clone();
          caches.open(CACHE).then((c) => c.put(e.request, copie));
        }
        return r;
      })
      .catch(() => caches.match(e.request).then((r) => r || caches.match('./')))
  );
});
