{{--
    Pasos de una solicitud. Cada paso: ['texto' => '…', 'estado' => 'hecho'|'actual'|'pendiente'|'cancelado'|'error', 'nota' => '…'].
    Uso: <x-pasos :pasos="$pasos" />
--}}
@props(['pasos' => []])
<ol {{ $attributes->merge(['class' => 'pasos']) }}>
    @foreach ($pasos as $i => $p)
        @php $estado = $p['estado'] ?? 'pendiente'; @endphp
        <li class="paso-{{ $estado }}">
            <span class="paso-marca" aria-hidden="true">@switch($estado)
                @case('hecho')<x-icono nombre="check" class="icono-sm" />@break
                @case('error')<x-icono nombre="cruz" class="icono-sm" />@break
                @case('cancelado')–@break
                @default{{ $i + 1 }}
            @endswitch</span>
            <span><span class="paso-texto">{{ $p['texto'] }}</span>
                @if ($estado === 'actual') <em class="text-muted">(en curso)</em>@endif
                @if (! empty($p['nota']))<span class="text-muted"> · {{ $p['nota'] }}</span>@endif
                <span class="sr-only">({{ ['hecho' => 'hecho', 'actual' => 'en curso', 'cancelado' => 'no se llegó a dar', 'error' => 'rechazado o deshecho', 'pendiente' => 'pendiente'][$estado] ?? '' }})</span>
            </span>
        </li>
    @endforeach
</ol>
