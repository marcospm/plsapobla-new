{{--
    Qué pasa si se reparte sin esperar a los turnos que siguen abiertos. $aparte: RepartoExtraService::siSeRepartenAparte().
    En la ventana de cerrar el plazo; con $repartiendo, arriba en «Repartir».
--}}
@php
    $repartiendo ??= false;
    [$pierden, $bajan] = collect($aparte['agentes'])->partition('pierde');
    $cuantos = array_filter([
        $pierden->isEmpty() ? null : ($pierden->count() === 1 ? '1 se quedaría sin el turno que prefiere' : $pierden->count().' se quedarían sin el turno que prefieren'),
        $bajan->isEmpty() ? null : ($bajan->count() === 1 ? '1 podría ' : $bajan->count().' podrían ').($pierden->isNotEmpty() ? 'perderlo' : 'perder el turno que '.($bajan->count() === 1 ? 'prefiere' : 'prefieren')),
    ]);
@endphp
<div class="te-aparte" @if ($repartiendo) id="te-otros-en-plazo" @endif>
    <div class="te-aparte-quedan">
        <strong class="te-aparte-num">{{ $aparte['turnos'] }}</strong>
        <span><strong>{{ $aparte['turnos'] === 1 ? 'Queda 1 turno abierto' : "Quedan {$aparte['turnos']} turnos abiertos" }}</strong> hasta el {{ $aparte['hasta'] }}@if ($repartiendo) · <a href="{{ route('turnos-extra.index') }}#card-plazo">Ver turnos abiertos</a>@endif</span>
    </div>
    @if (! $aparte['agentes'])
        <p class="te-aparte-consejo te-aparte-bien"><strong>✓ De momento no afecta a nadie.</strong> Ningún apuntado ha dicho que prefiera uno de los que siguen abiertos.</p>
    @else
        <p class="te-aparte-consejo"><strong>Lo más justo es repartirlos a la vez.</strong> {{ $repartiendo ? 'Espera a que acaben los demás: así se respeta lo que prefiere cada agente. Lo que des ahora ya cuenta para el número que ha dicho cada uno.' : 'No cierres y, en «Cambiar plazo», pon a todos el mismo.' }}</p>
        <p class="te-aparte-titulo">Si repartes por separado, {{ count($aparte['agentes']) === 1 ? 'le afecta a 1 agente' : 'les afecta a '.count($aparte['agentes']).' agentes' }}:</p>
        <p>{{ implode(' y ', $cuantos) }}.</p>
        <details class="te-aparte-detalle">
            <summary>Ver cómo afecta a los agentes</summary>
            @foreach ([['falta', '✕', 'Se quedarían sin el turno que prefieren', $pierden], ['justo', '!', 'Podrían perder el turno que prefieren', $bajan]] as [$nivel, $icono, $titulo, $agentes])
                @if ($agentes->isNotEmpty())
                    <p class="te-aparte-grupo te-aparte-{{ $nivel }}"><span aria-hidden="true">{{ $icono }}</span> {{ $titulo }}</p>
                    <ul class="te-aparte-lista">
                        @foreach ($agentes as $a)
                            <li class="tg-cobertura-{{ $nivel }}">
                                <span class="te-aparte-cabeza"><strong>Nº {{ $a['num'] }}</strong> prefiere el <strong>{{ $a['prefiere'] }}</strong> <span class="badge badge-info">Su {{ $a['opcion'] }}.ª opción</span></span>
                                <small>{{ $a['motivo'] }}</small>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endforeach
        </details>
    @endif
</div>
