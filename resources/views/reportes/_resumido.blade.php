{{-- Turnos extra en una línea por agente, sin los días: $resumen (ReporteService::resumen), $anio y $delAnio (Prioridad::stats de ese año). --}}
<div class="rep-scroll"><table class="rep-tabla">
    <thead><tr><th style="width:28%">Agente</th><th class="num">Turnos</th><th class="num">Sa Pobla</th><th class="num">Otro mun.</th><th class="num">Hechas</th><th class="num">Por hacer</th><th class="num">Total periodo</th><th class="num">Total {{ $anio }}</th></tr></thead>
    <tbody>
    @foreach ($resumen['agentes'] as $a)
        <tr>
            <td>{{ $a['label'] }}</td>
            <td class="num">{{ $a['total'] }}</td>
            <td class="num">{{ $P::formatoHoras($a['horas'] - $a['mun']) }}</td>
            <td class="num">{{ $P::formatoHoras($a['mun']) }}</td>
            <td class="num">{{ $P::formatoHoras($a['hechas']) }}</td>
            <td class="num">{{ $P::formatoHoras($a['horas'] - $a['hechas']) }}</td>
            <td class="num"><b>{{ $P::formatoHoras($a['horas']) }} h</b></td>
            <td class="num"><b>{{ $P::formatoHoras($delAnio[$a['pid']]['total'] ?? 0) }} h</b></td>
        </tr>
    @endforeach
    <tr class="tot">
        <td><b>Total general</b></td>
        <td class="num"><b>{{ $resumen['asignaciones'] }}</b></td>
        <td class="num"><b>{{ $P::formatoHoras($resumen['totalHoras'] - $resumen['mun']) }}</b></td>
        <td class="num"><b>{{ $P::formatoHoras($resumen['mun']) }}</b></td>
        <td class="num"><b>{{ $P::formatoHoras($resumen['hechas']) }}</b></td>
        <td class="num"><b>{{ $P::formatoHoras($resumen['totalHoras'] - $resumen['hechas']) }}</b></td>
        <td class="num"><b>{{ $P::formatoHoras($resumen['totalHoras']) }} h</b></td>
        <td></td>
    </tr>
    </tbody>
</table></div>
<p style="font-size:11px;color:#444;margin:6px 0 0">Total {{ $anio }}: todas las horas que cuentan para la prioridad de horas extra ese año, hechas y por hacer (también las prolongaciones que cuentan y los turnos específicos).</p>