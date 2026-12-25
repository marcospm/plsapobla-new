{{--
    Un cambio de turno en una sola fila: lo que cede cada agente, que es lo que recibe el otro. En el móvil, los dos lados
    van uno junto al otro y la fecha sale sin el año. $lados: CambioTurnoService::lados().
--}}
<span class="cambio-corto">
    @foreach ($lados as $lado)
        @unless ($loop->first)<span class="cambio-corto-flecha" role="img" aria-label="a cambio de">⇄</span>@endunless
        @php($fecha = ucfirst(\App\Support\Fechas::conDia($lado['cede']['fecha'])))
        <span class="cambio-corto-agente">
            <span><strong>Nº {{ $lado['num'] }}</strong> cede</span>
            <span class="cambio-corto-turno"><span title="{{ $fecha }}">{{ mb_substr($fecha, 0, 3) }} {{ date('d/m', strtotime($lado['cede']['fecha'])) }}<span class="cambio-corto-anio">/{{ substr($lado['cede']['fecha'], 0, 4) }}</span></span>
                <span class="turno-badge turno-{{ \App\Support\CuadranteMensual::normalizar($lado['cede']['turno']) }}">{{ $lado['cede']['turno'] === 'libre' ? 'Libre' : \Illuminate\Support\Str::before(\App\Support\CuadranteMensual::labelTurno($lado['cede']['turno']), ' (') }}</span></span>
        </span>
    @endforeach
</span>
