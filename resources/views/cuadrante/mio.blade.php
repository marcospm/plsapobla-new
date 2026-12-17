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
            <a href="{{ route('cuadrante', ['mes' => $vista['mes']]) }}" class="btn btn-primary" title="Ver el cuadrante de toda la plantilla">Ver cuadrante completo</a>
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
                        @php $conTurno = (bool) array_intersect($partes, ['dia', 'noche', 'extra']); @endphp
                        {{-- Todos los días se pulsan para ver quién trabaja; en un día sin turno no se ofrece pedir nada. --}}
                        <td class="{{ implode(' ', $clases) }} mi-cal-tocable{{ $conTurno ? '' : ' mi-cal-sin-turno' }}" @if ($estilo) style="{{ $estilo }}" @endif @if ($celda) title="{{ $celda['title'] }}" @endif
                            tabindex="0" role="button" data-turno="{{ $conTurno ? 1 : 0 }}" data-fecha="{{ $fecha }}" data-dia="{{ \App\Support\Fechas::conDia($fecha) }}" data-desc="{{ $celda['title'] ?? 'Sin servicio asignado' }}">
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
            <div class="mi-dia-trabajan" aria-live="polite">
                <h3 class="mi-dia-trabajan-titulo">Quién trabaja ese día</h3>
                <div id="mi-dia-trabajan-lista"></div>
            </div>
            <div class="d-flex gap-2" id="mi-dia-acciones" style="flex-wrap:wrap;margin-top:0.75rem">
                @foreach ($accionesDia as $a)
                    <a class="btn btn-sm {{ $a['futuro'] ? 'btn-primary' : 'btn-secondary' }}" data-url="{{ $a['url'] }}" data-futuro="{{ $a['futuro'] ? 1 : 0 }}" href="#">{{ $a['label'] }}</a>
                @endforeach
            </div>
            <p class="text-muted" id="mi-dia-pasado" style="margin:0.5rem 0 0" hidden>Es un día pasado: solo puedes consultarlo.</p>
            <p class="text-muted" id="mi-dia-sin-turno" style="margin:0.5rem 0 0" hidden>Ese día no tienes turno: no hay nada que pedir.</p>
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
.mi-dia-trabajan { margin-top: 0.85rem; padding-top: 0.75rem; border-top: 1px solid #e5e7eb; }
.mi-dia-trabajan-titulo { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.05em; color: #4b5563; margin: 0 0 0.5rem; }
.mi-dia-turno { display: grid; grid-template-columns: 7.5rem 1fr; gap: 0.5rem; align-items: start; padding: 0.4rem 0; }
.mi-dia-turno + .mi-dia-turno { border-top: 1px dashed #e5e7eb; }
.mi-dia-turno-label { display: inline-flex; align-items: center; gap: 0.4rem; font-weight: 600; font-size: 0.9rem; color: #111827; }
.mi-dia-turno-label::before { content: ""; width: 0.75rem; height: 0.75rem; border-radius: 3px; background: var(--mi-dia-color); border: 1px solid rgba(0, 0, 0, 0.15); flex: 0 0 auto; }
.mi-dia-turno-dia { --mi-dia-color: var(--cuad-manana-bg); }
.mi-dia-turno-noche { --mi-dia-color: var(--cuad-noche-bg); }
.mi-dia-turno-extra { --mi-dia-color: var(--cuad-extra-bg); }
.mi-dia-agentes { display: flex; flex-wrap: wrap; gap: 0.35rem; }
.mi-dia-agente { display: inline-block; min-width: 2.6rem; text-align: center; padding: 0.2rem 0.55rem; border-radius: 999px; font-size: 0.88rem; font-weight: 600; background: var(--mi-dia-color); border: 1px solid rgba(0, 0, 0, 0.12); color: #111827; }
.mi-dia-nadie { margin: 0; color: #6b7280; font-size: 0.9rem; }
@media (max-width: 480px) { .mi-dia-turno { grid-template-columns: 1fr; gap: 0.35rem; } }
#mi-dia-acciones a[hidden] { display: none !important; }
#mi-dia .card-body > .d-flex:first-child { flex-direction: row !important; flex-wrap: nowrap; }
#mi-dia-cerrar { width: 2.5rem !important; height: 2.5rem; flex: 0 0 auto; padding: 0; font-size: 1.25rem; line-height: 1; }</style>
<script>
// Al tocar un día se ve qué hay ese día y accesos directos con la fecha ya puesta.
(function () {
    var panel = document.getElementById('mi-dia');
    if (!panel) return;
    var hoy = @json($hoy);
    var trabajan = @json((object) $trabajanPorDia);
    var turnos = [['dia', 'Día'], ['noche', 'Tarde'], ['extra', 'Extra (horas)']];
    function pintarTrabajan(dia) {
        var lista = document.getElementById('mi-dia-trabajan-lista'), datos = trabajan[dia] || {}, hay = false;
        lista.textContent = '';
        turnos.forEach(function (t) {
            var nums = datos[t[0]] || [];
            if (!nums.length) return;
            hay = true;
            var fila = document.createElement('div');
            fila.className = 'mi-dia-turno mi-dia-turno-' + t[0];
            var label = document.createElement('span');
            label.className = 'mi-dia-turno-label';
            label.textContent = t[1] + ' · ' + nums.length;
            var agentes = document.createElement('div');
            agentes.className = 'mi-dia-agentes';
            nums.forEach(function (n) {
                var chip = document.createElement('span');
                chip.className = 'mi-dia-agente';
                chip.textContent = n;
                chip.title = 'Nº ' + n;
                agentes.appendChild(chip);
            });
            fila.appendChild(label);
            fila.appendChild(agentes);
            lista.appendChild(fila);
        });
        if (!hay) {
            var p = document.createElement('p');
            p.className = 'mi-dia-nadie';
            p.textContent = 'Ningún compañero tiene turno ese día en el cuadrante.';
            lista.appendChild(p);
        }
    }
    function abrir(td) {
        var f = td.getAttribute('data-fecha'), pasado = f < hoy, conTurno = td.getAttribute('data-turno') === '1';
        document.querySelectorAll('.mi-cal-elegido').forEach(function (x) { x.classList.remove('mi-cal-elegido'); });
        td.classList.add('mi-cal-elegido');
        document.getElementById('mi-dia-titulo').textContent = td.getAttribute('data-dia');
        document.getElementById('mi-dia-desc').textContent = td.getAttribute('data-desc');
        panel.querySelectorAll('[data-url]').forEach(function (a) {
            a.href = a.getAttribute('data-url').replace(/FECHA/g, f).replace('MES', f.slice(0, 7)).replace('DIA', String(Number(f.slice(8, 10))));
            // Las peticiones (cambio, AP, vacaciones, compensación) solo en días futuros con turno.
            a.hidden = (pasado || !conTurno) && a.getAttribute('data-futuro') === '1';
        });
        pintarTrabajan(Number(f.slice(8, 10)));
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
