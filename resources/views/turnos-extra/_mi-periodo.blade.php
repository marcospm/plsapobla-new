{{--
    La lista de preferencia del agente en un plazo, con su «con cuántos te conformas». Terminado el plazo solo se mira.
    Parámetros: $p (RepartoExtraService::porPeriodo()); lo demás viene de _mis-turnos.
--}}
@php
    $suyos = $p['lista'];
    $varios = $suyos->count() > 1;
    $c = $p['cuantos'];
    $idQuiere = 'te-quiere-'.$p['periodo'];
    $guardadoAqui = $guardado && ($periodos->count() === 1 || (int) session('guardadoPeriodo') === $p['periodo']);
@endphp
@if ($p['periodo'] === $periodoMiOrden)<div id="mi-orden"></div>@endif
<section @class(['te-periodo', 'te-periodo-cerrado' => ! $p['abierto']]) id="te-periodo-{{ $p['periodo'] }}" aria-labelledby="te-periodo-titulo-{{ $p['periodo'] }}">
    <h3 id="te-periodo-titulo-{{ $p['periodo'] }}">@if ($p['abierto'])<span class="te-paso-num">2</span> {{ $varios ? 'Tu orden de preferencia de los ' : 'Estás apuntado a 1 de los ' }}{{ lcfirst(\App\Services\PeriodosExtraService::paraApuntarse($p['limite'])) }} @else{{ \App\Services\PeriodosExtraService::titulo($p['limite'], $p['diaPrevisto'], 'Se cerró el ') }} @endif<small>{{ $varios ? $suyos->count().' turnos' : '1 turno' }}</small></h3>
    @if ($p['periodo'] === $periodoRecien)
        <div class="te-recien" id="te-recien" role="status">
            <strong>{{ $nRecien === 1 ? 'Te has apuntado a 1 turno.' : "Te has apuntado a {$nRecien} turnos." }}</strong>
            {{ $nRecien === 1 ? 'Ya está en tu lista, marcado como «Nuevo».' : 'Están en tu lista, marcados como «Nuevo». Ahora pon arriba el que más te interesa.' }}
            @if (session('avisoNumero'))<strong>{{ session('avisoNumero') }}</strong>@endif
            @if ($errors->has('mis'))<span class="te-recien-error">{{ $errors->first('mis') }}</span>@endif
        </div>
    @endif
    @if ($guardadoAqui && ! $movido && ! $guardadoNumero)<p class="te-guardado" role="status">✓ {{ $guardado }}</p>@endif
    @if ($p['abierto'] && ! $varios)<p class="te-explica">Solo tienes un turno de este plazo: no hace falta ordenar nada{{ $c['tope'] > 1 ? '.' : ' ni decir con cuántos te conformas. Si te apuntas a más, te lo pediremos.' }}</p>@endif
    @unless ($p['abierto'])<p class="te-explica">El plazo ha terminado: ya no puedes cambiar el orden ni el número. Te avisaremos cuando se repartan.</p>@endunless
    <form method="POST" action="{{ route('turnos-extra.guardarOrden') }}" class="js-orden-form">
        @csrf
        <input type="hidden" name="movido" value="" class="js-movido">
        <input type="hidden" name="volver" value="mis">
        <input type="hidden" name="periodo" value="{{ $p['periodo'] }}">
        <div class="te-orden-mes">
            <ol class="te-orden-lista js-orden-lista">
                @foreach ($suyos as $x)
                    @php $g = $x['g']; $esNuevo = in_array((int) $g['rep'], $recien, true); @endphp
                    <li @class(['te-orden-item', 'js-orden-item', 'te-orden-nuevo' => $esNuevo, 'te-orden-movido' => $movido === (int) $g['rep']]) id="te-orden-{{ $g['rep'] }}" data-rep="{{ $g['rep'] }}">
                        <span class="te-orden-num js-num" aria-hidden="true">{{ $varios ? ($x['orden'] ?? '—') : 1 }}</span>
                        <input type="hidden" class="js-pos" name="orden[{{ $g['rep'] }}]" value="{{ $x['orden'] }}">
                        <div class="te-orden-datos">
                            <strong class="te-tarjeta-fecha">{{ $RE::cuando($g) }}</strong>
                            @include('turnos-extra._turno')
                            @if ($guardado && $movido === (int) $g['rep'])<p class="te-guardado" role="status">✓ {{ $guardado }}</p>@endif
                            <div class="te-orden-meta">
                                @if ($esNuevo)<span class="badge badge-success">Nuevo</span>@endif
                                @if ($x['orden'] === null && $varios)<span class="badge badge-secondary">Sin ordenar</span>@endif
                                @if ($x['plazoTerminado'])<span class="badge badge-info">Pendiente de reparto</span>@endif
                            </div>
                            @if ($choque = $mis['choques'][(int) $g['rep']] ?? null)<p class="te-motivo-no" style="margin:.4rem 0"><strong>{{ $choque['titulo'] }}</strong> {{ $choque['texto'] }}</p>@endif
                            {{-- Solo queda este por ordenar: se deja al final de un toque, sin «Subir» ni «Bajar». --}}
                            @if ($x['orden'] === null && $p['sinOrdenar'] === 1)
                                <button class="btn btn-primary js-ultimo" type="submit" name="tal_cual" value="1" style="margin:.4rem 0" aria-label="Dejar el último el {{ $nombreTurno($g) }}">Dejarlo el último</button>
                            @endif
                            <div class="te-orden-enlaces">
                                <a href="{{ route('turnos-extra.show', $g['ref']) }}">Ver detalles</a>
                                <button class="te-enlace-boton" type="submit" formaction="{{ route('turnos-extra.accion', [$g['ref'], 'desapuntarse']) }}" formnovalidate data-confirmar="¿Quitarte del turno del {{ $nombreTurno($g) }}?" data-confirmar-peligro>Quitarme</button>
                            </div>
                        </div>
                        @if ($varios && $p['abierto'])
                            <div class="te-orden-flechas">
                                <button type="button" class="btn btn-secondary js-subir" @disabled($loop->first) aria-label="Subir el {{ $nombreTurno($g) }}">▲ Subir</button>
                                <button type="button" class="btn btn-secondary js-bajar" @disabled($loop->last) aria-label="Bajar el {{ $nombreTurno($g) }}">▼ Bajar</button>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ol>
            @if ($c['tope'] > 1 && ! $p['abierto'])
                <p class="te-cuantos" style="margin-bottom:0">{{ $c['quiere'] === null ? ($c['contestado'] ? 'Dijiste que quieres todos los que te toquen.' : 'No dijiste con cuántos te conformas: se cuenta que los quieres todos.') : 'Dijiste que te conformas con '.($c['quiere'] === 1 ? '1 turno' : "{$c['quiere']} turnos").'.' }}@if ($c['asignados']) Ya te {{ $c['asignados'] === 1 ? 'ha tocado 1' : "han tocado {$c['asignados']}" }}.@endif</p>
            @elseif ($c['tope'] > 1)
                <div @class(['te-cuantos', 'te-cuantos-falta' => ! $c['contestado']])>
                    <label for="{{ $idQuiere }}"><strong>{{ $varios ? "En este plazo estás apuntado a {$suyos->count()} turnos." : 'En este plazo estás apuntado a 1 turno.' }} ¿Con cuántos te conformas?</strong></label>
                    <select class="form-control js-quiere" id="{{ $idQuiere }}" name="quiere" autocomplete="off" required>
                        @unless ($c['contestado'])<option value="" disabled selected>Elige una respuesta</option>@endunless
                        <option value="todos" @selected($c['contestado'] && $c['quiere'] === null)>Todos los que me toquen</option>
                        @for ($i = 1; $i <= max($c['tope'], $c['quiere'] ?? 0); $i++)<option value="{{ $i }}" @selected($c['quiere'] === $i)>{{ $i === 1 ? '1 turno' : "{$i} turnos" }}</option>@endfor
                    </select>
                    @if ($guardadoNumero && $guardadoAqui)<p class="te-guardado" role="status">✓ {{ $guardado }}</p>@endif
                    <p class="form-help">
                        @if (! $c['contestado'])
                            <strong>Te falta contestar.</strong> Elige un número o «Todos los que me toquen». Hasta que no contestes no puedes guardar el orden.
                        @elseif ($c['quiere'] !== null && $c['asignados'] >= $c['quiere'])
                            <strong>Ya tienes los que querías ({{ $c['asignados'] }}): no te tocarán más.</strong> Si quieres más, sube el número.
                        @else
                            {{ $c['quiere'] === null ? 'Si eliges un número, cuando los tengas no te tocarán más.' : 'Cuando los tengas, no te tocarán más.' }}@if ($c['asignados']) Ya te {{ $c['asignados'] === 1 ? 'ha tocado 1' : "han tocado {$c['asignados']}" }}.@endif
                        @endif
                        @if ($c['antes']) No {{ $c['antes'] === 1 ? 'cuenta el turno que ya tenías asignado' : "cuentan los {$c['antes']} turnos que ya tenías asignados" }}.@endif
                        Se guarda solo. Si te apuntas a más turnos de este plazo, te lo volveremos a preguntar.
                    </p>
                </div>
            @endif
        </div>
        @if ($p['sinOrdenar'])
            <div class="te-orden-guardar">
                <span>¿Te va bien este orden tal como está?</span>
                <button class="btn btn-primary btn-grande" type="submit" name="tal_cual" value="1">Sí, guardar este orden</button>
            </div>
        @endif
        <p class="te-guardando js-guardando" role="status" hidden>Guardando…</p>
    </form>
</section>
