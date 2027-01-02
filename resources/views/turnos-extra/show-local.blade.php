@extends('layouts.app')

@section('title', 'Turno extra · Policía Local de Sa Pobla')

@php
    $oculto = '<input type="hidden" name="_fecha" value="'.e($g['fecha']).'"><input type="hidden" name="_turno" value="'.e($g['turno']).'">';
@endphp

@section('content')
<div class="container">
    @include('turnos-extra._cabecera')
    @include('turnos-extra._no-tocado')
    @include('turnos-extra._reanunciar', ['hidden' => $oculto, 'conPlazo' => true])

    {{-- Acciones del propio agente --}}
    <div class="actions d-flex gap-2 mb-4" style="flex-wrap:wrap;align-items:flex-start">
        @if ($item['yoAsignado'])
            <p class="alert alert-info" style="margin:0">Si necesitas cambiar tu turno extra asignado, habla con el responsable del cuadrante.@if (! $empezado && app(\App\Support\AppState::class)->moduloVisible('cambios')) También lo puedes <a href="{{ route('cambios.create', ['fecha' => $g['fecha']]) }}">cambiar por el turno extra de un compañero</a>.@endif</p>
        @elseif ($item['yoInscrito'])
            <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'desapuntarse']) }}">@csrf {!! $oculto !!}<button class="btn btn-secondary" type="submit">Desapuntarme</button></form>
        @elseif ($item['estado'] === 'abierto' && ! $empezado)
            @if (! $plazoAbierto)
                <p class="text-muted">El plazo para apuntarse ha terminado.</p>
            @elseif ($miValidacion['ok'])
                <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'apuntarse']) }}">@csrf {!! $oculto !!}<button class="btn btn-primary" type="submit">Apuntarme</button></form>
            @else
                <p class="alert alert-warning" style="margin:0">{{ $miValidacion['self'] }}</p>
            @endif
        @endif
        @if ($semana === null && ! $empezado && ! auth()->user()->esCuentaAdmin())
            <a href="{{ route('turnos-extra.show', [$ref, 'semana' => 1]) }}#mi-semana" class="btn btn-secondary">Ver mi semana en el cuadrante</a>
        @endif
    </div>
    @if ($semana !== null)
        @include('turnos-extra._mi-semana')
    @endif

    {{-- Asignados --}}
    <div class="card mb-4"><div class="card-body">
        <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Asignados</h2>
        @forelse ($g['asignadas'] as $v)
            <div class="d-flex gap-2" style="align-items:center;flex-wrap:wrap;margin-bottom:0.4rem">
                <span>Nº {{ $nums[$v->policia_asignado_id] ?? $v->policia_asignado_id }}</span>
                @if (collect(\App\Services\TurnoExtraService::inscripciones($v))->contains(fn ($i) => ($i['via'] ?? null) === 'urgencia'))<span class="badge badge-warning">Urgencia</span>@endif
                @if (\App\Services\TurnoExtraService::esDelCuadrante($v))<span class="badge badge-warning">Desde el cuadrante</span>@endif
                @include('turnos-extra._fuera-de-orden')
                @if ($puedeAsignar)
                    <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'desasignar']) }}">@csrf {!! $oculto !!}
                        <input type="hidden" name="vacante_id" value="{{ $v->id }}">
                        <button class="btn btn-sm btn-gestion" type="submit" data-confirmar="¿Desasignar a este agente? Se quitará de su cuadrante." data-confirmar-peligro>Desasignar</button>
                    </form>
                    @if ($otrosAsignados->isNotEmpty())
                        <details class="accion-motivo"><summary class="btn btn-sm btn-gestion">Intercambiar</summary>
                            <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'intercambiar']) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                                @csrf {!! $oculto !!}<input type="hidden" name="vacante_id" value="{{ $v->id }}">
                                <label class="form-label" for="otra-{{ $v->id }}">Con el extra de</label>
                                <select class="form-control" id="otra-{{ $v->id }}" name="otra_id" required>
                                    @foreach ($otrosAsignados as $o)<option value="{{ $o->id }}">Nº {{ $nums[$o->policia_asignado_id] ?? $o->policia_asignado_id }} · {{ \App\Support\Fechas::corta($o->fecha) }} · {{ \App\Support\CuadranteMensual::labelTurno($o->turno) }}</option>@endforeach
                                </select>
                                <button class="btn btn-primary" type="submit" style="margin-top:0.5rem">Intercambiar</button>
                            </div></form>
                        </details>
                    @endif
                @endif
            </div>
        @empty
            <p class="text-muted" style="margin:0">Todavía nadie.</p>
        @endforelse
    </div></div>

    @include('turnos-extra._candidatos')

    @if ($puedeApuntarOtros && $item['estado'] === 'abierto' && $plazoAbierto && ! $empezado)
        @include('turnos-extra._apuntar-otro', ['hidden' => $oculto,
            'excluir' => $candidatos->map(fn ($c) => (int) $c->policia->id)->merge($g['asignadas']->map(fn ($v) => (int) $v->policia_asignado_id))->all()])
    @endif

    @if ($item['estado'] === 'cubierto')
        @include('turnos-extra._snapshot', ['snap' => $g['snapshot']])
    @endif

    @if ($puedeAsignar || $puedeEditar)
        <div class="card card-gestion"><div class="card-body">
            <h2 style="font-size:1.05rem;margin:0 0 0.75rem;color:var(--gestion-oscuro)"><span class="etiqueta-gestion">Gestión</span> Administración y responsables</h2>
            <div class="actions d-flex gap-2" style="flex-wrap:wrap;align-items:flex-start">
                @if ($puedeAsignar)
                    @include('turnos-extra._urgencia', ['hidden' => $oculto])
                    @if ($g['sinLimite'] && $item['estado'] === 'abierto')
                        <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'cubrir']) }}">@csrf {!! $oculto !!}
                            <button class="btn btn-secondary" type="submit" data-confirmar="¿Dar el turno por cubierto? No se admitirán más apuntados.">Marcar cubierto</button>
                        </form>
                    @endif
                @endif
                @if ($puedeEditar)
                    <a href="{{ route('turnos-extra.edit', $ref) }}" class="btn btn-secondary">Editar</a>
                    <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'eliminar']) }}">@csrf
                        <button class="btn btn-danger" type="submit" data-confirmar="¿Eliminar la convocatoria completa?{{ $g['asignadas']->count() ? ' Se desasignará a '.$g['asignadas']->count().' agente(s) y se quitará de su cuadrante.' : '' }}" data-confirmar-peligro data-confirmar-boton="Eliminar">Eliminar</button>
                    </form>
                @endif
            </div>
        </div></div>
    @endif
</div>
@endsection
