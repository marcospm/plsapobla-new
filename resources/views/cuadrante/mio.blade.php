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
                            @if (! empty($notasPorDia[$day]))
                                <span class="mi-cal-nota" title="Tienes {{ count($notasPorDia[$day]) }} nota(s) este día" aria-label="Tiene notas">✎</span>
                            @endif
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

            <div class="mi-dia-notas" id="mi-dia-notas">
                <h3 class="mi-dia-trabajan-titulo">Mis notas de este día</h3>
                <p class="form-help" style="margin-top:0">Solo las ves tú. Los días con notas llevan la marca ✎ en el calendario.</p>
                <ul class="mi-dia-notas-lista" id="mi-dia-notas-lista"></ul>
                <form method="POST" action="{{ route('notas-dia.store') }}" id="mi-dia-nota-form">
                    @csrf
                    <input type="hidden" name="fecha" id="mi-dia-nota-fecha" value="{{ old('fecha') }}">
                    <label class="form-label" for="mi-dia-nota-texto">Añadir nota</label>
                    <textarea class="form-control" name="texto" id="mi-dia-nota-texto" rows="2" maxlength="500" required placeholder="Ej.: cambiar el turno con el 105, llevar el uniforme de gala…">{{ old('texto') }}</textarea>
                    <button class="btn btn-sm btn-primary" type="submit" style="margin-top:0.5rem">Guardar nota</button>
                </form>
            </div>
        </div>
    </div>

    {{-- Una nota de la lista del día (la rellena el JS): editar y borrar. --}}
    <template id="mi-dia-nota-plantilla">
        <li class="mi-dia-nota">
            <p class="mi-dia-nota-texto"></p>
            <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-start">
                <details class="mi-dia-nota-editar">
                    <summary class="btn btn-sm btn-secondary">Editar</summary>
                    <form method="POST" data-accion="{{ route('notas-dia.update', 987654321) }}">
                        @csrf
                        <textarea class="form-control" name="texto" rows="2" maxlength="500" required aria-label="Texto de la nota"></textarea>
                        <button class="btn btn-sm btn-primary" type="submit" style="margin-top:0.4rem">Guardar</button>
                    </form>
                </details>
                <form method="POST" data-accion="{{ route('notas-dia.destroy', 987654321) }}" data-confirmar="¿Borrar esta nota?" data-confirmar-boton="Borrar" data-confirmar-peligro>
                    @csrf
                    <button class="btn btn-sm btn-outline-danger" type="submit">Borrar</button>
                </form>
            </div>
        </li>
    </template>

    @if (!$fila)
        <p class="text-muted text-center">No tienes días asignados en este mes.</p>
    @endif

    @include('partials.leyenda')
</div>
</div>
@endsection

@include('cuadrante._pdf')

@push('scripts')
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
    var notas = @json((object) $notasPorDia);
    var plantillaNota = document.getElementById('mi-dia-nota-plantilla');
    function pintarNotas(fecha) {
        var lista = document.getElementById('mi-dia-notas-lista'), delDia = notas[Number(fecha.slice(8, 10))] || [];
        lista.textContent = '';
        delDia.forEach(function (n) {
            var li = plantillaNota.content.firstElementChild.cloneNode(true);
            li.querySelector('.mi-dia-nota-texto').textContent = n.texto;
            li.querySelector('textarea').value = n.texto;
            li.querySelectorAll('form[data-accion]').forEach(function (f) { f.action = f.getAttribute('data-accion').replace('987654321', String(n.id)); });
            lista.appendChild(li);
        });
        lista.hidden = !delDia.length;
        // Al cambiar de día se vacía lo que estuviera a medio escribir para otro.
        var campoFecha = document.getElementById('mi-dia-nota-fecha');
        if (campoFecha.value !== fecha) {
            document.getElementById('mi-dia-nota-texto').value = '';
        }
        campoFecha.value = fecha;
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
        pintarNotas(f);
        document.getElementById('mi-dia-pasado').hidden = !pasado;
        document.getElementById('mi-dia-sin-turno').hidden = pasado || conTurno;
        panel.hidden = false;
        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    document.querySelectorAll('.mi-cal-tocable').forEach(function (td) {
        td.addEventListener('click', function () { abrir(td); });
        td.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); abrir(td); } });
    });
    // Tras guardar o borrar una nota se vuelve con ese día abierto (?dia=…), o el que tenía errores.
    var diaAbierto = @json($diaAbierto ?? old('fecha'));
    if (diaAbierto) {
        var tdAbierto = document.querySelector('.mi-cal-tocable[data-fecha="' + diaAbierto + '"]');
        if (tdAbierto) { abrir(tdAbierto); }
    }
    document.getElementById('mi-dia-cerrar').addEventListener('click', function () {
        panel.hidden = true;
        document.querySelectorAll('.mi-cal-elegido').forEach(function (x) { x.classList.remove('mi-cal-elegido'); });
    });
})();
</script>
@endpush
