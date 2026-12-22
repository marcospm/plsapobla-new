{{--
    Paso 1, «Publicar turnos»: los turnos a los que les faltan policías, por meses. Se marcan (o un mes entero), se pulsa
    «Continuar», se elige el plazo y se confirma con el resumen. Todo es un solo formulario (te-lote).
--}}
@php
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    // Con «Ver por agente»: solo los turnos en que falta ese agente.
    $numFiltro = ! empty($filtroAgente) ? (string) ($filtroAgente->numero_interno ?: $filtroAgente->id) : null;
    $lista = $sinPublicar->when($numFiltro !== null, fn ($l) => $l->filter(fn ($t) => collect($t['ausentes'])->contains(fn ($a) => str_starts_with($a, "Nº {$numFiltro} ·"))))->values();
    $porMes = $lista->groupBy('mes');
    $marcados = (array) old('turnos', []);
    $mesInicial = $lista->first(fn ($t) => in_array($t['valor'], $marcados, true))['mes'] ?? $porMes->keys()->first();
    $plazas = fn (int $n) => $n === 1 ? '1 plaza' : "{$n} plazas";
@endphp
<section data-te-vista="publicar" id="card-por-cubrir" @if ($vista !== 'publicar') hidden @endif>
    @include('turnos-extra._vista-cabecera', ['titulo' => '1. Publicar turnos'.($numFiltro !== null ? " · Nº {$numFiltro}" : ''), 'texto' => 'Marca los turnos que quieras publicar y pulsa «Continuar».'])
    @if ($numFiltro !== null)
        <p class="aviso-dotacion-nota">Solo los turnos en que falta Nº {{ $numFiltro }}. <a href="{{ route('turnos-extra.index') }}#card-por-cubrir">Ver todos</a></p>
    @endif

    @if ($lista->isEmpty())
        <div class="tg-caja">{{ $numFiltro !== null ? "Nº {$numFiltro} no falta en ningún turno por publicar." : 'No queda nada por publicar: a ningún turno le faltan policías sin convocar.' }}</div>
    @else
        <form method="POST" action="{{ route('turnos-extra.publicarLote') }}" id="te-lote">
            @csrf
            <div data-te-lote-paso="elegir" data-te-meses>
                <div class="tg-botones" role="group" aria-label="Mes">
                    @foreach ($porMes as $ym => $filas)
                        <button type="button" class="btn btn-volver" data-te-mes="{{ $ym }}" aria-pressed="{{ $ym === $mesInicial ? 'true' : 'false' }}" title="{{ $filas->count() }} por publicar ({{ $plazas((int) $filas->sum('pendientes')) }})">{{ ucfirst($nombreMes($ym)) }} ({{ $filas->count() }})</button>
                    @endforeach
                </div>
                @foreach ($porMes as $ym => $filas)
                    <div data-te-mes-lista="{{ $ym }}" data-nombre="{{ $nombreMes($ym) }}" @if ($ym !== $mesInicial) hidden @endif>
                        <label class="tg-todos"><input type="checkbox" class="js-todos"> Seleccionar todos los de {{ $nombreMes($ym) }} ({{ $filas->count() }})</label>
                        @foreach ($filas as $t)
                            <div class="tg-turno">
                                <label class="tg-turno-marcar">
                                    <input type="checkbox" class="js-lote" name="turnos[]" value="{{ $t['valor'] }}" data-mes="{{ $ym }}" data-plazas="{{ $t['pendientes'] }}" data-inicio="{{ $F::inicioTurno($t['fecha'], $t['turno'])->format('Y-m-d\TH:i') }}" data-texto="{{ $F::conDia($t['fecha']) }}" @checked(in_array($t['valor'], $marcados, true))>
                                    <span class="tg-turno-datos">
                                        <strong>{{ ucfirst($F::conDia($t['fecha'])) }}</strong> <span class="turno-badge turno-{{ $t['turno'] }}">{{ $CM::labelTurno($t['turno']) }}</span>
                                        <small>Hay {{ $t['disponibles'] }} de {{ $t['minimo'] }} policías. {{ $t['ausentes'] ? 'Falta: '.implode(', ', $t['ausentes']).'.' : $t['motivo'].'.' }}@if ($t['publicadas'] > 0) Ya publicadas sin asignar: {{ $t['publicadas'] }}.@endif</small>
                                    </span>
                                    <strong class="tg-turno-plazas">{{ $plazas($t['pendientes']) }}</strong>
                                </label>
                                <a class="tg-turno-enlace" href="{{ route('turnos-extra.index', ['crearFecha' => $t['fecha'], 'crearTurno' => $t['turno'], 'crearPlazas' => $t['pendientes'], 'crearMotivo' => $t['motivo']]) }}#card-publicar-extra" title="Abrir el formulario con estos datos para cambiarlos antes de publicar">Cambiar datos</a>
                            </div>
                        @endforeach
                    </div>
                @endforeach
                <div class="tg-barra">
                    <span data-te-cuenta aria-live="polite">Todavía no has marcado ninguno.</span>
                    <button type="button" class="btn btn-primary" id="te-lote-continuar" disabled>Continuar</button>
                </div>
            </div>

            <div data-te-lote-paso="plazo" hidden>
                <h3 class="tg-pregunta" tabindex="-1">¿Hasta cuándo se pueden apuntar?</h3>
                <div class="tg-caja">@include('turnos-extra._elegir-plazo', ['campo' => 'inscripcion_hasta', 'idCampo' => 'te-lote-plazo', 'valor' => old('modalidad') === null ? old('inscripcion_hasta') : null])</div>
                <div class="tg-caja" data-te-resumen hidden>
                    <h3>Vas a publicar</h3>
                    <p data-te-resumen-texto></p>
                    <button class="btn btn-primary" type="submit" id="te-lote-boton">Publicar</button>
                </div>
                <button type="button" class="btn btn-volver" id="te-lote-atras">← Cambiar los turnos marcados</button>
            </div>
        </form>
    @endif
</section>
