{{-- Los 5 días de antes y los 5 de después del turno en el cuadrante de quien lo mira, para decidir si apuntarse. $semana: null si no lo ha pedido. --}}
@php $F = \App\Support\Fechas::class; @endphp
<div class="card mb-4 te-semana" id="mi-semana"><div class="card-body">
    <h2 class="te-semana-titulo">Mi semana en el cuadrante</h2>
    <p class="text-muted">Tus 5 días de antes y tus 5 de después. Este turno extra va marcado en azul: si no estás asignado, todavía no cuenta en tu cuadrante.</p>
    <ol class="te-semana-dias mini-cuadrante">
        @foreach ($semana as $d)
            @php $es = $d['fecha'] >= $item['fecha'] && $d['fecha'] <= $item['fechaFin']; @endphp
            <li @class(['te-semana-dia', 'te-semana-este' => $es]) @if ($es) aria-current="date" @endif>
                <time class="te-semana-fecha" datetime="{{ $d['fecha'] }}">{{ mb_substr($F::conDia($d['fecha']), 0, 3) }} {{ substr($F::corta($d['fecha']), 0, 5) }}</time>
                <span class="te-semana-codigo {{ $d['clase'] }}" @if ($d['estilo']) style="{{ $d['estilo'] }}" @endif aria-hidden="true">{{ $d['codigo'] }}</span>
                <span class="te-semana-texto">{{ $d['texto'] }}@foreach ($d['municipios'] as $m)<br>+ {{ $m }}@endforeach
                    @if ($es)<strong>Turno extra: {{ $item['horario'] }}</strong>@endif</span>
            </li>
        @endforeach
    </ol>
    <a href="{{ route('turnos-extra.show', $ref) }}" class="btn btn-secondary">Ocultar</a>
</div></div>
