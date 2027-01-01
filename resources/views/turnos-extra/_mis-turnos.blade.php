{{--
    El agente se apunta a los turnos extra abiertos y los ordena por preferencia.
    Pensado para que sea fácil de usar sin experiencia: una frase que dice qué hay que hacer, tarjetas grandes con
    un botón «Apuntarme» en cada turno, y el orden con «Subir» / «Bajar», que se guarda solo al pulsar.
--}}
@php
    $F = \App\Support\Fechas::class;
    $RE = \App\Services\RepartoExtraService::class;
    $CM = \App\Support\CuadranteMensual::class;
    $hasta = fn ($l) => $l ? (new DateTimeImmutable($l))->setTimezone($F::tz())->format('d/m \a \l\a\s H:i') : null;
    $abiertos = collect($mis['abiertos']);
    $lista = collect($mis['lista']);
    // Turnos a los que se acaba de apuntar (varios a la vez): salen resaltados en su lista.
    $recien = array_map('intval', (array) session('recienApuntados', []));
    $nRecien = $lista->filter(fn ($x) => in_array((int) $x['g']['rep'], $recien, true))->count();
    $movido = (int) session('movido', 0);
    // «Guardado», junto a lo que ha cambiado: en el turno movido, en la pregunta de cuántos o arriba de la lista.
    $guardado = session('guardado');
    $guardadoNumero = (bool) session('guardadoNumero');
    $periodos = collect($mis['periodos']);
    $primeroSinContestar = $periodos->firstWhere('sinContestar', true);
    $diaPlazo = fn (?string $l) => \App\Services\PeriodosExtraService::dia($l);
    $apuntables = $abiertos->where('apuntado', false)->where('puede', true);
    $nParaMi = $apuntables->count();
    $nSinOrden = $mis['sinOrdenar'];
    $faltaDecir = $mis['sinContestar'];
    $nombreTurno = fn (array $g) => $RE::cuando($g).', '.$RE::nombreTurno($g);
@endphp
<div id="mis-turnos" class="te-sencillo">

    @include('partials.hojas-por-rellenar')

    {{-- Lo que hay para el agente, en un cuadro: en el ordenador, por columnas; en el móvil, por filas. Se toca la parte entera. --}}
    <div class="te-que-hacer" role="status">
        @if ($nSinOrden || $faltaDecir)
            <a class="te-parte te-parte-aviso" href="{{ $nSinOrden ? '#mi-orden' : '#te-quiere-'.$primeroSinContestar['periodo'] }}">
                <span class="te-parte-num">{{ $nSinOrden ?: '?' }}</span> <strong>{{ $nSinOrden ? ($nSinOrden === 1 ? 'turno sin ordenar' : 'turnos sin ordenar') : '¿Con cuántos turnos te conformas?' }}</strong>
                <span class="te-parte-texto">{{ $faltaDecir ? ($nSinOrden ? 'Y te falta decir con cuántos turnos te conformas.' : 'Te falta contestarlo.') : 'Los que no ordenes van al final de tu lista.' }}</span>
                <span class="te-parte-ir">{{ $nSinOrden ? 'Ordenar mis turnos ↓' : 'Contestar ↓' }}</span>
            </a>
        @elseif ($lista->isNotEmpty())
            <a class="te-parte te-parte-hecho" href="#mi-orden">
                <span class="te-parte-num" aria-hidden="true">✓</span> <strong>Todo hecho</strong>
                <span class="te-parte-texto">Cuando termine cada plazo se reparten sus turnos y te avisamos.</span>
                <span class="te-parte-ir">{{ $periodos->contains(fn ($p) => $p['lista']->count() > 1) ? 'Ver mi orden' : ($lista->count() === 1 ? 'Ver mi turno' : 'Ver mis turnos') }} ↓</span>
            </a>
        @endif
        @if ($nParaMi)
            <a class="te-parte" href="#te-abiertos">
                <span class="te-parte-num">{{ $nParaMi }}</span> <strong>{{ $nParaMi === 1 ? 'turno al que te puedes apuntar' : 'turnos a los que te puedes apuntar' }}</strong>
                <span class="te-parte-ir">Ver los turnos ↓</span>
            </a>
        @else
            <div class="te-parte">
                <span class="te-parte-num">0</span> <strong>turnos extra nuevos para ti</strong>
                <span class="te-parte-texto">Te avisaremos cuando se publique alguno.</span>
            </div>
        @endif
        @if ($verComputo)
            <a class="te-parte" href="{{ route('prioridad.show', auth()->id()) }}">
                <span class="te-parte-num" aria-hidden="true">≡</span> <strong>Mi histórico de turnos extra</strong>
                <span class="te-parte-texto">Los del año, con su fecha y su horario.</span>
                <span class="te-parte-ir">Ver el histórico ›</span>
            </a>
        @endif
    </div>

    @if ($misProximos->isNotEmpty())
        <div class="card mb-4 te-proximos" id="te-proximos"><div class="card-body">
            <h2 class="te-tarjeta-titulo">Tus próximos turnos extra confirmados</h2>
            <ul class="te-proximos-lista">
                @foreach ($misProximos as $it)
                    <li>
                        <span class="te-proximos-fecha">@if ($it['fechaFin'] === $it['fecha']){{ $F::conDia($it['fecha']) }}@else{{ $F::corta($it['fecha']) }} – {{ $F::corta($it['fechaFin']) }}@endif</span>
                        @if ($it['origen'] === 'local')<span class="turno-badge turno-{{ $CM::normalizar($it['turno']) }}">{{ $it['horario'] }}</span>@else<span class="badge badge-secondary">{{ $it['horario'] }}</span>@endif
                        <span class="text-muted">{{ $it['municipio'] }}{{ $it['motivo'] ? ' · '.$it['motivo'] : '' }}</span>
                        <a href="{{ route('turnos-extra.show', $it['ref']) }}" class="btn btn-secondary">Ver</a>
                    </li>
                @endforeach
            </ul>
            <p class="form-help" style="margin-bottom:0">@if (\App\Services\HojaHorasExtraService::activa())Después de hacerlo, entrega la hoja en <a href="{{ route('hojas.index') }}">Mis hojas de horas extra</a>.@elseDespués de hacerlo, rellena la hoja de horas extra, como siempre.@endif</p>
        </div></div>
    @endif

    @if ($noTocados->isNotEmpty())
        <details class="card mb-4" id="no-te-han-tocado"><summary class="card-body"><strong>Turnos que no te han tocado</strong> ({{ $noTocados->count() }})</summary>
            <div class="card-body" style="padding-top:0">
                <ul class="te-proximos-lista">
                    @foreach ($noTocados as $t)
                        <li>
                            <span class="te-proximos-fecha">{{ $t['cuando'] }}</span>
                            <span>{{ $t['turno'] }}{{ $t['quien'] !== '' ? ' · Es para '.$t['quien'] : '' }}</span>
                            <span class="text-muted">{{ $t['motivo'] ?? 'Pregunta el motivo al responsable del cuadrante.' }}</span>
                            <a href="{{ route('turnos-extra.show', $t['ref']) }}" class="btn btn-secondary">Ver</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </details>
    @endif

    {{-- Cada plazo, en su recuadro: 1) los turnos para apuntarse y, debajo, 2) su orden y con cuántos se conforma. --}}
    @php
        $plazos = $abiertos->groupBy('g.periodo')->sortBy(fn ($suyos) => $suyos->max('g.limite') ?? '9999');
        $cerrados = $periodos->reject(fn ($p) => $plazos->has($p['periodo']));
        // «#mi-orden» (avisos, notificaciones): la primera lista en la que le falta algo; si no le falta nada, la primera.
        $ordenes = $plazos->keys()->map(fn ($id) => $periodos->firstWhere('periodo', $id))->filter()->concat($cerrados);
        $periodoMiOrden = ($ordenes->first(fn ($p) => $p['sinOrdenar'] || $p['sinContestar']) ?? $ordenes->first())['periodo'] ?? null;
        $periodoRecien = $nRecien ? $ordenes->first(fn ($p) => $p['lista']->contains(fn ($x) => in_array((int) $x['g']['rep'], $recien, true)))['periodo'] ?? null : null;
    @endphp
    <div class="card mb-4" id="te-abiertos"><div class="card-body">
        <h2 class="te-tarjeta-titulo">{{ $plazos->count() > 1 ? "Turnos extra abiertos, en {$plazos->count()} plazos" : 'Turnos extra abiertos' }}</h2>
        @if ($abiertos->isEmpty())
            <p class="text-muted" style="margin-bottom:0">Ahora no hay turnos extra abiertos.</p>
        @else
            <p class="te-explica"><strong>1.</strong> Pulsa <strong>«Apuntarme»</strong> en los turnos que quieras hacer. Puedes apuntarte a varios.</p>
            {{-- Con un solo turno en cada plazo no hay nada que ordenar. --}}
            @if ($plazos->contains(fn ($suyos) => $suyos->count() > 1))
            <p class="te-explica"><strong>2.</strong> Si te apuntas a más de uno del mismo plazo, ordénalos. Debajo de esos turnos está tu orden de preferencia. <strong>El de arriba (el 1) es el que más te interesa.</strong> Usa los botones <strong>«Subir»</strong> y <strong>«Bajar»</strong>: el cambio se guarda solo.</p>
            @endif
            @if ($plazos->count() > 1)
                <p class="te-explica"><strong>Cada plazo tiene su propia lista y su propio número</strong>, y se reparte por separado. Si en un plazo solo tienes un turno, no hay nada que ordenar ni contestar.</p>
            @endif
        @endif
        @if ($lista->isEmpty())
            <p class="text-muted" style="margin-bottom:0">Todavía no estás apuntado a ningún turno extra pendiente de repartir.</p>
        @endif
    </div></div>

    @foreach ($plazos as $periodo => $delPlazo)                @php
                    $limite = $delPlazo->max('g.limite');
                    $libres = $delPlazo->where('apuntado', false)->where('puede', true);
                    $nApuntado = $delPlazo->where('apuntado', true)->count();
                    $suLista = $periodos->firstWhere('periodo', $periodo);
                    $falta = array_filter([
                        ($suLista['sinOrdenar'] ?? 0) ? 'ordenar '.($suLista['sinOrdenar'] === 1 ? '1 turno' : "{$suLista['sinOrdenar']} turnos") : null,
                        ($suLista['sinContestar'] ?? false) ? 'decir con cuántos te conformas' : null,
                    ]);
                @endphp
                <section class="card mb-4 te-plazo-abierto" id="te-plazo-{{ $periodo }}" aria-labelledby="te-plazo-titulo-{{ $periodo }}"><div class="card-body">
                <div class="te-plazo-cab">
                    <h2 class="te-tarjeta-titulo" id="te-plazo-titulo-{{ $periodo }}"><span class="te-paso-num">1</span> {{ \App\Services\PeriodosExtraService::paraApuntarse($limite) }}
                        <small>{{ $delPlazo->count() === 1 ? '1 turno' : $delPlazo->count().' turnos' }} de {{ $delPlazo->pluck('mes')->unique()->sort()->map(fn ($m) => $RE::nombreMes($m))->join(', ', ' y ') }}</small></h2>
                    @if ($libres->count() > 1)
                        <form method="POST" action="{{ route('turnos-extra.apuntarme') }}">
                            @csrf
                            @foreach ($libres as $a)<input type="hidden" name="turnos[]" value="{{ $a['g']['rep'] }}">@endforeach
                            <button class="btn btn-secondary" type="submit" data-confirmar="¿Apuntarte a los {{ $libres->count() }} turnos de este plazo que puedes hacer?">Apuntarme a todos ({{ $libres->count() }})</button>
                        </form>
                    @endif
                </div>
                @if ($nApuntado)
                    <p @class(['te-plazo-estado', 'te-plazo-estado-falta' => $falta])>
                        Estás apuntado a {{ $nApuntado === 1 ? '1 turno' : "{$nApuntado} turnos" }} de este plazo.
                        @if ($falta)<strong>Te falta {{ implode(' y ', $falta) }}.</strong>@endif
                        @if ($suLista)<a href="#te-periodo-{{ $periodo }}">Ver mi lista de este plazo ↓</a>@endif
                    </p>
                @endif
                {{-- Primero los que puede hacer; los demás, plegados al final del plazo. --}}
                @foreach ($delPlazo->partition(fn ($a) => $a['apuntado'] || $a['puede']) as $parte => $turnosParte)
                @continue($turnosParte->isEmpty())
                @if ($parte === 1)<details class="te-no-puedes"><summary><strong>Turnos que no puedes hacer ({{ $turnosParte->count() }})</strong> <span>y la razón de por qué no los puedes hacer</span></summary>@endif
                <ul class="te-tarjetas">
                    @foreach ($turnosParte as $a)
                        @php $g = $a['g']; @endphp
                        <li id="te-turno-{{ $g['rep'] }}" @class(['te-tarjeta', 'te-tarjeta-apuntado' => $a['apuntado'], 'te-fila-no' => ! $a['puede']])>
                            <div class="te-tarjeta-info">
                                <span class="te-tarjeta-fecha">{{ $RE::cuando($g) }}</span>
                                @include('turnos-extra._turno')
                                @if ($motivo = \App\Services\TurnoExtraService::motivoVisible($g['motivo']))<span class="te-tarjeta-motivo">{{ $motivo }}</span>@endif
                                <span class="te-tarjeta-meta">
                                    {{ $g['sinLimite'] ? 'Plazas sin límite' : ($g['pendientes']->count() === 1 ? '1 plaza libre' : $g['pendientes']->count().' plazas libres') }}@if ($g['limite'] !== $limite) · Apúntate hasta el {{ $hasta($g['limite']) }}@endif
                                </span>
                                @include('turnos-extra._apuntados', ['inscritos' => $a['inscritos']])
                                @if ($pto = $mis['puestos'][(int) $g['rep']] ?? null)
                                    <span class="te-tarjeta-meta te-puesto">@if ($pto['de'] === 1)De momento eres el único apuntado.@elseif ($a['apuntado'])Por horas y antigüedad vas el <strong>{{ $pto['puesto'] }}.º de {{ $pto['de'] }}</strong>.@else Si te apuntas, irías el <strong>{{ $pto['puesto'] }}.º de {{ $pto['de'] }}</strong> por horas y antigüedad.@endif</span>
                                @endif
                            </div>
                            @unless ($a['puede'])<p class="te-motivo-no"><strong>Por qué no puedes hacerlo:</strong> {{ $a['porque'] }}</p>@endunless
                            @if ($choque = $mis['choques'][(int) $g['rep']] ?? null)<p class="te-motivo-no"><strong>{{ $choque['titulo'] }}</strong> {{ $choque['texto'] }}</p>@endif
                            <div class="te-tarjeta-accion">
                                @if ($a['apuntado'])
                                    <span class="te-ok">✓ Estás apuntado</span>
                                    @if ((int) session('recienEn') === (int) $g['rep'] && (session('avisoNumero') || ($suLista && $suLista['lista']->count() > 1)))
                                        <div class="te-cuantos te-cuantos-falta te-siguiente" role="status">
                                            <p>{{ session('avisoNumero') ?: 'Cuando termines de apuntarte, ordena tus turnos de este plazo'.(($suLista['sinContestar'] ?? false) ? ' y di con cuántos te conformas.' : '.') }}</p>
                                            <a class="btn btn-secondary" href="#te-periodo-{{ $periodo }}">Ordenar mis turnos ↓</a>
                                        </div>
                                    @endif
                                    <form method="POST" action="{{ route('turnos-extra.accion', [$g['ref'], 'desapuntarse']) }}">
                                        @csrf
                                        <input type="hidden" name="volver" value="mis">
                                        <input type="hidden" name="periodo" value="{{ $periodo }}">
                                        <button class="te-enlace-boton" type="submit" data-confirmar="¿Quitarte del turno del {{ $nombreTurno($g) }}?" data-confirmar-peligro>Quitarme</button>
                                    </form>
                                @elseif ($a['puede'])
                                    <form method="POST" action="{{ route('turnos-extra.apuntarme') }}">
                                        @csrf
                                        <input type="hidden" name="turnos[]" value="{{ $g['rep'] }}">
                                        <button class="btn btn-primary btn-grande" type="submit">Apuntarme</button>
                                    </form>
                                @endif
                                <a href="{{ route('turnos-extra.show', $g['ref']) }}" class="te-ver">Ver detalles</a>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($parte === 1)</details>@endif
                @endforeach
                @if ($suLista)
                    @include('turnos-extra._mi-periodo', ['p' => $suLista])
                @elseif ($delPlazo->count() > 1)
                    <p class="te-plazo-sin-orden"><strong>Tu orden de preferencia:</strong> todavía no estás apuntado a ningún turno de este plazo.</p>
                @endif
                </div></section>
    @endforeach

    @if ($cerrados->isNotEmpty())
        <div class="card mb-4" id="te-cerrados"><div class="card-body">
            <h2 class="te-tarjeta-titulo">Plazos cerrados, pendientes de repartir</h2>
            @foreach ($cerrados as $p)
                @include('turnos-extra._mi-periodo', ['p' => $p])
            @endforeach
        </div></div>
    @endif
    <details class="te-como mb-4">
        <summary>¿Cómo se reparten los turnos extra?</summary>
        <p>Los turnos que terminan el plazo el mismo día se reparten juntos; los de otro plazo, aparte, con su propia lista. Cuando termina un plazo ya no se puede cambiar el orden ni el número, y sus turnos se reparten de uno en uno: le toca a quien va primero en el orden de prioridad (menos horas, más antigüedad, número de agente y, por último, quien no está en prácticas), con su turno preferido de los que quedan. Ese turno le suma horas y se vuelve a mirar a quién le toca. Los turnos sin ordenar van al final de tu lista. Si has dicho con cuántos te conformas en ese plazo, dejan de tocarte cuando los tienes; los que te toquen en otro plazo no cuentan para ese número.@if ($verComputo) Puedes ver tu puesto en <a href="{{ route('prioridad.index') }}">Cómputo actual horas extra</a>.@endif</p>
    </details>

    <p class="te-enlaces-agente">
        @if (\App\Services\HojaHorasExtraService::activa())<a href="{{ route('hojas.index') }}" class="btn btn-secondary">Mis hojas de horas extra</a>@endif
        @if ($verComputo)<a href="{{ route('prioridad.index') }}" class="btn btn-secondary">Cómputo actual horas extra</a>@endif
    </p>
</div>

@push('scripts')
<script>
(function () {
    // Tras apuntarse, quitar, mover o guardar: la página vuelve al mismo sitio y lo resalta.
    var destino = document.querySelector('.te-orden-movido') || document.querySelector('.te-guardado') || document.getElementById('te-recien')
        || (location.hash && location.hash.indexOf('#te-turno-') === 0 ? document.querySelector(location.hash) : null);
    if (destino) {
        var plegado = destino.closest('details');
        if (plegado) { plegado.open = true; }
        setTimeout(function () { destino.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 150);
    }
    // Desde el aviso de los que no le han tocado: la lista sale ya desplegada.
    var noTocados = document.getElementById('no-te-han-tocado');
    if (noTocados && location.hash === '#no-te-han-tocado') {
        noTocados.open = true;
        setTimeout(function () { noTocados.scrollIntoView({ block: 'start' }); }, 150);
    }
    // «Subir» / «Bajar»: mueve el turno, numera la lista de arriba abajo y guarda al momento.
    document.querySelectorAll('.js-orden-form').forEach(function (form) {
    // «¿Con cuántos turnos te conformas?»: se guarda al elegir.
    form.addEventListener('change', function (e) {
        if (!e.target.classList.contains('js-quiere')) return;
        form.querySelector('.js-guardando').hidden = false;
        form.submit();
    });
    form.addEventListener('click', function (e) {
        // Dejar al final el único sin ordenar: si antes tiene que decir con cuántos se conforma, al contestar se guarda también su puesto.
        var ultimo = e.target.closest('.js-ultimo');
        if (ultimo) {
            var suyo = ultimo.closest('.js-orden-item');
            suyo.querySelector('.js-pos').value = form.querySelectorAll('.js-orden-item').length;
            form.querySelector('.js-movido').value = suyo.getAttribute('data-rep');
            return;
        }
        var boton =e.target.closest('.js-subir, .js-bajar');
        if (!boton || boton.disabled) return;
        // Sin decir con cuántos se conforma no se guarda el orden: el navegador lleva a la pregunta.
        if (!form.reportValidity()) return;
        var item = boton.closest('.js-orden-item');
        var lista = item.parentElement;
        if (boton.classList.contains('js-subir') && item.previousElementSibling) {
            lista.insertBefore(item, item.previousElementSibling);
        } else if (boton.classList.contains('js-bajar') && item.nextElementSibling) {
            lista.insertBefore(item.nextElementSibling, item);
        } else {
            return;
        }
        lista.querySelectorAll('.js-orden-item').forEach(function (li, n) {
            li.querySelector('.js-pos').value = n + 1;
            li.querySelector('.js-num').textContent = n + 1;
        });
        item.classList.add('te-orden-movido');
        form.querySelector('.js-movido').value = item.getAttribute('data-rep');
        form.querySelectorAll('.js-subir, .js-bajar').forEach(function (b) { b.disabled = true; });
        form.querySelector('.js-guardando').hidden = false;
        form.submit();
    });
    });
})();
</script>
@endpush
