{{-- Aviso a quien gestiona: apuntados a más de un turno que no han dicho con cuántos se conforman. $faltan: sus números de agente. --}}
@if ($faltan)
    <x-aviso tipo="aviso" titulo="{{ count($faltan) === 1 ? '1 agente no ha dicho cuántos turnos quiere' : count($faltan).' agentes no han dicho cuántos turnos quieren' }}" class="te-sin-contestar">
        <p class="mb-0"><strong>{{ collect($faltan)->map(fn ($n) => "Nº {$n}")->implode(', ') }}.</strong> {{ count($faltan) === 1 ? 'Está apuntado a más de uno: avísale para que conteste. Mientras no lo haga, se cuenta que los quiere todos.' : 'Están apuntados a más de uno: avísales para que contesten. Mientras no lo hagan, se cuenta que los quieren todos.' }}</p>
    </x-aviso>
@endif
