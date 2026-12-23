{{--
    Ventana «Desglose» del paso 1: los turnos a los que les faltan policías, por meses, con quién falta y por qué. Los botones
    de arriba dejan solo un motivo. $desglose: TurnoExtraService::desglose(); $cuadre: el recuento de «Cuadrar con las ausencias».
--}}
@php
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $porMotivo = collect($desglose)->flatMap(fn ($d) => array_column($d['faltanPor'], 'motivo'))->countBy()->sortDesc();
@endphp
<div class="app-modal-root" id="te-desglose" role="dialog" aria-modal="true" aria-labelledby="te-desglose-titulo" hidden>
    <div class="app-modal-backdrop js-desglose-cerrar"></div>
    <div class="app-modal-panel dotacion-info-panel te-desglose-panel">
        <h2 class="app-modal-title" id="te-desglose-titulo">Por qué faltan policías</h2>
        <div class="app-modal-body dotacion-info-cuerpo" tabindex="-1">
            <p class="mb-2">{{ $cuadre['faltan'] === 1 ? 'Falta 1 policía' : "Faltan {$cuadre['faltan']} policías" }} en {{ $turnos(count($desglose)) }}: {{ $cuadre['porPublicar'] }} por publicar y {{ $cuadre['convocadas'] }} ya {{ $cuadre['convocadas'] === 1 ? 'convocado' : 'convocados' }} sin asignar.</p>
            <div class="tg-botones te-desglose-filtros" role="group" aria-label="Ver solo un motivo">
                <button type="button" class="btn btn-sm btn-volver" data-desglose-motivo="" aria-pressed="true">Todos</button>
                @foreach ($porMotivo as $motivo => $n)
                    <button type="button" class="btn btn-sm btn-volver" data-desglose-motivo="{{ $motivo }}" aria-pressed="false">{{ $motivo }} ({{ $n }})</button>
                @endforeach
            </div>
            @foreach (collect($desglose)->groupBy('mes') as $ym => $delMes)
                <div data-desglose-mes>
                    <h3 class="dotacion-info-sub">{{ $nombreMes($ym) }}</h3>
                    <ul class="te-desglose-lista">
                        @foreach ($delMes as $d)
                            <li data-motivos="{{ collect($d['faltanPor'])->pluck('motivo')->unique()->implode('|') }}">
                                <div class="te-desglose-turno">
                                    <strong>{{ ucfirst($F::conDia($d['fecha'])) }}</strong>
                                    <span class="turno-badge turno-{{ $d['turno'] }}">{{ $CM::labelTurno($d['turno']) }}</span>
                                </div>
                                <div class="te-desglose-cuenta">Hay {{ $d['disponibles'] }} de {{ $d['minimo'] }}: {{ $d['faltan'] === 1 ? 'falta 1' : "faltan {$d['faltan']}" }}@if ($d['convocadas']) · {{ $d['convocadas'] === 1 ? '1 convocado' : "{$d['convocadas']} convocados" }}@endif</div>
                                <div>{{ collect($d['faltanPor'])->map(fn ($x) => $x['quien'] ? "{$x['quien']} · {$x['motivo']}" : $x['motivo'])->unique()->implode(', ') }}</div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
        <div class="app-modal-footer"><button type="button" class="btn btn-primary js-desglose-cerrar">Cerrar</button></div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var ventana = document.getElementById('te-desglose'), abrir = document.getElementById('te-desglose-abrir');
    if (!ventana || !abrir) return;
    var filtros = ventana.querySelectorAll('[data-desglose-motivo]');
    function cerrar() {
        if (ventana.hidden) return;
        ventana.hidden = true;
        document.body.classList.remove('app-modal-open');
        abrir.focus();
    }
    abrir.addEventListener('click', function () {
        ventana.hidden = false;
        document.body.classList.add('app-modal-open');
        ventana.querySelector('.app-modal-footer .js-desglose-cerrar').focus();
    });
    ventana.querySelectorAll('.js-desglose-cerrar').forEach(function (b) { b.addEventListener('click', cerrar); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !ventana.hidden) { e.preventDefault(); cerrar(); } });
    filtros.forEach(function (b) {
        b.addEventListener('click', function () {
            var motivo = b.getAttribute('data-desglose-motivo');
            filtros.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
            ventana.querySelectorAll('[data-desglose-mes]').forEach(function (mes) {
                var quedan = 0;
                mes.querySelectorAll('li').forEach(function (li) {
                    li.hidden = motivo !== '' && li.getAttribute('data-motivos').split('|').indexOf(motivo) < 0;
                    if (!li.hidden) quedan++;
                });
                mes.hidden = quedan === 0;
            });
        });
    });
})();
</script>
@endpush
