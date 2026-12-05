/* ============================================================
   Service Worker — قاف ۲.۹
   استراتژی: Cache First برای استاتیک، Network First برای API
   ============================================================ */

const CACHE_VERSION = 'qaf-v35';
const CACHE_STATIC  = CACHE_VERSION + '-static';
const CACHE_DYNAMIC = CACHE_VERSION + '-dynamic';
const CACHE_IMAGES  = CACHE_VERSION + '-images';

const STATIC_ASSETS = [
  './',
  './index.html',
  './manifest.json',
  './offline.html',
  './qaf-blueprint.js',
  './flipclock.min.css',
  './flipclock.min.js',
  './qaf-material.js',
  'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
  'https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js',
  'https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800;900&display=swap'
];

const NETWORK_ONLY_PATTERNS = [/save\.php/, /sync\.php/, /upload\.php/, /\/api\//, /ipify\.org/];
const IMAGE_PATTERNS = [/\.(png|jpg|jpeg|gif|webp|svg|avif|ico)$/i, /ncnn\.ir/];

self.addEventListener('install', event => {
  self.skipWaiting();
  event.waitUntil(
    caches.open(CACHE_STATIC).then(cache =>
      Promise.allSettled(STATIC_ASSETS.map(url => cache.add(url).catch(() => null)))
    )
  );
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys()
      .then(keys => Promise.all(keys.filter(k => !k.startsWith(CACHE_VERSION)).map(k => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', event => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);

  if (NETWORK_ONLY_PATTERNS.some(p => p.test(url.href))) {
    event.respondWith(networkFirst(req, CACHE_DYNAMIC));
    return;
  }
  if (IMAGE_PATTERNS.some(p => p.test(url.pathname))) {
    event.respondWith(cacheFirst(req, CACHE_IMAGES));
    return;
  }
  if (req.mode === 'navigate') {
    event.respondWith(navigationHandler(req));
    return;
  }
  event.respondWith(cacheFirst(req, CACHE_STATIC));
});

async function cacheFirst(req, cacheName) {
  const cache = await caches.open(cacheName);
  const cached = await cache.match(req);
  if (cached) return cached;
  try {
    const net = await fetch(req);
    if (net && net.status === 200) cache.put(req, net.clone());
    return net;
  } catch (e) {
    return new Response('Offline', { status: 503, statusText: 'Offline' });
  }
}

async function networkFirst(req, cacheName) {
  const cache = await caches.open(cacheName);
  try {
    const net = await fetch(req, { cache: 'no-store' });
    if (net && net.status === 200) cache.put(req, net.clone());
    return net;
  } catch (e) {
    const cached = await cache.match(req);
    if (cached) return cached;
    return new Response(JSON.stringify({ success: false, error: 'offline' }), {
      status: 503, headers: { 'Content-Type': 'application/json' }
    });
  }
}

async function navigationHandler(req) {
  try {
    const net = await fetch(req);
    if (net && net.status === 200) {
      const cache = await caches.open(CACHE_STATIC);
      cache.put(req, net.clone());
    }
    return net;
  } catch (e) {
    const cache = await caches.open(CACHE_STATIC);
    const cached = await cache.match('./index.html') || await cache.match('./');
    if (cached) return cached;
    const offline = await cache.match('./offline.html');
    if (offline) return offline;
    return new Response('<h1>Offline</h1>', { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
  }
}

self.addEventListener('message', event => {
  if (event.data && event.data.type === 'SKIP_WAITING') self.skipWaiting();
  if (event.data && event.data.type === 'CLEAR_CACHE') {
    caches.keys().then(keys => keys.forEach(k => caches.delete(k)));
  }
});