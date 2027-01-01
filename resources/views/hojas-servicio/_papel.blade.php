{{--
    El parte en papel, dos páginas A4: anverso (personal, órdenes y actuaciones 1 a 5) y reverso (6 a 14).
    $parte: ver HojaServicioService::parteDeHoja() y partesEnBlanco(). Los estilos, en _papel-css.
--}}
@php
    $dow = \App\Support\Fechas::diaSemana($parte['fecha']);
    $filas = max(3, (int) ceil(count($parte['agentes']) / 2));
    $dias = [[['DILLUNS', 1], ['DIVENDRES', 5]], [['DIMARTS', 2], ['DISSABTE', 6]], [['DIMECRES', 3], ['DIUMENGE', 0]], [['DIJOUS', 4], ['', null]]];
    $torn = $parte['turno'] === 'dia' ? '06H - 18H' : '18H - 06H';
@endphp
<div class="parte">
    <section class="parte-pagina">
        <header class="parte-cabecera">
            <img src="{{ asset('images/logo-policia-sa-pobla-md.png') }}" alt="" class="parte-escudo">
            <div>
                <h2>ORDRE DE SERVEI POLICIA LOCAL DE SA POBLA</h2>
                <div class="parte-datos">
                    <table class="parte-data"><tr><th>DATA</th></tr><tr><td>{{ \App\Support\Fechas::corta($parte['fecha']) }}</td></tr></table>
                    <table class="parte-dias">
                        @foreach ($dias as $par)<tr>@foreach ($par as [$nombre, $n])<th>{{ $nombre }}</th><td>{{ $n === $dow ? 'X' : '' }}</td>@endforeach</tr>@endforeach
                    </table>
                    <table class="parte-torn">
                        @foreach (['dia' => '06H - 18H', 'noche' => '18H - 06H'] as $k => $horas)<tr><th>{{ $horas }}</th><td>{{ $parte['turno'] === $k ? 'X' : '' }}</td></tr>@endforeach
                    </table>
                </div>
            </div>
        </header>

        <table class="parte-firmas">
            <tr><th class="parte-cp">C.P</th><th>SIGNATURA</th><th class="parte-cp">C.P</th><th>SIGNATURA</th></tr>
            @for ($i = 0; $i < $filas; $i++)
                <tr>
                    @foreach ([$i, $i + $filas] as $j)
                        <td @class(['parte-cp', 'parte-gris' => isset($parte['agentes'][$j])])>{{ $parte['agentes'][$j]['num'] ?? '' }}</td><td>{{ $parte['agentes'][$j]['firma'] ?? '' }}</td>
                    @endforeach
                </tr>
            @endfor
        </table>

        <table class="parte-ordres"><colgroup><col style="width:22mm"><col style="width:21mm"><col style="width:21mm"><col></colgroup>
            <tr><th colspan="4" class="parte-titulo">ORDRES DE SERVEI</th></tr>
            <tr class="parte-gris"><th class="parte-n"></th><th class="parte-h">Hora Inici</th><th class="parte-h">Hora Final</th><th>Servei</th></tr>
            @for ($i = 0; $i < max(4, count($parte['ordres'])); $i++)
                @php $o = $parte['ordres'][$i] ?? []; @endphp
                <tr><td class="parte-n">{{ $i + 1 }}</td><td class="parte-h">{{ $o['inici'] ?? '' }}</td><td class="parte-h">{{ $o['final'] ?? '' }}</td><td class="parte-texto">{{ $o['servei'] ?? '' }}</td></tr>
            @endfor
        </table>

        <div class="parte-titulo parte-titulo-suelto">ACTUACIONS</div>
        @foreach (range(1, 5) as $n)@include('hojas-servicio._papel-actuacio', ['n' => $n, 'a' => $parte['actuacions'][$n] ?? []])@endforeach
    </section>

    <section class="parte-pagina">
        <p class="parte-pie-dato">{{ \App\Support\Fechas::corta($parte['fecha']) }} · {{ $torn }}</p>
        @foreach (range(6, \App\Services\HojaServicioService::ACTUACIONES) as $n)@include('hojas-servicio._papel-actuacio', ['n' => $n, 'a' => $parte['actuacions'][$n] ?? []])@endforeach
        @if (($parte['notas'] ?? '') !== '')<div class="parte-notas"><strong>OBSERVACIONS</strong><br>{{ $parte['notas'] }}</div>@endif
    </section>
</div>
