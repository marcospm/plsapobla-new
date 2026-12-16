@extends('layouts.app')

@section('title', 'Repartir turnos extra · Policía Local de Sa Pobla')

@php
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $fmt = fn ($h) => \App\Support\Prioridad::formatoHoras($h);
    $hasta = fn ($l) => $l ? (new DateTimeImmutable($l))->setTimezone($F::tz())->format('d/m/Y H:i') : 'sin plazo';
    $etiqueta = fn ($g) => $F::conDia($g['fecha']).' · '.$CM::labelTurno($g['turno']);
@endphp

@section('content')
<div class="container">
<div class="turnos-extra-page">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Repartir turnos extra</h1>
            <p class="text-muted">Turnos de Sa Pobla con el plazo para apuntarse terminado. Elige un mes y asigna en el orden que marca la app: por vueltas, primero el turno preferido de cada agente y después el siguiente, en orden de prioridad (menos horas; si empatan, más antigüedad; después, número de agente más bajo; y después, quien no está en prácticas). Al asignar, el agente recibe el aviso, suma las horas y el turno desaparece de las listas de los demás cuando tiene todas sus plazas cubiertas.</p>
        </div>
        <a href="{{ route('turnos-extra.index') }}" class="btn btn-volver">← Volver</a>
    </div>

    @if (! $meses)
        <div class="card"><div class="card-body"><p class="text-muted" style="margin:0">No hay turnos extra de Sa Pobla abiertos para repartir.</p></div></div>
    @else
        <div class="d-flex gap-2 mb-4" style="flex-wrap:wrap" role="group" aria-label="Mes">
            @foreach ($meses as $ym => $m)
                <a href="{{ route('turnos-extra.reparto', ['mes' => $ym]) }}" class="btn btn-sm {{ $ym === $mes ? 'btn-primary' : 'btn-secondary' }}">{{ ucfirst($m['nombre']) }} · {{ $m['repartibles'] }} por repartir{{ $m['enPlazo'] ? " · {$m['enPlazo']} en plazo" : '' }}</a>
            @endforeach
        </div>

        @php $sig = $estado['siguiente']; @endphp
        <div class="card mb-4"><div class="card-body">
            <h2 class="turnos-extra-h2" style="margin-top:0">{{ ucfirst($estado['nombre']) }}</h2>
            @if ($estado['repartibles']->isEmpty())
                <p class="text-muted" style="margin:0">Ningún turno de este mes tiene todavía el plazo terminado.</p>
            @elseif ($sig)
                <div class="extra-prioridad-resumen d-flex gap-2" style="align-items:center;flex-wrap:wrap;justify-content:space-between">
                    <span>Siguiente asignación ({{ $sig['vuelta'] }}.ª vuelta): <strong>Nº {{ $sig['policia']->numero_interno }}{{ $sig['policia']->nombre ? ' · '.$sig['policia']->nombre : '' }}</strong> → <strong>{{ $etiqueta($sig['g']) }}</strong></span>
                    <form method="POST" action="{{ route('turnos-extra.repartoAsignar') }}">@csrf
                        <input type="hidden" name="mes" value="{{ $mes }}">
                        <input type="hidden" name="vacante_id" value="{{ $sig['g']['rep'] }}">
                        <input type="hidden" name="policia_id" value="{{ $sig['policia']->id }}">
                        <button class="btn btn-primary" type="submit" id="te-asignar-siguiente">Asignar</button>
                    </form>
                </div>
            @else
                <p class="alert alert-info" style="margin:0">Reparto terminado: nadie tiene más turnos de este mes que pueda hacer. Los turnos que siguen sin cubrir aparecen abajo; puedes volver a publicarlos con un plazo nuevo desde cada turno.</p>
            @endif
        </div></div>

        @if ($estado['agentes'])
            <div class="card mb-4"><div class="card-body">
                <h2 class="turnos-extra-h2" style="margin-top:0">Agentes en orden de asignación</h2>
                <p class="form-help">Cada agente con sus turnos en el orden que eligió. <span class="badge badge-success">Le toca</span> el turno que recibiría ahora · <span class="badge badge-secondary">Se salta</span> no lo puede hacer por las reglas de la app · los demás esperan su vuelta. Los turnos ya cubiertos no aparecen. Tras cada asignación, el agente suma las horas del turno y la lista se reordena: primero quien lleva menos turnos este mes (vueltas) y, entre ellos, por prioridad con las horas ya actualizadas.</p>
                <div class="table-responsive">
                    <table class="table table-stack-mobile">
                        <thead><tr><th>#</th><th>Agente</th><th>Horas {{ $estado['anio'] }}</th><th>Antigüedad</th><th>Asignados este mes</th><th>Sus turnos, por preferencia</th></tr></thead>
                        <tbody>
                        @foreach ($estado['agentes'] as $n => $a)
                            @php $p = $a['policia']; $esSig = $sig && (int) $sig['policia']->id === (int) $p->id; @endphp
                            <tr @class(['extra-prioridad-primero' => $esSig])>
                                <td data-label="#">{{ $a['primera'] ? $n + 1 : '—' }}</td>
                                <td data-label="Agente"><a href="{{ route('prioridad.show', ['id' => $p->id, 'anio' => $estado['anio']]) }}">Nº {{ $p->numero_interno }}</a> {{ $p->nombre }}</td>
                                <td data-label="Horas">{{ $fmt($a['stats']['total']) }} h</td>
                                <td data-label="Antigüedad">{{ $p->fecha_antiguedad ? $F::corta($p->fecha_antiguedad) : '—' }}{{ $p->en_practicas ? ' · prácticas' : '' }}</td>
                                <td data-label="Asignados">
                                    @forelse ($a['asignados'] as $as)<div>{{ $F::corta($as['fecha']) }} · {{ $CM::labelTurno($as['turno']) }}</div>@empty — @endforelse
                                </td>
                                <td data-label="Sus turnos">
                                    <ol class="te-reparto-opciones">
                                        @foreach ($a['opciones'] as $o)
                                            <li class="te-op-{{ $o['estado'] }}">
                                                {{ $etiqueta($o['g']) }}@if ($o['orden'] === null) <small class="text-muted">(sin ordenar)</small>@endif
                                                @if ($o['estado'] === 'siguiente')<span class="badge badge-success">Le toca</span>
                                                @elseif ($o['estado'] === 'salta')<span class="badge badge-secondary">Se salta</span> <small class="text-muted">{{ $o['motivo'] }}</small>@endif
                                            </li>
                                        @endforeach
                                    </ol>
                                    @unless ($a['primera'])<small class="text-muted">No puede hacer ninguno de los turnos que quedan.</small>@endunless
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div></div>
        @endif

        @if ($estado['repartibles']->isNotEmpty())
            <div class="card mb-4"><div class="card-body">
                <h2 class="turnos-extra-h2" style="margin-top:0">Turnos por cubrir con el plazo terminado</h2>
                <table class="table table-stack-mobile">
                    <thead><tr><th>Turno</th><th>Plazas libres</th><th>Apuntados</th><th>Plazo</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($estado['repartibles'] as $g)
                        <tr>
                            <td data-label="Turno">{{ $etiqueta($g) }}<div class="text-muted" style="font-size:0.8rem">{{ \App\Services\TurnoExtraService::motivoVisible($g['motivo']) }}</div></td>
                            <td data-label="Plazas libres">{{ $g['sinLimite'] ? 'Sin límite' : $g['pendientes']->count() }}</td>
                            <td data-label="Apuntados">{{ app(\App\Services\TurnoExtraService::class)->inscritos($g)->count() }}</td>
                            <td data-label="Plazo">{{ $hasta($g['limite']) }}</td>
                            <td data-label=""><a href="{{ route('turnos-extra.show', 'local-'.$g['rep']) }}" class="btn btn-sm btn-secondary">Ver</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div></div>
        @endif

        @if ($estado['enPlazo']->isNotEmpty())
            <div class="card"><div class="card-body">
                <h2 class="turnos-extra-h2" style="margin-top:0">Todavía en plazo (no se pueden repartir)</h2>
                <table class="table table-stack-mobile">
                    <thead><tr><th>Turno</th><th>Plazas libres</th><th>Apuntados</th><th>Apuntarse hasta</th></tr></thead>
                    <tbody>
                    @foreach ($estado['enPlazo'] as $g)
                        <tr>
                            <td data-label="Turno"><a href="{{ route('turnos-extra.show', 'local-'.$g['rep']) }}">{{ $etiqueta($g) }}</a></td>
                            <td data-label="Plazas libres">{{ $g['sinLimite'] ? 'Sin límite' : $g['pendientes']->count() }}</td>
                            <td data-label="Apuntados">{{ app(\App\Services\TurnoExtraService::class)->inscritos($g)->count() }}</td>
                            <td data-label="Hasta">{{ $hasta($g['limite']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div></div>
        @endif
    @endif
</div>
</div>
@endsection
