@extends('layouts.app')

@section('title', 'Repartir turnos extra · Policía Local de Sa Pobla')

@php
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $fmt = fn ($h) => \App\Support\Prioridad::formatoHoras($h);
    $etiqueta = fn ($g) => $F::conDia($g['fecha']).' · '.$CM::labelTurno($g['turno']);
    $turnoClase = fn ($t) => 'turno-'.($CM::normalizar($t) ?: 'extra');
@endphp

@section('content')
<div class="container">
<div class="turnos-extra-page tg-reparto">
    <x-cabecera titulo="Repartir turnos extra" ayuda="Los agentes salen por orden. Asigna un turno al primero y la lista se reordena sola. Pulsa en otro agente para ver sus turnos." :volver="route('turnos-extra.index').'#te-inicio'">
        <x-slot:mas>Le toca siempre a quien va primero en el orden de prioridad: menos horas; si empatan, más antigüedad; después, número de agente más bajo; y después, quien no está en prácticas. Cada turno que asignas le suma horas y la lista se vuelve a ordenar, así que a un mismo agente le pueden tocar dos seguidos si sigue teniendo menos horas. El número es su orden de preferencia; si falta alguno, ese turno sigue en plazo o ya está asignado. Se resalta su preferido, pero puedes darle cualquiera de los suyos que siga libre y pueda hacer. Al asignar, el agente suma las horas y el turno desaparece de las listas de los demás cuando tiene todas sus plazas cubiertas. Si hace falta, con «Asignar fuera de orden» puedes dar un turno a otro apuntado aunque no le toque, indicando el motivo: queda registrado en el turno y en la auditoría. Se reparten juntos todos los turnos con el plazo terminado, sean del mes que sean; solo se separan por años, porque las horas empiezan de cero cada 1 de enero. Si un agente ha dicho con cuántos turnos se conforma, al tenerlos deja de tocarle y pasa a «Ya tienen los turnos que querían».</x-slot:mas>
    </x-cabecera>

    @if (! $anios && ! $municipios)
        <div class="tg-caja">No hay ningún turno para repartir.</div>
    @endif

    @if ($anios)
        @if (count($anios) > 1)
            <div class="tg-botones mb-4" role="group" aria-label="Año">
                @foreach ($anios as $a => $m)
                    <a href="{{ route('turnos-extra.reparto', ['anio' => $a]) }}" class="btn {{ $a === $anio ? 'btn-primary' : 'btn-volver' }}" @if ($a === $anio) aria-current="page" @endif>Turnos de {{ $a }} ({{ $m['repartibles'] }})</a>
                @endforeach
            </div>
        @endif
        @if ($estado['enPlazo']->isNotEmpty() && $estado['repartibles']->isNotEmpty())
            @php $nPlazo = $estado['enPlazo']->count(); $ultimo = (new DateTimeImmutable($estado['enPlazo']->max('limite')))->setTimezone($F::tz()); @endphp
            <p class="alert alert-warning" id="te-otros-en-plazo"><strong>{{ $nPlazo === 1 ? 'Queda 1 turno abierto' : "Quedan {$nPlazo} turnos abiertos" }} hasta el {{ $ultimo->format('d/m \a \l\a\s H:i') }}.</strong> Si repartes ahora, los que toquen ya cuentan para el número que ha dicho cada agente. Puedes repartir ya o esperar y repartirlos todos juntos. <a href="{{ route('turnos-extra.index') }}#card-plazo">Ver turnos abiertos</a></p>
        @endif

        @php
            $sig = $estado['siguiente'];
            // Quién puede hacer cada turno: los que no puede hacer nadie hay que volver a abrirlos.
            $clave = fn ($g) => $g['fecha'].'|'.$g['turno'];
            // Quien ya tiene los que quería no cuenta: esos turnos solo se le pueden dar fuera de orden.
            [$completos, $enReparto] = collect($estado['agentes'])->partition(fn ($a) => $a['completo']);
            $puedenDe = fn ($agentes) => $agentes->flatMap(fn ($a) => collect($a['opciones'])->where('estado', '!=', 'salta')->map(fn ($o) => $clave($o['g'])))->countBy();
            $pueden = $puedenDe($enReparto);
            $puedenCompletos = $puedenDe($completos);
        @endphp

        @if ($estado['agentes'])
            @include('turnos-extra._sin-contestar', ['faltan' => collect($estado['agentes'])->where('sinContestar', true)->map(fn ($a) => $a['policia']->numero_interno)->sort(SORT_NATURAL)->values()->all()])
            <h2 class="turnos-extra-h2">Agentes, por orden</h2>
            @if ($sig)
                <p class="te-proponer"><a class="btn btn-volver" id="te-proponer" href="{{ route('turnos-extra.propuesta', ['anio' => $anio]) }}">Proponer reparto</a> <span class="text-muted">Te propone un agente para cada turno que hay por cubrir. Es solo una propuesta: no asigna nada ni avisa a nadie, y puedes cambiar lo que quieras antes de confirmar.</span></p>
                <p>Siguiente asignación: le toca a <strong>Nº {{ $sig['policia']->numero_interno }}</strong>. Pulsa «Asignar» en uno de sus turnos.</p>
            @else
                <p class="alert alert-info">Reparto terminado: ninguno de los apuntados puede hacer los turnos que quedan{{ $completos->isNotEmpty() ? ' o ya tienen los que querían' : '' }}.</p>
            @endif
            @php [$conTurnos, $sinTurnos] = $enReparto->partition(fn ($a) => $a['primera']); @endphp
            <div class="tg-agentes">
                @foreach ($conTurnos->values() as $n => $a)
                    @include('turnos-extra._reparto-agente', ['puesto' => $n + 1, 'delante' => $n ? $conTurnos->values()[$n - 1]['policia'] : null, 'detras' => $conTurnos->values()[$n + 1]['policia'] ?? null])
                @endforeach
            </div>
            @if ($completos->isNotEmpty())
                <details class="te-fuera-orden" id="te-completos" @if ($errors->has('reparto') && $completos->contains(fn ($a) => $a['policia']->id == old('policia_id'))) open @endif>
                    <summary>Ya tienen los turnos que querían ({{ $completos->count() }})</summary>
                    <div class="tg-agentes">
                        @foreach ($completos as $a)
                            @include('turnos-extra._reparto-agente', ['puesto' => null])
                        @endforeach
                    </div>
                </details>
            @endif
            @if ($sinTurnos->isNotEmpty())
                <details class="te-fuera-orden">
                    <summary>{{ $sinTurnos->count() === 1 ? '1 agente apuntado que ya no puede' : $sinTurnos->count().' agentes apuntados que ya no pueden' }} hacer ninguno de los que quedan</summary>
                    <div class="tg-agentes">
                        @foreach ($sinTurnos as $a)
                            @include('turnos-extra._reparto-agente', ['puesto' => null])
                        @endforeach
                    </div>
                </details>
            @endif
        @endif

        @if ($estado['repartibles']->isNotEmpty())
            @php
                [$sinNadie, $conAlguien] = $estado['repartibles']->partition(fn ($g) => ! ($pueden[$clave($g)] ?? 0));
                [$soloCompletos, $sinNadie] = $sinNadie->partition(fn ($g) => $puedenCompletos[$clave($g)] ?? 0);
            @endphp
            @if ($soloCompletos->isNotEmpty())
                <h2 class="turnos-extra-h2">Turnos que solo pueden hacer agentes que ya tienen los que querían</h2>
                <p>No se asignan solos. Vuelve a abrirlos con un plazo nuevo o, si hace falta, dáselos a uno de ellos con «Asignar fuera de orden».</p>
                @foreach ($soloCompletos as $g)
                    <div class="tg-turno">
                        <div class="tg-turno-datos"><strong>{{ ucfirst($F::conDia($g['fecha'])) }}</strong> <span class="turno-badge {{ $turnoClase($g['turno']) }}">{{ $CM::labelTurno($g['turno']) }}</span></div>
                        <a class="btn btn-volver" href="{{ route('turnos-extra.show', 'local-'.$g['rep']) }}">Ver ficha</a>
                    </div>
                @endforeach
            @endif
            @if ($sinNadie->isNotEmpty())
                <h2 class="turnos-extra-h2">Turnos que nadie puede hacer</h2>
                <p>Vuelve a abrirlos desde su ficha con un plazo nuevo.</p>
                @foreach ($sinNadie as $g)
                    <div class="tg-turno">
                        <div class="tg-turno-datos"><strong>{{ ucfirst($F::conDia($g['fecha'])) }}</strong> <span class="turno-badge {{ $turnoClase($g['turno']) }}">{{ $CM::labelTurno($g['turno']) }}</span></div>
                        <a class="btn btn-volver" href="{{ route('turnos-extra.show', 'local-'.$g['rep']) }}">Volver a abrir</a>
                    </div>
                @endforeach
            @endif
            @if ($conAlguien->isNotEmpty())
                <details class="tg-caja" style="margin-top:1rem">
                    <summary>Ver los turnos que quedan por asignar ({{ $conAlguien->count() }})</summary>
                    @foreach ($conAlguien as $g)
                        @php $n = $pueden[$clave($g)]; @endphp
                        <div class="tg-turno">
                            <div class="tg-turno-datos">
                                <strong>{{ ucfirst($F::conDia($g['fecha'])) }}</strong> <span class="turno-badge {{ $turnoClase($g['turno']) }}">{{ $CM::labelTurno($g['turno']) }}</span>
                                <small>{{ $g['sinLimite'] ? 'Plazas sin límite' : ($g['pendientes']->count() === 1 ? '1 plaza libre' : $g['pendientes']->count().' plazas libres') }} · {{ $n === 1 ? '1 agente puede hacerlo' : "{$n} agentes pueden hacerlo" }}</small>
                            </div>
                            <a class="btn btn-volver" href="{{ route('turnos-extra.show', 'local-'.$g['rep']) }}">Ver ficha</a>
                        </div>
                    @endforeach
                </details>
            @endif
        @else
            <div class="tg-caja">Todavía no hay ningún turno listo para repartir.</div>
        @endif

        @if ($estado['enPlazo']->isNotEmpty() && $estado['repartibles']->isEmpty())
            <p class="text-muted">{{ $estado['enPlazo']->count() === 1 ? '1 turno sigue' : $estado['enPlazo']->count().' turnos siguen' }} en plazo para apuntarse. <a href="{{ route('turnos-extra.index') }}#card-plazo">Ver turnos abiertos</a></p>
        @endif
    @endif

    @if ($municipios)
        <h2 class="turnos-extra-h2">Turnos de otros municipios</h2>
        @foreach ($municipios as $m)
            <div class="tg-turno">
                <div class="tg-turno-datos">
                    <strong>{{ $m['item']['municipio'] }} · {{ $F::conDia($m['item']['fecha']) }} · {{ $m['item']['horario'] }}</strong>
                    <small>@if ($m['toca'])Le toca a Nº {{ $m['toca']->numero_interno }}. Se asigna en su ficha.@else Ningún apuntado puede hacerlo.@endif</small>
                </div>
                <a class="btn btn-volver" href="{{ route('turnos-extra.show', $m['item']['ref']) }}">{{ $m['toca'] ? 'Ver y asignar' : 'Ver ficha' }}</a>
            </div>
        @endforeach
    @endif
</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // El botón asigna el turno; data-confirmar pide confirmación (avisa al agente) antes de llegar aquí.
    document.querySelectorAll('form.js-reparto-asignar').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (e.defaultPrevented) { return; }
            var b = f.querySelector('button');
            b.disabled = true;
            b.textContent = 'Asignando…';
        });
    });
})();
</script>
@endpush
