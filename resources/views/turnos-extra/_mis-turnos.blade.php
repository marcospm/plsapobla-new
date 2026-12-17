{{--
    El agente se apunta a los turnos extra de Sa Pobla abiertos y los ordena por preferencia en una sola lista.
    Cuando termina el plazo se reparten por vueltas, respetando la prioridad y este orden.
--}}
@php
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $hasta = fn ($l) => $l ? (new DateTimeImmutable($l))->setTimezone($F::tz())->format('d/m/Y H:i') : '—';
    $abiertos = collect($mis['abiertos']);
    $lista = collect($mis['lista']);
    $hayGris = $abiertos->contains(fn ($a) => ! $a['puede']);
    // Turnos a los que se acaba de apuntar: la página baja a «Mi orden de preferencia» y salen resaltados.
    $recien = array_map('intval', (array) session('recienApuntados', []));
    $nRecien = $lista->filter(fn ($x) => in_array((int) $x['g']['rep'], $recien, true))->count();
    // Los tres pasos: lo que tiene pendiente el agente sale resaltado.
    $nParaMi = $abiertos->where('apuntado', false)->where('puede', true)->count() + $abiertosOtros->filter(fn ($it) => ! $it['yoInscrito'] && ! $it['bloqueo'])->count();
    $nSinOrden = $lista->whereNull('orden')->count();
    $nEnPlazo = $lista->where('plazoTerminado', false)->count();
    $pasoActivo = $nSinOrden ? 2 : ($nParaMi ? 1 : ($lista->isNotEmpty() ? 3 : 0));
@endphp
<div id="mis-turnos">
    <ol class="te-pasos" aria-label="Cómo funciona">
        <li class="te-paso {{ $pasoActivo === 1 ? 'te-paso-activo' : '' }}">
            <a href="#te-abiertos"><span class="te-paso-num">1</span>
                <span class="te-paso-texto"><strong>Apúntate</strong>
                    <small>{{ $nParaMi ? ($nParaMi === 1 ? '1 turno abierto para ti' : "{$nParaMi} turnos abiertos para ti") : 'Nada nuevo abierto para ti' }}</small></span></a>
        </li>
        <li class="te-paso {{ $pasoActivo === 2 ? 'te-paso-activo' : '' }}">
            <a href="#mi-orden"><span class="te-paso-num">2</span>
                <span class="te-paso-texto"><strong>Ordena por preferencia</strong>
                    <small>@if ($lista->isEmpty())Aún no tienes turnos en tu lista @elseif ($nSinOrden){{ $nSinOrden }} sin ordenar de {{ $lista->count() }} @else <x-icono nombre="check" /> {{ $lista->count() }} en tu lista, ordenados @endif</small></span></a>
        </li>
        <li class="te-paso {{ $pasoActivo === 3 ? 'te-paso-activo' : '' }}">
            <a href="{{ $misProximos->isNotEmpty() ? '#te-proximos' : '#mi-orden' }}"><span class="te-paso-num">3</span>
                <span class="te-paso-texto"><strong>Reparto</strong>
                    <small>@if ($nEnPlazo){{ $nEnPlazo }} en plazo; al terminar se reparten y te avisamos @else Al terminar el plazo se reparten y te avisamos @endif</small></span></a>
        </li>
    </ol>

    <details class="te-como mb-4">
        <summary>¿Cómo se reparten los turnos extra?</summary>
        <p>Cuando termina el plazo se reparten por vueltas: primero el turno preferido de cada agente, en orden de prioridad (menos horas, más antigüedad, número de agente y, por último, quien no está en prácticas); después el siguiente de cada uno, y así. Mantener tu orden al día es cosa tuya: los turnos sin ordenar van al final de tu lista. Puedes ver tu puesto en <a href="{{ route('prioridad.index') }}">Prioridad horas extra</a>.</p>
    </details>

    @if ($misProximos->isNotEmpty())
        <div class="card mb-4 te-proximos" id="te-proximos"><div class="card-body">
            <h2 class="te-tarjeta-titulo">Tus próximos turnos extra</h2>
            <ul class="te-proximos-lista">
                @foreach ($misProximos as $it)
                    <li>
                        <span class="te-proximos-fecha">@if ($it['fechaFin'] === $it['fecha']){{ $F::conDia($it['fecha']) }}@else{{ $F::corta($it['fecha']) }} – {{ $F::corta($it['fechaFin']) }}@endif</span>
                        @if ($it['origen'] === 'local')<span class="turno-badge turno-{{ $CM::normalizar($it['turno']) }}">{{ $it['horario'] }}</span>@else<span class="badge badge-secondary">{{ $it['horario'] }}</span>@endif
                        <span class="text-muted">{{ $it['municipio'] }}{{ $it['motivo'] ? ' · '.$it['motivo'] : '' }}</span>
                        <a href="{{ route('turnos-extra.show', $it['ref']) }}" class="btn btn-sm btn-secondary">Ver</a>
                    </li>
                @endforeach
            </ul>
            <p class="form-help" style="margin-bottom:0">Después de hacerlo, entrega la hoja en <a href="{{ route('hojas.index') }}">Mis hojas de horas extra</a>.</p>
        </div></div>
    @endif

    <div class="card mb-4" id="te-abiertos"><div class="card-body">
        <h2 class="te-tarjeta-titulo"><span class="te-paso-num">1</span> Turnos abiertos para apuntarte</h2>
        @if ($abiertos->isEmpty())
            <p class="text-muted">Ahora no hay turnos extra de Sa Pobla abiertos para apuntarse.</p>
        @else
            <p class="form-help" style="margin-top:0">Marca los que te interesen y pulsa «Apuntarme a los marcados». Después, ordénalos en el paso 2.</p>
            <div class="d-flex gap-2 mb-2" style="flex-wrap:wrap" role="group" aria-label="Filtrar por mes">
                <button type="button" class="btn btn-sm btn-primary js-mis-filtro" data-mes="">Todos</button>
                @foreach ($mis['meses'] as $ym => $nombre)
                    <button type="button" class="btn btn-sm btn-secondary js-mis-filtro" data-mes="{{ $ym }}">{{ ucfirst($nombre) }}</button>
                @endforeach
            </div>
            <form method="POST" action="{{ route('turnos-extra.apuntarme') }}" id="te-apuntarme">
                @csrf
                <div class="table-responsive">
                    <table class="table table-stack-mobile">
                        <thead><tr><th><span class="sr-only">Marcar</span></th><th>Fecha</th><th>Turno</th><th>Plazas libres</th><th>Apuntarse hasta</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($abiertos as $a)
                            @php $g = $a['g']; @endphp
                            <tr class="js-mis-fila @if (! $a['puede']) te-fila-no @endif" data-mes="{{ $a['mes'] }}">
                                <td data-label="Marcar">
                                    @if ($a['apuntado'])
                                        <span class="badge badge-warning">Apuntado</span>
                                    @else
                                        <input type="checkbox" name="turnos[]" value="{{ $g['rep'] }}" class="js-mis-casilla" data-mes="{{ $a['mes'] }}" @disabled(! $a['puede']) aria-label="Apuntarme al {{ $F::corta($g['fecha']) }} {{ $CM::labelTurno($g['turno']) }}">
                                    @endif
                                </td>
                                <td data-label="Fecha"><strong>{{ $F::conDia($g['fecha']) }}</strong>
                                    @if ($motivo = \App\Services\TurnoExtraService::motivoVisible($g['motivo']))<small class="text-muted d-block">{{ $motivo }}</small>@endif</td>
                                <td data-label="Turno"><span class="turno-badge turno-{{ $CM::normalizar($g['turno']) }}">{{ $CM::labelTurno($g['turno']) }}</span></td>
                                <td data-label="Plazas libres">{{ $g['sinLimite'] ? 'Sin límite' : $g['pendientes']->count() }}</td>
                                <td data-label="Hasta">{{ $hasta($g['limite']) }}</td>
                                <td data-label="">
                                    @if (! $a['puede'])<small class="te-motivo-no">No puedes: {{ $a['motivo'] }}</small>@endif
                                    <a href="{{ route('turnos-extra.show', 'local-'.$g['rep']) }}" class="btn btn-sm btn-secondary">Ver</a>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($hayGris)<p class="form-help"><span class="te-leyenda-gris"></span> En gris: turnos a los que no puedes apuntarte por las reglas de la app (ya trabajas ese día, no tendrías el descanso mínimo, pasarías de las horas seguidas, tienes una ausencia…). El motivo sale en cada uno.</p>@endif
                <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:center">
                    @foreach ($mis['meses'] as $ym => $nombre)
                        <button type="button" class="btn btn-sm btn-secondary js-mis-mes" data-mes="{{ $ym }}">Seleccionar {{ $nombre }}</button>
                    @endforeach
                    <button type="button" class="btn btn-sm btn-secondary js-mis-mes" data-mes="">Seleccionar todos</button>
                    <button class="btn btn-primary" type="submit" id="te-apuntarme-boton">Apuntarme a los marcados</button>
                </div>
            </form>
        @endif

        @if ($abiertosOtros->isNotEmpty())
            <h3 class="te-sub">De otros municipios</h3>
            <p class="form-help" style="margin-top:0">Estos van aparte: ábrelos para apuntarte.</p>
            <ul class="te-proximos-lista">
                @foreach ($abiertosOtros as $it)
                    <li class="{{ $it['bloqueo'] ? 'te-fila-no' : '' }}">
                        <span class="te-proximos-fecha">@if ($it['fechaFin'] === $it['fecha']){{ $F::conDia($it['fecha']) }}@else{{ $F::corta($it['fecha']) }} – {{ $F::corta($it['fechaFin']) }}@endif</span>
                        <span class="badge badge-secondary">{{ $it['horario'] }}</span>
                        <span><strong>{{ $it['municipio'] }}</strong><span class="text-muted">{{ $it['motivo'] ? ' · '.$it['motivo'] : '' }} · hasta {{ $hasta($it['limite']) }}</span></span>
                        @if ($it['yoInscrito'])<span class="badge badge-warning">Apuntado</span>@elseif ($it['bloqueo'])<small class="te-motivo-no">No puedes: {{ \Illuminate\Support\Str::after($it['bloqueo'], ': ') }}</small>@endif
                        <a href="{{ route('turnos-extra.show', $it['ref']) }}" class="btn btn-sm {{ $it['yoInscrito'] || $it['bloqueo'] ? 'btn-secondary' : 'btn-primary' }}">{{ $it['yoInscrito'] || $it['bloqueo'] ? 'Ver' : 'Ver y apuntarme' }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <h2 class="te-tarjeta-titulo" id="mi-orden"><span class="te-paso-num">2</span> Tu orden de preferencia <small class="text-muted">· Sa Pobla</small></h2>
        @if ($nRecien)
            <div class="te-recien" id="te-recien" role="status">
                <strong>{{ $nRecien === 1 ? 'Te has apuntado a 1 turno.' : "Te has apuntado a {$nRecien} turnos." }}</strong>
                {{ $nRecien === 1 ? 'Ya está en tu lista, marcado como «Nuevo».' : 'Ahora ordénalos: el 1 es el que más te interesa. Lo más rápido es «Ordenar desde cero» y tocarlos en el orden que prefieras; después, «Guardar orden».' }}
                @if ($errors->has('mis'))<span class="te-recien-error">{{ $errors->first('mis') }}</span>@endif
            </div>
        @endif
        @if ($lista->isEmpty())
            <p class="text-muted" style="margin-bottom:0">Todavía no estás apuntado a ningún turno extra de Sa Pobla pendiente de repartir.</p>
        @else
            <p class="form-help">Ordena los turnos de cada mes: el 1 es el que más te interesa. Usa las flechas o «Ordenar desde cero» y toca los turnos en el orden que prefieras; después, «Guardar orden». Puedes rehacerlo cuando quieras mientras no esté asignado. Los que no ordenes van al final, por fecha.</p>
            <form method="POST" action="{{ route('turnos-extra.guardarOrden') }}" id="te-orden">
                @csrf
                @foreach ($lista->groupBy(fn ($x) => substr($x['g']['fecha'], 0, 7)) as $ym => $delMes)
                    @php $nuevosMes = $delMes->filter(fn ($x) => in_array((int) $x['g']['rep'], $recien, true))->count(); @endphp
                    <section class="te-orden-mes js-orden-mes @if ($nuevosMes) te-orden-mes-nuevo @endif">
                        <div class="te-orden-cabecera">
                            <h4>{{ ucfirst(\App\Services\RepartoExtraService::nombreMes($ym)) }} <small class="text-muted">· {{ $delMes->count() }} turno(s)</small></h4>
                            @if ($delMes->count() > 1)
                                <span class="d-flex gap-2">
                                    <button type="button" class="btn btn-sm js-desde-cero {{ $nuevosMes > 1 ? 'btn-primary te-destacar' : 'btn-secondary' }}">Ordenar desde cero</button>
                                    <button type="button" class="btn btn-sm btn-primary js-listo" hidden>Listo</button>
                                </span>
                            @endif
                        </div>
                        <p class="te-orden-ayuda js-ayuda-cero" hidden>Toca los turnos en el orden que prefieras: el primero que toques será el 1.</p>
                        <ol class="te-orden-lista js-orden-lista">
                            @foreach ($delMes as $x)
                                @php $g = $x['g']; $nombre = $F::corta($g['fecha']).' '.$CM::labelTurno($g['turno']); @endphp
                                @php $esNuevo = in_array((int) $g['rep'], $recien, true); @endphp
                                <li class="te-orden-item js-orden-item @if ($esNuevo) te-orden-nuevo @endif" data-orden="{{ $x['orden'] }}">
                                    <input class="te-orden-pos js-pos" type="number" min="1" max="999" inputmode="numeric" name="orden[{{ $g['rep'] }}]" value="{{ $x['orden'] }}" placeholder="—" aria-label="Orden del {{ $nombre }}">
                                    <div class="te-orden-datos">
                                        <strong>{{ $F::conDia($g['fecha']) }}</strong>
                                        <span class="turno-badge turno-{{ $CM::normalizar($g['turno']) }}">{{ $CM::labelTurno($g['turno']) }}</span>
                                        <div class="te-orden-meta">
                                            @if ($esNuevo)<span class="badge badge-success">Nuevo</span>@endif
                                            @if ($x['orden'] === null)<span class="badge badge-secondary js-sin-orden">Sin ordenar</span>@endif
                                            @if ($x['plazoTerminado'])<span class="badge badge-info">Pendiente de reparto</span>@else Apuntarse hasta {{ $hasta($g['limite']) }}@endif
                                        </div>
                                        <div class="te-orden-enlaces">
                                            <a href="{{ route('turnos-extra.show', 'local-'.$g['rep']) }}">Ver</a>
                                            <button class="te-enlace-boton" type="submit" formaction="{{ route('turnos-extra.accion', ['local-'.$g['rep'], 'desapuntarse']) }}" formnovalidate data-confirmar="¿Quitarte del turno del {{ $nombre }}?" data-confirmar-peligro>Quitarme</button>
                                        </div>
                                    </div>
                                    <div class="te-orden-flechas">
                                        <button type="button" class="btn btn-secondary js-subir" aria-label="Subir el {{ $nombre }}">▲</button>
                                        <button type="button" class="btn btn-secondary js-bajar" aria-label="Bajar el {{ $nombre }}">▼</button>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endforeach
                <div class="te-orden-guardar" id="te-orden-guardar">
                    <span class="js-sin-guardar" hidden>Tienes cambios sin guardar.</span>
                    <button type="button" class="btn btn-secondary js-deshacer" hidden>Deshacer cambios</button>
                    <button class="btn btn-primary" type="submit">Guardar orden</button>
                </div>
            </form>
        @endif
    </div></div>

    <p class="te-enlaces-agente">
        <a href="{{ route('hojas.index') }}" class="btn btn-secondary btn-sm">Mis hojas de horas extra</a>
        <a href="{{ route('prioridad.index') }}" class="btn btn-secondary btn-sm">Prioridad horas extra</a>
    </p>
</div>

@push('scripts')
<script>
(function () {
    // Filtro por mes de los turnos abiertos.
    document.querySelectorAll('.js-mis-filtro').forEach(function (b) {
        b.addEventListener('click', function () {
            var mes = b.getAttribute('data-mes');
            document.querySelectorAll('.js-mis-fila').forEach(function (f) { f.style.display = !mes || f.getAttribute('data-mes') === mes ? '' : 'none'; });
            document.querySelectorAll('.js-mis-filtro').forEach(function (o) { o.classList.toggle('btn-primary', o === b); o.classList.toggle('btn-secondary', o !== b); });
        });
    });
    // «Seleccionar febrero» / «Seleccionar todos»: solo los que se pueden marcar.
    document.querySelectorAll('.js-mis-mes').forEach(function (b) {
        b.addEventListener('click', function () {
            var mes = b.getAttribute('data-mes');
            document.querySelectorAll('.js-mis-casilla').forEach(function (c) { if (!c.disabled && (!mes || c.getAttribute('data-mes') === mes)) c.checked = true; });
        });
    });
    // Recién apuntado: abre la sección y baja con suavidad al aviso, junto al mes de los nuevos.
    var recien = document.getElementById('te-recien');
    if (recien) {
        if (history.replaceState) history.replaceState(null, '', location.pathname + location.search);
        window.scrollTo(0, 0);
        setTimeout(function () { recien.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 150);
    }
    // Orden de preferencia, mes a mes: flechas, «Ordenar desde cero» tocando los turnos, y «Deshacer cambios».
    var form = document.getElementById('te-orden');
    if (!form) return;
    var barra = document.getElementById('te-orden-guardar');
    var inicial = Array.prototype.map.call(form.querySelectorAll('.js-orden-lista'), function (l) {
        return Array.prototype.map.call(l.children, function (li) { return { li: li, valor: li.querySelector('.js-pos').value }; });
    });
    function cambiado(si) {
        barra.classList.toggle('te-orden-sucio', si);
        barra.querySelector('.js-sin-guardar').hidden = !si;
        barra.querySelector('.js-deshacer').hidden = !si;
    }
    function numerar(lista) {
        lista.querySelectorAll('.js-orden-item').forEach(function (li, n) {
            li.querySelector('.js-pos').value = n + 1;
            var b = li.querySelector('.js-sin-orden'); if (b) b.remove();
        });
        cambiado(true);
    }
    function salirDeCero(mes) {
        mes.classList.remove('te-modo-cero');
        mes.querySelector('.js-ayuda-cero').hidden = true;
        mes.querySelector('.js-listo').hidden = true;
        mes.querySelector('.js-desde-cero').hidden = false;
        mes.querySelectorAll('.js-orden-item').forEach(function (li) { li.classList.remove('te-elegido'); });
    }
    form.addEventListener('click', function (e) {
        var mes = e.target.closest('.js-orden-mes');
        if (!mes) return;
        var lista = mes.querySelector('.js-orden-lista');
        var item = e.target.closest('.js-orden-item');
        if (e.target.closest('.js-subir') && item.previousElementSibling) { lista.insertBefore(item, item.previousElementSibling); numerar(lista); return; }
        if (e.target.closest('.js-bajar') && item.nextElementSibling) { lista.insertBefore(item.nextElementSibling, item); numerar(lista); return; }
        if (e.target.closest('.js-desde-cero')) {
            e.target.closest('.js-desde-cero').classList.remove('te-destacar');
            mes.classList.add('te-modo-cero');
            mes.querySelector('.js-ayuda-cero').hidden = false;
            mes.querySelector('.js-listo').hidden = false;
            e.target.closest('.js-desde-cero').hidden = true;
            lista.querySelectorAll('.js-pos').forEach(function (i) { i.value = ''; });
            cambiado(true);
            return;
        }
        if (e.target.closest('.js-listo')) { salirDeCero(mes); return; }
        // En «desde cero», tocar un turno le da el siguiente número y lo coloca detrás de los ya elegidos.
        if (item && mes.classList.contains('te-modo-cero') && !item.classList.contains('te-elegido') && !e.target.closest('a, button, input')) {
            var elegidos = lista.querySelectorAll('.te-elegido');
            var ultimo = elegidos[elegidos.length - 1];
            lista.insertBefore(item, ultimo ? ultimo.nextElementSibling : lista.firstElementChild);
            item.classList.add('te-elegido');
            item.querySelector('.js-pos').value = elegidos.length + 1;
            var b = item.querySelector('.js-sin-orden'); if (b) b.remove();
            if (elegidos.length + 1 === lista.children.length) salirDeCero(mes);
        }
    });
    form.addEventListener('input', function (e) { if (e.target.classList.contains('js-pos')) cambiado(true); });
    barra.querySelector('.js-deshacer').addEventListener('click', function () {
        form.querySelectorAll('.js-orden-lista').forEach(function (l, n) {
            inicial[n].forEach(function (x) { l.appendChild(x.li); x.li.querySelector('.js-pos').value = x.valor; });
        });
        form.querySelectorAll('.js-orden-mes').forEach(salirDeCero);
        cambiado(false);
    });
})();
</script>
@endpush
