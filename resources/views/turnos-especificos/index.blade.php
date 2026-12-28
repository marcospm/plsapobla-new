@extends('layouts.app')

@section('title', 'Turnos específicos · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Turnos extra específicos</h1>
            <p class="text-muted">Horas de especialidades (VIOGEN, etc.). Las aprueba el administrador o un responsable del cuadrante.</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            @if ($puedeReportar)<a href="{{ route('turnos-especificos.create') }}" class="btn btn-primary">Reportar horas</a>@endif
            @if (\App\Services\HojaHorasExtraService::activa())<a href="{{ route('hojas.index') }}" class="btn btn-secondary">Mis hojas de horas extra</a>@endif
            @if ($puedeAsignar)<a href="{{ route('turnos-especificos.asignarForm') }}" class="btn btn-gestion" title="Solo administración y responsables">Asignar</a>@endif
            @if ($puedeAdminEsp)<a href="{{ route('especialidades.index') }}" class="btn btn-gestion" title="Solo administración y responsables">Especialidades</a>@endif
            <a href="{{ route('dashboard') }}" class="btn btn-volver" data-volver>← Volver</a>
        </div>
    </div>
    @include('partials.hojas-por-rellenar')
    @if ($paraLeer->isNotEmpty())
        <div class="inicio-pendientes" id="solicitudes-para-leer">
            <h2 class="tarjeta-titulo">Pendientes de aprobación de tus agentes ({{ $paraLeer->count() }})</h2>
            @foreach ($paraLeer as $p)
                @include('partials.inicio-pendiente')
                @include('partials.marcar-leida', ['tipo' => 'turnos-especificos', 'id' => $p['id']])
            @endforeach
        </div>
    @endif
    @include('partials.pestanas-lista')
    @include('partials.filtros-solicitudes', ['placeholder' => $pestanas->otros ? 'Nº agente, especialidad, motivo…' : 'Especialidad, motivo…'])
    <div class="card" data-autofiltro-zona="lista"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Agente</th><th>Especialidad</th><th>Fecha</th><th>Duración</th><th>Motivo</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($lista as $s)
                <tr>
                    <td data-label="Agente">{{ $s->numero_interno ?: '—' }}</td>
                    <td data-label="Especialidad">{{ $s->esp_nombre ?: '—' }}</td>
                    <td data-label="Fecha">{{ \App\Support\Fechas::conDia($s->fecha) }}</td>
                    <td data-label="Duración">{{ \App\Services\ProlongacionService::duracionYHoras($s) }}</td>
                    <td data-label="Motivo">@if (trim((string) $s->motivo) !== '')<span title="{{ $s->motivo }}">{{ \Illuminate\Support\Str::limit(trim($s->motivo), 80, '…') }}</span>@else—@endif</td>
                    <td data-label="Estado">@include('partials.estado', ['estado' => $s->estado])</td>
                    <td data-label=""><a href="{{ route('turnos-especificos.show', $s->id) }}" class="btn btn-sm btn-secondary">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="8">Sin registros.</td></tr>
            @endforelse
            </tbody>
        </table>
        @include('partials.paginador', ['p' => $lista])
    </div></div>
    @include('partials.destinatarios-avisos', ['apartado' => 'turnos-especificos'])
</div>
@endsection
