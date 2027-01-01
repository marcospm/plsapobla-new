<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>@yield('title', 'Policía Local de Sa Pobla')</title>
    <link rel="icon" href="{{ \App\Support\Recurso::url('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ \App\Support\Recurso::url('favicon-32.png') }}" type="image/png" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ \App\Support\Recurso::url('apple-touch-icon.png') }}">
    {{-- No en /vista, /farmacias ni en el link compartido: su icono en el móvil tiene que abrir esa página, no la app. --}}
    @unless (request()->routeIs('vista', 'vista.*', 'farmacias', 'farmacias.*', 'compartido', 'compartido.*') || request()->is('vista.html'))<link rel="manifest" href="/manifest.json">@endunless
    <link rel="stylesheet" href="{{ \App\Support\Recurso::url('css/app.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Recurso::url('css/extra.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Recurso::url('css/componentes.css') }}">
    {{-- Colores del cuadrante que ha elegido el agente (leyenda): solo los ve él. --}}
    <style id="colores-cuadrante">{!! \App\Support\ColoresCuadrante::css(auth()->user()) !!}</style>
    <style>
        /* Botón que despliega un formulario con motivo (rechazar / cancelar). */
        details.accion-motivo > summary { list-style: none; cursor: pointer; display: inline-block; }
        details.accion-motivo > summary::-webkit-details-marker { display: none; }
        details.accion-motivo[open] > summary { opacity: .8; }
        @media (max-width: 640px) { .actions > form, .actions > details { width: 100%; } .actions > form > .btn, .actions > details > summary.btn { width: 100%; text-align: center; display: block; } }
    </style>
</head>
<body>
<div id="app-shell">
    @auth
        <nav class="navbar">
            <div class="navbar-top">
                @unless (request()->routeIs('dashboard'))<a href="{{ route('dashboard') }}" class="nav-volver" data-volver-barra title="Volver a la pantalla anterior" aria-label="Volver a la pantalla anterior"><x-icono nombre="atras" /></a>@endunless
                <a href="{{ route('dashboard') }}" class="navbar-brand @if (auth()->user()->isAdmin() || auth()->user()->isSupervisor() || auth()->user()->esJefePolicia() || auth()->user()->esResponsableCuadrante()) navbar-brand-con-roles @endif">
                    <img src="{{ \App\Support\Recurso::url('images/logo-policia-sa-pobla-sm.png') }}" alt="Escudo Policía Local de Sa Pobla" class="app-logo app-logo-sm" width="36" height="36">
                    <span class="navbar-brand-text">Policía Local · Sa Pobla</span>
                </a>
                <div class="navbar-meta">
                    {{-- Todas las que tenga: el admin que además está en «Responsables del cuadrante» lleva las dos.
                         En el móvil se apilan y usan el texto corto para no montarse sobre el escudo. --}}
                    @php
                        $rolesNav = array_values(array_filter([
                            auth()->user()->isAdmin() ? ['Admin', 'Admin', 'admin', null] : null,
                            ! auth()->user()->isAdmin() && auth()->user()->esJefePolicia() ? ['Jefe de policía', 'Jefe', 'oficial', null] : null,
                            auth()->user()->esResponsableCuadrante() ? ['Resp. cuadrante', 'Resp. cuadr.', 'oficial', 'Responsable del cuadrante']
                                : (! auth()->user()->isAdmin() && auth()->user()->isSupervisor() ? ['Supervisor', 'Superv.', 'oficial', null] : null),
                        ]));
                    @endphp
                    @if ($rolesNav)
                        <span class="nav-roles">
                            @foreach ($rolesNav as [$rolLargo, $rolCorto, $rolClase, $rolTitulo])
                                <span class="nav-rol-badge nav-rol-badge-{{ $rolClase }}" title="{{ $rolTitulo ?? $rolLargo }}"><span class="nav-rol-largo">{{ $rolLargo }}</span><span class="nav-rol-corto" aria-hidden="true">{{ $rolCorto }}</span></span>
                            @endforeach
                        </span>
                    @endif
                    @php $faltaPerfil = auth()->user()->datosPerfilPendientes(); @endphp
                    <a href="{{ route('perfil') }}" class="nav-user nav-user-link" data-perfil-pendiente="{{ count($faltaPerfil) }}"
                       title="{{ $faltaPerfil ? 'Mi perfil: falta '.mb_strtolower(implode(', ', $faltaPerfil)) : 'Mi perfil' }}"
                       aria-label="Mi perfil ({{ auth()->user()->etiqueta() }}){{ $faltaPerfil ? ': falta '.mb_strtolower(implode(', ', $faltaPerfil)) : '' }}"><x-icono nombre="usuario" /> {{ auth()->user()->etiqueta() }}@if ($faltaPerfil)<span class="nav-notif-badge nav-perfil-badge" aria-hidden="true">!</span>@endif</a>
                </div>
            </div>
            <div class="navbar-nav navbar-nav-minimal">
                @php $sinLeer = \App\Http\Controllers\NotificacionController::sinLeer((int) auth()->id()); @endphp
                <a href="{{ route('notificaciones') }}" class="nav-link nav-link-main" style="position:relative" title="Notificaciones" aria-label="Notificaciones{{ $sinLeer ? ' ('.$sinLeer.' sin leer)' : '' }}"><x-icono nombre="campana" />@if ($sinLeer)<span class="nav-notif-badge">{{ $sinLeer > 99 ? '99+' : $sinLeer }}</span>@endif</a>
                <a href="{{ route('dashboard') }}" class="nav-link nav-link-main">Inicio</a>
                <form method="POST" action="{{ route('logout') }}" id="form-logout" style="display:inline">
                    @csrf
                    <button type="submit" class="nav-link nav-link-logout">
                        <span class="nav-logout-full">Cerrar sesión</span>
                        <span class="nav-logout-short">Salir</span>
                    </button>
                </form>
            </div>
        </nav>
    @endauth
    <main id="app">
        @auth
            @if (session('impersonador_id'))
                <div class="container"><div class="alert alert-warning d-flex justify-content-between" style="align-items:center;gap:0.75rem;flex-wrap:wrap" role="status">
                    <span>Estás actuando como <strong>Nº {{ auth()->user()->etiqueta() }}</strong>. Todo lo que hagas quedará a su nombre, y en Auditoría constará que lo hiciste tú.</span>
                    <form method="POST" action="{{ route('impersonacion.salir') }}">@csrf<button class="btn btn-sm btn-primary" type="submit">Volver a mi cuenta</button></form>
                </div></div>
            @endif
            @include('partials.mensajes-generales')
            @include('partials.mensajes')
        @endauth
        @yield('content')
    </main>
</div>
@auth
<script>
(function () {
    var KEY = 'cuadrante-ultimo-uso';
    var AVISO = 'cuadrante-aviso-sesion';
    var LIMITE = @json(\App\Http\Middleware\Inactividad::horas()) * 3600 * 1000;
    var MENSAJE_INACTIVIDAD = @json(\App\Http\Middleware\Inactividad::mensaje());
    var pingCada = 300000;
    var ultimoPing = 0;
    var freno = null;
    var urlPing = @json(route('sesion.actividad'));
    var token = document.querySelector('#form-logout input[name="_token"]');
    token = token ? token.value : '';

    function ahora() { try { localStorage.setItem(KEY, String(Date.now())); } catch (e) {} }
    function leido() {
        try { return Number(localStorage.getItem(KEY) || 0); } catch (e) { return Date.now(); }
    }
    function cerrar(motivo, mensaje) {
        if (window.__cerrandoSesion) return;
        window.__cerrandoSesion = true;
        try {
            localStorage.setItem(AVISO, mensaje);
            localStorage.removeItem(KEY);
        } catch (e) {}
        var f = document.getElementById('form-logout');
        if (!f) { location.href = @json(route('login')); return; }
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'motivo';
        input.value = motivo;
        f.appendChild(input);
        f.submit();
    }
    function ping() {
        var t = Date.now();
        if (t - ultimoPing < pingCada) return;
        ultimoPing = t;
        fetch(urlPing, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' }).then(function (r) {
            if (r.status !== 401) return;
            return r.json().then(function (d) {
                cerrar('inactividad', (d && d.message) || MENSAJE_INACTIVIDAD);
            });
        }).catch(function () {});
    }
    function actividad() {
        if (freno) return;
        freno = setTimeout(function () { freno = null; }, 1000);
        ahora();
        ping();
    }
    ahora();
    ['click', 'keydown', 'mousemove', 'touchstart', 'scroll'].forEach(function (evt) {
        window.addEventListener(evt, actividad, { passive: true });
    });
    document.getElementById('form-logout').addEventListener('submit', function () {
        try { localStorage.removeItem(KEY); } catch (e) {}
    });
    window.addEventListener('storage', function (e) {
        if (e.key !== KEY || e.newValue) return;
        var aviso = '';
        try { aviso = localStorage.getItem(AVISO) || ''; } catch (err) {}
        cerrar(aviso ? 'inactividad' : 'otra', aviso || 'La sesión se ha cerrado en otra pestaña.');
    });
    setInterval(function () {
        if (leido() && Date.now() - leido() > LIMITE) {
            cerrar('inactividad', MENSAJE_INACTIVIDAD);
        }
    }, 10000);
})();
</script>
@endauth
@include('partials.interfaz-js')
@include('partials.autofiltro-js')
@auth
    @include('partials.volver-js')
@endauth
@stack('scripts')
<script>
// Aviso al salir con cambios sin guardar en formularios largos (hojas de servicio, etc.).
document.querySelectorAll('form[data-confirmar-salida]').forEach(function (f) {
    var sucio = false;
    f.addEventListener('input', function () { sucio = true; });
    f.addEventListener('submit', function () { sucio = false; });
    window.addEventListener('beforeunload', function (e) { if (sucio) { e.preventDefault(); e.returnValue = ''; } });
    document.querySelectorAll('form:not([data-confirmar-salida])').forEach(function (o) {
        o.addEventListener('submit', function (e) {
            if (sucio && o.id === 'form-agentes' && o.dataset.confirmado !== '1') {
                e.preventDefault();
                var boton = e.submitter;
                confirmarDialogo('Tienes cambios sin guardar en la hoja. Si continúas se perderán. ¿Continuar?', { boton: 'Continuar', peligro: true }).then(function (si) { if (si) { sucio = false; enviarConfirmado(o, boton); } });
                return;
            }
            delete o.dataset.confirmado;
            if (o.id === 'form-agentes') { sucio = false; }
        });
    });
});
</script>
</body>
</html>
