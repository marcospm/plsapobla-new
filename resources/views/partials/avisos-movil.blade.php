{{--
    Notificaciones al móvil: activar este dispositivo, probarlo y quitarlo. En Mis notificaciones y en Mi perfil.
    $movil: PushMovilService::paraPantalla() (null = no disponible en el servidor). $movilMarcados: tipos marcados.
    El navegador decide cuál de los bloques [data-estado] se ve.
--}}
<div class="card mb-4" id="movil"><div class="card-body">
    <h2 style="margin:0 0 .5rem;font-size:1.1rem">Avisos en el móvil</h2>
    <p class="text-muted">Te llegan como los de cualquier app, aunque tengas la web cerrada. Están desactivados hasta que los actives tú.</p>
    @if ($movil === null)
        <p class="m-0">Ahora mismo no están disponibles. Inténtalo más tarde.</p>
    @else
        <div data-estado="no-puede" hidden><p>Este navegador no permite avisos. En Android, abre la web con Chrome. En el iPhone hace falta iOS 16.4 o posterior.</p></div>
        <div data-estado="iphone" hidden><p><strong>En el iPhone, primero añade la web a la pantalla de inicio:</strong> toca Compartir y «Añadir a pantalla de inicio». Después ábrela desde ese icono y vuelve aquí para activarlos.</p></div>
        <div data-estado="bloqueado" hidden><p><strong>Tienes bloqueados los avisos de esta web.</strong> Permítelos en los ajustes del móvil o del navegador y vuelve a abrir esta página.</p></div>
        <div data-estado="inactivo" hidden><button type="button" class="btn btn-primary btn-grande js-movil-activar">Activar en este móvil</button></div>
        <div data-estado="activo" hidden><p><strong>✓ Activados en este dispositivo.</strong></p></div>
        <p class="js-movil-mensaje" role="status" hidden></p>
        <noscript><p>Necesitas JavaScript para activarlos.</p></noscript>

        @if ($movil['moviles']->isNotEmpty())
            @unless ($movilMarcados)
                <x-aviso tipo="aviso" titulo="Falta elegir qué avisos quieres" class="mb-4">
                    Todavía no has marcado ninguno, así que no te llegará nada. <a href="{{ route('notificaciones') }}#preferencias">Marca los que quieras en la columna «Móvil»</a> y pulsa «Guardar preferencias».
                </x-aviso>
            @endunless
            <p><button type="button" class="btn btn-secondary js-movil-probar">Probar en 1 minuto</button></p>
            <p class="form-help">Pulsa el botón y bloquea el móvil o cambia de app: el aviso de prueba te llega en menos de un minuto.</p>
            <h3 style="margin:1rem 0 .5rem;font-size:1rem">Dispositivos activados</h3>
            <ul class="m-0" style="padding-left:1.1rem">
                @foreach ($movil['moviles'] as $m)
                    <li data-huella="{{ $m->huella }}" style="margin-bottom:.5rem">{{ $m->nombre }} · desde el {{ \App\Support\Fechas::corta((new DateTimeImmutable($m->creado_en))->setTimezone(\App\Support\Fechas::tz())->format('Y-m-d')) }}<span class="js-movil-este" hidden> · <strong>este</strong></span>
                        <form method="POST" action="{{ route('notificaciones.movil.quitar', $m->id) }}" style="display:inline">@csrf<button class="te-enlace-boton" type="submit" data-confirmar="¿Dejar de recibir avisos en {{ $m->nombre }}?" data-confirmar-peligro>Quitar</button></form></li>
                @endforeach
            </ul>
        @endif
    @endif
</div></div>

@if ($movil !== null)
@push('scripts')
<script>
(function () {
    var caja = document.getElementById('movil');
    var CLAVE = @json($movil['publica']);
    var TOKEN = @json(csrf_token());
    var mensaje = caja.querySelector('.js-movil-mensaje');
    var activar = caja.querySelector('.js-movil-activar');
    var probar = caja.querySelector('.js-movil-probar');
    var esMovil = /Android|iPhone|iPad/i.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
    var esApple = /iPhone|iPad/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
    var desdeIcono = navigator.standalone === true || matchMedia('(display-mode: standalone)').matches;

    function estado(cual) {
        caja.querySelectorAll('[data-estado]').forEach(function (d) { d.hidden = d.dataset.estado !== cual; });
    }
    function decir(texto) { mensaje.textContent = texto; mensaje.hidden = !texto; }
    function bytes(b64) {
        var t = atob(b64.replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(t, function (c) { return c.charCodeAt(0); });
    }
    function huella(texto) {
        return crypto.subtle.digest('SHA-256', new TextEncoder().encode(texto)).then(function (h) {
            return Array.from(new Uint8Array(h), function (b) { return b.toString(16).padStart(2, '0'); }).join('');
        });
    }
    // Fila de la lista que es este dispositivo, o null si no está activado a nombre de este agente.
    function esteDispositivo(sub) {
        if (!sub) return Promise.resolve(null);
        return huella(sub.endpoint).then(function (h) { return caja.querySelector('[data-huella="' + h + '"]'); });
    }
    function enviar(url, datos, seguirEnSegundoPlano) {
        return fetch(url, {
            method: 'POST', credentials: 'same-origin', keepalive: seguirEnSegundoPlano === true,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': TOKEN }, body: JSON.stringify(datos)
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (d) {
                if (r.ok) return d;
                var e = new Error(r.status === 429 ? 'Has probado varias veces seguidas. Espera unos minutos.' : (r.status === 419 ? 'La sesión ha caducado. Recarga la página.' : (d.message || 'No se ha podido hacer. Vuelve a intentarlo.')));
                e.delServidor = true;
                throw e;
            });
        });
    }

    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        estado(esApple && !desdeIcono ? 'iphone' : 'no-puede');
    } else if (Notification.permission === 'denied') {
        estado('bloqueado');
    } else {
        if (!esMovil) { activar.textContent = 'Activar en este ordenador'; }
        navigator.serviceWorker.getRegistration('/').then(function (reg) { return reg ? reg.pushManager.getSubscription() : null; })
            .then(esteDispositivo).then(function (fila) {
                var activo = fila && Notification.permission === 'granted';
                if (activo) { fila.querySelector('.js-movil-este').hidden = false; }
                estado(activo ? 'activo' : 'inactivo');
            }).catch(function () { estado('inactivo'); });
    }

    activar.addEventListener('click', function () {
        activar.disabled = true;
        decir('Activando… Si el móvil te pregunta, toca «Permitir».');
        Notification.requestPermission().then(function (permiso) {
            if (permiso === 'denied') { estado('bloqueado'); decir(''); return; }
            if (permiso !== 'granted') { throw Object.assign(new Error('Para recibirlos tienes que tocar «Permitir».'), { delServidor: true }); }
            return navigator.serviceWorker.register('/sw.js', { scope: '/' }).then(function () { return navigator.serviceWorker.ready; }).then(function (reg) {
                return reg.pushManager.getSubscription().then(function (vieja) {
                    // Una de otro agente o de otra clave no vale: se hace nueva.
                    return vieja ? vieja.unsubscribe() : null;
                }).then(function () {
                    return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(CLAVE) });
                });
            }).then(function (sub) {
                var k = sub.toJSON().keys;
                return enviar(@json(route('notificaciones.movil.activar', [], false)), { endpoint: sub.endpoint, p256dh: k.p256dh, auth: k.auth });
            }).then(function () { location.hash = 'movil'; location.reload(); });
        }).catch(function (e) {
            activar.disabled = false;
            decir(e.delServidor ? e.message : 'No se han podido activar en este dispositivo. Vuelve a intentarlo.');
        });
    });

    if (probar) {
        probar.addEventListener('click', function () {
            probar.disabled = true;
            decir('Bloquea ya el móvil o cambia de app. El aviso te llega en menos de un minuto.');
            enviar(@json(route('notificaciones.movil.probar', [], false)), {}, true).then(function (d) { decir(d.message); }).catch(function (e) {
                // Con el móvil bloqueado se puede cortar la conexión de la página: el aviso sale igual.
                decir(e.delServidor ? e.message : 'Si en un minuto no te ha llegado, vuelve a probar.');
            }).then(function () { probar.disabled = false; });
        });
    }
})();
</script>
@endpush
@endif