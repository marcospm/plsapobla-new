{{--
    Gestión: una sola lista de lo que queda por cubrir (turnos por debajo del mínimo y ausencias aprobadas),
    una fila por día y turno, y abajo el botón para publicar lo marcado con el mismo plazo.
--}}
@php
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $lista = collect($porCubrir);
    $porPublicar = $lista->where('pendientes', '>', 0)->count();
    $convocados = $lista->where('pendientes', 0)->count();
    $porMes = $lista->groupBy('mes');
    $minimo = app(\App\Support\Reglas::class)->dotacionMinima();
@endphp
<details class="card card-gestion te-plegable mb-4" id="card-por-cubrir" @if ($porPublicar) open @endif>
    <summary>
        <span><span class="etiqueta-gestion">Gestión</span> Turnos por cubrir</span>
        <span class="text-muted te-plegable-meta">{{ $porPublicar }} por publicar @if ($convocados) · {{ $convocados }} convocado(s) sin asignar @endif</span>
    </summary>
    <div class="te-plegable-body">
        <p class="text-muted" style="margin-top:0">Turnos con menos de {{ $minimo }} policías (próximos tres meses) y con alguien de vacaciones, AP, compensación o baja. Cada día y turno sale una sola vez, con quién falta y cuántas plazas hay que publicar. Marca los que quieras, o un mes entero, y publícalos abajo con el mismo plazo. Cuando el turno tiene a su gente, desaparece de la lista.</p>
        @if ($lista->isEmpty())
            <p class="text-muted" style="margin-bottom:0">No hay nada por cubrir: todos los turnos tienen al menos {{ $minimo }} policías y no hay ausencias sin cubrir.</p>
        @else
            @foreach ($porMes as $ym => $filas)
                @php $nPend = $filas->where('pendientes', '>', 0)->count(); @endphp
                <details class="te-mes" @if ($nPend) open @endif>
                    <summary>{{ ucfirst(\App\Services\RepartoExtraService::nombreMes($ym)) }} <span class="text-muted">· {{ $nPend }} por publicar</span></summary>
                    @if ($nPend)
                        <div class="mb-2"><button type="button" class="btn btn-sm btn-secondary js-lote-mes" data-mes="{{ $ym }}">Marcar todo {{ \App\Services\RepartoExtraService::nombreMes($ym) }}</button></div>
                    @endif
                    <div class="table-responsive">
                        <table class="table table-stack-mobile">
                            <thead><tr><th><span class="sr-only">Marcar</span></th><th>Fecha</th><th>Turno</th><th>Policías</th><th>Quién falta</th><th>Por publicar</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($filas as $t)
                                <tr @class(['te-fila-no' => $t['pendientes'] === 0])>
                                    <td data-label="Marcar">@if ($t['pendientes'] > 0)<input type="checkbox" class="js-lote" form="te-lote" name="turnos[]" value="{{ $t['valor'] }}" data-mes="{{ $ym }}" aria-label="Marcar {{ $F::corta($t['fecha']) }} {{ $CM::labelTurno($t['turno']) }}" @checked(in_array($t['valor'], (array) old('turnos', []), true))>@endif</td>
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
        @endif
    </div>
</details>
<!-- fin turnos por cubrir -->

@push('scripts')
<script>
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
        var n = marcadas();
        if (!confirm(n === 1 ? '¿Publicar este turno extra? Se avisará a la plantilla.' : '¿Publicar ' + n + ' turnos extra? La plantilla recibirá un único aviso.')) { e.preventDefault(); return; }
        boton.disabled = true;
    });
    actualizar();
})();
</script>
@endpush
