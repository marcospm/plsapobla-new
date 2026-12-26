@extends('layouts.app')

@section('title', 'Turno extra · Policía Local de Sa Pobla')

@php
    $oculto = '<input type="hidden" name="_fecha" value="'.e($g['fecha']).'"><input type="hidden" name="_turno" value="'.e($g['turno']).'">';
    $primero = $candidatos->first(fn ($c) => $c->ok);
@endphp

@section('content')
<div class="container">
    @include('turnos-extra._cabecera')
    @include('turnos-extra._reanunciar', ['hidden' => $oculto, 'conPlazo' => true])

    {{-- Acciones del propio agente --}}
    <div class="actions d-flex gap-2 mb-4" style="flex-wrap:wrap;align-items:flex-start">
        @if ($item['yoAsignado'])
            <p class="alert alert-info" style="margin:0">Si necesitas cambiar tu turno extra asignado, habla con el responsable del cuadrante.</p>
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
        <a href="{{ route('turnos-extra.index') }}" class="btn btn-volver" data-volver>← Volver</a>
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
                @if ($fo = \App\Services\TurnoExtraService::fueraDeOrden($v))
                    <span class="badge badge-warning" title="{{ $fo['motivo'] }}">Fuera de orden</span>
                    @if ($puedeAsignar)
                        <small class="text-muted te-fuera-orden-detalle">{{ $fo['tocabaId'] ? 'Le tocaba a Nº '.($nums[$fo['tocabaId']] ?? $fo['tocabaId']).'. ' : '' }}Motivo: {{ $fo['motivo'] }}{{ $v->asignado_por_id ? ' · Asignó Nº '.($nums[$v->asignado_por_id] ?? $v->asignado_por_id) : '' }}{{ $v->asignado_en ? ' el '.\App\Support\Fechas::corta(substr((string) $v->asignado_en, 0, 10)) : '' }}</small>
                    @endif
                @endif
                @if ($puedeAsignar)
                    <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'desasignar']) }}">@csrf {!! $oculto !!}
                        <input type="hidden" name="vacante_id" value="{{ $v->id }}">
                        <button class="btn btn-sm btn-gestion" type="submit" data-confirmar="¿Desasignar a este agente? Se quitará de su cuadrante." data-confirmar-peligro>Desasignar</button>
                    </form>
                    @if ($otrosAsignados->isNotEmpty())
                        <details class="accion-motivo"><summary class="btn btn-sm btn-gestion">Intercambiar (Art. 13)</summary>
                            <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'intercambiar']) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                                @csrf {!! $oculto !!}<input type="hidden" name="vacante_id" value="{{ $v->id }}">
                                <label class="form-label">Con el extra de</label>
                                <select class="form-control" name="otra_id" required>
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

    {{-- Apuntados por orden de prioridad --}}
    @php
        $anioP = (int) substr($g['fecha'], 0, 4);
        $elegibles = $candidatos->where('ok', true)->values();
        $fmt = fn ($h) => \App\Support\Prioridad::formatoHoras($h);
        $esAqui = $repartoSiguiente && collect($repartoSiguiente['turnos'])->contains(fn ($t) => $t['fecha'] === $g['fecha'] && $t['turno'] === $g['turno']);
    @endphp
    <div class="card mb-4"><div class="card-body">
        <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Apuntados (orden de prioridad)</h2>
        @if ($puedeAsignar && $item['estado'] === 'abierto')
            <p class="form-help extra-prioridad-ayuda">Prioridad: menos <strong>horas</strong> de cobertura en <strong>{{ $anioP }}</strong> (extra, otro municipio, prolongaciones y turnos específicos). Si empatan, más antigüedad: la fecha más antigua si los dos la tienen; si a alguno le falta o coincide, número de agente más bajo; y si aún empatan, quien no está en prácticas.</p>
            @if (! $plazoTerminado)
                <p class="extra-prioridad-resumen">Se reparte cuando termine el plazo para apuntarse, en <a href="{{ route('turnos-extra.reparto', ['anio' => $anioReparto]) }}">Repartir turnos extra</a>.</p>
            @elseif ($repartoSiguiente)
                <p class="extra-prioridad-resumen">Este turno se reparte junto con todos los que tienen el plazo terminado, por orden de prioridad y según la preferencia de cada agente.
                    @if ($esAqui)Ahora toca un turno a Nº {{ $repartoSiguiente['policia']->numero_interno }} y puedes darle este.@else La siguiente asignación del reparto es para Nº {{ $repartoSiguiente['policia']->numero_interno }} (su preferido: {{ \App\Support\Fechas::corta($repartoSiguiente['g']['fecha']) }} · {{ \App\Support\CuadranteMensual::labelTurno($repartoSiguiente['g']['turno']) }}).@endif
                    <a href="{{ route('turnos-extra.reparto', ['anio' => $anioReparto]) }}">Ir al reparto</a>.</p>
            @endif
        @endif
        @if ($avisoPreferencias)
            <div class="alert alert-warning" id="te-aviso-preferencias">
                <strong>Ojo:</strong> {{ $avisoPreferencias }}
                @if ($plazoTerminado)
                    Mejor repártelo desde la lista, que tiene en cuenta lo que prefiere cada uno.
                    <p class="mb-0 mt-2"><a class="btn btn-sm btn-volver" href="{{ route('turnos-extra.reparto', ['anio' => $anioReparto]) }}">Ir al reparto</a></p>
                @else
                    Mientras el plazo siga abierto, pueden cambiar su orden.
                @endif
            </div>
        @endif
        <table class="table table-stack-mobile">
            <thead><tr><th>#</th><th>Agente</th><th>Horas {{ $anioP }}</th><th>Antigüedad</th>@if ($puedeAsignar)<th>Por qué</th>@endif<th></th></tr></thead>
            <tbody>
            @forelse ($candidatos as $n => $c)
                @php
                    $pos = $c->ok ? $elegibles->search(fn ($x) => (int) $x->policia->id === (int) $c->policia->id) : false;
                    $delante = is_int($pos) && $pos > 0 ? $elegibles[$pos - 1]->policia : null;
                    $ojo = $pierde[$c->policia->id.'|'.$g['fecha'].'|'.$g['turno']]['texto'] ?? null;
                    $esPrimero = $c->ok && $primero && (int) $primero->policia->id === (int) $c->policia->id;
                @endphp
                <tr @class(['extra-prioridad-primero' => $esPrimero])>
                    <td data-label="#">{{ $c->ok ? $n + 1 : '—' }}</td>
                    <td data-label="Agente">@if ($puedeAsignar)<a href="{{ route('prioridad.show', ['id' => $c->policia->id, 'anio' => $anioP]) }}" title="Ver sus coberturas">Nº {{ $c->policia->numero_interno }}</a>@else Nº {{ $c->policia->numero_interno }}@endif {{ $c->policia->nombre }}
                        @if ($pref = $preferencias[(int) $c->policia->id] ?? null)
                            <div class="te-preferencia">
                                @if ($pref['de'] === 1)<span class="badge badge-success">Su único turno</span>
                                @elseif ($pref['puesto'] === null)<span class="badge badge-secondary">Sin ordenar</span>
                                @else<span class="badge {{ $pref['puesto'] === 1 ? 'badge-success' : 'badge-warning' }}">Es su {{ $pref['puesto'] }}.ª opción de {{ $pref['de'] }}</span>@endif
                                @if ($pref['antes'])<small>Prefiere antes: {{ implode(', ', array_slice($pref['antes'], 0, 5)) }}{{ count($pref['antes']) > 5 ? ' y '.(count($pref['antes']) - 5).' más' : '' }}</small>@endif
                                @if ($pref['completo'])<small>Ya tiene los turnos que quería.</small>@endif
                            </div>
                        @endif
                    </td>                    <td data-label="Horas">@include('turnos-extra._horas', ['st' => $c->stats])</td>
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
                    <td data-label="">
                        @if (! $c->ok)
                            <span class="badge badge-secondary">No: {{ $c->motivo }}</span>
                        @elseif ($puedeAsignar && $item['estado'] === 'abierto')
                            @php $leToca = $esAqui && (int) $repartoSiguiente['policia']->id === (int) $c->policia->id; @endphp
                            @include('turnos-extra._ojo', ['avisos' => ['Su preferencia' => $pierde[$c->policia->id.'|'.$g['fecha'].'|'.$g['turno']]['detalle'] ?? null, 'Otro agente sin turno' => $leToca ? $sinNinguno : null]])
                            @if ($leToca)
                                <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'asignar']) }}">@csrf {!! $oculto !!}
                                    <input type="hidden" name="policia_id" value="{{ $c->policia->id }}">
                                    <button class="btn btn-sm btn-primary con-escudo" type="submit" @if ($ojo) data-confirmar="{{ $ojo }} ¿Asignar igualmente a Nº {{ $c->policia->numero_interno }}?" data-confirmar-boton="Asignar igualmente" @endif>Asignar</button>
                                </form>
                            @elseif ($plazoTerminado && ! $empezado)
                                <details class="accion-motivo">
                                    <summary class="btn btn-sm btn-gestion">Asignar fuera de orden</summary>
                                    <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'asignar']) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                                        @csrf {!! $oculto !!}
                                        <input type="hidden" name="policia_id" value="{{ $c->policia->id }}">
                                        <p class="text-muted" style="margin-top:0">Por el reparto ahora no le toca. Explica por qué se lo asignas: queda en el turno y en la auditoría.</p>
                                        <label class="form-label" for="fo-motivo-{{ $c->policia->id }}">Motivo</label>
                                        <textarea class="form-control" id="fo-motivo-{{ $c->policia->id }}" name="motivo" rows="2" required minlength="10" maxlength="500" placeholder="Por qué se asigna sin seguir el orden"></textarea>
                                        <button class="btn btn-primary" type="submit" style="margin-top:0.5rem" data-confirmar="{{ $ojo ? $ojo.' ' : '' }}¿Asignar fuera de orden a Nº {{ $c->policia->numero_interno }}? Se le avisará y quedará registrado con el motivo.">Asignar</button>
                                    </div></form>
                                </details>
                            @else
                                <span class="text-muted">{{ $plazoTerminado ? 'Según el reparto' : 'Plazo abierto' }}</span>
                            @endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $puedeAsignar ? 6 : 5 }}">Nadie apuntado todavía.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>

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
