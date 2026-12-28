@extends('layouts.app')

@section('title', 'Prolongación de jornada · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions" style="flex-wrap:wrap;gap:.75rem">
        <div>
            <h1>Prolongación de jornada</h1>
            <p class="text-muted">Reporta horas extras de prolongación; las aprueba el administrador o un responsable del cuadrante.</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <a href="{{ route('prolongacion.create') }}" class="btn btn-primary">Reportar</a>
            @if (\App\Services\HojaHorasExtraService::activa())<a href="{{ route('hojas.index') }}" class="btn btn-secondary">Mis hojas de horas extra</a>@endif
            @if ($puedeAsignar)<a href="{{ route('prolongacion.asignarForm') }}" class="btn btn-gestion" title="Solo administración y responsables">Asignar</a>@endif
            <a href="{{ route('dashboard') }}" class="btn btn-volver" data-volver>← Volver</a>
        </div>
    </div>
    @include('partials.hojas-por-rellenar')
    @if ($paraLeer->isNotEmpty())
        <div class="inicio-pendientes" id="solicitudes-para-leer">
            <h2 class="tarjeta-titulo">Pendientes de aprobación de tus agentes ({{ $paraLeer->count() }})</h2>
            @foreach ($paraLeer as $p)
                @include('partials.inicio-pendiente')
                @include('partials.marcar-leida', ['tipo' => 'prolongacion', 'id' => $p['id']])
            @endforeach
        </div>
    @endif
    @include('partials.pestanas-lista')
    @include('partials.filtros-solicitudes', ['placeholder' => $pestanas->otros ? 'Nº agente, motivo…' : 'Motivo…'])
    <div class="card" data-autofiltro-zona="lista"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Agente</th><th>Fecha</th><th>Turno</th><th>Duración</th><th>Motivo</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($lista as $s)
                <tr>
                    <td data-label="Agente">{{ $s->numero_interno ?: '—' }}</td>
                    <td data-label="Fecha">{{ \App\Support\Fechas::conDia($s->fecha) }}</td>
                    <td data-label="Turno">@if ($s->turno)<span class="turno-badge turno-{{ \App\Support\CuadranteMensual::normalizar($s->turno) }}">{{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}</span>@else—@endif</td>
                    <td data-label="Duración">{{ \App\Services\ProlongacionService::duracionYHoras($s) }}</td>
                    <td data-label="Motivo">{{ $s->motivo ?: '—' }}</td>
                    <td data-label="Estado">@include('partials.estado', ['estado' => $s->estado])</td>
                    <td data-label=""><a href="{{ route('prolongacion.show', $s->id) }}" class="btn btn-sm btn-secondary">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="8">Sin prolongaciones.</td></tr>
            @endforelse
            </tbody>
        </table>
        @include('partials.paginador', ['p' => $lista])
    </div></div>
    @include('partials.destinatarios-avisos', ['apartado' => 'prolongacion'])
</div>
@endsection
