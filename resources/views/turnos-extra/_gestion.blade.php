{{--
    Gestión de turnos extra (administración y responsables): un resumen con lo que espera, las acciones y, plegado,
    «Turnos por cubrir», «Publicar un turno extra a mano» y la lista de todos los turnos.
--}}
@php
    $cubrir = collect($porCubrir);
    $nPorPublicar = $cubrir->where('pendientes', '>', 0)->count();
    $nConvocados = $cubrir->filter(fn ($t) => $t['pendientes'] === 0 && $t['publicadas'] > 0)->count();
@endphp
<div class="te-resumen" aria-label="Resumen de gestión">
    @if ($puedeRevisar)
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

{{-- Por agente: sus turnos (los que han generado sus ausencias, asignado y apuntado) en la lista de abajo, con un recuento. --}}
<form method="GET" action="{{ route('turnos-extra.index') }}#te-agente-resumen" class="card card-gestion mb-4" id="te-agente-resumen">
    <div class="balance-toolbar">
        <div class="balance-toolbar-field"><label class="form-label" for="te-ver-agente">Ver por agente</label>
            <select class="form-control" id="te-ver-agente" name="agente" onchange="this.form.submit()"><option value="all">Elige un agente…</option>
                @foreach ($agentes as $a)<option value="{{ $a->id }}" @selected((string) $q['agente'] === (string) $a->id)>{{ $a->numero_interno ?: $a->username }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>@endforeach</select></div>
        @if ($filtroAgente)<div class="balance-toolbar-field"><a class="btn btn-sm btn-secondary" href="{{ route('turnos-extra.index') }}">Quitar</a></div>@endif
    </div>
    @if ($filtroAgente && $resumenAgente)
        @php $r = $resumenAgente; $numAg = $filtroAgente->numero_interno ?: $filtroAgente->username; @endphp
        <div class="te-resumen te-resumen-agente" aria-label="Turnos extra de Nº {{ $numAg }}" style="margin-top:0.75rem">
            <div class="te-resumen-caja"><span class="te-resumen-num">{{ $r['generados'] }}</span><span class="te-resumen-texto">generados por sus ausencias</span>
                <span class="te-resumen-pie">{{ $r['plazas'] }} plaza(s) · {{ $r['cubiertas'] }} ya con agente</span></div>
            <div class="te-resumen-caja {{ $r['porPublicar'] ? 'te-resumen-aviso' : '' }}"><span class="te-resumen-num">{{ $r['porPublicar'] }}</span><span class="te-resumen-texto">ausencias suyas por publicar</span>
                <span class="te-resumen-pie">En «Turnos por cubrir»</span></div>
            <div class="te-resumen-caja"><span class="te-resumen-num">{{ $r['asignado'] }}</span><span class="te-resumen-texto">asignado</span><span class="te-resumen-pie">Turnos extra que hace</span></div>
            <div class="te-resumen-caja"><span class="te-resumen-num">{{ $r['apuntado'] }}</span><span class="te-resumen-texto">apuntado sin asignar</span><span class="te-resumen-pie">Esperan el reparto</span></div>
        </div>
        <p class="form-help" style="margin-bottom:0">Los turnos de Nº {{ $numAg }} están en <a href="#te-lista" data-te-abrir="te-lista">«Todos los turnos convocados»</a>, abajo. Con los filtros de estado y fechas de esa lista, el recuento cambia.</p>
    @endif
</form>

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
