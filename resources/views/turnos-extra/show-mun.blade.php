@extends('layouts.app')

@section('title', 'Turno extra · Policía Local de Sa Pobla')

@php
    $primero = $candidatos->first(fn ($c) => $c->ok);
    $asignadas = $insc->where('estado', 'asignado');
    $rechazadas = $insc->where('estado', 'rechazado');
@endphp

@section('content')
<div class="container">
    @include('turnos-extra._cabecera')
    @include('turnos-extra._reanunciar')

    <div class="actions d-flex gap-2 mb-4" style="flex-wrap:wrap;align-items:flex-start">
        @if ($mia && $mia->estado === 'asignado')
            <p class="alert alert-info" style="margin:0">Si necesitas cambiar tu turno extra asignado, habla con el responsable del cuadrante.</p>
        @elseif ($mia && $mia->estado === 'inscrito')
            <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'desapuntarse']) }}">@csrf<button class="btn btn-secondary" type="submit">Desapuntarme</button></form>
        @elseif ($mia && $mia->estado === 'rechazado')
            <p class="alert alert-warning" style="margin:0">Tu inscripción no fue seleccionada.</p>
        @elseif ($estado === 'abierto' && ! $empezado)
            @if (! $plazoAbierto)
                <p class="text-muted">El plazo para apuntarse ha terminado.</p>
            @elseif ($miBloqueo)
                <p class="alert alert-warning" style="margin:0">{{ $miBloqueo }}</p>
            @else
                <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'apuntarse']) }}">@csrf<button class="btn btn-primary" type="submit">Apuntarme</button></form>
            @endif
        @endif
        @if ($semana === null && ! $empezado && strtolower((string) auth()->user()->username) !== 'admin')
            <a href="{{ route('turnos-extra.show', [$ref, 'semana' => 1]) }}#mi-semana" class="btn btn-secondary">Ver mi semana en el cuadrante</a>
        @endif
        <a href="{{ route('turnos-extra.index') }}" class="btn btn-volver">← Volver</a>
    </div>
    @if ($semana !== null)
        @include('turnos-extra._mi-semana')
    @endif

    <div class="card mb-4"><div class="card-body">
        <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Asignados</h2>
        @forelse ($asignadas as $i)
            <div class="d-flex gap-2" style="align-items:center;flex-wrap:wrap;margin-bottom:0.4rem">
                <span>Nº {{ $nums[$i->policia_id] ?? $i->policia_id }}</span>
                @if ($puedeAsignar)
                    <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'desasignar']) }}">@csrf
                        <input type="hidden" name="inscripcion_id" value="{{ $i->id }}">
                        <button class="btn btn-sm btn-gestion" type="submit" data-confirmar="¿Desasignar a este agente?" data-confirmar-peligro>Desasignar</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="text-muted" style="margin:0">Todavía nadie.</p>
        @endforelse
    </div></div>

    @php
        $anioP = (int) substr($t->fecha_inicio, 0, 4);
        $elegibles = $candidatos->where('ok', true)->values();
        $fmt = fn ($h) => \App\Support\Prioridad::formatoHoras($h);
    @endphp
    <div class="card mb-4"><div class="card-body">
        <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Apuntados (orden de prioridad)</h2>
        @if ($puedeAsignar && $estado === 'abierto')
            <p class="form-help extra-prioridad-ayuda">Prioridad: menos <strong>horas</strong> de cobertura en <strong>{{ $anioP }}</strong> (extra, otro municipio, prolongaciones y turnos específicos). Si empatan, más antigüedad: la fecha más antigua si los dos la tienen; si a alguno le falta o coincide, número de agente más bajo; y si aún empatan, quien no está en prácticas.</p>
            @if ($primero)
                <p class="extra-prioridad-resumen">Ahora le correspondería a Nº {{ $primero->policia->numero_interno }}{{ $primero->policia->nombre ? ' · '.$primero->policia->nombre : '' }}
                    con <strong>{{ $fmt($primero->stats['total']) }} h</strong> en {{ $anioP }}
                    (extra {{ $fmt($primero->stats['extra']) }} · otro mun. {{ $fmt($primero->stats['mun']) }} · prol. {{ $fmt($primero->stats['prol']) }} · esp. {{ $fmt($primero->stats['esp']) }};
                    antigüedad {{ $primero->policia->fecha_antiguedad ? \App\Support\Fechas::corta($primero->policia->fecha_antiguedad) : '—' }}{{ $primero->policia->en_practicas ? ' · en prácticas' : '' }}).</p>
            @endif
        @endif
        <table class="table table-stack-mobile">
            <thead><tr><th>#</th><th>Agente</th><th>Horas {{ $anioP }}</th><th>Antigüedad</th>@if ($puedeAsignar)<th>Por qué</th>@endif<th></th></tr></thead>
            <tbody>
            @forelse ($candidatos as $n => $c)
                @php
                    $pos = $c->ok ? $elegibles->search(fn ($x) => (int) $x->policia->id === (int) $c->policia->id) : false;
                    $delante = is_int($pos) && $pos > 0 ? $elegibles[$pos - 1]->policia : null;
                    $esPrimero = $c->ok && $primero && (int) $primero->policia->id === (int) $c->policia->id;
                @endphp
                <tr @class(['extra-prioridad-primero' => $esPrimero])>
                    <td data-label="#">{{ $c->ok ? $n + 1 : '—' }}</td>
                    <td data-label="Agente">@if ($puedeAsignar)<a href="{{ route('prioridad.show', ['id' => $c->policia->id, 'anio' => $anioP]) }}" title="Ver sus coberturas">Nº {{ $c->policia->numero_interno }}</a>@else Nº {{ $c->policia->numero_interno }}@endif {{ $c->policia->nombre }}</td>
                    <td data-label="Horas">@include('turnos-extra._horas', ['st' => $c->stats])</td>
                    <td data-label="Antigüedad">{{ $c->policia->fecha_antiguedad ? \App\Support\Fechas::corta($c->policia->fecha_antiguedad) : '—' }}{{ $c->policia->en_practicas ? ' · prácticas' : '' }}</td>
                    @if ($puedeAsignar)
                        <td data-label="Por qué">
                            @if ($c->ok)
                                {{ \App\Support\Prioridad::motivoFrenteA($delante, $c->policia, $elegibles->mapWithKeys(fn ($x) => [(int) $x->policia->id => $x->stats])->all(), $anioP) }}
                            @else
                                <div class="extra-prioridad-no-cuenta">No se puede asignar: {{ $c->motivo }}</div>
                            @endif
                        </td>
                    @endif
                    <td data-label="" class="d-flex gap-2" style="flex-wrap:wrap">
                        @if (! $c->ok)<span class="badge badge-secondary">No: {{ $c->motivo }}</span>@endif
                        @if ($puedeAsignar && $estado === 'abierto')
                            @if ($c->ok && $primero && $primero->policia->id === $c->policia->id)
                                <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'asignar']) }}">@csrf
                                    <input type="hidden" name="inscripcion_id" value="{{ $c->inscripcion->id }}">
                                    <button class="btn btn-sm btn-primary con-escudo" type="submit">Asignar</button>
                                </form>
                            @elseif ($c->ok)
                                <span class="text-muted">En espera</span>
                            @endif
                            <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'rechazar']) }}">@csrf
                                <input type="hidden" name="inscripcion_id" value="{{ $c->inscripcion->id }}">
                                <button class="btn btn-sm btn-gestion" type="submit" data-confirmar="¿Rechazar esta inscripción?" data-confirmar-peligro>Rechazar</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $puedeAsignar ? 6 : 5 }}">Nadie apuntado todavía.</td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($rechazadas->count())<p class="text-muted" style="margin:0">Rechazados: Nº {{ $rechazadas->map(fn ($i) => $nums[$i->policia_id] ?? $i->policia_id)->implode(', ') }}</p>@endif
    </div></div>

    @if ($puedeApuntarOtros && $estado === 'abierto' && $plazoAbierto && ! $empezado)
        @include('turnos-extra._apuntar-otro', ['hidden' => '',
            'excluir' => $insc->whereIn('estado', ['inscrito', 'asignado', 'rechazado'])->map(fn ($i) => (int) $i->policia_id)->values()->all()])
    @endif

    @if ($estado !== 'abierto')
        @include('turnos-extra._snapshot', ['snap' => $snapshot])
    @endif

    @if ($puedeAsignar || $puedeEditar)
        <div class="card card-gestion"><div class="card-body">
            <h2 style="font-size:1.05rem;margin:0 0 0.75rem;color:var(--gestion-oscuro)"><span class="etiqueta-gestion">Gestión</span> Administración y responsables</h2>
            <div class="actions d-flex gap-2" style="flex-wrap:wrap;align-items:flex-start">
                @if ($puedeAsignar && $t->activo)
                    @include('turnos-extra._urgencia')
                    @if ($t->plazas === null && ! $t->cubierto_en)
                        <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'cubrir']) }}">@csrf
                            <button class="btn btn-secondary" type="submit" data-confirmar="¿Dar el turno por cubierto?">Marcar cubierto</button>
                        </form>
                    @endif
                @endif
                @if ($puedeEditar)
                    <a href="{{ route('turnos-extra.edit', $ref) }}" class="btn btn-secondary">Editar</a>
                    @if ($t->activo)
                        <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'cerrar']) }}">@csrf
                            <button class="btn btn-danger" type="submit" data-confirmar="¿Cerrar la convocatoria? No se admitirán más inscripciones." data-confirmar-peligro>Cerrar convocatoria</button>
                        </form>
                    @endif
                @endif
            </div>
        </div></div>
    @endif
</div>
@endsection
