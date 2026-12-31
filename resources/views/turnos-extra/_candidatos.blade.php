{{-- Apuntados a un turno por orden de prioridad y, para quien reparte, qué prefiere cada uno y los botones para asignar. $oculto: campos del formulario. --}}
@php
    $primero = $candidatos->first(fn ($c) => $c->ok);
    $anioP = (int) substr($g['fecha'], 0, 4);
    $elegibles = $candidatos->where('ok', true)->values();
    $fmt = fn ($h) => \App\Support\Prioridad::formatoHoras($h);
    $esAqui = $repartoSiguiente && collect($repartoSiguiente['turnos'])->contains(fn ($t) => $t['clave'] === $g['clave']);
@endphp
<div class="card mb-4"><div class="card-body">
    <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Apuntados (orden de prioridad)</h2>
    @if ($puedeAsignar && $item['estado'] === 'abierto')
        <p class="form-help extra-prioridad-ayuda">Prioridad: menos <strong>horas</strong> de cobertura en <strong>{{ $anioP }}</strong> (extra, otro municipio, prolongaciones y servicios especiales). Si empatan, más antigüedad: la fecha más antigua si los dos la tienen; si a alguno le falta o coincide, número de agente más bajo; y si aún empatan, quien no está en prácticas.</p>
        @if (! $plazoTerminado)
            <p class="extra-prioridad-resumen">Se reparte cuando termine el plazo para apuntarse, en <a href="{{ route('turnos-extra.reparto', $esteReparto) }}">Repartir turnos extra</a>.</p>
        @elseif ($repartoSiguiente)
            <p class="extra-prioridad-resumen">Este turno se reparte con los de su mismo plazo{{ $g['limite'] ? ', que acabó el '.\App\Services\PeriodosExtraService::dia($g['limite']) : '' }}, por orden de prioridad y según la preferencia de cada agente.
                @if ($esAqui)Ahora toca un turno a Nº {{ $repartoSiguiente['policia']->numero_interno }} y puedes darle este.@else La siguiente asignación del reparto es para Nº {{ $repartoSiguiente['policia']->numero_interno }} (su preferido: {{ \App\Support\Fechas::corta($repartoSiguiente['g']['fecha']) }} · {{ \App\Services\RepartoExtraService::nombreTurno($repartoSiguiente['g']) }}).@endif
                <a href="{{ route('turnos-extra.reparto', $esteReparto) }}">Ir al reparto</a>.</p>
        @endif
    @endif
    @if ($avisoPreferencias)
        <div class="alert alert-warning" id="te-aviso-preferencias">
            <strong>Ojo:</strong> {{ $avisoPreferencias }}
            @if ($plazoTerminado)
                Mejor repártelo desde la lista, que tiene en cuenta lo que prefiere cada uno.
                <p class="mb-0 mt-2"><a class="btn btn-sm btn-volver" href="{{ route('turnos-extra.reparto', $esteReparto) }}">Ir al reparto</a></p>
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
                $ojo = $pierde[$c->policia->id.'|'.$g['clave']]['texto'] ?? null;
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
                        @include('turnos-extra._ojo', ['avisos' => ['Su preferencia' => $pierde[$c->policia->id.'|'.$g['clave']]['detalle'] ?? null, 'Otro agente sin turno' => $leToca ? $sinNinguno : null]])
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
                    @if ($puedeAsignar && $item['estado'] === 'abierto' && isset($c->inscripcion))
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
    @if (! empty($rechazados))<p class="text-muted" style="margin:0">Rechazados: Nº {{ implode(', ', $rechazados) }}</p>@endif
</div></div>
