{{-- Un turno publicado sin cubrir, con sus apuntados y lo que se puede hacer con su plazo. Parámetros: $t, $cerrado (plazo terminado). --}}
<div class="tg-turno tg-cobertura-{{ $t['cobertura']['nivel'] }}">
    @if ($t['valor'])
        <input type="checkbox" class="js-plazo" form="te-plazo" name="plazo_turnos[]" value="{{ $t['valor'] }}" data-mes="{{ $t['mes'] }}" data-grupo="{{ \App\Services\TurnoExtraService::diaDelPlazo($t['limite']) }}" data-inicio="{{ $t['inicio'] }}" @if (! $cerrado && $t['limite']) data-limite="{{ (new DateTimeImmutable($t['limite']))->setTimezone($F::tz())->format('Y-m-d\TH:i') }}" @endif data-texto="{{ $RE::cuando($t) }}{{ $t['municipio'] ? ' en '.$t['municipio'] : '' }}" aria-label="Seleccionar {{ $RE::cuando($t) }} {{ $RE::nombreTurno($t) }}" @checked(in_array($t['valor'], $plazoMarcados, true)) @if ($cerrado) hidden @endif>
    @endif
    <div class="tg-turno-datos">
        <strong>{{ ucfirst($RE::cuando($t)) }}</strong> @include('turnos-extra._turno', ['g' => $t])

        @include('turnos-extra._cobertura', ['c' => $t['cobertura']])
        <small>{{ $t['libres'] === null ? 'Plazas sin límite' : ($t['libres'] === 1 ? '1 plaza libre' : $t['libres'].' plazas libres') }} · {{ $t['limite'] ? ($cerrado ? 'El plazo terminó el ' : 'Se pueden apuntar hasta el ').$plazoTexto($t['limite']) : 'Sin plazo' }}</small>
        <details>
            <summary>{{ count($t['apuntados']) === 1 ? '1 apuntado' : count($t['apuntados']).' apuntados' }}@if ($t['sinContestar']) <span class="badge badge-warning">{{ count($t['sinContestar']) }} sin contestar</span>@endif</summary>
            <small>@forelse ($t['apuntados'] as $n)Nº {{ $n }}@if (in_array($n, $t['sinContestar'], true)) <span class="badge badge-warning">No ha dicho cuántos quiere</span>@endif{{ $loop->last ? '' : ', ' }}@empty Nadie todavía.@endforelse</small>
        </details>
    </div>
    <div class="tg-botones tg-botones-fila">
        @if ($apuntarOtros && ! $cerrado)<a class="btn btn-volver js-quien-puede" href="{{ route('turnos-extra.quienPuede', $t['ref']) }}" role="button" aria-expanded="false" @if (session('te_quien') === $t['ref']) data-abrir @endif>Quién puede hacerlo</a>@endif
        <a class="btn btn-volver" href="{{ route('turnos-extra.show', $t['ref']) }}">{{ $textoFicha }}</a>
        @if ($t['valor'])
            <button type="button" class="btn btn-volver js-plazo-uno" data-valor="{{ $t['valor'] }}">Cambiar plazo</button>
            @if ($puedeCerrar && ! $cerrado)<button type="button" class="btn btn-volver js-plazo-cerrar-uno" data-valor="{{ $t['valor'] }}">Cerrar ya</button>@endif
        @endif
    </div>
    @if ($apuntarOtros && ! $cerrado)<div class="te-quien" hidden aria-live="polite"></div>@endif
</div>
