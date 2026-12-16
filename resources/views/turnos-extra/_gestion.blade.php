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

@if ($puedeRevisar)
    @include('turnos-extra._por-cubrir')
@endif

@if ($puedeCrear)
    <details class="card card-gestion te-plegable mb-4" id="card-publicar-extra" @if ($crearFecha) open @endif>
        <summary><span>Publicar un turno extra a mano</span><span class="text-muted te-plegable-meta">Un día suelto, de Sa Pobla o de otro municipio, con su plazo</span></summary>
        <div class="te-plegable-body">
            @if ($crearFecha)<p class="aviso-dotacion-nota">Vienes del aviso de dotación. La fecha y el motivo ya están puestos: revisa día o noche y el motivo, y publica el turno extra.</p>@endif
            <form method="POST" action="{{ route('turnos-extra.store') }}" id="te-form" autocomplete="off" @if (! $crearFecha) data-vaciar="1" @endif>
                @csrf
                @include('turnos-extra._campos', ['modo' => 'nuevo', 'd' => array_filter(['fecha' => $crearFecha, 'turno' => $crearTurno ?? null, 'plazas' => $crearFecha ? $crearPlazas : null, 'motivo' => $crearFecha ? $crearMotivo : null]), 'origen' => 'local', 'ref' => null])
                <div class="form-actions"><button class="btn btn-primary" type="submit">Publicar</button></div>
            </form>
        </div>
    </details>
@endif

@include('turnos-extra._lista', ['gestion' => true])
