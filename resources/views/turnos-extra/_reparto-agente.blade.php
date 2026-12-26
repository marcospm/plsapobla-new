{{--
    Un agente del reparto en una línea que se despliega con todos sus turnos. Abierto solo el agente al que le toca, que es
    el único con botones «Asignar». Parámetros: $a (agente de RepartoExtraService::estado), $puesto (null = ya no puede ninguno
    o ya tiene los que quería) y, si tiene puesto, $delante y $detras (los agentes de al lado, o null).
--}}
@php
    $p = $a['policia'];
    $esSig = $sig && (int) $sig['policia']->id === (int) $p->id;
    $posibles = collect($a['opciones'])->where('estado', '!=', 'salta');
    $primero = $posibles->first();
    $fuera = $esSig ? collect() : $posibles;
    $conError = old('policia_id') == $p->id && $errors->has('reparto');
    // Los que le han tocado en este reparto; los de antes solo se notan en sus horas.
    $nTurnos = count($a['asignados']);
    // Los que se ven sin desplegar más: con listas largas, el resto queda plegado.
    $aLaVista = 4;
    // Con un solo turno no hay nada que ordenar: es su primero.
    $unico = count($a['opciones']) === 1;
@endphp
<details @class(['tg-agente', 'tg-agente-toca' => $esSig]) @if ($esSig || $conError) open @endif>
    <summary>
        <span class="tg-agente-puesto">{{ $puesto ?? '–' }}</span>
        <span class="tg-agente-nombre"><strong>Nº {{ $p->numero_interno }}</strong> {{ $p->nombre }} @if ($esSig)<span class="tg-toca">Le toca ahora</span>@endif</span>
        <span class="tg-agente-dato">{{ $fmt($a['stats']['total']) }} h · {{ $nTurnos ? ($nTurnos === 1 ? '1 asignado' : "{$nTurnos} asignados") : 'sin turnos' }}{{ $a['quiere'] !== null ? " de {$a['quiere']} que quiere" : ' en este reparto' }}@if ($a['sinContestar']) <span class="badge badge-warning">No ha dicho cuántos quiere</span>@endif</span>
        <span class="tg-agente-prefiere">@if ($primero && ! $esSig && ! $a['completo']){{ $primero['orden'] === null && ! $unico ? 'Sin ordenar' : 'Prefiere' }}: {{ $F::conDia($primero['g']['fecha']) }} <span class="turno-badge {{ $turnoClase($primero['g']['turno']) }}">{{ $CM::labelTurno($primero['g']['turno']) }}</span>@endif</span>
    </summary>
    <div class="tg-agente-cuerpo">
        <p class="text-muted te-reparto-sub">Antigüedad {{ $p->fecha_antiguedad ? $F::corta($p->fecha_antiguedad) : '—' }}@if ($p->en_practicas) · prácticas @endif · {{ $fmt($a['stats']['total']) }} h en {{ $estado['anio'] }} · <a href="{{ route('prioridad.show', ['id' => $p->id, 'anio' => $estado['anio']]) }}">Ver sus horas</a></p>
        @if ($puesto)
            <p class="te-reparto-sub te-porque"><strong>Por qué va el {{ $puesto }}.º:</strong> {{ $delante ? \App\Support\Prioridad::motivoFrenteA($delante, $p, $estado['stats'], $estado['anio']) : \App\Services\PropuestaRepartoService::porque($p, $detras, $estado['stats']).'.' }}</p>
        @endif
        @if ($nTurnos)
            <p class="te-reparto-sub">En este reparto ya tiene: @foreach ($a['asignados'] as $as)<span class="te-chip te-chip-asignado">{{ $F::conDia($as['fecha']) }} <span class="turno-badge {{ $turnoClase($as['turno']) }}">{{ $CM::labelTurno($as['turno']) }}</span></span> @endforeach</p>
        @endif
        @if (! $unico && collect($a['opciones'])->every(fn ($o) => $o['orden'] === null))
            <p class="text-muted te-reparto-sub">No los ha ordenado: salen por fecha.</p>
        @elseif (! $unico)
            <p class="text-muted te-reparto-sub">Sus turnos salen por su orden de preferencia: el 1.º es el que más le interesa.</p>
        @endif
        @foreach ($a['opciones'] as $o)
            @if ($loop->index === $aLaVista)<details class="te-fuera-orden"><summary>Ver {{ $loop->count - $aLaVista }} más</summary>@endif
            @php
                $g = $o['g'];
                $preferido = $esSig && $clave($g) === $clave($sig['g']);
                $ojo = $esSig ? $pierde[$p->id.'|'.$clave($g)]['texto'] ?? null : null;
            @endphp
            <div @class(['tg-reparto-turno', 'tg-reparto-turno-no' => $o['estado'] === 'salta'])>
                <span class="tg-reparto-orden">{{ $o['orden'] !== null ? $o['orden'].'.º' : ($unico ? '1.º' : '–') }}</span>
                <span class="tg-reparto-fecha">{{ $F::conDia($g['fecha']) }} <span class="turno-badge {{ $turnoClase($g['turno']) }}">{{ $CM::labelTurno($g['turno']) }}</span>@if ($o['estado'] === 'salta')<small>No puede: {{ $o['motivo'] }}</small>@endif</span>
                @if ($esSig && $o['estado'] !== 'salta')
                    <form method="POST" action="{{ route('turnos-extra.repartoAsignar') }}" class="te-chip-form js-reparto-asignar"
                          data-confirmar="{{ $ojo ? $ojo.' ' : '' }}¿Asignar {{ $ojo ? 'igualmente ' : '' }}el {{ $etiqueta($g) }} a Nº {{ $p->numero_interno }}? Se le avisará." data-confirmar-boton="{{ $ojo ? 'Asignar igualmente' : 'Asignar' }}">
                        @csrf
                        <input type="hidden" name="anio" value="{{ $anio }}">
                        <input type="hidden" name="vacante_id" value="{{ $g['rep'] }}">
                        <input type="hidden" name="policia_id" value="{{ $p->id }}">
                        <button type="submit" class="btn {{ $preferido ? 'btn-primary' : 'btn-volver' }}" @if ($preferido) id="te-asignar-siguiente" @endif aria-label="Asignar el {{ $etiqueta($g) }}">Asignar</button>
                    </form>
                @endif
                @if ($esSig)@include('turnos-extra._ojo', ['avisos' => ['Su preferencia' => $pierde[$p->id.'|'.$clave($g)]['detalle'] ?? null, 'Otro agente sin turno' => $sinNinguno[$clave($g)] ?? null]])@endif
            </div>
            @if ($loop->last && $loop->index >= $aLaVista)</details>@endif
        @endforeach
        @if ($fuera->isNotEmpty())
            <details class="te-fuera-orden" @if ($conError) open @endif>
                <summary>Asignar fuera de orden</summary>
                <form method="POST" action="{{ route('turnos-extra.repartoAsignar') }}">
                    @csrf
                    <input type="hidden" name="anio" value="{{ $anio }}">
                    <input type="hidden" name="policia_id" value="{{ $p->id }}">
                    <p class="text-muted">{{ $a['completo'] ? "Nº {$p->numero_interno} ya tiene los turnos que quería." : "Todavía no le toca a Nº {$p->numero_interno}." }} Puedes darle un turno si explicas por qué: el motivo queda registrado.</p>
                    <label class="form-label" for="fo-turno-{{ $p->id }}">Turno</label>
                    <select class="form-control" id="fo-turno-{{ $p->id }}" name="vacante_id" required>
                        @foreach ($fuera as $o)<option value="{{ $o['g']['rep'] }}" @selected(old('vacante_id') == $o['g']['rep'])>{{ $etiqueta($o['g']) }}{{ $o['orden'] !== null ? ' · preferencia '.$o['orden'] : '' }}{{ isset($pierde[$p->id.'|'.$clave($o['g'])]) ? ' · ojo: '.$pierde[$p->id.'|'.$clave($o['g'])]['corto'] : '' }}</option>@endforeach
                    </select>
                    <label class="form-label" for="fo-motivo-{{ $p->id }}" style="margin-top:0.5rem">Motivo</label>
                    <textarea class="form-control" id="fo-motivo-{{ $p->id }}" name="motivo" rows="2" required minlength="10" maxlength="500" placeholder="Por qué se asigna sin seguir el orden">{{ $conError ? old('motivo') : '' }}</textarea>
                    <button class="btn btn-primary" type="submit" style="margin-top:0.5rem" data-confirmar="¿Asignar fuera de orden a Nº {{ $p->numero_interno }}? Se le avisará y quedará registrado con el motivo.">Asignar</button>
                </form>
            </details>
        @endif
    </div>
</details>
