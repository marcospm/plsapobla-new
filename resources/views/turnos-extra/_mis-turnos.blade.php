{{--
    El agente se apunta a los turnos extra abiertos y los ordena por preferencia.
    Pensado para que sea fácil de usar sin experiencia: una frase que dice qué hay que hacer, tarjetas grandes con
    un botón «Apuntarme» en cada turno, y el orden con «Subir» / «Bajar», que se guarda solo al pulsar.
--}}
@php
    $F = \App\Support\Fechas::class;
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
    $apuntables = $abiertos->where('apuntado', false)->where('puede', true);
    $otrosApuntables = $abiertosOtros->filter(fn ($it) => ! $it['yoInscrito'] && ! $it['bloqueo']);
    $nParaMi = $apuntables->count() + $otrosApuntables->count();
    $nSinOrden = $mis['sinOrdenar'];
    $faltaDecir = $mis['sinContestar'];
    $nombreTurno = fn (array $g) => $F::conDia($g['fecha']).', '.$CM::labelTurno($g['turno']);
@endphp
<div id="mis-turnos" class="te-sencillo">

    @include('partials.hojas-por-rellenar')

    {{-- Qué hay que hacer, en una frase --}}
    <div class="te-que-hacer" role="status">
        @if ($nParaMi)
            <p><strong>{{ $nParaMi === 1 ? 'Hay 1 turno extra al que te puedes apuntar.' : "Hay {$nParaMi} turnos extra a los que te puedes apuntar." }}</strong></p>
            <a href="#te-abiertos" class="btn btn-primary btn-grande">Ver los turnos ↓</a>
        @elseif ($nSinOrden || $faltaDecir)
            <p>@if ($nSinOrden)<strong>{{ $nSinOrden === 1 ? 'Tienes 1 turno sin ordenar.' : "Tienes {$nSinOrden} turnos sin ordenar." }}</strong> Dinos cuál prefieres. @endif
                @if ($faltaDecir)<strong>Te falta decir con cuántos turnos te conformas.</strong>@endif</p>
            <a href="{{ $nSinOrden ? '#mi-orden' : '#te-quiere' }}" class="btn btn-primary btn-grande">{{ $nSinOrden ? 'Ordenar mis turnos ↓' : 'Contestar ↓' }}</a>
        @elseif ($lista->isNotEmpty())
            <p><strong>Todo hecho.</strong> Cuando termine el plazo se reparten los turnos y te avisamos.</p>
        @else
            <p><strong>Ahora no hay turnos extra nuevos para ti.</strong> Te avisaremos cuando se publique alguno.</p>
        @endif
    </div>
    {{-- Aunque queden turnos nuevos, que no se le pase ordenar los que ya tiene en la lista. --}}
    @if (($nSinOrden || $faltaDecir) && $nParaMi)
        <div class="te-que-hacer te-falta-ordenar" role="status">
            <p>@if ($nSinOrden)<strong>{{ $nSinOrden === 1 ? 'Tienes 1 turno sin ordenar.' : "Tienes {$nSinOrden} turnos sin ordenar." }}</strong> Los que no ordenes van al final de tu lista. @endif
                @if ($faltaDecir)<strong>Te falta decir con cuántos turnos te conformas.</strong>@endif</p>
            <a href="{{ $nSinOrden ? '#mi-orden' : '#te-quiere' }}" class="btn btn-primary btn-grande">{{ $nSinOrden ? 'Ordenar mis turnos ↓' : 'Contestar ↓' }}</a>
        </div>
    @endif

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

    {{-- Paso 1: apuntarse --}}
    <div class="card mb-4" id="te-abiertos"><div class="card-body">
        <h2 class="te-tarjeta-titulo"><span class="te-paso-num">1</span> Turnos a los que te puedes apuntar</h2>
        @if ($abiertos->isEmpty() && $abiertosOtros->isEmpty())
            <p class="text-muted" style="margin-bottom:0">Ahora no hay turnos extra abiertos.</p>
        @else
            <p class="te-explica">Pulsa <strong>«Apuntarme»</strong> en los turnos que quieras hacer. Puedes apuntarte a varios y establecer la prioridad entre ellos para que el responsable del cuadrante lo tenga en cuenta.</p>

            @foreach ($abiertos->groupBy('mes') as $ym => $delMes)
                @php $libresMes = $delMes->where('apuntado', false)->where('puede', true); @endphp
                <div class="te-mes-cab">
                    <h3>{{ ucfirst(\App\Services\RepartoExtraService::nombreMes($ym)) }}</h3>
                    @if ($libresMes->count() > 1)
                        <form method="POST" action="{{ route('turnos-extra.apuntarme') }}">
                            @csrf
                            @foreach ($libresMes as $a)<input type="hidden" name="turnos[]" value="{{ $a['g']['rep'] }}">@endforeach
                            <button class="btn btn-secondary" type="submit" data-confirmar="¿Apuntarte a los {{ $libresMes->count() }} turnos de {{ \App\Services\RepartoExtraService::nombreMes($ym) }} que puedes hacer?">Apuntarme a todos ({{ $libresMes->count() }})</button>
                        </form>
                    @endif
                </div>
                {{-- Primero los que puede hacer; los demás, plegados al final del mes. --}}
                @foreach ($delMes->partition(fn ($a) => $a['apuntado'] || $a['puede']) as $parte => $turnosParte)
                @continue($turnosParte->isEmpty())
                @if ($parte === 1)<details class="te-no-puedes"><summary>Turnos que no puedes hacer ({{ $turnosParte->count() }})</summary>@endif
                <ul class="te-tarjetas">
                    @foreach ($turnosParte as $a)
                        @php $g = $a['g']; @endphp
                        <li id="te-turno-{{ $g['rep'] }}" @class(['te-tarjeta', 'te-tarjeta-apuntado' => $a['apuntado'], 'te-fila-no' => ! $a['puede']])>
                            <div class="te-tarjeta-info">
                                <span class="te-tarjeta-fecha">{{ $F::conDia($g['fecha']) }}</span>
                                <span class="turno-badge turno-{{ $CM::normalizar($g['turno']) }}">{{ $CM::labelTurno($g['turno']) }}</span>
                                @if ($motivo = \App\Services\TurnoExtraService::motivoVisible($g['motivo']))<span class="te-tarjeta-motivo">{{ $motivo }}</span>@endif
                                <span class="te-tarjeta-meta">
                                    {{ $g['sinLimite'] ? 'Plazas sin límite' : ($g['pendientes']->count() === 1 ? '1 plaza libre' : $g['pendientes']->count().' plazas libres') }}@if ($hasta($g['limite'])) · Apúntate hasta el {{ $hasta($g['limite']) }}@endif
                                </span>
                                @include('turnos-extra._apuntados', ['inscritos' => $a['inscritos']])
                                @if ($pto = $mis['puestos'][(int) $g['rep']] ?? null)
                                    <span class="te-tarjeta-meta te-puesto">@if ($pto['de'] === 1)De momento eres el único apuntado.@elseif ($a['apuntado'])Por horas y antigüedad vas el <strong>{{ $pto['puesto'] }}.º de {{ $pto['de'] }}</strong>.@else Si te apuntas, irías el <strong>{{ $pto['puesto'] }}.º de {{ $pto['de'] }}</strong> por horas y antigüedad.@endif</span>
                                @endif
                            </div>
                            <div class="te-tarjeta-accion">
                                @if ($a['apuntado'])
                                    <span class="te-ok">✓ Estás apuntado</span>
                                    @if ((int) session('recienEn') === (int) $g['rep'] && (session('avisoNumero') || $lista->count() > 1))
                                        <div class="te-cuantos te-cuantos-falta te-siguiente" role="status">
                                            <p>{{ session('avisoNumero') ?: 'Cuando termines de apuntarte, ordena tus turnos'.($faltaDecir ? ' y di con cuántos te conformas.' : '.') }}</p>
                                            <a class="btn btn-secondary" href="#mi-orden">Ordenar mis turnos ↓</a>
                                        </div>
                                    @endif
                                    <form method="POST" action="{{ route('turnos-extra.accion', ['local-'.$g['rep'], 'desapuntarse']) }}">
                                        @csrf
                                        <input type="hidden" name="volver" value="mis">
                                        <button class="te-enlace-boton" type="submit" data-confirmar="¿Quitarte del turno del {{ $nombreTurno($g) }}?" data-confirmar-peligro>Quitarme</button>
                                    </form>
                                @elseif ($a['puede'])
                                    <form method="POST" action="{{ route('turnos-extra.apuntarme') }}">
                                        @csrf
                                        <input type="hidden" name="turnos[]" value="{{ $g['rep'] }}">
                                        <button class="btn btn-primary btn-grande" type="submit">Apuntarme</button>
                                    </form>
                                @else
                                    <span class="te-motivo-no">No puedes: {{ $a['motivo'] }}</span>
                                @endif
                                <a href="{{ route('turnos-extra.show', 'local-'.$g['rep']) }}" class="te-ver">Ver detalles</a>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($parte === 1)</details>@endif
                @endforeach
            @endforeach

            @if ($abiertosOtros->isNotEmpty())
                <div class="te-mes-cab"><h3>Turnos extra en otros municipios</h3></div>
                @foreach ($abiertosOtros->partition(fn ($it) => $it['yoInscrito'] || ! $it['bloqueo']) as $parte => $turnosParte)
                @continue($turnosParte->isEmpty())
                @if ($parte === 1)<details class="te-no-puedes"><summary>Turnos que no puedes hacer ({{ $turnosParte->count() }})</summary>@endif
                <ul class="te-tarjetas">
                    @foreach ($turnosParte as $it)
                        <li id="te-turno-{{ $it['ref'] }}" @class(['te-tarjeta', 'te-tarjeta-apuntado' => $it['yoInscrito'], 'te-fila-no' => ! $it['yoInscrito'] && $it['bloqueo']])>
                            <div class="te-tarjeta-info">
                                <span class="te-tarjeta-fecha">@if ($it['fechaFin'] === $it['fecha']){{ $F::conDia($it['fecha']) }}@else{{ $F::corta($it['fecha']) }} – {{ $F::corta($it['fechaFin']) }}@endif</span>
                                <span class="badge badge-secondary">{{ $it['horario'] }}</span>
                                <span class="te-tarjeta-municipio">En {{ $it['municipio'] }}</span>
                                @if ($it['motivo'])<span class="te-tarjeta-motivo">{{ $it['motivo'] }}</span>@endif
                                @if ($hasta($it['limite']))<span class="te-tarjeta-meta">Apúntate hasta el {{ $hasta($it['limite']) }}</span>@endif
                                @include('turnos-extra._apuntados', ['inscritos' => $it['inscritos']])
                            </div>
                            <div class="te-tarjeta-accion">
                                @if ($it['yoInscrito'])
                                    <span class="te-ok">✓ Estás apuntado</span>
                                    <form method="POST" action="{{ route('turnos-extra.accion', [$it['ref'], 'desapuntarse']) }}">
                                        @csrf
                                        <input type="hidden" name="volver" value="mis">
                                        <button class="te-enlace-boton" type="submit" data-confirmar="¿Quitarte del turno del {{ $F::corta($it['fecha']) }} en {{ $it['municipio'] }}?" data-confirmar-peligro>Quitarme</button>
                                    </form>
                                @elseif ($it['bloqueo'])
                                    <span class="te-motivo-no">No puedes: {{ \Illuminate\Support\Str::after($it['bloqueo'], ': ') }}</span>
                                @else
                                    <form method="POST" action="{{ route('turnos-extra.accion', [$it['ref'], 'apuntarse']) }}">
                                        @csrf
                                        <input type="hidden" name="volver" value="mis">
                                        <button class="btn btn-primary btn-grande" type="submit">Apuntarme</button>
                                    </form>
                                @endif
                                <a href="{{ route('turnos-extra.show', $it['ref']) }}" class="te-ver">Ver detalles</a>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($parte === 1)</details>@endif
                @endforeach
            @endif
        @endif
    </div></div>

    {{-- Paso 2: ordenar por preferencia --}}
    <div class="card mb-4" id="mi-orden"><div class="card-body">
        <h2 class="te-tarjeta-titulo"><span class="te-paso-num">2</span> Tu orden de preferencia</h2>
        @if ($nRecien)
            <div class="te-recien" id="te-recien" role="status">
                <strong>{{ $nRecien === 1 ? 'Te has apuntado a 1 turno.' : "Te has apuntado a {$nRecien} turnos." }}</strong>
                {{ $nRecien === 1 ? 'Ya está en tu lista, marcado como «Nuevo».' : 'Están en tu lista, marcados como «Nuevo». Ahora pon arriba el que más te interesa.' }}
                @if (session('avisoNumero'))<strong>{{ session('avisoNumero') }}</strong>@endif
                @if ($errors->has('mis'))<span class="te-recien-error">{{ $errors->first('mis') }}</span>@endif
            </div>
        @endif
        @if ($guardado && ! $movido && ! $guardadoNumero)<p class="te-guardado" role="status">✓ {{ $guardado }}</p>@endif
        @if ($lista->isEmpty())
            <p class="text-muted" style="margin-bottom:0">Todavía no estás apuntado a ningún turno extra de Sa Pobla pendiente de repartir.</p>
        @else
            @if ($lista->count() > 1)
                <p class="te-explica">Si te apuntas a varios, dinos cuál prefieres. <strong>El de arriba (el 1) es el que más te interesa.</strong>
                    Usa los botones <strong>«Subir»</strong> y <strong>«Bajar»</strong>: el cambio se guarda solo.</p>
            @else
                <p class="te-explica">Solo tienes un turno: no hace falta ordenar nada.</p>
            @endif
            <form method="POST" action="{{ route('turnos-extra.guardarOrden') }}" id="te-orden">
                @csrf
                <input type="hidden" name="movido" value="" class="js-movido">
                <input type="hidden" name="volver" value="mis">
                    <section class="te-orden-mes">
                        <ol class="te-orden-lista js-orden-lista">
                            @foreach ($lista as $x)
                                @php $g = $x['g']; $esNuevo = in_array((int) $g['rep'], $recien, true); @endphp
                                <li @class(['te-orden-item', 'js-orden-item', 'te-orden-nuevo' => $esNuevo, 'te-orden-movido' => $movido === (int) $g['rep']]) id="te-orden-{{ $g['rep'] }}" data-rep="{{ $g['rep'] }}">
                                    <span class="te-orden-num js-num" aria-hidden="true">{{ $lista->count() === 1 ? 1 : ($x['orden'] ?? '—') }}</span>
                                    <input type="hidden" class="js-pos" name="orden[{{ $g['rep'] }}]" value="{{ $x['orden'] }}">
                                    <div class="te-orden-datos">
                                        <strong class="te-tarjeta-fecha">{{ $F::conDia($g['fecha']) }}</strong>
                                        <span class="turno-badge turno-{{ $CM::normalizar($g['turno']) }}">{{ $CM::labelTurno($g['turno']) }}</span>
                                        @if ($guardado && $movido === (int) $g['rep'])<p class="te-guardado" role="status">✓ {{ $guardado }}</p>@endif
                                        <div class="te-orden-meta">
                                            @if ($esNuevo)<span class="badge badge-success">Nuevo</span>@endif
                                            @if ($x['orden'] === null && $lista->count() > 1)<span class="badge badge-secondary">Sin ordenar</span>@endif
                                            @if ($x['plazoTerminado'])<span class="badge badge-info">Pendiente de reparto</span>@elseif ($hasta($g['limite']))Apúntate hasta el {{ $hasta($g['limite']) }}@endif
                                        </div>
                                        {{-- Solo queda este por ordenar: se deja al final de un toque, sin «Subir» ni «Bajar». --}}
                                        @if ($x['orden'] === null && $nSinOrden === 1)
                                            <button class="btn btn-primary js-ultimo" type="submit" name="tal_cual" value="1" style="margin:.4rem 0" aria-label="Dejar el último el {{ $nombreTurno($g) }}">Dejarlo el último</button>
                                        @endif
                                        <div class="te-orden-enlaces">
                                            <a href="{{ route('turnos-extra.show', 'local-'.$g['rep']) }}">Ver detalles</a>
                                            <button class="te-enlace-boton" type="submit" formaction="{{ route('turnos-extra.accion', ['local-'.$g['rep'], 'desapuntarse']) }}" formnovalidate data-confirmar="¿Quitarte del turno del {{ $nombreTurno($g) }}?" data-confirmar-peligro>Quitarme</button>
                                        </div>
                                    </div>
                                    @if ($lista->count() > 1)
                                        <div class="te-orden-flechas">
                                            <button type="button" class="btn btn-secondary js-subir" @disabled($loop->first) aria-label="Subir el {{ $nombreTurno($g) }}">▲ Subir</button>
                                            <button type="button" class="btn btn-secondary js-bajar" @disabled($loop->last) aria-label="Bajar el {{ $nombreTurno($g) }}">▼ Bajar</button>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                        @php $c = $mis['cuantos']; @endphp
                        @if ($c['tope'] > 1)
                            <div @class(['te-cuantos', 'te-cuantos-falta' => ! $c['contestado']])>
                                <label for="te-quiere"><strong>{{ $lista->count() === 1 ? 'Estás apuntado a 1 turno.' : "Estás apuntado a {$lista->count()} turnos." }} ¿Con cuántos te conformas?</strong></label>
                                <select class="form-control js-quiere" id="te-quiere" name="quiere" autocomplete="off" required>
                                    @unless ($c['contestado'])<option value="" disabled selected>Elige una respuesta</option>@endunless
                                    <option value="todos" @selected($c['contestado'] && $c['quiere'] === null)>Todos los que me toquen</option>
                                    @for ($i = 1; $i <= max($c['tope'], $c['quiere'] ?? 0); $i++)<option value="{{ $i }}" @selected($c['quiere'] === $i)>{{ $i === 1 ? '1 turno' : "{$i} turnos" }}</option>@endfor
                                </select>
                                @if ($guardadoNumero)<p class="te-guardado" role="status">✓ {{ $guardado }}</p>@endif
                                <p class="form-help">
                                    @if (! $c['contestado'])
                                        <strong>Te falta contestar.</strong> Elige un número o «Todos los que me toquen». Hasta que no contestes no puedes guardar el orden.
                                    @elseif ($c['quiere'] !== null && $c['asignados'] >= $c['quiere'])
                                        <strong>Ya tienes los que querías ({{ $c['asignados'] }}): no te tocarán más.</strong> Si quieres más, sube el número.
                                    @else
                                        {{ $c['quiere'] === null ? 'Si eliges un número, cuando los tengas no te tocarán más.' : 'Cuando los tengas, no te tocarán más.' }}@if ($c['asignados']) Ya te {{ $c['asignados'] === 1 ? 'ha tocado 1' : "han tocado {$c['asignados']}" }}.@endif
                                    @endif
                                    @if ($c['antes']) No {{ $c['antes'] === 1 ? 'cuenta el turno que ya tenías asignado' : "cuentan los {$c['antes']} turnos que ya tenías asignados" }}.@endif
                                    Se guarda solo. Si te apuntas a más turnos, te lo volveremos a preguntar.
                                </p>
                            </div>
                        @endif
                    </section>
                @if ($nSinOrden)
                    <div class="te-orden-guardar">
                        <span>¿Te va bien este orden tal como está?</span>
                        <button class="btn btn-primary btn-grande" type="submit" name="tal_cual" value="1">Sí, guardar este orden</button>
                    </div>
                @endif
                <p class="te-guardando js-guardando" role="status" hidden>Guardando…</p>
            </form>
        @endif
    </div></div>

    <details class="te-como mb-4">
        <summary>¿Cómo se reparten los turnos extra?</summary>
        <p>Cuando termina el plazo se reparten de uno en uno: le toca a quien va primero en el orden de prioridad (menos horas, más antigüedad, número de agente y, por último, quien no está en prácticas), con su turno preferido de los que quedan. Ese turno le suma horas y se vuelve a mirar a quién le toca. Los turnos sin ordenar van al final de tu lista. Si has dicho con cuántos te conformas, dejan de tocarte cuando los tienes.@if ($verComputo) Puedes ver tu puesto en <a href="{{ route('prioridad.index') }}">Cómputo actual horas extra</a>.@endif</p>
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
    // «Subir» / «Bajar»: mueve el turno, numera la lista de arriba abajo y guarda al momento.
    var form = document.getElementById('te-orden');
    if (!form) return;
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
})();
</script>
@endpush
