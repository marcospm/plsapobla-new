{{--
    Paso 2, «Turnos abiertos»: los publicados que esperan apuntados, agrupados por el plazo en que acaban, con quién se ha apuntado.
    Cada plazo se cierra entero, con su botón. Un turno (o varios) puede cambiar de plazo; la barra para varios sale al marcar el primero. Los que tienen el plazo terminado van aparte, por si hay que volver a abrirlos.
    Un solo formulario (te-plazo) para cambiar el plazo: los botones de una fila marcan solo ese turno.
--}}
@php
    $F = \App\Support\Fechas::class;
    $RE = \App\Services\RepartoExtraService::class;
    $enPlazo = collect($gestionAbiertos['enPlazo']);
    $terminados = collect($gestionAbiertos['terminados']);
    $plazoMarcados = (array) old('plazo_turnos', []);
    $puedeCerrar = app(\App\Services\TurnoExtraService::class)->puedeEliminar(auth()->user());
    $apuntarOtros = \App\Services\TurnoExtraService::puedeApuntarOtros(auth()->user());
    $textoFicha = app(\App\Services\TurnoExtraService::class)->textoFicha(auth()->user());
    $periodos = $gestionAbiertos['periodos'];
    $periodoVisible = $enPlazo->first(fn ($t) => in_array($t['valor'], $plazoMarcados ?: (array) session('te_movidos', []), true) || session('te_quien') === $t['ref'])['periodo'] ?? $periodos[0]['periodo'] ?? null;
    $hoyMismo = fn ($p) => \App\Services\PeriodosExtraService::dia($p['limite']);
@endphp
<section data-te-vista="abiertos" id="card-plazo" @if ($vista !== 'abiertos') hidden @endif>
    @include('turnos-extra._vista-cabecera', ['titulo' => '2. Turnos abiertos', 'texto' => 'Los agentes se están apuntando. Cuando termine un plazo, sus turnos pasan solos a «Repartir». Cada plazo tiene sus propias listas y se reparte por separado.'])
    @include('turnos-extra._cercanos')
    @include('turnos-extra._sin-contestar', ['faltan' => $gestionAbiertos['sinContestar'], 'porPlazo' => count($periodos) < 2 ? [] : collect($periodos)->mapWithKeys(fn ($p) => ['Se cierra el '.$hoyMismo($p) => $p['filas']->pluck('sinContestar')->flatten()->unique()->sort(SORT_NATURAL)->values()->all()])->filter()->all()])

    @if ($enPlazo->isEmpty())
        <div class="tg-caja">No hay ningún turno abierto.</div>
    @endif

    @if ($enPlazo->isNotEmpty())
        <div data-te-meses>
            <p class="text-muted mb-2">Toca un plazo para ver sus turnos.</p>
            <div class="tg-botones mb-2" role="group" aria-label="Plazos abiertos">
                @foreach ($periodos as $p)
                    <button type="button" class="btn btn-volver" data-te-mes="{{ $p['periodo'] }}" data-limite="{{ (new DateTimeImmutable($p['limite']))->setTimezone($F::tz())->format('Y-m-d\TH:i') }}" data-n="{{ $p['filas']->count() }}" aria-pressed="{{ $p['periodo'] === $periodoVisible ? 'true' : 'false' }}">Se cierra el {{ $hoyMismo($p) }} ({{ $p['filas']->count() }})</button>
                @endforeach
            </div>
            @foreach ($periodos as $p)
                @php $filas = $p['filas']; $niveles = $filas->countBy(fn ($t) => $t['cobertura']['nivel']); $nFilas = $filas->count(); @endphp
                <div data-te-mes-lista="{{ $p['periodo'] }}" data-nombre="se cierra el {{ $hoyMismo($p) }}" class="te-periodo" @if ($p['periodo'] !== $periodoVisible) hidden @endif>
                    <div class="te-periodo-cab">
                        <h3>Se cierra el {{ $plazoTexto($p['limite']) }}</h3>
                        @if ($puedeCerrar)
                            <form method="POST" action="{{ route('turnos-extra.cambiarPlazoLote') }}" data-confirmar="¿Cerrar ya el plazo que acaba el {{ $hoyMismo($p) }}? Se cierra entero, con {{ $nFilas === 1 ? 'su turno' : "sus {$nFilas} turnos" }}. Nadie más podrá apuntarse ni cambiar su orden, y se avisará a los apuntados." data-confirmar-boton="Cerrar plazo">
                                @csrf
                                <input type="hidden" name="cerrar" value="{{ $p['periodo'] }}">
                                <button type="submit" class="btn btn-primary">Cerrar este plazo ({{ $nFilas === 1 ? '1 turno' : "{$nFilas} turnos" }})</button>
                            </form>
                        @endif
                    </div>
                    <label class="tg-todos"><input type="checkbox" class="js-todos" autocomplete="off"> Seleccionar todos los de este plazo ({{ $nFilas }})</label>
                    <p class="tg-cobertura-resumen">De los {{ $nFilas }} de este plazo: {{ collect(['ok' => 'con gente suficiente', 'justo' => 'en los que puede faltar', 'falta' => 'en los que falta gente'])->filter(fn ($x, $n) => $niveles->has($n))->map(fn ($x, $n) => $niveles[$n].' '.$x)->implode(' · ') }}.</p>
                    @foreach ($filas as $t)
                        @include('turnos-extra._abierto-fila', ['t' => $t, 'cerrado' => false])
                    @endforeach
                </div>
            @endforeach
            <div class="tg-barra" data-te-solo-varios>
                <strong data-te-cuenta aria-live="polite">Todavía no has marcado ninguno.</strong>
                <span class="tg-botones">
                    <button type="button" class="btn btn-volver js-plazo-cambiar" disabled>Cambiar plazo</button>
                </span>
            </div>
        </div>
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
            <h3 tabindex="-1" id="te-plazo-titulo">Cambiar el plazo</h3>
            @include('turnos-extra._elegir-plazo', ['campo' => 'nuevo_plazo', 'idCampo' => 'te-plazo-nuevo', 'valor' => old('nuevo_plazo'), 'desde' => 'turno'])
            <p class="text-muted">Los apuntados siguen apuntados y se les avisa. Si cambias un plazo entero a un día sin otro plazo, conservan su orden y su número. Si no, los turnos entran sin ordenar en la lista de su nuevo plazo.</p>
            <div class="tg-botones">
                <button class="btn btn-primary" type="submit" id="te-plazo-boton" disabled>Guardar el plazo</button>
                <button class="btn btn-volver" type="button" id="te-plazo-cancelar">Cancelar</button>
            </div>
        </form>
    @endif

    <p><a class="btn btn-volver" href="{{ route('turnos-extra.plazos') }}">Historial de plazos</a></p>

    @if (auth()->user()->gestionaCuadrante())
        {{-- El mismo ajuste que en Configuraciones → Turnos extra. --}}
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
