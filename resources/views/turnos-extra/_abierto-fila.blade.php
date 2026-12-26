{{-- Un turno publicado sin cubrir, con sus apuntados y lo que se puede hacer con su plazo. Parámetros: $t, $cerrado (plazo terminado). --}}
<div class="tg-turno tg-cobertura-{{ $t['cobertura']['nivel'] }}">
    @if ($t['valor'])
        <input type="checkbox" class="js-plazo" form="te-plazo" name="plazo_turnos[]" value="{{ $t['valor'] }}" data-mes="{{ $t['mes'] }}" data-grupo="{{ \App\Services\TurnoExtraService::diaDelPlazo($t['limite']) }}" data-inicio="{{ $t['inicio'] }}" @if (! $cerrado && $t['limite']) data-limite="{{ (new DateTimeImmutable($t['limite']))->setTimezone($F::tz())->format('Y-m-d\TH:i') }}" @endif data-texto="{{ $F::conDia($t['fecha']) }}" aria-label="Seleccionar {{ $F::conDia($t['fecha']) }} {{ $CM::labelTurno($t['turno']) }}" @checked(in_array($t['valor'], $plazoMarcados, true)) @if ($cerrado) hidden @endif>
    @endif
    <div class="tg-turno-datos">
        <strong>{{ ucfirst($F::conDia($t['fecha'])) }}</strong> <span class="turno-badge turno-{{ $CM::normalizar($t['turno']) }}">{{ $CM::labelTurno($t['turno']) }}</span>
        @include('turnos-extra._cobertura', ['c' => $t['cobertura']])
        <small>{{ $t['libres'] === null ? 'Plazas sin límite' : ($t['libres'] === 1 ? '1 plaza libre' : $t['libres'].' plazas libres') }} · {{ $t['limite'] ? ($cerrado ? 'El plazo terminó el ' : 'Se pueden apuntar hasta el ').$plazoTexto($t['limite']) : 'Sin plazo' }}</small>
        <details>
            <summary>{{ count($t['apuntados']) === 1 ? '1 apuntado' : count($t['apuntados']).' apuntados' }}@if ($t['sinContestar']) <span class="badge badge-warning">{{ count($t['sinContestar']) }} sin contestar</span>@endif</summary>
            <small>@forelse ($t['apuntados'] as $n)Nº {{ $n }}@if (in_array($n, $t['sinContestar'], true)) <span class="badge badge-warning">No ha dicho cuántos quiere</span>@endif{{ $loop->last ? '' : ', ' }}@empty Nadie todavía.@endforelse</small>
        </details>
    </div>
    <div class="tg-botones">
        @if ($t['valor'])
            <button type="button" class="btn btn-volver js-plazo-uno" data-valor="{{ $t['valor'] }}">Cambiar plazo</button>
            @if ($puedeCerrar && ! $cerrado)<button type="button" class="btn btn-volver js-plazo-cerrar-uno" data-valor="{{ $t['valor'] }}">Cerrar ya</button>@endif
        @endif
        @if ($apuntarOtros && ! $cerrado)<a class="btn btn-volver" href="{{ route('turnos-extra.show', $t['ref']) }}#apuntar-agente">Apuntar agente</a>@endif
        <a class="btn btn-volver" href="{{ route('turnos-extra.show', $t['ref']) }}">Ver ficha</a>
    </div>
</div>
