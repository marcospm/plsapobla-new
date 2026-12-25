@extends('layouts.app')

@section('title', 'Cuadrante mensual · Policía Local de Sa Pobla')

@php
    // /vista: la misma página sin iniciar sesión ($user puede ser null). Se recarga sola cada minuto.
    $publica ??= false;
    $uid = (int) $user?->id;
    $hayGrupo = collect($vista['filas'])->contains(fn ($f) => $f['grupoId'] !== null);
    $ultimoGrupo = false;
    // Quien gestiona: al tocar una celda se abre un panel con lo que puede hacer en ese día.
    $conPanel = $puedeAjustar || $puedeCrearExtra || $puedeBaja;
    // Los avisos «!» de dotación baja, solo para quien gestiona (supervisor, admin, responsable del cuadrante o quien crea turnos extra);
    // la fila de totales (p. ej. 2/3) la ve todo el mundo.
    $verAvisosDotacion = ! $publica && ($puedeAjustar || $puedeCrearExtra || $user->isSupervisor());
@endphp

@section('content')
<div class="container-wide">
<div class="cuadrante-mensual-page cuadrante-imprimible">
    <div class="cuadrante-mensual-header d-flex justify-content-between mb-4 no-pdf">
        <div class="cuadrante-mensual-header-text">
            <h1>Cuadrante mensual</h1>
            @include('partials.actualizado')
        </div>
        <div class="cuadrante-mensual-actions d-flex gap-2 no-print">
            @if ($user)
                <a href="{{ route('cuadrante', ['mes' => $vista['mes'], 'mine' => 1]) }}" class="btn btn-primary" title="Ver solo tus turnos">Mi cuadrante</a>
            @else
                <a href="{{ route('login') }}" class="btn btn-primary">Entrar en la app</a>
            @endif
            <button type="button" class="btn btn-secondary" id="cuad-pdf" data-orientacion="landscape" data-archivo="Cuadrante plantel {{ $vista['mes'] }}.pdf">Descargar PDF</button>
        </div>
    </div>

    @include('partials.selector-mes', $publica ? ['accionMes' => route('vista'), 'urlMes' => fn (string $mes) => route('vista', ['mes' => $mes])] : [])

    <p class="cuadrante-scroll-hint no-print">↔ Desliza horizontalmente para ver todos los días del mes.</p>
    <p class="text-muted no-print cuadrante-dia-filter-help">Toca un día para ver solo esa columna y quién trabaja ese día. Vuelve a tocarlo para mostrar todo.</p>

    <div class="cuadrante-mensual-wrapper">
        <h2 class="cuadrante-mensual-titulo">{{ $vista['monthLabel'] }}</h2>
        <table class="cuadrante-mensual-grid">
            <thead>
            <tr>
                <th class="col-agente">Agente</th>
                @foreach ($vista['columnas'] as $col)
                    @php
                        $dot = $col['dotacion'] ?? ['partes' => [], 'texto' => ''];
                        $bajo = $verAvisosDotacion && count($dot['partes']) > 0;
                        $aviso = $dot['texto'];
                        $turnoAviso = count($dot['partes']) === 1 ? $dot['partes'][0]['turno'] : null;
                    @endphp
                    <th data-day="{{ $col['day'] }}" @class(['col-dia', 'dia-sabado' => $col['isSabado'], 'dia-domingo' => $col['isDomingo'], 'dia-hoy' => $col['isHoy'], 'dia-dotacion-baja' => $bajo]) @if ($bajo) title="{{ $aviso }}" @endif>
                        <button type="button" class="dia-toggle-btn" data-day="{{ $col['day'] }}" title="Filtrar por día {{ $col['day'] }}">
                            <div>{{ $col['day'] }}</div>
                        </button>
                        @if ($bajo)
                            @if ($puedeCrearExtra)
                                <a href="{{ route('turnos-extra.index', array_filter(['crearFecha' => $col['fecha'], 'crearTurno' => $turnoAviso])) }}" class="dia-dotacion-link" title="Crear turno extra. {{ $aviso }}">!</a>
                            @else
                                <span class="dia-dotacion-marca" title="{{ $aviso }}">!</span>
                            @endif
                        @endif
                        <div class="col-dia-inicial">{{ $col['inicial'] }}</div>
                    </th>
                @endforeach
            </tr>
            </thead>
            <tbody>
            @forelse ($vista['filas'] as $fila)
                @php $gid = $fila['grupoId']; @endphp
                @if ($hayGrupo && $gid !== $ultimoGrupo)
                    <tr class="fila-grupo" data-grupo="{{ $gid ?? 'sin' }}">
                        <td class="col-agente col-grupo">{{ $gid === null ? 'Sin grupo' : 'Grupo '.$gid }}</td>
                        @foreach ($vista['columnas'] as $col)
                            <td data-day="{{ $col['day'] }}" class="col-celda col-grupo-fill"></td>
                        @endforeach
                    </tr>
                    @php $ultimoGrupo = $gid; @endphp
                @endif
                <tr @class(['fila-mia' => $fila['policiaId'] === $uid]) data-policia="{{ $fila['policiaId'] }}">
                    <td class="col-agente">{{ $fila['numeroInterno'] }}</td>
                    @foreach ($vista['columnas'] as $col)
                        @php $celda = $fila['celdas'][$col['day']]; @endphp
                        @if (!$celda)
                            <td data-day="{{ $col['day'] }}" class="col-celda celda-vacia">—</td>
                        @else
                            <td data-day="{{ $col['day'] }}"
                                @if (! preg_match('/\bcelda-(libre|vacia|vacaciones|baja|permiso|ap|compensacion)\b/', $celda['clase'])) data-trabaja="1" @endif
                                class="col-celda {{ $celda['clase'] }}{{ count($celda['partes'] ?? []) > 1 ? ' is-combo' : '' }}{{ ! empty($celda['manual']) ? ' celda-ajuste-manual' : '' }}"
                                @if ($estilo = \App\Support\CuadranteMensual::estiloCombo($celda)) style="{{ $estilo }}" @endif
                                title="{{ $celda['title'] }}">@if ($conPanel)<a href="{{ $puedeAjustar ? route('cuadrantes.ajuste', ['policia' => $fila['policiaId'], 'fecha' => $col['fecha']]) : '#' }}" class="celda-enlace js-celda" data-policia="{{ $fila['policiaId'] }}" data-numero="{{ $fila['numeroInterno'] }}" data-fecha="{{ $col['fecha'] }}" data-codigo="{{ $celda['codigo'] }}" data-detalle="{{ trim($celda['title'] ?? '') }}">{{ $celda['codigo'] }}</a>@else{{ $celda['codigo'] }}@endif</td>
                        @endif
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ $vista['daysInMonth'] + 1 }}">Sin datos este mes.</td></tr>
            @endforelse

            <tr id="cuad-nadie" style="display:none"><td colspan="{{ $vista['daysInMonth'] + 1 }}" class="text-muted">Nadie de servicio este día.</td></tr>

            @if (count($vista['caps']))
                <tr class="fila-grupo fila-cap" data-grupo="cap">
                    <td class="col-agente col-grupo">Cap de Policia</td>
                    @foreach ($vista['columnas'] as $col)
                        <td data-day="{{ $col['day'] }}" class="col-celda col-grupo-fill"></td>
                    @endforeach
                </tr>
                @foreach ($vista['caps'] as $cap)
                    <tr @class(['fila-cap', 'fila-mia' => (int) $cap['policia_id'] === $uid]) data-policia="{{ $cap['policia_id'] }}" data-grupo="cap">
                        <td class="col-agente" title="Cap de Policia">{{ $cap['numero_interno'] ?: ($cap['nombre'] ?: 'CP') }}</td>
                        @foreach ($vista['columnas'] as $col)
                            <td data-day="{{ $col['day'] }}" data-trabaja="1" class="col-celda celda-cap" title="Cap de Policia">CP</td>
                        @endforeach
                    </tr>
                @endforeach
            @endif
            </tbody>
            @if (count($vista['filas']))
                <tfoot class="cuadrante-totales">
                @foreach (['dia', 'noche'] as $turnoTotal)
                    <tr>
                        <th class="col-agente" scope="row" title="Policías de servicio en el turno de {{ \App\Support\CuadranteMensual::labelTurno($turnoTotal) }} frente al mínimo">{{ \App\Support\CuadranteMensual::codigo($turnoTotal) }} de servicio</th>
                        @foreach ($vista['columnas'] as $col)
                            @php $tot = $col['dotacion']['totales'][$turnoTotal] ?? null; @endphp
                            @if (! $tot)
                                <td data-day="{{ $col['day'] }}" class="total-sin" title="Nadie programado en este turno">—</td>
                            @else
                                @php $estadoTot = \App\Services\PanelInicioService::estado($tot['disponibles'], $tot['minimo']); @endphp
                                <td data-day="{{ $col['day'] }}" class="total-{{ $estadoTot }}" title="{{ \App\Support\CuadranteMensual::labelTurno($turnoTotal) }}: {{ $tot['disponibles'] }} de servicio (mínimo {{ $tot['minimo'] }})">
                                    @if ($estadoTot === 'bajo' && $puedeCrearExtra)<a href="{{ route('turnos-extra.index', ['crearFecha' => $col['fecha'], 'crearTurno' => $turnoTotal]) }}" title="Crear turno extra">{{ $tot['disponibles'] }}/{{ $tot['minimo'] }}</a>@else{{ $tot['disponibles'] }}/{{ $tot['minimo'] }}@endif
                                </td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
                </tfoot>
            @endif
        </table>
    </div>

    @include('partials.leyenda', ['clase' => 'no-print', 'general' => true, 'conCap' => count($vista['caps']) > 0, 'dotacion' => $verAvisosDotacion, 'puedeCrearExtra' => $puedeCrearExtra])

    @if ($conPanel)
        <dialog class="panel-celda" id="panel-celda" aria-labelledby="panel-celda-titulo">
            <div class="panel-celda-cab">
                <div><h2 id="panel-celda-titulo"></h2><p class="text-muted texto-peq m-0" id="panel-celda-detalle"></p></div>
                <button type="button" class="panel-celda-cerrar" id="panel-celda-cerrar" aria-label="Cerrar">×</button>
            </div>
            <div class="panel-celda-cuerpo">
                <div class="panel-celda-acciones">
                    @if ($puedeAjustar)<a class="btn btn-primary" id="pc-ajustar" href="#">Ajustar este día</a>@endif
                    @if ($puedeAjustar)<a class="btn btn-secondary" id="pc-horario" href="#" hidden>Cambiar horario de la jornada</a>@endif
                    @if ($puedeBaja)<a class="btn btn-secondary" id="pc-baja" href="#">Registrar baja</a>@endif
                    @if ($puedeCrearExtra)<a class="btn btn-secondary" id="pc-extra" href="#">Crear turno extra</a>@endif
                </div>
                @if ($puedeAjustar)
                    <h3 class="tarjeta-titulo">Historial de este día</h3>
                    <ul class="panel-celda-historial" id="pc-historial"></ul>
                @endif
            </div>
        </dialog>
    @endif
</div>
</div>
@endsection

@include('cuadrante._pdf')
@include('cuadrante._imprimir')

@push('scripts')
<script>
// Filtro por día: al tocar la cabecera se muestra solo esa columna y solo quien trabaja ese día
// (los grupos que libran desaparecen).
(function () {
    var tabla = document.querySelector('.cuadrante-mensual-grid');
    if (!tabla) return;
    var activo = null;
    var publica = @json($publica);
    var automatico = false; // abierto en hoy sin que nadie lo toque: mañana tiene que abrirse en mañana
    tabla.querySelectorAll('.dia-toggle-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var day = btn.getAttribute('data-day');
            activo = activo === day ? null : day;
            tabla.querySelectorAll('[data-day]').forEach(function (el) {
                if (el.classList.contains('dia-toggle-btn')) return;
                el.style.display = !activo || el.getAttribute('data-day') === activo ? '' : 'none';
            });
            var cabecera = null, alguno = false, nadie = true;
            var cerrar = function () { if (cabecera) cabecera.style.display = !activo || alguno ? '' : 'none'; };
            tabla.querySelectorAll('tbody tr').forEach(function (tr) {
                if (tr.classList.contains('fila-grupo')) { cerrar(); cabecera = tr; alguno = false; return; }
                if (!tr.hasAttribute('data-policia')) return;
                var trabaja = !activo || !!tr.querySelector('td[data-day="' + activo + '"][data-trabaja]');
                tr.style.display = trabaja ? '' : 'none';
                if (trabaja) { alguno = true; nadie = false; }
            });
            cerrar();
            document.getElementById('cuad-nadie').style.display = activo && nadie ? '' : 'none';
            tabla.classList.toggle('is-dia-filtrado', !!activo);
            if (publica) { // al recargarse sola, sigue en lo que se estaba viendo
                var url = new URL(location.href);
                if (automatico) url.searchParams.delete('dia'); else url.searchParams.set('dia', activo || 'todos');
                history.replaceState({}, '', url);
            }
        });
    });
    // Se abre ya filtrado: en el día de ?dia= (p. ej. desde «Mi cuadrante») o, en el móvil, en el de hoy.
    var pedido = new URLSearchParams(location.search).get('dia');
    var hoy = tabla.querySelector('th.dia-hoy');
    var inicial = pedido ? tabla.querySelector('.dia-toggle-btn[data-day="' + Number(pedido) + '"]')
        : (hoy && window.matchMedia('(max-width: 767px)').matches ? hoy.querySelector('.dia-toggle-btn') : null);
    if (inicial) { automatico = !pedido; inicial.click(); automatico = false; }
    if (publica) {
        // Mientras se prepara el PDF no se recarga.
        var recargar = function () { if (!document.querySelector('.exportando-pdf')) location.reload(); };
        setInterval(recargar, 60000);
        document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') recargar(); });
    }
})();

// Panel de una celda: ajustar, registrar baja, crear turno extra y ver lo que ha pasado ese día.
(function () {
    var panel = document.getElementById('panel-celda');
    if (!panel || typeof panel.showModal !== 'function') return; // sin <dialog>, el enlace lleva al ajuste como siempre
    var urls = {
        ajuste: @json(route('cuadrantes.ajuste')),
        baja: @json(route('bajas.create')),
        extra: @json(route('turnos-extra.index')),
        historial: @json(route('cuadrantes.historial'))
    };
    var fechaLarga = function (f) { var p = f.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; };
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    document.getElementById('panel-celda-cerrar').addEventListener('click', function () { panel.close(); });
    panel.addEventListener('click', function (e) { if (e.target === panel) panel.close(); });
    document.querySelectorAll('.js-celda').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            var pid = a.getAttribute('data-policia'), f = a.getAttribute('data-fecha'), cod = a.getAttribute('data-codigo');
            document.getElementById('panel-celda-titulo').textContent = 'Nº ' + a.getAttribute('data-numero') + ' · ' + fechaLarga(f) + ' · ' + cod;
            document.getElementById('panel-celda-detalle').textContent = a.getAttribute('data-detalle') || '';
            var q = '?policia=' + encodeURIComponent(pid) + '&fecha=' + encodeURIComponent(f);
            var aj = document.getElementById('pc-ajustar'); if (aj) aj.href = urls.ajuste + q;
            // Solo en un día con un único turno de Día o Tarde.
            var ho = document.getElementById('pc-horario');
            if (ho) { ho.hidden = cod !== 'D' && cod !== 'T'; ho.href = urls.ajuste + q + '&horario=1'; }
            var bj = document.getElementById('pc-baja'); if (bj) bj.href = urls.baja + '?policia=' + encodeURIComponent(pid) + '&fecha=' + encodeURIComponent(f);
            var turno = /^D/.test(cod) ? 'dia' : (/^T/.test(cod) ? 'noche' : '');
            var ex = document.getElementById('pc-extra'); if (ex) ex.href = urls.extra + '?crearFecha=' + encodeURIComponent(f) + (turno ? '&crearTurno=' + turno : '') + '#card-publicar-extra';
            var lista = document.getElementById('pc-historial');
            if (lista) {
                lista.innerHTML = '<li class="text-muted">Cargando…</li>';
                fetch(urls.historial + q, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
                    lista.innerHTML = d.items && d.items.length ? d.items.map(function (h) {
                        return '<li><span class="text-muted">' + esc(h.cuando) + '</span> · ' + (h.url ? '<a href="' + esc(h.url) + '">' + esc(h.texto) + '</a>' : esc(h.texto)) + '</li>';
                    }).join('') : '<li class="text-muted">Sin ajustes ni solicitudes para este día.</li>';
                }).catch(function () { lista.innerHTML = '<li class="text-muted">No se ha podido cargar el historial.</li>'; });
            }
            panel.showModal();
        });
    });
})();
</script>
@endpush
