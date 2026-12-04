var CACHE_STATIC = 'ventrix-static-v3';
var CACHE_DYNAMIC = 'ventrix-dynamic-v3';
var CACHE_API = 'ventrix-api-v3';
var CACHE_FONTS = 'ventrix-fonts-v3';
var STATIC_ASSETS = [
'/Ventrix/',
'/Ventrix/index.php',
'/Ventrix/estilos.css',
'/Ventrix/script.js',
'/Ventrix/atajos.js',
'/Ventrix/offline-queue.js',
'/Ventrix/assets/js/jquery.min.js',
'/Ventrix/assets/css/estilos.css',
'/Ventrix/manifest.json'
];
var API_PATTERNS = [
'buscar_producto.php',
'obtener_clientes.php',
'obtener_tasa_bd.php',
'obtener_tasa_bcv.php',
'obtener_ajustes.php'
];
var FONT_CDN = 'https://fonts.googleapis.com/';
self.addEventListener('install', function(event) {
console.log('[SW] Instalando v3...');
event.waitUntil(
caches.open(CACHE_STATIC).then(function(cache) {
console.log('[SW] Precaching ' + STATIC_ASSETS.length + ' assets...');
return cache.addAll(STATIC_ASSETS).catch(function(err) {
console.warn('[SW] Algunos assets no se precachearon:', err);
});
}).then(function() {
return self.skipWaiting();
})
);
});
self.addEventListener('activate', function(event) {
console.log('[SW] Activando v3...');
event.waitUntil(
caches.keys().then(function(keys) {
return Promise.all(
keys.filter(function(key) {
return key !== CACHE_STATIC && key !== CACHE_DYNAMIC && key !== CACHE_API && key !== CACHE_FONTS;
}).map(function(key) {
console.log('[SW] Borrando caché antiguo:', key);
return caches.delete(key);
})
);
}).then(function() {
return self.clients.claim();
})
);
});
self.addEventListener('fetch', function(event) {
var request = event.request;
var url = new URL(request.url);
var pathname = url.pathname;
if (request.method !== 'GET') return;
if (!url.protocol.startsWith('http')) return;
if (url.href.indexOf(FONT_CDN) !== -1) {
event.respondWith(cacheFirstWithBgUpdate(request, CACHE_FONTS));
return;
}
var isApi = API_PATTERNS.some(function(pattern) {
return pathname.indexOf(pattern) !== -1;
});
if (isApi) {
 // Los endpoints pueden contener datos privados y deben pasar siempre por el servidor.
 event.respondWith(fetch(request));
return;
}
var isStatic = pathname.match(/\.(css|js|png|jpg|jpeg|gif|svg|ico|woff|woff2|ttf|eot|json|webp|map)$/i);
if (isStatic) {
event.respondWith(cacheFirstWithBgUpdate(request, CACHE_STATIC));
return;
}
event.respondWith(networkFirstWithFallback(request, CACHE_DYNAMIC));
});
self.addEventListener('sync', function(event) {
if (event.tag === 'ventrix-sync') {
console.log('[SW] Background Sync activado');
event.waitUntil(notificarClientesSincronizar());
}
});
self.addEventListener('push', function(event) {
var data = {};
try {
if (event.data) {
data = event.data.json();
}
} catch(e) {
data = { title: 'Ventrix', body: event.data ? event.data.text() : 'Nueva notificación' };
}
var options = {
body: data.body || 'Tienes novedades en Ventrix',
icon: data.icon || '/Ventrix/assets/icons/icon-192.png',
badge: data.badge || '/Ventrix/assets/icons/icon-192.png',
vibrate: [200, 100, 200],
data: { url: data.url || '/Ventrix/' },
tag: data.tag || 'ventrix-default',
requireInteraction: data.requireInteraction || false,
actions: data.actions || []
};
event.waitUntil(
self.registration.showNotification(data.title || 'Ventrix POS', options)
);
});
self.addEventListener('notificationclick', function(event) {
event.notification.close();
event.waitUntil(
clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function(windowClients) {
var targetUrl = event.notification.data.url || '/Ventrix/';
for (var i = 0; i < windowClients.length; i++) {
var client = windowClients[i];
if (client.url.indexOf(targetUrl) !== -1 && 'focus' in client) {
return client.focus();
}
}
if (clients.openWindow) {
return clients.openWindow(targetUrl);
}
})
);
});
self.addEventListener('message', function(event) {
if (event.data && event.data.action === 'skipWaiting') {
self.skipWaiting();
}
if (event.data && event.data.action === 'syncNow') {
notificarClientesSincronizar();
}
});
function cacheFirstWithBgUpdate(request, cacheName) {
return caches.match(request).then(function(cachedResponse) {
var fetchPromise = fetch(request).then(function(networkResponse) {
if (networkResponse && networkResponse.ok) {
return caches.open(cacheName).then(function(cache) {
cache.put(request, networkResponse.clone());
return networkResponse;
}).catch(function() {
return networkResponse;
});
}
return networkResponse;
}).catch(function() {
});
return cachedResponse || fetchPromise;
});
}
function staleWhileRevalidate(request, cacheName) {
return caches.open(cacheName).then(function(cache) {
return cache.match(request).then(function(cached) {
var fetchPromise = fetch(request).then(function(networkResponse) {
if (networkResponse && networkResponse.ok) {
cache.put(request, networkResponse.clone());
}
return networkResponse;
}).catch(function() {
});
return cached || fetchPromise;
});
});
}
function networkFirstWithFallback(request, cacheName) {
return fetch(request).then(function(networkResponse) {
if (networkResponse && networkResponse.ok) {
var responseClone = networkResponse.clone();
caches.open(cacheName).then(function(cache) {
cache.put(request, responseClone);
});
}
return networkResponse;
}).catch(function() {
return caches.match(request).then(function(cachedResponse) {
if (cachedResponse) return cachedResponse;
return caches.match('/Ventrix/index.php').then(function(fallback) {
return fallback || new Response(
'<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Ventrix Offline</title><style>body{font-family:sans-serif;display:flex;justify-content:center;align-items:center;height:100vh;margin:0;background:#1a1a2e;color:#fff;text-align:center;flex-direction:column}h1{font-size:48px;margin:0}p{color:#9498b0;margin:16px 0;max-width:400px}button{background:#7c6ff7;color:#fff;border:none;padding:12px 32px;border-radius:8px;cursor:pointer;font-size:16px;font-weight:600}</style></head><body><h1>📴</h1><h2>Sin conexión</h2><p>Parece que no tienes internet y esta página no está disponible en caché.</p><button onclick="location.reload()">🔄 Reintentar</button></body></html>',
{ status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
);
});
});
});
}
function notificarClientesSincronizar() {
return clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function(clientList) {
clientList.forEach(function(client) {
client.postMessage({ action: 'syncOfflineQueue' });
});
});
}