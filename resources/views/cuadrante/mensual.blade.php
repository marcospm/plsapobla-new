@extends('layouts.app')

@section('title', 'Cuadrante mensual · Policía Local de Sa Pobla')

@php
    // /vista: la misma página sin iniciar sesión ($user puede ser null). Se recarga sola cada minuto.
    $publica ??= false;
    $uid = (int) $user?->id;
    $hayGrupo = collect($vista['filas'])->contains(fn ($f) => $f['grupoId'] !== null);
    $ultimoGrupo = false;
    // Con sesión, al tocar una celda se abre un panel con el detalle de ese día; quien gestiona, además, con lo que puede hacer en él.
    $conPanel = ! $publica;
    $gestionaDias = $puedeAjustar || $puedeCrearExtra || $puedeBaja;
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
    <p class="text-muted no-print cuadrante-dia-filter-help">Toca un día para ver solo esa columna y quién trabaja ese día. Vuelve a tocarlo para mostrar todo.@if ($conPanel) Toca la casilla de un agente para ver su turno de ese día.@endif</p>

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
                                title="{{ $celda['title'] }}">@if ($conPanel)<a href="{{ $puedeAjustar ? route('cuadrantes.ajuste', ['policia' => $fila['policiaId'], 'fecha' => $col['fecha']]) : '#' }}" class="celda-enlace js-celda" data-policia="{{ $fila['policiaId'] }}" data-numero="{{ $fila['numeroInterno'] }}" data-fecha="{{ $col['fecha'] }}" data-codigo="{{ $celda['codigo'] }}" data-estado="{{ \App\Support\CuadranteMensual::estadoDia($celda['clase']) }}" data-detalle="{{ trim($celda['title'] ?? '') }}" @if ($aj = $celda['ajuste'] ?? null) data-antes="{{ $aj['antes'] }}" data-ahora="{{ trim(str_replace(' · Ajuste manual'.($aj['motivo'] !== '' ? ': '.$aj['motivo'] : ''), '', $celda['title'] ?? '')) }}" data-motivo="{{ $aj['motivo'] }}" data-movido="{{ $aj['movido'] }}" @endif @if ($puedeAjustar && $computo = \App\Support\Prioridad::textoDia($computoDia[$fila['policiaId'].'|'.$col['fecha']] ?? null, \App\Support\CuadranteMensual::estadoDia($celda['clase']))) data-computo="{{ $computo }}" @endif>{{ $celda['codigo'] }}</a>@else{{ $celda['codigo'] }}@endif</td>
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
                <div><h2 id="panel-celda-titulo"></h2><p @class(['m-0', 'text-muted texto-peq' => $gestionaDias]) id="panel-celda-detalle"></p>
                    <dl class="panel-celda-ajuste" id="pc-ajuste" hidden><dt>Antes</dt><dd id="pc-antes"></dd><dt>Ahora</dt><dd id="pc-ahora"></dd><dt>Motivo</dt><dd id="pc-motivo"></dd><dt>Turno movido</dt><dd id="pc-movido"></dd></dl></div>
                <button type="button" class="panel-celda-cerrar" id="panel-celda-cerrar" aria-label="Cerrar">×</button>
            </div>
            <div class="panel-celda-cuerpo">
                <p class="computo-dia" id="pc-computo" hidden></p>
                {{-- Solo sale lo que se puede hacer según lo que lleva el día (data-para). --}}
                @if ($gestionaDias)
                <div class="acciones-dia panel-celda-acciones">
                    @if ($puedeAjustar)
                        <a class="btn btn-primary" id="pc-solicitud" href="#" hidden>Ver la solicitud<small>Para consultarla o cancelarla</small></a>
                        <a class="btn btn-secondary" id="pc-ajustar" data-para="ausente" href="#">Cambiar este día<small>Ponerle a trabajar, otra ausencia o libre</small></a>
                        <a class="btn btn-primary" id="pc-trabajar" data-para="libre" href="#">Ponerle a trabajar<small>Turno extra, horas sueltas o un turno que se mueve</small></a>
                        <a class="btn btn-primary" id="pc-horas" data-para="trabaja" href="#">Añadir horas extra<small>Horas de más, además de su turno</small></a>
                        <a class="btn btn-secondary" id="pc-turno" data-para="trabaja" href="#">Cambiar turno u horario<small>Día, Tarde u otras horas</small></a>
                        <a class="btn btn-secondary" id="pc-ausencia" data-para="trabaja" href="#">Poner una ausencia<small>Baja, AP, vacaciones, compensación o permiso</small></a>
                        <a class="btn btn-secondary" id="pc-libre" data-para="trabaja" href="#">Dejarlo libre<small>Sin servicio ese día</small></a>
                    @elseif ($puedeBaja)
                        <a class="btn btn-primary" id="pc-baja" data-para="trabaja" href="#">Registrar baja</a>
                    @endif
                    @if ($puedeCrearExtra)<a class="btn btn-secondary" id="pc-extra" href="#">Convocar un turno extra para la plantilla<small>Se apunta quien quiera hacerlo</small></a>@endif
                </div>
                @endif
                @if ($puedeAjustar)
                    <div class="panel-celda-pie">
                        <details id="pc-historial-caja"><summary>Historial de este día <span id="pc-historial-n"></span></summary>
                            <ul class="panel-celda-historial" id="pc-historial"></ul>
                        </details>
                    </div>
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
        // Cada 5 minutos y solo si se está viendo; al volver a la pestaña, si ya lleva más de uno. Mientras se prepara el PDF, no.
        var abierta = Date.now();
        var recargar = function () { if (document.visibilityState === 'visible' && !document.querySelector('.exportando-pdf')) location.reload(); };
        setInterval(recargar, 300000);
        document.addEventListener('visibilitychange', function () { if (Date.now() - abierta > 60000) recargar(); });
    }
})();

// Panel de una celda: qué turno lleva ese día y, para quien gestiona, lo que se puede hacer con él y lo que ha pasado.
(function () {
    var panel = document.getElementById('panel-celda');
    if (!panel || typeof panel.showModal !== 'function') return; // sin <dialog>, el enlace lleva al ajuste como siempre
    var urls = {
        ajuste: @json(route('cuadrantes.ajuste')),
        horas: @json(route('cuadrantes.horas')),
        baja: @json(route('bajas.create')),
        extra: @json(route('turnos-extra.index')),
        historial: @json(route('cuadrantes.historial'))
    };
    var fechaLarga = function (f) {
        var p = f.split('-');
        return ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'][new Date(p[0], p[1] - 1, p[2]).getDay()] + ' ' + p[2] + '/' + p[1] + '/' + p[0];
    };
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    document.getElementById('panel-celda-cerrar').addEventListener('click', function () { panel.close(); });
    panel.addEventListener('click', function (e) { if (e.target === panel) panel.close(); });
    document.querySelectorAll('.js-celda').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            var pid = a.getAttribute('data-policia'), f = a.getAttribute('data-fecha'), cod = a.getAttribute('data-codigo');
            document.getElementById('panel-celda-titulo').textContent = 'Nº ' + a.getAttribute('data-numero') + ' · ' + fechaLarga(f);
            document.getElementById('panel-celda-detalle').textContent = a.hasAttribute('data-antes') ? 'Cambiado a mano' : (a.getAttribute('data-detalle') || cod);
            document.getElementById('pc-ajuste').hidden = !a.hasAttribute('data-antes');
            ['antes', 'ahora', 'motivo', 'movido'].forEach(function (d) {
                var dd = document.getElementById('pc-' + d), texto = a.getAttribute('data-' + d) || '';
                dd.textContent = d === 'movido' && texto ? 'Con el ' + texto : (d === 'motivo' && !texto ? 'Sin motivo' : texto);
                dd.hidden = dd.previousElementSibling.hidden = !dd.textContent;
            });
            var q = '?policia=' + encodeURIComponent(pid) + '&fecha=' + encodeURIComponent(f);
            var estado = a.getAttribute('data-estado');
            var computo = document.getElementById('pc-computo');
            computo.textContent = a.getAttribute('data-computo') || '';
            computo.hidden = !computo.textContent;
            computo.classList.toggle('suma', computo.textContent.indexOf('Suma') === 0);
            panel.querySelectorAll('[data-para]').forEach(function (b) { b.hidden = b.getAttribute('data-para').split(' ').indexOf(estado) < 0; });
            var destinos = { 'pc-ajustar': urls.ajuste + q, 'pc-horas': urls.horas + q, 'pc-trabajar': urls.ajuste + q + '&accion=trabajar',
                'pc-turno': urls.ajuste + q + '&accion=turno', 'pc-ausencia': urls.ajuste + q + '&accion=ausencia', 'pc-libre': urls.ajuste + q + '&accion=libre' };
            Object.keys(destinos).forEach(function (id) { var b = document.getElementById(id); if (b) b.href = destinos[id]; });
            var sol = document.getElementById('pc-solicitud'); if (sol) sol.hidden = true;
            var bj = document.getElementById('pc-baja'); if (bj) bj.href = urls.baja + '?policia=' + encodeURIComponent(pid) + '&fecha=' + encodeURIComponent(f);
            var turno = /^D/.test(cod) ? 'dia' : (/^T/.test(cod) ? 'noche' : '');
            var ex = document.getElementById('pc-extra'); if (ex) ex.href = urls.extra + '?crearFecha=' + encodeURIComponent(f) + (turno ? '&crearTurno=' + turno : '') + '#card-publicar-extra';
            var lista = document.getElementById('pc-historial');
            if (lista) {
                var caja = document.getElementById('pc-historial-caja'), n = document.getElementById('pc-historial-n'), pedido = panel.dataset.pedido = q;
                caja.open = false; n.textContent = '';
                lista.innerHTML = '<li class="text-muted">Cargando…</li>';
                fetch(urls.historial + q, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
                    if (panel.dataset.pedido !== pedido) return; // ya se ha abierto otro día
                    n.textContent = '(' + (d.items || []).length + ')';
                    if (d.solicitud && estado === 'ausente') { sol.href = d.solicitud; sol.hidden = false; }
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
