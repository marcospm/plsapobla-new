@extends('layouts.app')

@section('title', $cfg['titulo'].' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>{{ $cfg['titulo'] }}</h1>
            @if ($resumen)<p class="text-muted">{!! $resumen !!}</p>@endif
            @if (($pendientes ?? collect())->count())
                <p class="text-muted" style="margin:0.35rem 0 0">Tienes <strong>{{ $pendientes->count() }}</strong> solicitud(es) pendientes de tu aprobación.</p>
            @endif
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <a href="{{ route($cfg['ruta'].'.create') }}" class="btn btn-primary">{{ $cfg['boton'] }}</a>
            @isset($cfg['anio'])
                <a href="{{ route($cfg['ruta'].'.diasPorAnio') }}" class="btn btn-secondary">Días por año</a>
            @endisset
            @if (! empty($cfg['permiso']) && \App\Services\TipoPermisoService::puedeGestionar(auth()->user()))
                <a href="{{ route('permisos.tipos') }}" class="btn btn-gestion" title="Solo administración y responsables del cuadrante">Tipos de permiso</a>
            @endif
            @if ($cfg['ruta'] === 'compensacion')
                @php $dc = app(\App\Services\DiasCompensacionService::class); $dcGestor = $dc->puedeGestionar(auth()->user()); $dcFaltan = $dcGestor ? $dc->cuantasPendientes() : 0; @endphp
                <a href="{{ route('compensacion.dias') }}" class="btn {{ $dcGestor ? 'btn-gestion' : 'btn-secondary' }}">{{ $dcGestor ? 'Gestionar días'.($dcFaltan ? " ({$dcFaltan})" : '') : 'Ver de qué son mis días' }}</a>
            @endif
            @if ($cfg['ruta'] === 'vacaciones' && \App\Services\VacacionesService::puedePlanificar(auth()->user()))
                <a href="{{ route('vacaciones.planificacion') }}" class="btn btn-gestion" title="Solo administración y responsables del cuadrante">Planificar vacaciones de todos</a>
            @endif
            <a href="{{ route('dashboard') }}" class="btn btn-volver" data-volver>← Volver</a>
        </div>
    </div>

    @if ($agentesCompensacion)
        <div class="card card-gestion mb-4" id="desglose-agente"><div class="card-body">
            <h2 class="tarjeta-titulo">Compensación de cada agente</h2>
            <form method="GET" action="{{ route('compensacion.dias') }}" class="d-flex gap-2 flex-wrap items-end">
                <div class="form-group" style="flex:0 1 18rem;margin:0"><label class="form-label" for="desglose-policia">Agente</label>
                    <select class="form-control" id="desglose-policia" name="policia" required><option value="">Elige…</option>
                        @foreach ($agentesCompensacion as $a)<option value="{{ $a->id }}">{{ $a->etiqueta() }}</option>@endforeach</select></div>
                <button class="btn btn-gestion" type="submit">Ver el desglose de su compensación</button>
            </form>
            <p class="form-help mb-0">Todo lo que lleva acumulado, por qué concepto, y los días que ya ha pedido o disfrutado.</p>
        </div></div>
    @endif

    @if (($pendientes ?? collect())->count())
        <div class="card card-gestion mb-4"><div class="card-body">
            <h2 style="margin:0 0 0.75rem;font-size:1.05rem;color:var(--gestion-oscuro)"><span class="etiqueta-gestion">Gestión</span> Pendientes de tu aprobación</h2>
            <table class="table table-stack-mobile">
                <thead><tr><th>Agente</th><th>Cuándo</th><th></th></tr></thead>
                <tbody>
                @foreach ($pendientes as $s)
                    <tr>
                        <td data-label="Agente">{{ $s->numero_interno ?: '—' }}{{ $s->nombre ? ' · '.$s->nombre : '' }}</td>
                        <td data-label="Cuándo"><div>@include('ausencias._cuando')</div></td>
                        <td data-label=""><a href="{{ route($cfg['ruta'].'.show', $s->id) }}" class="btn btn-sm btn-primary">Ver y aprobar</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div></div>
    @endif

    @if ($paraLeer->isNotEmpty())
        <div class="card mb-4" id="solicitudes-para-leer"><div class="card-body">
            <h2 class="tarjeta-titulo">Pendientes de aprobación de tus agentes</h2>
            <table class="table table-stack-mobile">
                <thead><tr><th>Agente</th><th>Cuándo</th><th></th></tr></thead>
                <tbody>
                @foreach ($paraLeer as $s)
                    <tr>
                        <td data-label="Agente">{{ $s->numero_interno ?: '—' }}{{ $s->nombre ? ' · '.$s->nombre : '' }}</td>
                        <td data-label="Cuándo"><div>@include('ausencias._cuando')</div></td>
                        <td data-label=""><a href="{{ route($cfg['ruta'].'.show', $s->id) }}" class="btn btn-sm btn-primary">Ver</a>@include('partials.marcar-leida', ['tipo' => $cfg['ruta'], 'id' => $s->id])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div></div>
    @endif

    @include('partials.pestanas-lista')
    @include('partials.filtros-solicitudes')

    <div class="card" data-autofiltro-zona="lista"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr>
                <th>Agente</th>
                @if (! empty($cfg['permiso']))<th>Tipo</th>@endif
                @if ($cfg['ruta'] === 'vacaciones')<th>Periodo</th><th title="Tu puesto, por antigüedad, entre quienes piden las mismas fechas">Puesto por antigüedad</th>@elseif ($cfg['modo'] === 'rango')<th>Inicio</th><th>Fin</th>@else<th>Fecha</th><th>Turno</th>@endif
                @isset($cfg['anio'])<th>Año</th>@endisset
                <th>Estado</th><th></th>
            </tr></thead>
            <tbody>
            @forelse ($lista as $s)
                <tr>
                    <td data-label="Agente">{{ $s->numero_interno ?: '—' }}</td>
                    @if (! empty($cfg['permiso']))<td data-label="Tipo">{{ ($tiposPermiso ??= \App\Services\TipoPermisoService::nombres())[$s->tipo_permiso_id] ?? '—' }}</td>@endif
                    @if ($cfg['ruta'] === 'vacaciones')
                        @php $pr = app(\App\Services\VacacionesService::class)->prioridad($s); $a = substr($s->fecha_inicio, 0, 10); $b = substr((string) ($s->fecha_fin ?: $a), 0, 10); @endphp
                        <td data-label="Periodo">{{ \App\Support\Fechas::corta($a) }}@if ($b !== $a) — {{ \App\Support\Fechas::corta($b) }}@endif</td>
                        <td data-label="Puesto por antigüedad">{{ ! $pr ? '—' : ($pr['total'] === 1 ? 'Nadie más las pide' : $pr['rank'].'.º de '.$pr['total']) }}</td>
                    @elseif ($cfg['modo'] === 'rango')
                        <td data-label="Inicio">{{ \App\Support\Fechas::corta($s->fecha_inicio) }}</td>
                        <td data-label="Fin">{{ \App\Support\Fechas::corta($s->fecha_fin) }}</td>
                    @else
                        <td data-label="Fecha">{{ \App\Support\Fechas::conDia($s->fecha) }}</td>
                        <td data-label="Turno"><span class="turno-badge turno-{{ $s->turno }}">{{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}</span></td>
                    @endif
                    @isset($cfg['anio'])<td data-label="{{ $cfg['anio'] }}">{{ $cfg['ruta'] === 'ap' ? \App\Services\ApService::anioDe($s) : \App\Services\VacacionesService::anioDe($s) }}</td>@endisset
                    <td data-label="Estado">@include('partials.estado', ['estado' => $s->estado])</td>
                    <td data-label=""><a href="{{ route($cfg['ruta'].'.show', $s->id) }}" class="btn btn-sm btn-secondary">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="6">Sin solicitudes.</td></tr>
            @endforelse
            </tbody>
        </table>
        @include('partials.paginador', ['p' => $lista])
    </div></div>
</div>
@endsection
