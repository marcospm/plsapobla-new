@extends('layouts.app')

@section('title', 'Repartir turnos extra · Policía Local de Sa Pobla')

@php
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $fmt = fn ($h) => \App\Support\Prioridad::formatoHoras($h);
    $hasta = fn ($l) => $l ? (new DateTimeImmutable($l))->setTimezone($F::tz())->format('d/m/Y H:i') : 'sin plazo';
    $etiqueta = fn ($g) => $F::conDia($g['fecha']).' · '.$CM::labelTurno($g['turno']);
    // Ficha corta de un turno dentro del mes elegido: «lun 5» y la inicial del turno, con el detalle completo al pasar el ratón.
    $diasCortos = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
    $dia = fn ($fecha) => $diasCortos[$F::diaSemana($fecha)].' '.(int) substr($fecha, 8, 2);
    $turnoCorto = fn ($t) => match ((string) $CM::normalizar($t)) { 'dia' => 'D', 'noche' => 'T', default => 'Ext' };
    $turnoClase = fn ($t) => 'turno-'.($CM::normalizar($t) ?: 'extra');
    $te = app(\App\Services\TurnoExtraService::class);
@endphp

@section('content')
<div class="container">
<div class="turnos-extra-page">
    <x-cabecera titulo="Repartir turnos extra" ayuda="Turnos de Sa Pobla con el plazo para apuntarse terminado. Se asignan uno a uno: al agente al que le toca, pulsa el turno suyo que quieras darle." :volver="route('turnos-extra.index')">
        <x-slot:mas>Por vueltas: nadie recibe un segundo turno mientras otro con turnos posibles no haya recibido el primero. En cada vuelta, en orden de prioridad (menos horas; si empatan, más antigüedad; después, número de agente más bajo; y después, quien no está en prácticas), cada agente recibe un turno. Se resalta su preferido, pero puedes darle cualquiera de los suyos que siga libre y pueda hacer. Al asignar, el agente suma las horas y el turno desaparece de las listas de los demás cuando tiene todas sus plazas cubiertas. Si hace falta, con «Asignar fuera de orden» puedes dar un turno a otro apuntado aunque no le toque, indicando el motivo: queda registrado en el turno y en la auditoría.</x-slot:mas>
    </x-cabecera>

    @if (! $meses)
        <div class="card"><div class="card-body"><p class="text-muted" style="margin:0">No hay turnos extra de Sa Pobla abiertos para repartir.</p></div></div>
    @else
        <div class="d-flex gap-2 mb-4" style="flex-wrap:wrap" role="group" aria-label="Mes">
            @foreach ($meses as $ym => $m)
                <a href="{{ route('turnos-extra.reparto', ['mes' => $ym]) }}" class="btn btn-sm {{ $ym === $mes ? 'btn-primary' : 'btn-secondary' }}" @if ($ym === $mes) aria-current="page" @endif>{{ ucfirst($m['nombre']) }} · {{ $m['repartibles'] }} por repartir{{ $m['enPlazo'] ? " · {$m['enPlazo']} en plazo" : '' }}</a>
            @endforeach
        </div>

        @php $sig = $estado['siguiente']; @endphp
        <div class="card mb-4"><div class="card-body">
            <div class="d-flex gap-2" style="justify-content:space-between;align-items:baseline;flex-wrap:wrap">
                <h2 class="turnos-extra-h2" style="margin:0">{{ ucfirst($estado['nombre']) }}</h2>
                @if ($estado['repartibles']->isNotEmpty())
                    <span class="text-muted">{{ $estado['repartibles']->count() }} {{ $estado['repartibles']->count() === 1 ? 'turno' : 'turnos' }} por cubrir · {{ count($estado['agentes']) }} {{ count($estado['agentes']) === 1 ? 'agente apuntado' : 'agentes apuntados' }}</span>
                @endif
            </div>

            @if ($estado['repartibles']->isEmpty())
                <p class="text-muted" style="margin:0.75rem 0 0">Ningún turno de este mes tiene todavía el plazo terminado.</p>
            @elseif ($sig)
                <p class="extra-prioridad-resumen te-reparto-siguiente" style="margin:0.75rem 0">Siguiente asignación ({{ $sig['vuelta'] }}.ª vuelta): <strong>Nº {{ $sig['policia']->numero_interno }}{{ $sig['policia']->nombre ? ' · '.$sig['policia']->nombre : '' }}</strong>. Pulsa uno de sus turnos para asignárselo: el resaltado es su preferido, pero puedes elegir cualquiera de los suyos.</p>
            @else
                <p class="alert alert-info" style="margin:0.75rem 0 0">Reparto terminado: nadie tiene más turnos de este mes que pueda hacer. Los que siguen sin cubrir están abajo; puedes volver a publicarlos con un plazo nuevo desde cada turno.</p>
            @endif

            @if ($estado['agentes'])
                <p class="te-reparto-leyenda text-muted">
                    <span class="te-chip te-chip-siguiente te-chip-muestra">lun 5 <span class="turno-badge turno-dia">D</span></span> su preferido (pulsa para asignar)
                    <span class="te-chip te-chip-posible te-chip-muestra">lun 5 <span class="turno-badge turno-dia">D</span></span> otro que también puedes asignarle
                    <span class="te-chip te-chip-proximo te-chip-muestra">lun 5 <span class="turno-badge turno-dia">D</span></span> el suyo cuando le toque
                    <span class="te-chip te-chip-espera te-chip-muestra">lun 5 <span class="turno-badge turno-dia">D</span></span> espera
                    <span class="te-chip te-chip-salta te-chip-muestra">lun 5 <span class="turno-badge turno-dia">D</span></span> se salta (no puede hacerlo)
                    · el número pequeño es su orden de preferencia; <em>s/o</em>, sin ordenar.
                </p>
                <div class="table-responsive">
                    <table class="table table-stack-mobile te-reparto-tabla">
                        <thead><tr><th>#</th><th>Agente</th><th>Horas {{ $estado['anio'] }}</th><th>Ya asignados</th><th>Sus turnos, por preferencia</th></tr></thead>
                        <tbody>
                        @foreach ($estado['agentes'] as $n => $a)
                            @php
                                $p = $a['policia'];
                                $esSig = $sig && (int) $sig['policia']->id === (int) $p->id;
                                $saltos = collect($a['opciones'])->where('estado', 'salta');
                            @endphp
                            <tr @class(['extra-prioridad-primero' => $esSig, 'te-fila-no' => ! $a['primera']])>
                                <td data-label="#">{{ $a['primera'] ? $n + 1 : '—' }}</td>
                                <td data-label="Agente">
                                    <a href="{{ route('prioridad.show', ['id' => $p->id, 'anio' => $estado['anio']]) }}"><strong>Nº {{ $p->numero_interno }}</strong></a> {{ $p->nombre }}
                                    <div class="text-muted te-reparto-sub">Antigüedad {{ $p->fecha_antiguedad ? $F::corta($p->fecha_antiguedad) : '—' }}@if ($p->en_practicas) · prácticas @endif</div>
                                </td>
                                <td data-label="Horas">{{ $fmt($a['stats']['total']) }} h</td>
                                <td data-label="Ya asignados">
                                    @forelse ($a['asignados'] as $as)
                                        <span class="te-chip te-chip-asignado" title="{{ $etiqueta($as) }}">{{ $dia($as['fecha']) }} <span class="turno-badge {{ $turnoClase($as['turno']) }}">{{ $turnoCorto($as['turno']) }}</span></span>
                                    @empty
                                        <span class="text-muted">—</span>
                                    @endforelse
                                </td>
                                <td data-label="Sus turnos">
                                    <div class="te-chips">
                                        @foreach ($a['opciones'] as $o)
                                            @php
                                                $g = $o['g'];
                                                $orden = $o['orden'] === null ? 's/o' : $o['orden'];
                                                $detalle = $etiqueta($g).($o['estado'] === 'salta' ? ' — se salta: '.$o['motivo'] : '');
                                            @endphp
                                            @if ($esSig && in_array($o['estado'], ['siguiente', 'posible'], true))
                                                <form method="POST" action="{{ route('turnos-extra.repartoAsignar') }}" class="te-chip-form js-reparto-asignar"
                                                      data-confirmar="¿Asignar el {{ $etiqueta($g) }} a Nº {{ $p->numero_interno }}? Se le avisará.">
                                                    @csrf
                                                    <input type="hidden" name="mes" value="{{ $mes }}">
                                                    <input type="hidden" name="vacante_id" value="{{ $g['rep'] }}">
                                                    <input type="hidden" name="policia_id" value="{{ $p->id }}">
                                                    <button type="submit" class="te-chip te-chip-{{ $o['estado'] }} te-chip-boton" @if ($o['estado'] === 'siguiente') id="te-asignar-siguiente" @endif title="Asignar: {{ $etiqueta($g) }}{{ $o['estado'] === 'siguiente' ? ' (su preferido)' : '' }}" aria-label="Asignar a Nº {{ $p->numero_interno }} el {{ $etiqueta($g) }}">
                                                        <small class="te-chip-orden">{{ $orden }}</small> {{ $dia($g['fecha']) }} <span class="turno-badge {{ $turnoClase($g['turno']) }}">{{ $turnoCorto($g['turno']) }}</span> <span class="te-chip-accion">Asignar</span>
                                                    </button>
                                                </form>
                                            @else
                                                <span class="te-chip te-chip-{{ $o['estado'] === 'siguiente' ? 'proximo' : $o['estado'] }}" title="{{ $detalle }}{{ $o['estado'] === 'siguiente' ? ' — será el suyo cuando le toque' : '' }}">
                                                    <small class="te-chip-orden">{{ $orden }}</small> {{ $dia($g['fecha']) }} <span class="turno-badge {{ $turnoClase($g['turno']) }}">{{ $turnoCorto($g['turno']) }}</span>
                                                    <span class="sr-only">{{ $o['estado'] === 'siguiente' ? '(le tocará en su vuelta)' : ($o['estado'] === 'salta' ? '(se salta: '.$o['motivo'].')' : '') }}</span>
                                                </span>
                                            @endif
                                        @endforeach
                                    </div>
                                    @php $fuera = $esSig ? collect() : collect($a['opciones'])->where('estado', '!=', 'salta'); @endphp
                                    @if ($fuera->isNotEmpty())
                                        <details class="accion-motivo te-fuera-orden" @if (old('policia_id') == $p->id && $errors->has('reparto')) open @endif>
                                            <summary class="btn btn-sm btn-gestion">Asignar fuera de orden</summary>
                                            <form method="POST" action="{{ route('turnos-extra.repartoAsignar') }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                                                @csrf
                                                <input type="hidden" name="mes" value="{{ $mes }}">
                                                <input type="hidden" name="policia_id" value="{{ $p->id }}">
                                                <p class="text-muted" style="margin-top:0">Ahora no le toca a Nº {{ $p->numero_interno }}. Puedes asignarle uno de sus turnos explicando por qué: el motivo queda en el turno y en la auditoría.</p>
                                                <label class="form-label" for="fo-turno-{{ $p->id }}">Turno</label>
                                                <select class="form-control" id="fo-turno-{{ $p->id }}" name="vacante_id" required>
                                                    @foreach ($fuera as $o)<option value="{{ $o['g']['rep'] }}" @selected(old('vacante_id') == $o['g']['rep'])>{{ $etiqueta($o['g']) }}{{ $o['orden'] !== null ? ' · preferencia '.$o['orden'] : '' }}</option>@endforeach
                                                </select>
                                                <label class="form-label" for="fo-motivo-{{ $p->id }}" style="margin-top:0.5rem">Motivo</label>
                                                <textarea class="form-control" id="fo-motivo-{{ $p->id }}" name="motivo" rows="2" required minlength="10" maxlength="500" placeholder="Por qué se asigna sin seguir el orden">{{ old('policia_id') == $p->id ? old('motivo') : '' }}</textarea>
                                                <button class="btn btn-primary" type="submit" style="margin-top:0.5rem" data-confirmar="¿Asignar fuera de orden a Nº {{ $p->numero_interno }}? Se le avisará y quedará registrado con el motivo.">Asignar</button>
                                            </div></form>
                                        </details>
                                    @endif
                                    @if ($saltos->isNotEmpty())
                                        <div class="text-muted te-reparto-sub" aria-hidden="true">Se salta: {{ $saltos->map(fn ($o) => $dia($o['g']['fecha']).' '.$turnoCorto($o['g']['turno']).' ('.rtrim((string) $o['motivo'], '.').')')->implode(' · ') }}</div>
                                    @endif
                                    @unless ($a['primera'])<div class="text-muted te-reparto-sub">No puede hacer ninguno de los que quedan.</div>@endunless
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div></div>

        @if ($estado['repartibles']->isNotEmpty())
            <div class="card mb-4"><div class="card-body">
                <h2 class="turnos-extra-h2" style="margin-top:0">Turnos por cubrir</h2>
                <div class="table-responsive">
                    <table class="table table-stack-mobile">
                        <thead><tr><th>Turno</th><th>Motivo</th><th>Plazas libres</th><th>Apuntados</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($estado['repartibles'] as $g)
                            <tr>
                                <td data-label="Turno">{{ $F::conDia($g['fecha']) }} <span class="turno-badge {{ $turnoClase($g['turno']) }}">{{ $CM::labelTurno($g['turno']) }}</span></td>
                                <td data-label="Motivo" class="text-muted">{{ \App\Services\TurnoExtraService::motivoVisible($g['motivo']) }}</td>
                                <td data-label="Plazas libres">{{ $g['sinLimite'] ? 'Sin límite' : $g['pendientes']->count() }}</td>
                                <td data-label="Apuntados">{{ $te->inscritos($g)->count() }}</td>
                                <td data-label=""><a href="{{ route('turnos-extra.show', 'local-'.$g['rep']) }}" class="btn btn-sm btn-secondary">Ver</a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div></div>
        @endif

        @if ($estado['enPlazo']->isNotEmpty())
            <details class="card te-plegable">
                <summary><span>Todavía en plazo (no se pueden repartir)</span> <span class="text-muted te-plegable-meta">{{ $estado['enPlazo']->count() }}</span></summary>
                <div class="te-plegable-body">
                    <div class="table-responsive">
                        <table class="table table-stack-mobile">
                            <thead><tr><th>Turno</th><th>Plazas libres</th><th>Apuntados</th><th>Apuntarse hasta</th></tr></thead>
                            <tbody>
                            @foreach ($estado['enPlazo'] as $g)
                                <tr>
                                    <td data-label="Turno"><a href="{{ route('turnos-extra.show', 'local-'.$g['rep']) }}">{{ $F::conDia($g['fecha']) }}</a> <span class="turno-badge {{ $turnoClase($g['turno']) }}">{{ $CM::labelTurno($g['turno']) }}</span></td>
                                    <td data-label="Plazas libres">{{ $g['sinLimite'] ? 'Sin límite' : $g['pendientes']->count() }}</td>
                                    <td data-label="Apuntados">{{ $te->inscritos($g)->count() }}</td>
                                    <td data-label="Hasta">{{ $hasta($g['limite']) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </details>
        @endif
    @endif
</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // Pulsar la fecha resaltada asigna el turno; data-confirmar pide confirmación (avisa al agente) antes de llegar aquí.
    document.querySelectorAll('form.js-reparto-asignar').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (e.defaultPrevented) { return; }
            var b = f.querySelector('button');
            b.disabled = true;
            b.querySelector('.te-chip-accion').textContent = 'Asignando…';
        });
    });
})();
</script>
@endpush
