@extends('layouts.app')

@section('title', 'Mi cuadrante · Policía Local de Sa Pobla')

@php
    $tono = function (?array $celda) {
        if (!$celda) return null;
        $c = $celda['clase'];
        foreach (['compensacion', 'vacaciones', 'baja', 'extra', 'noche', 'libre'] as $t) {
            if (str_contains($c, $t)) return $t;
        }
        if (str_contains($c, 'celda-ap')) return 'ap';
        if (str_contains($c, 'dia') || str_contains($c, 'manana')) return 'dia';
        return null;
    };
    $colorVar = [
        'dia' => 'var(--cuad-manana-bg)', 'noche' => 'var(--cuad-noche-bg)', 'extra' => 'var(--cuad-extra-bg)',
        'libre' => 'var(--cuad-libre-bg)', 'vacaciones' => 'var(--cuad-vacaciones-bg)', 'ap' => 'var(--cuad-ap-bg)',
        'compensacion' => 'var(--cuad-compensacion-bg)', 'baja' => 'var(--cuad-baja-bg)',
    ];
    // Semanas L–D del mes.
    $primerDow = (int) date('N', strtotime($vista['mes'].'-01'));
    $celdas = array_merge(array_fill(0, $primerDow - 1, null), range(1, $vista['daysInMonth']));
    while (count($celdas) % 7) $celdas[] = null;
    $semanas = array_chunk($celdas, 7);
    $hoy = now(config('cuadrante.timezone'))->toDateString();
@endphp

@section('content')
<div class="container">
<div class="cuadrante-mensual-page is-mine-only is-mine-calendar">
    <div class="cuadrante-mensual-header d-flex justify-content-between mb-4">
        <div class="cuadrante-mensual-header-text">
            <h1>Mi cuadrante · {{ $user->etiqueta() }}</h1>
        </div>
        <div class="cuadrante-mensual-actions d-flex gap-2 no-print">
            <a href="{{ route('cuadrante', ['mes' => $vista['mes']]) }}" class="btn btn-primary" title="Ver el cuadrante de todo el plantel">Ver plantel</a>
            <button type="button" class="btn btn-secondary" id="cuad-pdf" data-orientacion="portrait" data-archivo="Cuadrante {{ $user->etiqueta() }} {{ $vista['mes'] }}.pdf">Descargar PDF</button>
        </div>
    </div>

    @include('partials.selector-mes')

    <h2 class="cuadrante-mensual-titulo mi-cal-titulo">{{ $vista['monthLabel'] }}</h2>
    <div class="card cuadrante-show-card mi-cal-card"><div class="card-body cuadrante-cal-table-wrap">
        <table class="table cuadrante-cal-table mi-cal-table">
            <thead><tr>@foreach (['L', 'M', 'X', 'J', 'V', 'S', 'D'] as $d)<th>{{ $d }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($semanas as $semana)
                <tr>
                @foreach ($semana as $day)
                    @if ($day === null)
                        <td class="mi-cal-day mi-cal-out"></td>
                    @else
                        @php
                            $celda = $fila['celdas'][$day] ?? null;
                            $fecha = $vista['mes'].'-'.str_pad($day, 2, '0', STR_PAD_LEFT);
                            $partes = count($celda['partes'] ?? []) > 1
                                ? array_values(array_filter(array_map(fn ($p) => $tono($p), $celda['partes'])))
                                : array_values(array_filter([$tono($celda)]));
                            $clases = ['mi-cal-day'];
                            if ($fecha === $hoy) $clases[] = 'mi-cal-hoy';
                            $estilo = '';
                            if (count($partes) === 1) {
                                $clases[] = 'mi-cal-bg-'.$partes[0];
                            } elseif (count($partes) > 1) {
                                $clases[] = 'mi-cal-bg-combo';
                                $n = count($partes);
                                $stops = [];
                                foreach ($partes as $i => $t) {
                                    $stops[] = $colorVar[$t].' '.round($i / $n * 100, 1).'% '.round(($i + 1) / $n * 100, 1).'%';
                                }
                                $estilo = 'background: linear-gradient(180deg, '.implode(', ', $stops).');';
                            }
                        @endphp
                        <td class="{{ implode(' ', $clases) }} mi-cal-tocable" @if ($estilo) style="{{ $estilo }}" @endif @if ($celda) title="{{ $celda['title'] }}" @endif
                            tabindex="0" role="button" data-fecha="{{ $fecha }}" data-turno="{{ array_intersect($partes, ['dia', 'noche', 'extra']) ? 1 : 0 }}" data-dia="{{ \App\Support\Fechas::conDia($fecha) }}" data-desc="{{ $celda['title'] ?? 'Sin servicio asignado' }}">
                            <div class="cal-day-num">{{ $day }}</div>
                            @if ($celda)
                                <span class="mi-cal-codigos" title="{{ $celda['title'] }}">{{ $celda['codigo'] }}</span>
                            @endif
                        </td>
                    @endif
                @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>

    <div class="card mb-4 no-print" id="mi-dia" hidden>
        <div class="card-body">
            <div class="d-flex justify-content-between" style="align-items:flex-start;gap:0.5rem">
                <div><h2 id="mi-dia-titulo" style="font-size:1.1rem;margin:0"></h2><p class="text-muted" id="mi-dia-desc" style="margin:0.25rem 0 0"></p></div>
                <button type="button" class="btn btn-sm btn-secondary" id="mi-dia-cerrar" aria-label="Cerrar">×</button>
            </div>
            <div class="d-flex gap-2" id="mi-dia-acciones" style="flex-wrap:wrap;margin-top:0.75rem">
                @foreach ($accionesDia as $a)
                    <a class="btn btn-sm {{ $a['futuro'] ? 'btn-primary' : 'btn-secondary' }}" data-url="{{ $a['url'] }}" data-futuro="{{ $a['futuro'] ? 1 : 0 }}" href="#">{{ $a['label'] }}</a>
                @endforeach
            </div>
            <p class="text-muted" id="mi-dia-pasado" style="margin:0.5rem 0 0" hidden>Es un día pasado: solo puedes consultarlo.</p>
            <p class="text-muted" id="mi-dia-sin-turno" style="margin:0.5rem 0 0" hidden>Ese día no tienes turno: no hay nada que pedir. El cambio de turno, el AP, las vacaciones y la compensación se piden sobre días en los que trabajas.</p>
        </div>
    </div>

    @if (!$fila)
        <p class="text-muted text-center">No tienes días asignados en este mes.</p>
    @endif

    @include('partials.leyenda')
</div>
</div>
@endsection

@include('cuadrante._pdf')

@push('scripts')
<style>.mi-cal-tocable { cursor: pointer; } .mi-cal-tocable.mi-cal-elegido { outline: 3px solid #1d4ed8; outline-offset: -3px; }
#mi-dia-acciones a[hidden] { display: none !important; }
#mi-dia .card-body > .d-flex:first-child { flex-direction: row !important; flex-wrap: nowrap; }
#mi-dia-cerrar { width: 2.5rem !important; height: 2.5rem; flex: 0 0 auto; padding: 0; font-size: 1.25rem; line-height: 1; }</style>
<script>
// Al tocar un día se ve qué hay ese día y accesos directos con la fecha ya puesta.
(function () {
    var panel = document.getElementById('mi-dia');
    if (!panel) return;
    var hoy = @json($hoy);
    function abrir(td) {
        var f = td.getAttribute('data-fecha'), pasado = f < hoy, conTurno = td.getAttribute('data-turno') === '1';
        document.querySelectorAll('.mi-cal-elegido').forEach(function (x) { x.classList.remove('mi-cal-elegido'); });
        td.classList.add('mi-cal-elegido');
        document.getElementById('mi-dia-titulo').textContent = td.getAttribute('data-dia');
        document.getElementById('mi-dia-desc').textContent = td.getAttribute('data-desc');
        panel.querySelectorAll('[data-url]').forEach(function (a) {
            a.href = a.getAttribute('data-url').replace(/FECHA/g, f).replace('MES', f.slice(0, 7)).replace('DIA', String(Number(f.slice(8, 10))));
            // Las peticiones (cambio, AP, vacaciones, compensación) solo en días futuros en los que hay turno.
            a.hidden = (pasado || !conTurno) && a.getAttribute('data-futuro') === '1';
        });
        document.getElementById('mi-dia-pasado').hidden = !pasado;
        document.getElementById('mi-dia-sin-turno').hidden = pasado || conTurno;
        panel.hidden = false;
        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    document.querySelectorAll('.mi-cal-tocable').forEach(function (td) {
        td.addEventListener('click', function () { abrir(td); });
        td.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); abrir(td); } });
    });
    document.getElementById('mi-dia-cerrar').addEventListener('click', function () {
        panel.hidden = true;
        document.querySelectorAll('.mi-cal-elegido').forEach(function (x) { x.classList.remove('mi-cal-elegido'); });
    });
})();
</script>
@endpush
