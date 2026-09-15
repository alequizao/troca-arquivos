/*
 * Troca de Arquivos · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/* ALEQUIZAO-DRIVE — service worker (PWA) */
var CACHE = 'aleqdrive-v2.2.2'; // manter igual à APP_VERSION a cada release
var PRECACHE = [
    './',
    'assets/style.css',
    'assets/app.js',
    'assets/icons/icon-192.png',
    'assets/icons/icon-512.png',
    'assets/vendor/fa/css/all.min.css',
    'assets/vendor/fa/webfonts/fa-solid-900.woff2',
    'assets/vendor/fa/webfonts/fa-regular-400.woff2',
    'manifest.webmanifest'
];

self.addEventListener('install', function (e) {
    e.waitUntil(
        caches.open(CACHE).then(function (c) {
            return c.addAll(PRECACHE).catch(function () { /* offline no install: segue */ });
        }).then(function () { return self.skipWaiting(); })
    );
});

self.addEventListener('activate', function (e) {
    e.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(keys.filter(function (k) { return k !== CACHE; })
                .map(function (k) { return caches.delete(k); }));
        }).then(function () { return self.clients.claim(); })
    );
});

self.addEventListener('fetch', function (e) {
    var url = e.request.url;

    // dados dinâmicos e arquivos: sempre rede (nunca cachear conteúdo privado)
    if (url.indexOf('api.php') !== -1 || url.indexOf('download.php') !== -1 || url.indexOf('share.php') !== -1) {
        return;
    }

    // navegação: rede primeiro, cache como fallback offline
    if (e.request.mode === 'navigate') {
        e.respondWith(
            fetch(e.request).then(function (resp) {
                var copy = resp.clone();
                caches.open(CACHE).then(function (c) { c.put('./', copy); });
                return resp;
            }).catch(function () {
                return caches.match('./');
            })
        );
        return;
    }

    // estáticos (assets próprios e CDNs de fonte/ícones): cache primeiro
    if (e.request.method === 'GET') {
        e.respondWith(
            caches.match(e.request).then(function (hit) {
                if (hit) return hit;
                return fetch(e.request).then(function (resp) {
                    if (resp && (resp.status === 200 || resp.type === 'opaque')) {
                        var copy = resp.clone();
                        caches.open(CACHE).then(function (c) { c.put(e.request, copy); });
                    }
                    return resp;
                });
            })
        );
    }
});
