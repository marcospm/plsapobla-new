{{--
    Ventana «Desglose» del paso 1: a quién le falta cada turno y por qué, en bloques que se despliegan (motivo → mes → turnos, o
    mes → motivo → turnos). Cada número cuenta policías que faltan, así que los bloques suman el total de arriba.
    $desglose: TurnoExtraService::desglose(); $cuadre: el recuento de «Cuadrar con las ausencias».
--}}
@php
    // Una línea por turno y motivo, con quién falta por ese motivo.
    $lineas = collect($desglose)->flatMap(fn ($d) => collect($d['faltanPor'])->groupBy('motivo')->map(fn ($x, $motivo) => [
        'mes' => $d['mes'], 'motivo' => $motivo, 'fecha' => $d['fecha'], 'turno' => $d['turno'], 'n' => $x->count(),
        'quien' => $x->pluck('quien')->filter()->unique()->implode(', '), 'hay' => $d['disponibles'].'/'.$d['minimo'], 'convocadas' => $d['convocadas'],
    ])->values());
    $motivos = $lineas->groupBy('motivo')->map->sum('n')->sortDesc()->keys();
    $meses = $lineas->pluck('mes')->unique()->sort()->values();
    $vistas = ['motivo' => ['Por motivo', $motivos, 'mes', $meses], 'mes' => ['Por mes', $meses, 'motivo', $motivos]];
    $nombreDe = fn (string $campo, string $valor) => ucfirst($campo === 'mes' ? $nombreMes($valor) : $valor);
@endphp
<div class="app-modal-root" id="te-desglose" role="dialog" aria-modal="true" aria-labelledby="te-desglose-titulo" hidden>
    <div class="app-modal-backdrop js-desglose-cerrar"></div>
    <div class="app-modal-panel dotacion-info-panel te-desglose-panel">
        <h2 class="app-modal-title" id="te-desglose-titulo">Por qué faltan policías</h2>
        <div class="app-modal-body dotacion-info-cuerpo" tabindex="-1">
            <p class="mb-2">{{ $cuadre['faltan'] === 1 ? 'Falta 1 policía' : "Faltan {$cuadre['faltan']} policías" }} en {{ $turnos(count($desglose)) }}: {{ $cuadre['porPublicar'] }} por publicar y {{ $cuadre['convocadas'] }} ya {{ $cuadre['convocadas'] === 1 ? 'convocado' : 'convocados' }} sin asignar.</p>
            <div class="tg-botones te-desglose-filtros" role="group" aria-label="Cómo agrupar">
                @foreach ($vistas as $clave => [$titulo])
                    <button type="button" class="btn btn-sm btn-volver" data-desglose-ver="{{ $clave }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $titulo }}</button>
                @endforeach
            </div>
            @foreach ($vistas as $clave => [$titulo, $grupos, $subcampo, $subgrupos])
                <div data-desglose-vista="{{ $clave }}" @if (! $loop->first) hidden @endif>
                    @foreach ($grupos as $grupo)
                        @php $delGrupo = $lineas->where($clave, $grupo); @endphp
                        <details class="te-desglose-bloque" @if ($grupos->count() === 1) open @endif>
                            <summary><span>{{ $nombreDe($clave, $grupo) }}</span><span class="te-desglose-num">{{ $delGrupo->sum('n') }}</span></summary>
                            @foreach ($subgrupos as $sub)
                                @php $filas = $delGrupo->where($subcampo, $sub); @endphp
                                @continue($filas->isEmpty())
                                <details class="te-desglose-sub">
                                    <summary><span>{{ $nombreDe($subcampo, $sub) }}</span><span class="te-desglose-num">{{ $filas->sum('n') }}</span></summary>
                                    <ul class="te-desglose-lista">
                                        @foreach ($filas as $l)
                                            <li>
                                                <strong>{{ ucfirst(mb_substr(\App\Support\Fechas::conDia($l['fecha']), 0, 3)) }} {{ date('d/m', strtotime($l['fecha'])) }}</strong>
                                                <span class="turno-badge turno-{{ $l['turno'] }}">{{ \Illuminate\Support\Str::before(\App\Support\CuadranteMensual::labelTurno($l['turno']), ' (') }}</span>
                                                <span>{{ $l['quien'] ?: ($l['n'] === 1 ? 'Falta 1' : "Faltan {$l['n']}") }}</span>
                                                <span class="te-desglose-cuenta">Hay {{ $l['hay'] }}@if ($l['convocadas']) · {{ $l['convocadas'] === 1 ? '1 convocado' : "{$l['convocadas']} convocados" }}@endif</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endforeach
                        </details>
                    @endforeach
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
    var botones = ventana.querySelectorAll('[data-desglose-ver]');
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
    botones.forEach(function (b) {
        b.addEventListener('click', function () {
            botones.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
            ventana.querySelectorAll('[data-desglose-vista]').forEach(function (v) { v.hidden = v.getAttribute('data-desglose-vista') !== b.getAttribute('data-desglose-ver'); });
        });
    });
})();
</script>
@endpush
