// Notificaciones al móvil: el navegador despierta este archivo cuando llega un aviso, aunque la web esté cerrada.
// No guarda páginas ni datos: la app se sigue cargando siempre del servidor.
self.addEventListener('install', function () { self.skipWaiting(); });

self.addEventListener('push', function (e) {
    var d = {};
    try { d = e.data ? e.data.json() : {}; } catch (err) {}
    e.waitUntil(self.registration.showNotification(d.titulo || 'Policía Local de Sa Pobla', {
        body: d.texto || 'Tienes un aviso nuevo.',
        icon: '/images/app-192.png',
        lang: 'es',
        data: { url: d.url || '/notificaciones' }
    }));
});

self.addEventListener('notificationclick', function (e) {
    e.notification.close();
    var url = new URL((e.notification.data || {}).url || '/notificaciones', self.location.origin);
    if (url.origin !== self.location.origin) { url = new URL('/notificaciones', self.location.origin); }
    // Siempre en una ventana aparte: si hay un formulario a medias abierto, no se pierde.
    e.waitUntil(self.clients.openWindow(url.href));
});