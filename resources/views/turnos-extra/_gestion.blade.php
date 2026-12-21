{{--
    Gestión de turnos extra (administración y responsables): un resumen con lo que espera, las acciones y, plegado,
    «Turnos por cubrir», «Publicar un turno extra a mano» y la lista de todos los turnos.
--}}
@php
    $cubrir = collect($porCubrir);
    $nPorPublicar = $cubrir->where('pendientes', '>', 0)->count();
    $nConvocados = $cubrir->filter(fn ($t) => $t['pendientes'] === 0 && $t['publicadas'] > 0)->count();
    // Para cuadrar: policías que faltan en los turnos bajo mínimo (= plazas por publicar + ya convocadas sin asignar), y por qué.
    $bajos = $cubrir->where('bajo', true);
    $plazasPorPublicar = (int) $bajos->sum('pendientes');
    $plazasConvocadas = (int) $bajos->sum(fn ($t) => min($t['publicadas'], max(0, $t['minimo'] - $t['disponibles'])));
    $faltanPolicias = $plazasPorPublicar + $plazasConvocadas;
    $porMotivo = $bajos->flatMap(fn ($t) => $t['ausentes'])->map(fn ($a) => \Illuminate\Support\Str::after($a, ' · '))->countBy()->sortDesc();
    $sinAusencia = max(0, $faltanPolicias - $porMotivo->sum());
@endphp
<div class="te-resumen" aria-label="Resumen de gestión">
    @if ($puedeRevisar)
        <a class="te-resumen-caja te-resumen-cuadre {{ $plazasPorPublicar ? 'te-resumen-aviso' : '' }}" href="#card-por-cubrir" data-te-abrir="card-por-cubrir" id="te-cuadre"
            title="Policías que faltan para llegar al mínimo en todos los turnos del cuadrante">
            <span class="te-resumen-num">{{ $faltanPolicias }}</span>
            <span class="te-resumen-texto">policías faltan en turnos bajo mínimo</span>
            <span class="te-resumen-pie">{{ $plazasPorPublicar }} plazas por publicar · {{ $plazasConvocadas }} convocadas sin asignar</span>
            @if ($faltanPolicias)
                <span class="te-resumen-pie te-cuadre-motivos">Faltan por: {{ $porMotivo->map(fn ($n, $m) => mb_strtolower($m).' '.$n)->implode(' · ') }}{{ $sinAusencia ? ($porMotivo->isNotEmpty() ? ' · ' : '')."otros (policía tutor, grupo corto) {$sinAusencia}" : '' }}</span>
            @endif
        </a>
        <a class="te-resumen-caja {{ $nPorPublicar ? 'te-resumen-aviso' : '' }}" href="#card-por-cubrir" data-te-abrir="card-por-cubrir">
            <span class="te-resumen-num">{{ $nPorPublicar }}</span>
            <span class="te-resumen-texto">por publicar</span>
            <span class="te-resumen-pie">Turnos por cubrir →</span>
        </a>
        <a class="te-resumen-caja" href="#{{ $nConvocados ? 'card-plazo' : 'card-por-cubrir' }}" data-te-abrir="{{ $nConvocados ? 'card-plazo' : 'card-por-cubrir' }}">
            <span class="te-resumen-num">{{ $nConvocados }}</span>
            <span class="te-resumen-texto">convocado(s) sin asignar</span>
            <span class="te-resumen-pie">Cambiar el plazo →</span>
        </a>
    @endif
    @if ($puedeRepartir)
        <a class="te-resumen-caja {{ $porRepartir ? 'te-resumen-aviso' : '' }}" href="{{ route('turnos-extra.reparto') }}">
            <span class="te-resumen-num">{{ $porRepartir }}</span>
            <span class="te-resumen-texto">por repartir</span>
            <span class="te-resumen-pie">Repartir turnos extra →</span>
        </a>
    @endif
    @if ($puedeCrear)
        <a class="te-resumen-caja {{ $hojasPendientes ? 'te-resumen-aviso' : '' }}" href="{{ route('hojas.pendientes') }}">
            <span class="te-resumen-num">{{ $hojasPendientes }}</span>
            <span class="te-resumen-texto">hoja(s) por procesar</span>
            <span class="te-resumen-pie">Hojas pendientes →</span>
        </a>
    @endif
</div>

<div class="d-flex gap-2 mb-4" style="flex-wrap:wrap">
    @if ($puedeCrear)<a href="#card-publicar-extra" class="btn btn-gestion" data-te-abrir="card-publicar-extra">+ Publicar un turno a mano</a>@endif
    <a href="{{ route('prioridad.index') }}" class="btn btn-secondary">Prioridad horas extra</a>
</div>

{{--
    Por agente: se escribe el número o el nombre y se elige de la lista. Sale su recuento y se filtran «Turnos por cubrir»
    (los turnos en que falta él) y «Todos los turnos convocados» (los que cubren sus ausencias, asignado y apuntado).
--}}
@php
    $etiquetaAgente = fn ($a) => ($a->numero_interno ?: $a->username).($a->nombre ? ' · '.$a->nombre : '');
@endphp
<form method="GET" action="{{ route('turnos-extra.index') }}#te-agente-resumen" class="card card-gestion mb-4 te-por-agente" id="te-agente-resumen">
    <div class="te-por-agente-cab">
        <label class="form-label" for="te-ver-agente-texto">Ver por agente</label>
        <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:center">
            <input class="form-control" type="search" id="te-ver-agente-texto" list="te-ver-agente-lista" autocomplete="off" style="max-width:22rem"
                placeholder="Escribe el número o el nombre…" value="{{ $filtroAgente ? $etiquetaAgente($filtroAgente) : '' }}" aria-describedby="te-ver-agente-ayuda">
            <datalist id="te-ver-agente-lista">
                @foreach ($agentes as $a)<option value="{{ $etiquetaAgente($a) }}" data-id="{{ $a->id }}"></option>@endforeach
            </datalist>
            <input type="hidden" name="agente" id="te-ver-agente" value="{{ $filtroAgente?->id ?? 'all' }}">
            <button type="submit" class="btn btn-sm btn-primary">Ver</button>
            @if ($filtroAgente)<a class="btn btn-sm btn-secondary" href="{{ route('turnos-extra.index') }}#te-agente-resumen">Quitar</a>@endif
        </div>
        <p class="form-help" id="te-ver-agente-ayuda" style="margin:0.35rem 0 0">@if ($filtroAgente)Las listas de abajo solo muestran lo de Nº {{ $filtroAgente->numero_interno ?: $filtroAgente->username }}.@else Todo lo de un agente: turnos extra que han generado sus ausencias, los que le faltan por publicar, y dónde está asignado o apuntado.@endif</p>
        <p class="text-danger" id="te-ver-agente-error" style="margin:0.35rem 0 0" hidden>No hay ningún agente con ese número o nombre: elígelo de la lista.</p>
    </div>
    @if ($filtroAgente && $resumenAgente)
        @php $r = $resumenAgente; $numAg = $filtroAgente->numero_interno ?: $filtroAgente->username; @endphp
        <div class="te-resumen te-resumen-agente" aria-label="Turnos extra de Nº {{ $numAg }}" style="margin-top:0.75rem">
            <a class="te-resumen-caja" href="#te-lista" data-te-abrir="te-lista"><span class="te-resumen-num">{{ $r['generados'] }}</span><span class="te-resumen-texto">generados por sus ausencias</span>
                <span class="te-resumen-pie">{{ $r['plazas'] }} plaza(s) · {{ $r['cubiertas'] }} ya con agente →</span></a>
            <a class="te-resumen-caja {{ $r['porPublicar'] ? 'te-resumen-aviso' : '' }}" href="#card-por-cubrir" data-te-abrir="card-por-cubrir"><span class="te-resumen-num">{{ $r['porPublicar'] }}</span><span class="te-resumen-texto">ausencias suyas por publicar</span>
                <span class="te-resumen-pie">Turnos por cubrir →</span></a>
            <a class="te-resumen-caja" href="#te-lista" data-te-abrir="te-lista"><span class="te-resumen-num">{{ $r['asignado'] }}</span><span class="te-resumen-texto">asignado</span><span class="te-resumen-pie">Turnos extra que hace →</span></a>
            <a class="te-resumen-caja" href="#te-lista" data-te-abrir="te-lista"><span class="te-resumen-num">{{ $r['apuntado'] }}</span><span class="te-resumen-texto">apuntado sin asignar</span><span class="te-resumen-pie">Esperan el reparto →</span></a>
        </div>
        <p class="form-help" style="margin-bottom:0">Con los filtros de estado y fechas de «Todos los turnos convocados», el recuento cambia.</p>
    @endif
</form>
<script>
(function () {
    var texto = document.getElementById('te-ver-agente-texto'), id = document.getElementById('te-ver-agente'), error = document.getElementById('te-ver-agente-error');
    if (!texto) return;
    var opciones = Array.prototype.slice.call(document.querySelectorAll('#te-ver-agente-lista option'));
    // Coincide con la etiqueta exacta, o con el número escrito solo («105»).
    function buscar(v) {
        v = v.trim().toLowerCase();
        if (!v) return null;
        return opciones.find(function (o) { return o.value.toLowerCase() === v; })
            || opciones.find(function (o) { return o.value.split(' · ')[0].toLowerCase() === v; })
            || (function () { var f = opciones.filter(function (o) { return o.value.toLowerCase().indexOf(v) !== -1; }); return f.length === 1 ? f[0] : null; })();
    }
    texto.addEventListener('input', function () {
        error.hidden = true;
        var o = opciones.find(function (o) { return o.value === texto.value; });
        if (o) { id.value = o.getAttribute('data-id'); texto.form.submit(); }
    });
    texto.form.addEventListener('submit', function (e) {
        if (!texto.value.trim()) { id.value = 'all'; return; }
        var o = buscar(texto.value);
        if (!o) { e.preventDefault(); error.hidden = false; texto.focus(); return; }
        id.value = o.getAttribute('data-id');
    });
})();
</script>

@if ($puedeRevisar)
    @include('turnos-extra._por-cubrir')
@endif

@if ($puedeCrear)
    <details class="card card-gestion te-plegable mb-4" id="card-publicar-extra" @if ($crearFecha) open @endif>
        <summary><span>Publicar un turno extra a mano</span><span class="text-muted te-plegable-meta">Un día suelto, de Sa Pobla o de otro municipio, con su plazo</span></summary>
        <div class="te-plegable-body">
            @if ($crearFecha)<p class="aviso-dotacion-nota">Vienes del aviso de dotación. La fecha y el motivo ya están puestos: revisa día o tarde y el motivo, y publica el turno extra.</p>@endif
            <form method="POST" action="{{ route('turnos-extra.store') }}" id="te-form" autocomplete="off" @if (! $crearFecha) data-vaciar="1" @endif>
                @csrf
                @include('turnos-extra._campos', ['modo' => 'nuevo', 'd' => array_filter(['fecha' => $crearFecha, 'turno' => $crearTurno ?? null, 'plazas' => $crearFecha ? $crearPlazas : null, 'motivo' => $crearFecha ? $crearMotivo : null]), 'origen' => 'local', 'ref' => null])
                <div class="form-actions"><button class="btn btn-primary" type="submit">Publicar</button></div>
            </form>
        </div>
    </details>
@endif

@include('turnos-extra._lista', ['gestion' => true])
