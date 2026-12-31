{{-- Aviso a quien gestiona: apuntados a más de un turno del mismo plazo que no han dicho con cuántos se conforman. $faltan: sus números de agente; $porPlazo (opcional): los de cada plazo, si hay varios abiertos; $cerrado: su plazo ya ha terminado. --}}
@if ($faltan)
    <x-aviso tipo="aviso" titulo="{{ count($faltan) === 1 ? '1 agente no ha dicho cuántos turnos quiere' : count($faltan).' agentes no han dicho cuántos turnos quieren' }}" class="te-sin-contestar">
        @if ($porPlazo ?? [])
            <ul>
                @foreach ($porPlazo as $cual => $suyos)
                    <li>{{ $cual }}: <strong>{{ collect($suyos)->map(fn ($n) => "Nº {$n}")->implode(', ') }}</strong></li>
                @endforeach
            </ul>
        @endif
        <p class="mb-0">@unless ($porPlazo ?? [])<strong>{{ collect($faltan)->map(fn ($n) => "Nº {$n}")->implode(', ') }}.</strong> @endunless @if ($cerrado ?? false){{ count($faltan) === 1 ? 'El plazo ya ha terminado: se cuenta que los quiere todos.' : 'El plazo ya ha terminado: se cuenta que los quieren todos.' }}@else{{ count($faltan) === 1 ? 'Está apuntado a más de uno: avísale para que conteste antes de que acabe el plazo. Si no, se cuenta que los quiere todos.' : 'Están apuntados a más de uno: avísales para que contesten antes de que acabe el plazo. Si no, se cuenta que los quieren todos.' }}@endif</p>
    </x-aviso>
@endif
