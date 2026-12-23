{{-- Un cambio de turno en corto: cada agente en su bloque, con lo que cede y lo que recibe en líneas aparte. $lados: CambioTurnoService::lados(). --}}
<span class="cambio-corto">
    @foreach ($lados as $lado)
        <span class="cambio-corto-agente">
            <strong>Nº {{ $lado['num'] }}</strong>
            @foreach (['cede' => 'Cede', 'recibe' => 'Recibe'] as $clave => $titulo)
                <span class="cambio-corto-lado"><span class="cambio-corto-que">{{ $titulo }}</span> <span>{{ ucfirst(\App\Support\Fechas::conDia($lado[$clave]['fecha'])) }}</span>
                    <span class="turno-badge turno-{{ \App\Support\CuadranteMensual::normalizar($lado[$clave]['turno']) }}">{{ $lado[$clave]['turno'] === 'libre' ? 'Libre' : \Illuminate\Support\Str::before(\App\Support\CuadranteMensual::labelTurno($lado[$clave]['turno']), ' (') }}</span></span>
            @endforeach
        </span>
    @endforeach
</span>
