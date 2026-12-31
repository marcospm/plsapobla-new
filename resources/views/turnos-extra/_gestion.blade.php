{{--
    Gestión de turnos extra (administración y responsables). Se abre en una portada con los tres pasos (publicar, esperar
    a que se apunten y repartir) y cada paso tiene su vista: solo se ve una a la vez (data-te-vista, ver _gestion-js).
--}}
@php
    $cubrir = collect($porCubrir);
    $sinPublicar = $cubrir->where('pendientes', '>', 0);
    $nPorPublicar = $sinPublicar->count();
    $nPolicias = (int) $sinPublicar->sum('pendientes');
    $nAbiertos = count($gestionAbiertos['enPlazo']);
    $nPorRepartir = $porRepartir;
    // Para cuadrar: policías que faltan en los turnos bajo mínimo (= plazas por publicar + ya convocadas sin asignar), y por qué.
    $cuadre = \App\Services\TurnoExtraService::cuadre($porCubrir);
    $desglose = \App\Services\TurnoExtraService::desglose($porCubrir);
    $nombreMes = fn (string $ym) => \App\Services\RepartoExtraService::nombreMes($ym);
    $primerCierre = collect($gestionAbiertos['enPlazo'])->pluck('limite')->filter()->min();
    $turnos = fn (int $n) => $n === 1 ? '1 turno' : "{$n} turnos";
    $policias = fn (int $n) => $n === 1 ? '1 policía' : "{$n} policías";

    // Abiertos a los que les quedan pocos días y siguen sin asignar: se avisa en el paso 2.
    $cercanos = \App\Services\RepartoExtraService::cercanosSinAsignar($gestionAbiertos['enPlazo']);

    $pasos = [];
    if ($puedeRevisar) {
        $pasos[1] = ['nombre' => 'Publicar', 'n' => $nPorPublicar, 'boton' => 'Publicar turnos', 'url' => '#card-por-cubrir',
            'frase' => $nPorPublicar ? ($nPolicias === 1 ? 'Falta ' : 'Faltan ').$policias($nPolicias).' en '.$turnos($nPorPublicar) : 'No falta nada por publicar',
            'pie' => $nPorPublicar ? $sinPublicar->groupBy('mes')->map(fn ($filas, $ym) => ucfirst($nombreMes($ym)).': '.$policias((int) $filas->sum('pendientes')).' en '.$turnos($filas->count()))->implode(' · ') : 'Todos los turnos tienen gente o ya están publicados.'];
        $pasos[2] = ['nombre' => 'Esperar a que se apunten', 'n' => $nAbiertos, 'boton' => 'Ver apuntados', 'url' => '#card-plazo',
            'frase' => $nAbiertos ? ($nAbiertos === 1 ? '1 turno abierto' : "{$nAbiertos} turnos abiertos") : 'Ningún turno abierto',
            'pie' => $nAbiertos ? ($primerCierre ? 'El primer plazo termina el '.$plazoTexto($primerCierre).'. ' : '').($cercanos ? 'Si no quieres esperar, puedes cerrar un plazo y repartir ya sus turnos.' : 'No tienes que hacer nada hasta entonces.') : 'Cuando publiques, aquí verás quién se apunta.'];
    }
    if ($puedeRepartir) {
        $pasos[3] = ['nombre' => 'Repartir', 'n' => $nPorRepartir, 'boton' => 'Repartir', 'url' => route('turnos-extra.reparto'),
            'frase' => $nPorRepartir ? ($nPorRepartir === 1 ? '1 turno listo para repartir' : "{$nPorRepartir} turnos listos para repartir") : 'Nada por repartir',
            'pie' => $nPorRepartir ? 'Ya ha terminado el plazo. La app te dice a quién le toca.' : 'Cuando termine un plazo, el turno pasará aquí.'];
    }
    // Se empieza por lo que ya se puede repartir; después, lo que falta por publicar. Esperar no pide hacer nada.
    $toca = collect([3, 1])->first(fn ($p) => ($pasos[$p]['n'] ?? 0) > 0);

    // Vista con la que se abre: la portada, o la que pide el enlace, el filtro o el formulario que ha vuelto con errores.
    $vista = match (true) {
        (bool) $crearFecha, old('modalidad') !== null => 'mano',
        $errors->has('lote') || old('turnos') !== null => 'publicar',
        $errors->has('plazo') || old('plazo_turnos') !== null => 'abiertos',
        $conFiltros => 'consultar',
        default => 'inicio',
    };
@endphp

<section data-te-vista="inicio" id="te-inicio" @if ($vista !== 'inicio') hidden @endif>
    @if (auth()->user()->gestionaCuadrante())
        <p class="mb-4"><a href="{{ route('turnos-extra.guia') }}" class="btn btn-gestion" id="te-guia">Leer la guía antes de empezar a usar la gestión de turnos extra</a></p>
    @endif
    @if ($pasos)
        <p class="tg-intro">{{ $toca ? 'Esto es lo que hay que hacer ahora.' : ($cercanos ? 'Hay turnos cercanos sin asignar: míralos en el paso 2.' : 'Todo al día: ahora no tienes que hacer nada.') }}</p>
        <ol class="tg-pasos">
            @foreach ($pasos as $num => $p)
                <li @class(['tg-paso', 'tg-paso-toca' => $toca === $num]) data-te-paso="{{ $num }}" data-n="{{ $p['n'] }}">
                    <span class="tg-paso-num" aria-hidden="true">{{ $p['n'] ? $num : '✓' }}</span>
                    <div>
                        <div class="tg-paso-nombre">{{ $num }}. {{ $p['nombre'] }}@if ($toca === $num) <span class="tg-toca">Empieza por aquí</span>@endif</div>
                        <div class="tg-paso-frase">{{ $p['frase'] }}</div>
                        <div class="tg-paso-pie">{{ $p['pie'] }}</div>
                        @if ($num === 2)
                            @include('turnos-extra._cercanos')
                        @endif
                    </div>
                    <div class="tg-paso-botones">
                        @if ($p['n'])<a class="btn {{ $toca === $num ? 'btn-primary' : 'btn-volver' }}" href="{{ $p['url'] }}">{{ $p['boton'] }}</a>@endif
                        @if ($num === 1 && $desglose)<button type="button" class="btn btn-volver" id="te-desglose-abrir" aria-haspopup="dialog" title="Ver en qué turnos faltan policías y por qué">Desglose</button>@endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif

    @if ($puedeCrear)
        <div class="tg-paso tg-paso-mano" id="te-crear-mano">
            <span class="tg-paso-num" aria-hidden="true">+</span>
            <div>
                <div class="tg-paso-nombre">Cuando lo necesites</div>
                <div class="tg-paso-frase">Crear un turno a mano</div>
                <div class="tg-paso-pie">Un refuerzo, un evento o un día suelto, de Sa Pobla o de otro municipio.</div>
            </div>
            <div class="tg-paso-botones"><a href="#card-publicar-extra" class="btn btn-volver">Crear turno</a></div>
        </div>
    @endif

    <div class="tg-botones mb-4">
        <a href="#te-consultar" class="btn btn-volver">Consultar turnos</a>
        @if ($puedeCrear)
            @if (\App\Services\HojaHorasExtraService::activa())<a href="{{ route('hojas.pendientes') }}" class="btn btn-volver">Hojas de horas por revisar{{ $hojasPendientes ? " ({$hojasPendientes})" : '' }}</a>@endif
        @endif
        @if ($verComputo)<a href="{{ route('prioridad.index') }}" class="btn btn-volver">Cómputo actual horas extra</a>@endif
    </div>

    @if ($puedeRevisar)
        <details class="tg-cuadre" id="te-cuadre">
            <summary>Cuadrar con las ausencias</summary>
            <p><strong>{{ $cuadre['faltan'] }}</strong> policías faltan en turnos bajo mínimo
                <br>{{ $cuadre['porPublicar'] }} plazas por publicar · {{ $cuadre['convocadas'] }} convocadas sin asignar
                @if ($cuadre['texto'] !== '')<br>{{ $cuadre['texto'] }}@endif</p>
        </details>
    @endif
</section>

@if ($puedeRevisar)
    @include('turnos-extra._por-cubrir')
    @include('turnos-extra._abiertos')
    <!-- fin turnos por cubrir -->
@endif

@if ($puedeCrear)
    <section data-te-vista="mano" id="card-publicar-extra" @if ($vista !== 'mano') hidden @endif>
        @include('turnos-extra._vista-cabecera', ['titulo' => 'Crear un turno extra a mano', 'texto' => 'Un refuerzo, un evento o un día suelto, de Sa Pobla o de otro municipio.'])
            @if ($crearFecha)<p class="aviso-dotacion-nota">La fecha y el motivo ya están puestos: revisa día o tarde y el motivo, y publica el turno extra.</p>@endif
            <form method="POST" action="{{ route('turnos-extra.store') }}" id="te-form" autocomplete="off" @if (! $crearFecha) data-vaciar="1" @endif>
                @csrf
                @include('turnos-extra._campos', ['modo' => 'nuevo', 'd' => array_filter(['fecha' => $crearFecha, 'turno' => $crearTurno ?? null, 'plazas' => $crearFecha ? $crearPlazas : null, 'motivo' => $crearFecha ? $crearMotivo : null]), 'origen' => 'local', 'ref' => null])
                <div class="tg-caja">
                    <h3>3. Vas a publicar</h3>
                    <p data-te-mano-resumen aria-live="polite">Pon la fecha y el plazo para ver el resumen.</p>
                    <button class="btn btn-primary" type="submit" id="te-mano-boton">Publicar</button>
                </div>
            </form>
    </section>
@endif

<section data-te-vista="consultar" id="te-consultar" @if ($vista !== 'consultar') hidden @endif>
    @include('turnos-extra._vista-cabecera', ['titulo' => 'Consultar turnos', 'texto' => 'Busca los turnos de un agente o mira la lista completa.'])
    @include('turnos-extra._por-agente')
    @include('turnos-extra._lista', ['gestion' => true])
</section>

@if ($puedeRevisar && $desglose)
    @include('turnos-extra._desglose')
@endif

@include('turnos-extra._gestion-js')
