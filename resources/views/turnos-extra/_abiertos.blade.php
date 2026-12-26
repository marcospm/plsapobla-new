{{--
    Paso 2, «Turnos abiertos»: los publicados que esperan apuntados, con quién se ha apuntado. Cada uno (o varios a la vez)
    puede cambiar de plazo o cerrarse ya; la barra con los botones para varios sale al marcar el primero. Los que tienen el plazo terminado van aparte, por si hay que volver a abrirlos.
    Un solo formulario (te-plazo): los botones de una fila marcan solo ese turno.
--}}
@php
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $enPlazo = collect($gestionAbiertos['enPlazo']);
    $terminados = collect($gestionAbiertos['terminados']);
    $plazoMarcados = (array) old('plazo_turnos', []);
    $puedeCerrar = app(\App\Services\TurnoExtraService::class)->puedeEliminar(auth()->user());
    $apuntarOtros = \App\Services\TurnoExtraService::puedeApuntarOtros(auth()->user());
    $mesesAbiertos = $enPlazo->groupBy('mes');
    $mesAbierto = $enPlazo->first(fn ($t) => in_array($t['valor'], $plazoMarcados, true))['mes'] ?? $mesesAbiertos->keys()->first();
    // Para marcar de golpe los que terminan el mismo día.
    $porDia = $enPlazo->whereNotNull('valor')->groupBy(fn ($t) => \App\Services\TurnoExtraService::diaDelPlazo($t['limite']))->sortKeys();
@endphp
<section data-te-vista="abiertos" id="card-plazo" @if ($vista !== 'abiertos') hidden @endif>
    @include('turnos-extra._vista-cabecera', ['titulo' => '2. Turnos abiertos', 'texto' => 'Los agentes se están apuntando. Cuando termine el plazo, pasan solos a «Repartir».'])
    @include('turnos-extra._cercanos')
    @include('turnos-extra._sin-contestar', ['faltan' => $gestionAbiertos['sinContestar']])

    @if ($enPlazo->isEmpty() && ! $gestionAbiertos['municipios'])
        <div class="tg-caja">No hay ningún turno abierto.</div>
    @endif

    @if ($enPlazo->isNotEmpty())
        <div data-te-meses>
            <div class="tg-botones mb-2" role="group" aria-label="Mes">
                @foreach ($mesesAbiertos as $ym => $filas)
                    <button type="button" class="btn btn-volver" data-te-mes="{{ $ym }}" aria-pressed="{{ $ym === $mesAbierto ? 'true' : 'false' }}">{{ ucfirst($nombreMes($ym)) }} ({{ $filas->count() }})</button>
                @endforeach
            </div>
            @if ($porDia->count() > 1)
                <div class="tg-botones mb-2" role="group" aria-label="Seleccionar por el día en que termina el plazo">
                    @foreach ($porDia as $dia => $delDia)
                        <button type="button" class="btn btn-sm btn-volver js-plazo-dia" data-grupo="{{ $dia }}">{{ $dia === 'sin' ? 'Los que no tienen plazo' : 'Los que terminan el '.$F::conDia($dia) }} ({{ $delDia->count() }})</button>
                    @endforeach
                </div>
            @endif
            @foreach ($mesesAbiertos as $ym => $filas)
                <div data-te-mes-lista="{{ $ym }}" data-nombre="{{ $nombreMes($ym) }}" @if ($ym !== $mesAbierto) hidden @endif>
                    @if ($filas->whereNotNull('valor')->isNotEmpty())<label class="tg-todos"><input type="checkbox" class="js-todos"> Seleccionar todos los de {{ $nombreMes($ym) }} ({{ $filas->whereNotNull('valor')->count() }})</label>@endif
                    @php $niveles = $filas->countBy(fn ($t) => $t['cobertura']['nivel']); @endphp
                    <p class="tg-cobertura-resumen">De los {{ $filas->count() }} de {{ $nombreMes($ym) }}: {{ collect(['ok' => 'con gente suficiente', 'justo' => 'en los que puede faltar', 'falta' => 'en los que falta gente'])->filter(fn ($x, $n) => $niveles->has($n))->map(fn ($x, $n) => $niveles[$n].' '.$x)->implode(' · ') }}.</p>
                    @foreach ($filas as $t)
                        @include('turnos-extra._abierto-fila', ['t' => $t, 'cerrado' => false])
                    @endforeach
                </div>
            @endforeach
            <div class="tg-barra" data-te-solo-varios>
                <strong data-te-cuenta aria-live="polite">Todavía no has marcado ninguno.</strong>
                <span class="tg-botones">
                    <button type="button" class="btn btn-volver js-plazo-cambiar" disabled>Cambiar plazo</button>
                    @if ($puedeCerrar)<button type="button" class="btn btn-primary js-plazo-cerrar" disabled>Cerrar ya</button>@endif
                </span>
            </div>
        </div>
    @endif

    @if ($gestionAbiertos['municipios'])
        <h3 class="tg-pregunta">Otros municipios</h3>
        @foreach ($gestionAbiertos['municipios'] as $t)
            <div class="tg-turno tg-cobertura-{{ $t['cobertura']['nivel'] }}">
                <div class="tg-turno-datos"><strong>{{ $t['municipio'] }} · {{ $F::conDia($t['fecha']) }}</strong> {{ $t['horario'] }}
                    @include('turnos-extra._cobertura', ['c' => $t['cobertura']])
                    <small>{{ $t['limite'] ? 'Se pueden apuntar hasta el '.$plazoTexto($t['limite']) : 'Sin plazo: puedes asignarlo cuando quieras' }} · {{ count($t['inscritos']) === 1 ? '1 apuntado' : count($t['inscritos']).' apuntados' }}</small></div>
                <a class="btn btn-volver" href="{{ route('turnos-extra.show', $t['ref']) }}">Ver ficha</a>
            </div>
        @endforeach
    @endif

    @if ($terminados->isNotEmpty())
        <details class="tg-caja" @if ($terminados->pluck('valor')->filter()->intersect($plazoMarcados)->isNotEmpty()) open @endif>
            <summary>Con el plazo ya terminado ({{ $terminados->count() }})</summary>
            <p class="text-muted">Están en el paso 3, «Repartir». Si quieres que se pueda apuntar más gente, cámbiales el plazo.</p>
            @foreach ($terminados as $t)
                @include('turnos-extra._abierto-fila', ['t' => $t, 'cerrado' => true])
            @endforeach
        </details>
    @endif

    @if ($enPlazo->isNotEmpty() || $terminados->isNotEmpty())
        <form method="POST" action="{{ route('turnos-extra.cambiarPlazoLote') }}" id="te-plazo" class="tg-caja" @if (! $plazoMarcados) hidden @endif>
            @csrf
            <input type="hidden" name="cerrar" value="" id="te-plazo-cerrar">
            <h3 tabindex="-1" id="te-plazo-titulo">Cambiar el plazo</h3>
            @include('turnos-extra._elegir-plazo', ['campo' => 'nuevo_plazo', 'idCampo' => 'te-plazo-nuevo', 'valor' => old('nuevo_plazo'), 'desde' => 'turno'])
            <p class="text-muted">Los apuntados siguen apuntados y no se avisa a nadie.</p>
            <div class="tg-botones">
                <button class="btn btn-primary" type="submit" id="te-plazo-boton" disabled>Guardar el plazo</button>
                <button class="btn btn-volver" type="button" id="te-plazo-cancelar">Cancelar</button>
            </div>
        </form>
    @endif

    @if (auth()->user()->gestionaCuadrante())
        {{-- El mismo ajuste que en Configuraciones → Turnos extra, donde solo entra el administrador. --}}
        <form method="POST" action="{{ route('turnos-extra.diasAviso') }}" class="tg-caja" id="te-dias-aviso">
            @csrf
            <label class="form-label" for="te-dias-aviso-campo">Avisar de los turnos sin asignar desde estos días antes</label>
            <div class="tg-botones">
                <input class="form-control" style="max-width:6rem" type="number" inputmode="numeric" min="0" max="60" required name="dias_aviso" id="te-dias-aviso-campo" value="{{ old('dias_aviso', app(\App\Support\Reglas::class)->turnosExtra()['diasAvisoSinAsignar']) }}">
                <button class="btn btn-volver" type="submit">Guardar</button>
            </div>
            <p class="form-help mb-0">Vale para todos los que gestionan los turnos. El aviso sale aquí y en Inicio. Con 0 no se avisa.</p>
        </form>
    @endif
</section>
