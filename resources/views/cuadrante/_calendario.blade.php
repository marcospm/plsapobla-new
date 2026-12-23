{{--
    Calendario mensual (semanas de lunes a domingo) de un agente: el de «Mi cuadrante» y el del link compartido.
    $vista (vistaMensual), $fila (la del agente o null), $notasPorDia y $eventosPorDia (Google Calendar; opcionales) y
    $interactivo (los días se tocan).
--}}
@php
    $interactivo ??= false;
    $notasPorDia ??= [];
    $eventosPorDia ??= [];
    $tono = function (?array $celda) {
        if (!$celda) return null;
        $c = $celda['clase'];
        foreach (['compensacion', 'vacaciones', 'baja', 'permiso', 'extra', 'noche', 'libre'] as $t) {
            if (str_contains($c, $t)) return $t;
        }
        if (str_contains($c, 'celda-ap')) return 'ap';
        if (str_contains($c, 'dia') || str_contains($c, 'manana')) return 'dia';
        return null;
    };
    $colorVar = [
        'dia' => 'var(--cuad-manana-bg)', 'noche' => 'var(--cuad-noche-bg)', 'extra' => 'var(--cuad-extra-bg)',
        'libre' => 'var(--cuad-libre-bg)', 'vacaciones' => 'var(--cuad-vacaciones-bg)', 'ap' => 'var(--cuad-ap-bg)',
        'compensacion' => 'var(--cuad-compensacion-bg)', 'baja' => 'var(--cuad-baja-bg)', 'permiso' => 'var(--cuad-permiso-bg)',
    ];
    // Semanas L–D del mes.
    $primerDow = (int) date('N', strtotime($vista['mes'].'-01'));
    $celdas = array_merge(array_fill(0, $primerDow - 1, null), range(1, $vista['daysInMonth']));
    while (count($celdas) % 7) $celdas[] = null;
    $semanas = array_chunk($celdas, 7);
    $hoy = now(config('cuadrante.timezone'))->toDateString();
@endphp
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
                        $conTurno = (bool) array_intersect($partes, ['dia', 'noche', 'extra']);
                    @endphp
                    @if ($interactivo)
                        {{-- Todos los días se pulsan para ver quién trabaja; en un día sin turno no se ofrece pedir nada. --}}
                        <td class="{{ implode(' ', $clases) }} mi-cal-tocable{{ $conTurno ? '' : ' mi-cal-sin-turno' }}" @if ($estilo) style="{{ $estilo }}" @endif @if ($celda) title="{{ $celda['title'] }}" @endif
                            tabindex="0" role="button" data-turno="{{ $conTurno ? 1 : 0 }}" data-fecha="{{ $fecha }}" data-dia="{{ \App\Support\Fechas::conDia($fecha) }}" data-desc="{{ $celda['title'] ?? 'Sin servicio asignado' }}">
                    @else
                        <td class="{{ implode(' ', $clases) }}" @if ($estilo) style="{{ $estilo }}" @endif @if ($celda) title="{{ $celda['title'] }}" @endif>
                    @endif
                        <div class="cal-day-num">{{ $day }}</div>
                        @if (! empty($notasPorDia[$day]))
                            <span class="mi-cal-nota" title="Tienes {{ count($notasPorDia[$day]) }} nota(s) este día" aria-label="Tiene notas">✎</span>
                        @endif
                        @if (! empty($eventosPorDia[$day]))
                            <span class="mi-cal-google" title="{{ count($eventosPorDia[$day]) }} evento(s) de tus calendarios" aria-label="Tiene eventos de tus calendarios">C</span>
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
<p class="mi-cal-deslizar-ayuda no-print">Desliza el calendario a los lados para cambiar de mes.</p>
{{-- En el móvil: deslizar el calendario a la izquierda pasa al mes siguiente y a la derecha, al anterior (las flechas del selector de mes). --}}
<script>
(function () {
    var card = document.querySelector('.mi-cal-card');
    var flechas = document.querySelectorAll('.cuadrante-mes-flecha');
    if (!card || flechas.length < 2 || card.dataset.deslizar) return;
    card.dataset.deslizar = '1';
    var anterior = flechas[0].href, siguiente = flechas[flechas.length - 1].href;
    var x0 = 0, y0 = 0, t0 = 0, dx = 0, horizontal = null, activo = false, recienDeslizado = false;
    function mover(px, animar) {
        card.style.transition = animar ? 'transform 0.2s ease, opacity 0.2s ease' : 'none';
        card.style.transform = px ? 'translateX(' + px + 'px)' : '';
        card.style.opacity = px ? String(Math.max(0.4, 1 - Math.abs(px) / 400)) : '';
    }
    card.addEventListener('touchstart', function (e) {
        if (e.touches.length !== 1) { activo = false; return; }
        x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; t0 = Date.now(); dx = 0; horizontal = null; activo = true;
    }, { passive: true });
    card.addEventListener('touchmove', function (e) {
        if (!activo) return;
        dx = e.touches[0].clientX - x0;
        var dy = e.touches[0].clientY - y0;
        // Se decide al primer movimiento claro: en vertical se deja hacer scroll a la página.
        if (horizontal === null && (Math.abs(dx) > 10 || Math.abs(dy) > 10)) horizontal = Math.abs(dx) > Math.abs(dy) * 1.3;
        if (horizontal) { e.preventDefault(); mover(dx * 0.6, false); }
    }, { passive: false });
    function terminar() {
        if (!activo) return;
        activo = false;
        if (!horizontal) return;
        var rapido = Math.abs(dx) > 40 && Date.now() - t0 < 350;
        // En el primer y el último mes la flecha está desactivada y no tiene dirección: el calendario vuelve a su sitio.
        var destino = dx < 0 ? siguiente : anterior;
        if (destino && (Math.abs(dx) > Math.min(110, card.offsetWidth * 0.25) || rapido)) {
            recienDeslizado = true;
            mover(dx < 0 ? -card.offsetWidth : card.offsetWidth, true);
            window.location.href = destino;
        } else {
            mover(0, true);
        }
    }
    card.addEventListener('touchend', terminar);
    card.addEventListener('touchcancel', function () { activo = false; mover(0, true); });
    // Tras deslizar no se abre el día que había debajo del dedo.
    card.addEventListener('click', function (e) { if (recienDeslizado) { e.stopPropagation(); e.preventDefault(); } }, true);
    window.addEventListener('pageshow', function () { recienDeslizado = false; mover(0, false); });
})();
</script>
