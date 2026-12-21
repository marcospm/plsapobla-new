{{--
    Calendario mensual (semanas de lunes a domingo) de un agente: el de «Mi cuadrante» y el del link compartido.
    $vista (vistaMensual), $fila (la del agente o null), $notasPorDia (opcional) y $interactivo (los días se tocan).
--}}
@php
    $interactivo ??= false;
    $notasPorDia ??= [];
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
