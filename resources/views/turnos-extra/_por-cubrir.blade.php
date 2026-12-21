{{--
    Gestión: una sola lista de lo que queda por cubrir (turnos por debajo del mínimo y ausencias aprobadas),
    una fila por día y turno, y abajo el botón para publicar lo marcado con el mismo plazo y otro para cambiar el plazo de lo ya convocado.
--}}
@php
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $lista = collect($porCubrir);
    // Con «Ver por agente»: solo los turnos en que falta ese agente.
    $numFiltro = ! empty($filtroAgente) ? (string) ($filtroAgente->numero_interno ?: $filtroAgente->id) : null;
    if ($numFiltro !== null) {
        $lista = $lista->filter(fn ($t) => collect($t['ausentes'])->contains(fn ($a) => str_starts_with($a, "Nº {$numFiltro} ·")))->values();
    }
    $porPublicar = $lista->where('pendientes', '>', 0)->count();
    $convocados = $lista->where('pendientes', 0)->count();
    // Ya publicados sin asignar: se les puede cambiar el plazo para apuntarse (marcándolos, también un mes entero).
    $conPlazo = fn ($t) => $t['pendientes'] === 0 && $t['publicadas'] > 0;
    $nConPlazo = $lista->filter($conPlazo)->count();
    // Los convocados, agrupados por el día en que termina su plazo actual: cada grupo puede llevar su propio plazo nuevo.
    $diaPlazo = fn ($t) => \App\Services\TurnoExtraService::diaDelPlazo($t['limite']);
    $gruposPlazo = $lista->filter($conPlazo)->groupBy($diaPlazo)->sortKeys();
    // Al volver de un cambio de plazo que no ha ido bien: la tarjeta y los meses con lo marcado, abiertos.
    $plazoMarcados = (array) old('plazo_turnos', []);
    $errorPlazo = $errors->first('plazo');
    $hasta = fn ($l) => $l ? (new DateTimeImmutable($l))->setTimezone($F::tz())->format('d/m/Y H:i') : null;
    $porMes = $lista->groupBy('mes');
    $minimo = app(\App\Support\Reglas::class)->textoDotacionMinima();
    $apuntarOtros = \App\Services\TurnoExtraService::puedeApuntarOtros(auth()->user());
    // Cerrar ya la inscripción de los convocados: quien puede hacerlo en la ficha del turno.
    $inscAbierta = fn ($t) => \App\Services\TurnoExtraService::plazoAbierto($t['limite']);
    $puedeCerrar = app(\App\Services\TurnoExtraService::class)->puedeEliminar(auth()->user());
@endphp
<details class="card card-gestion te-plegable mb-4" id="card-por-cubrir" @if ($plazoMarcados || $errorPlazo || $numFiltro !== null) open @endif>
    <summary>
        <span>Turnos por cubrir{{ $numFiltro !== null ? " · Nº {$numFiltro}" : '' }}</span>
        @php $plazasTot = (int) $lista->sum('pendientes'); $plazasConvTot = (int) $lista->filter($conPlazo)->sum('publicadas'); @endphp
        <span class="text-muted te-plegable-meta">{{ $porPublicar }} por publicar ({{ $plazasTot }} {{ $plazasTot === 1 ? 'plaza' : 'plazas' }}) @if ($convocados) · {{ $convocados }} convocado(s) sin asignar ({{ $plazasConvTot }} {{ $plazasConvTot === 1 ? 'plaza' : 'plazas' }}) @endif</span>
    </summary>
    <div class="te-plegable-body">
        <p class="text-muted" style="margin-top:0">Todos los turnos del cuadrante con menos de {{ $minimo }} policías, por vacaciones, AP, compensación, baja, permiso o lo que sea: cada uno pide tantas plazas como le faltan para llegar a {{ $minimo }} (con 1 de {{ $minimo }}, {{ $minimo - 1 }} plazas). Cada día y turno sale una sola vez, con quién falta y cuántas plazas hay que publicar. Marca los que quieras, o un mes entero, y publícalos abajo con el mismo plazo. Cuando el turno tiene a su gente, desaparece de la lista.</p>
        @if ($numFiltro !== null)
            <p class="aviso-dotacion-nota">Solo los turnos en que falta Nº {{ $numFiltro }}. <a href="{{ route('turnos-extra.index') }}#card-por-cubrir">Ver todos</a></p>
        @endif
        @if ($lista->isEmpty() && $numFiltro !== null)
            <p class="text-muted" style="margin-bottom:0">Nº {{ $numFiltro }} no falta en ningún turno por cubrir.</p>
        @elseif ($lista->isEmpty())
            <p class="text-muted" style="margin-bottom:0">No hay nada por cubrir: todos los turnos tienen al menos {{ $minimo }} policías y no hay ausencias sin cubrir.</p>
        @else
            @foreach ($porMes as $ym => $filas)
                @php
                    $nPend = $filas->where('pendientes', '>', 0)->count(); $nConv = $filas->filter($conPlazo)->count();
                    $plazasPend = (int) $filas->sum('pendientes'); $plazasConv = (int) $filas->filter($conPlazo)->sum('publicadas');
                    $txtPlazas = fn (int $n) => $n === 1 ? '1 plaza' : "{$n} plazas";
                @endphp
                <details class="te-mes" @if ($nPend || $filas->pluck('valor')->intersect($plazoMarcados)->isNotEmpty()) open @endif>
                    <summary>{{ ucfirst(\App\Services\RepartoExtraService::nombreMes($ym)) }} <span class="text-muted">· {{ $nPend }} por publicar ({{ $txtPlazas($plazasPend) }}) @if ($nConv) · {{ $nConv }} convocado(s) ({{ $txtPlazas($plazasConv) }})@endif</span></summary>
                    @if ($nPend || $nConv)
                        <div class="mb-2 d-flex gap-2" style="flex-wrap:wrap">
                            @if ($nPend)<button type="button" class="btn btn-sm btn-secondary js-lote-mes" data-mes="{{ $ym }}">Marcar todo {{ \App\Services\RepartoExtraService::nombreMes($ym) }}</button>@endif
                            @if ($nConv)<button type="button" class="btn btn-sm btn-secondary js-plazo-mes" data-mes="{{ $ym }}">Marcar convocados de {{ \App\Services\RepartoExtraService::nombreMes($ym) }} (cambiar plazo)</button>@endif
                        </div>
                    @endif
                    <div class="table-responsive">
                        <table class="table table-stack-mobile">
                            <thead><tr><th><span class="sr-only">Marcar</span></th><th>Fecha</th><th>Turno</th><th>Policías</th><th>Quién falta</th><th>Por publicar</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($filas as $t)
                                <tr @class(['te-fila-no' => $t['pendientes'] === 0])>
                                    <td data-label="Marcar">@if ($t['pendientes'] > 0)<input type="checkbox" class="js-lote" form="te-lote" name="turnos[]" value="{{ $t['valor'] }}" data-mes="{{ $ym }}" aria-label="Marcar {{ $F::corta($t['fecha']) }} {{ $CM::labelTurno($t['turno']) }}" @checked(in_array($t['valor'], (array) old('turnos', []), true))>@elseif ($conPlazo($t))<input type="checkbox" class="js-plazo" form="te-plazo" name="plazo_turnos[]" value="{{ $t['valor'] }}" data-mes="{{ $ym }}" data-grupo="{{ $diaPlazo($t) }}" aria-label="Cambiar el plazo del {{ $F::corta($t['fecha']) }} {{ $CM::labelTurno($t['turno']) }}" @if ($inscAbierta($t)) data-abierto="1" @endif @checked(in_array($t['valor'], (array) old('plazo_turnos', []), true))>@endif</td>
                                    <td data-label="Fecha">{{ $F::conDia($t['fecha']) }}</td>
                                    <td data-label="Turno"><span class="turno-badge turno-{{ $t['turno'] }}">{{ $CM::labelTurno($t['turno']) }}</span></td>
                                    <td data-label="Policías"><strong>{{ $t['disponibles'] }}</strong> de {{ $t['minimo'] }}@if ($t['bajo']) <span class="badge badge-danger">Bajo mínimo</span>@endif</td>
                                    <td data-label="Quién falta">@if ($t['ausentes']){!! collect($t['ausentes'])->map(fn ($a) => '<span style="white-space:nowrap">'.e($a).'</span>')->implode('<br>') !!}@else<span class="text-muted">{{ $t['motivo'] }}</span>@endif</td>
                                    <td data-label="Por publicar">
                                        @if ($t['pendientes'] > 0)<strong>{{ $t['pendientes'] }} {{ $t['pendientes'] === 1 ? 'plaza' : 'plazas' }}</strong>@else—@endif
                                        @if ($t['publicadas'] > 0)<div class="text-muted" style="font-size:0.85rem">{{ $t['publicadas'] }} ya publicada(s) sin asignar</div>@endif
                                    </td>
                                    <td data-label="">
                                        @if ($t['pendientes'] > 0)
                                            <a class="btn btn-sm btn-secondary" href="{{ route('turnos-extra.index', ['crearFecha' => $t['fecha'], 'crearTurno' => $t['turno'], 'crearPlazas' => $t['pendientes'], 'crearMotivo' => $t['motivo']]) }}#card-publicar-extra" title="Abrir el formulario con estos datos para cambiarlos antes de publicar">Crear a mano</a>
                                        @else
                                            <span class="badge badge-secondary">Convocado, falta asignar</span>
                                            @if ($hasta($t['limite']))<div class="text-muted" style="font-size:0.85rem;margin-top:0.25rem">Apuntarse hasta {{ $hasta($t['limite']) }}</div>@endif
                                        @endif
                                        @if ($t['vacanteId'] ?? null)
                                            {{-- Lo ya publicado: su ficha (apuntados) y, con el plazo abierto, apuntar a un agente. --}}
                                            <div class="d-flex gap-2 te-por-cubrir-ficha" style="flex-wrap:wrap;margin-top:0.35rem">
                                                <a class="btn btn-sm btn-secondary" href="{{ route('turnos-extra.show', 'local-'.$t['vacanteId']) }}">Ver ficha</a>
                                                @if ($apuntarOtros && \App\Services\TurnoExtraService::plazoAbierto($t['limite']))
                                                    <a class="btn btn-sm btn-gestion" href="{{ route('turnos-extra.show', 'local-'.$t['vacanteId']) }}#apuntar-agente">Apuntar agente</a>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endforeach

            @if ($porPublicar)
                <div class="acciones-gestion te-lote" id="card-lote" style="margin-top:1rem">
                    <p class="acciones-gestion-titulo">Publicar los turnos marcados</p>
                    <p class="text-muted" style="margin-top:0">Todos llevan el mismo plazo para apuntarse. Si publicas varios, la plantilla recibe un único aviso para apuntarse y ordenarlos por preferencia; cuando termine el plazo los repartes en «Repartir turnos extra».</p>
                    <form method="POST" action="{{ route('turnos-extra.publicarLote') }}" id="te-lote" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                        @csrf
                        <div class="form-group" style="margin:0;max-width:16rem">
                            <label class="form-label" for="te-lote-plazo">Apuntarse hasta</label>
                            <input class="form-control" type="datetime-local" id="te-lote-plazo" name="inscripcion_hasta" value="{{ old('inscripcion_hasta') }}" required>
                        </div>
                        <button class="btn btn-primary" type="submit" id="te-lote-boton" disabled>Publicar los turnos marcados</button>
                        <button type="button" class="btn btn-volver js-lote-ninguno">Quitar la selección</button>
                        <span class="text-muted" id="te-lote-cuenta" aria-live="polite">Ningún turno marcado.</span>
                    </form>
                </div>
            @endif

            @if ($nConPlazo)
                <div class="acciones-gestion te-lote" id="card-plazo" style="margin-top:1rem">
                    <p class="acciones-gestion-titulo">Cambiar el plazo de los convocados marcados</p>
                    <p class="text-muted" style="margin-top:0">Para corregir el plazo de turnos ya publicados que siguen sin asignar. Lo rápido: en la fila del día en que terminan, pon el nuevo plazo y pulsa «Aplicar» (a los marcados de ese día o, si no has marcado ninguno, a todos los de ese día). También puedes marcarlos a mano o por meses y cambiarlos todos de una vez abajo. @if ($puedeCerrar)Para no esperar a que termine el plazo, «Cerrar periodo» lo cierra ya, sin poner ninguna fecha: el turno pasa a «Repartir turnos extra».@else Si pones una fecha y hora que ya han pasado, las inscripciones quedan cerradas y el turno pasa a «Repartir turnos extra».@endif Los apuntados siguen apuntados y no se avisa a nadie.</p>
                    <form method="POST" action="{{ route('turnos-extra.cambiarPlazoLote') }}" id="te-plazo">
                        @csrf
                        @if ($errorPlazo)<div class="alert alert-danger" role="alert" style="white-space:pre-line">{{ $errorPlazo }}</div>@endif
                        <div class="te-plazo-grupos" style="margin-bottom:0.75rem">
                            <p class="form-label" style="margin-bottom:0.25rem">Por día en que termina el plazo actual</p>
                            <div class="table-responsive">
                                <table class="table table-stack-mobile" style="margin-bottom:0">
                                    <thead><tr><th>Plazo actual</th><th>Marcados</th><th>Nuevo plazo: apuntarse hasta</th><th></th></tr></thead>
                                    <tbody>
                                    @foreach ($gruposPlazo as $dia => $delGrupo)
                                        <tr class="js-plazo-grupo" data-grupo="{{ $dia }}">
                                            <td data-label="Plazo actual">@if ($dia === 'sin')<span class="text-muted">Sin plazo</span>@else<strong>Terminan el {{ $F::conDia($dia) }}</strong>@endif</td>
                                            <td data-label="Marcados"><span class="js-plazo-grupo-cuenta">0</span> de {{ $delGrupo->count() }}</td>
                                            <td data-label="Nuevo plazo"><input class="form-control" type="datetime-local" name="plazo_grupo[{{ $dia }}]" value="{{ old('plazo_grupo.'.$dia) }}" aria-label="Nuevo plazo de los que {{ $dia === 'sin' ? 'no tienen plazo' : 'terminan el '.$F::corta($dia) }}"></td>
                                            <td data-label="" style="white-space:nowrap">
                                                <button type="submit" class="btn btn-sm btn-primary js-plazo-grupo-aplicar" name="aplicar_grupo" value="{{ $dia }}" data-total="{{ $delGrupo->count() }}">Aplicar</button>
                                                <button type="button" class="btn btn-sm btn-secondary js-plazo-grupo-marcar" data-grupo="{{ $dia }}">Marcar {{ $delGrupo->count() === 1 ? 'este' : 'estos '.$delGrupo->count() }}</button>
                                                @if ($puedeCerrar && $delGrupo->contains($inscAbierta))
                                                    <button type="submit" class="btn btn-sm btn-gestion js-plazo-cerrar" name="cerrar" value="{{ $dia }}">Cerrar periodo</button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                            <div class="form-group" style="margin:0;max-width:16rem">
                                <label class="form-label" for="te-plazo-nuevo">Mismo plazo para el resto de marcados</label>
                                <input class="form-control" type="datetime-local" id="te-plazo-nuevo" name="nuevo_plazo" value="{{ old('nuevo_plazo') }}">
                            </div>
                            <button class="btn btn-primary" type="submit" id="te-plazo-boton" disabled>Cambiar el plazo</button>
                            @if ($puedeCerrar && $lista->filter($conPlazo)->contains($inscAbierta))
                                <button class="btn btn-gestion js-plazo-cerrar" type="submit" id="te-plazo-cerrar" name="cerrar" value="marcados" disabled>Cerrar periodo de inscripción</button>
                            @endif
                            <button type="button" class="btn btn-volver js-plazo-ninguno">Quitar la selección</button>
                            <span class="text-muted" id="te-plazo-cuenta" aria-live="polite">Ningún convocado marcado.</span>
                        </div>
                    </form>
                </div>
            @endif
        @endif
    </div>
</details>
<!-- fin turnos por cubrir -->

@push('scripts')
<script>
(function () {
    // Cambiar el plazo de los convocados marcados.
    var fp = document.getElementById('te-plazo');
    if (!fp) return;
    var bp = document.getElementById('te-plazo-boton'), cp = document.getElementById('te-plazo-cuenta');
    function casillas() { return Array.prototype.slice.call(document.querySelectorAll('input.js-plazo')); }
    function marcadas() { return casillas().filter(function (c) { return c.checked; }).length; }
    var global = document.getElementById('te-plazo-nuevo');
    function grupos() { return Array.prototype.slice.call(fp.querySelectorAll('.js-plazo-grupo')); }
    function marcadasDe(g) { return casillas().filter(function (c) { return c.checked && c.getAttribute('data-grupo') === g; }).length; }
    // Grupos con algún marcado a los que no llega ningún plazo nuevo (ni el suyo ni el de «el resto»).
    function gruposSinPlazo() {
        if (global.value) return [];
        return grupos().filter(function (fila) {
            return marcadasDe(fila.getAttribute('data-grupo')) > 0 && !fila.querySelector('input[type="datetime-local"]').value;
        });
    }
    function actualizar() {
        var n = marcadas();
        bp.disabled = n === 0;
        bp.textContent = n === 0 ? 'Cambiar el plazo' : (n === 1 ? 'Cambiar el plazo de 1 turno' : 'Cambiar el plazo de ' + n + ' turnos');
        cp.textContent = n === 0 ? 'Ningún convocado marcado.' : (n === 1 ? '1 convocado marcado.' : n + ' convocados marcados.');
        var bc = document.getElementById('te-plazo-cerrar');
        if (bc) {
            var abiertos = casillas().filter(function (c) { return c.checked && c.hasAttribute('data-abierto'); }).length;
            bc.disabled = abiertos === 0;
            bc.textContent = 'Cerrar periodo de inscripción' + (abiertos === 0 ? '' : (abiertos === 1 ? ' de 1 turno' : ' de ' + abiertos + ' turnos'));
        }
        grupos().forEach(function (fila) {
            var m = marcadasDe(fila.getAttribute('data-grupo'));
            var aplicar = fila.querySelector('.js-plazo-grupo-aplicar'), total = +aplicar.getAttribute('data-total');
            fila.querySelector('.js-plazo-grupo-cuenta').textContent = m;
            // Sin marcados en el grupo, «Aplicar» va a todos los de ese día.
            aplicar.textContent = m > 0 ? (m === 1 ? 'Aplicar al marcado' : 'Aplicar a los ' + m + ' marcados') : (total === 1 ? 'Aplicar' : 'Aplicar a los ' + total);
        });
    }
    function filaDe(boton) { return boton.closest('.js-plazo-grupo'); }
    function campoDe(fila) { return fila.querySelector('input[type="datetime-local"]'); }
    // Intro en una fecha: aplica su fila (o el botón de abajo), no el primer botón del formulario.
    fp.querySelectorAll('input[type="datetime-local"]').forEach(function (c) {
        c.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            var fila = c.closest('.js-plazo-grupo');
            (fila ? fila.querySelector('.js-plazo-grupo-aplicar') : bp).click();
        });
    });
    function pasado(valor) { return valor && new Date(valor) <= new Date(); }
    var avisoPasado = '\n\nEsa fecha ya ha pasado: las inscripciones quedarán cerradas y el turno pasará a «Repartir turnos extra».';
    fp.querySelectorAll('.js-plazo-grupo-marcar').forEach(function (b) {
        b.addEventListener('click', function () {
            casillas().forEach(function (c) { if (c.getAttribute('data-grupo') === b.getAttribute('data-grupo')) c.checked = true; });
            actualizar();
            var campo = b.closest('.js-plazo-grupo').querySelector('input[type="datetime-local"]');
            if (campo) campo.focus();
        });
    });
    document.querySelectorAll('.js-plazo-mes').forEach(function (b) {
        b.addEventListener('click', function () {
            casillas().forEach(function (c) { if (c.getAttribute('data-mes') === b.getAttribute('data-mes')) c.checked = true; });
            actualizar();
            document.getElementById('card-plazo').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    });
    fp.querySelector('.js-plazo-ninguno').addEventListener('click', function () { casillas().forEach(function (c) { c.checked = false; }); actualizar(); });
    document.addEventListener('change', function (e) { if (e.target.classList && e.target.classList.contains('js-plazo')) actualizar(); });
    fp.addEventListener('submit', function (e) {
        if (fp.dataset.confirmado === '1') { delete fp.dataset.confirmado; bp.disabled = true; return; }
        var boton = e.submitter;
        if (boton && boton.classList.contains('js-plazo-cerrar')) {
            // Cerrar ya: abajo, los marcados; en una fila, los marcados de ese día o, sin marcados, todos los de ese día.
            e.preventDefault();
            var filaCerrar = filaDe(boton);
            var candidatos = casillas().filter(function (c) { return filaCerrar ? c.getAttribute('data-grupo') === filaCerrar.getAttribute('data-grupo') : c.checked; });
            if (candidatos.some(function (c) { return c.checked; })) { candidatos = candidatos.filter(function (c) { return c.checked; }); }
            var aCerrar = candidatos.filter(function (c) { return c.hasAttribute('data-abierto'); });
            if (!aCerrar.length) { alert('El periodo de inscripción de los turnos marcados ya está cerrado.'); return; }
            confirmarDialogo((aCerrar.length === 1 ? '¿Cerrar ya el periodo de inscripción de este turno?' : '¿Cerrar ya el periodo de inscripción de estos ' + aCerrar.length + ' turnos?') + ' Nadie más podrá apuntarse y podrás asignar las plazas entre los apuntados.', { boton: 'Cerrar periodo' }).then(function (si) {
                if (!si) { return; }
                aCerrar.forEach(function (c) { c.checked = true; });
                enviarConfirmado(fp, boton);
            });
            return;
        }
        if (boton && boton.classList.contains('js-plazo-grupo-aplicar')) {
            // «Aplicar» de una fila: solo ese día; sin marcados en él, todos los de ese día.
            var fila = filaDe(boton), g = fila.getAttribute('data-grupo'), valor = campoDe(fila).value || global.value;
            if (!valor) {
                e.preventDefault();
                alert('Pon el nuevo plazo (fecha y hora) en esta fila antes de aplicarlo.');
                campoDe(fila).focus();
                return;
            }
            var delGrupo = casillas().filter(function (c) { return c.getAttribute('data-grupo') === g; });
            var marcadosGrupo = delGrupo.filter(function (c) { return c.checked; });
            var aplicarA = marcadosGrupo.length ? marcadosGrupo : delGrupo;
            e.preventDefault();
            confirmarDialogo((aplicarA.length === 1 ? '¿Cambiar el plazo para apuntarse de este turno?' : '¿Cambiar el plazo para apuntarse de estos ' + aplicarA.length + ' turnos?') + (pasado(valor) ? avisoPasado : ''), { boton: 'Cambiar plazo' }).then(function (si) {
                if (!si) { return; }
                aplicarA.forEach(function (c) { c.checked = true; });
                enviarConfirmado(fp, boton);
            });
            return;
        }
        var n = marcadas();
        var faltan = gruposSinPlazo();
        if (faltan.length) {
            e.preventDefault();
            alert('Falta el nuevo plazo: ponlo en cada grupo marcado o en «Mismo plazo para el resto de marcados».');
            campoDe(faltan[0]).focus();
            return;
        }
        var algunoPasado = grupos().some(function (fila) { return marcadasDe(fila.getAttribute('data-grupo')) > 0 && pasado(campoDe(fila).value || global.value); });
        e.preventDefault();
        confirmarDialogo((n === 1 ? '¿Cambiar el plazo para apuntarse de este turno?' : '¿Cambiar el plazo para apuntarse de ' + n + ' turnos?') + (algunoPasado ? avisoPasado : ''), { boton: 'Cambiar plazo' }).then(function (si) { if (si) { enviarConfirmado(fp, boton); } });
    });
    actualizar();
})();
(function () {
    var form = document.getElementById('te-lote');
    if (!form) return;
    var boton = document.getElementById('te-lote-boton'), cuenta = document.getElementById('te-lote-cuenta');
    function casillas() { return Array.prototype.slice.call(document.querySelectorAll('input.js-lote')); }
    function marcadas() { return casillas().filter(function (c) { return c.checked; }).length; }
    function actualizar() {
        var n = marcadas();
        boton.disabled = n === 0;
        boton.textContent = n === 0 ? 'Publicar los turnos marcados' : (n === 1 ? 'Publicar 1 turno' : 'Publicar ' + n + ' turnos (un solo aviso)');
        cuenta.textContent = n === 0 ? 'Ningún turno marcado.' : (n === 1 ? '1 turno marcado.' : n + ' turnos marcados.');
    }
    document.querySelectorAll('.js-lote-mes').forEach(function (b) {
        b.addEventListener('click', function () {
            casillas().forEach(function (c) { if (c.getAttribute('data-mes') === b.getAttribute('data-mes')) c.checked = true; });
            actualizar();
        });
    });
    document.querySelector('.js-lote-ninguno').addEventListener('click', function () { casillas().forEach(function (c) { c.checked = false; }); actualizar(); });
    document.addEventListener('change', function (e) { if (e.target.classList && e.target.classList.contains('js-lote')) actualizar(); });
    form.addEventListener('submit', function (e) {
        if (form.dataset.confirmado === '1') { delete form.dataset.confirmado; boton.disabled = true; return; }
        var n = marcadas();
        e.preventDefault();
        confirmarDialogo(n === 1 ? '¿Publicar este turno extra? Se avisará a la plantilla.' : '¿Publicar ' + n + ' turnos extra? La plantilla recibirá un único aviso.', { boton: 'Publicar' }).then(function (si) { if (si) { enviarConfirmado(form); } });
    });
    actualizar();
})();
</script>
@endpush
