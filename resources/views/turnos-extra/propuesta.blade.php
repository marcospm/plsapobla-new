@extends('layouts.app')

@section('title', 'Propuesta de reparto · Policía Local de Sa Pobla')

@php
    $RE = \App\Services\RepartoExtraService::class;
    $fmt = fn ($h) => \App\Support\Prioridad::formatoHoras($h);
    $num = fn ($a) => 'Nº '.($a->numero_interno ?: $a->id);
    $nCambios = collect($p['plazas'])->where('cambiada', true)->count();
    $n = count($p['orden']);
@endphp

@section('content')
<div class="container">
<div class="turnos-extra-page tg-reparto">
    <x-cabecera titulo="Propuesta de reparto · {{ $p['nombre'] }}" ayuda="Es un borrador: nadie recibe nada hasta que confirmes. Si no te convence un turno, elige a otro agente y el resto se recalcula." />

    <div class="tg-botones mb-4">
        <a class="btn btn-volver" id="te-al-reparto" href="{{ route('turnos-extra.reparto', ['anio' => $p['anio']]) }}">← Volver al reparto normal</a>
        @if ($nCambios)<a class="btn btn-volver" id="te-deshacer-cambios" href="{{ route('turnos-extra.propuesta', ['anio' => $p['anio']]) }}">Deshacer mis cambios</a>@endif
    </div>
    @if ($p['enPlazo'])
        <div class="te-aparte mb-4">
            <div class="te-aparte-quedan">
                <strong class="te-aparte-num">{{ $p['enPlazo'] }}</strong>
                <span><strong>{{ $p['enPlazo'] === 1 ? 'Queda 1 turno' : "Quedan {$p['enPlazo']} turnos" }}</strong> todavía en plazo para apuntarse. No {{ $p['enPlazo'] === 1 ? 'entra' : 'entran' }} en la propuesta.</span>
            </div>
            <p class="te-aparte-consejo"><strong>Lo más justo es esperar y repartirlos todos a la vez.</strong> En el reparto normal ves a qué agentes les afecta.</p>
        </div>
    @endif

    @if ($p['sinNinguno'])
        <x-aviso tipo="aviso" titulo="{{ count($p['sinNinguno']) === 1 ? '1 agente se queda sin turno y se puede evitar' : count($p['sinNinguno']).' agentes se quedan sin turno y se puede evitar' }}" class="te-sin-ninguno">
            <ul>
                @foreach ($p['sinNinguno'] as $quien => $cambio)
                    <li><strong>{{ $quien }}.</strong> {{ $cambio ?? 'Para que tenga uno hay que cambiar más de un turno.' }}</li>
                @endforeach
            </ul>
        </x-aviso>
    @endif

    <form method="POST" action="{{ route('turnos-extra.confirmarPropuesta', ['anio' => $p['anio']]) }}" id="te-propuesta" autocomplete="off">
        @csrf
        <input type="hidden" name="anio" value="{{ $p['anio'] }}">
        <input type="hidden" name="huella" value="{{ $p['huella'] }}">
        <input type="hidden" name="hacer" value="confirmar">
        @foreach ($p['plazas'] as $k => $x)
            @php $g = $x['g']; $i = $loop->index; @endphp
            <div @class(['tg-turno', 'te-plaza', 'te-plaza-cambiada' => $x['cambiada']]) id="plaza-{{ $i }}">
                <div class="tg-turno-datos">
                    <strong>{{ ucfirst($RE::cuando($g)) }}</strong> @include('turnos-extra._turno')

                    @if ($x['de'] > 1)<small>Plaza {{ $x['n'] }} de {{ $x['de'] }}</small>@endif
                </div>
                <div class="te-plaza-agente">
                    <input type="hidden" name="propuesto[{{ $k }}]" value="{{ $x['agente'] }}">
                    @if ($x['cambiada'])<input type="hidden" name="fija[{{ $k }}]" value="1">@endif
                    <select class="form-control js-plaza" name="agente[{{ $k }}]" data-fila="{{ $i }}" aria-label="Agente para el {{ $RE::cuando($g) }}, {{ $RE::nombreTurno($g) }}">
                        @foreach ($x['apuntados'] as $pid => $a)<option value="{{ $pid }}" @selected($x['agente'] === $pid) @disabled($a['no'] && $x['agente'] !== $pid)>{{ $num($a['policia']) }} {{ $a['policia']->nombre }} · {{ $a['no'] ? 'no puede' : $a['opcion'] }}</option>@endforeach
                        <option value="" @selected($x['agente'] === null)>Dejar sin asignar</option>
                    </select>
                    @if ($x['error'])<small class="te-pierde">{{ $x['error'] }}</small>
                    @else<small>{{ $x['porque'] ?? ($x['apuntados'] ? 'Ninguno de los apuntados puede hacerlo, o ya tienen los que querían' : 'Nadie se ha apuntado') }}</small>@endif
                    @if ($x['cambiada'] && $x['agente'])
                        <label class="form-label" for="motivo-{{ $i }}" style="margin-top:0.5rem">Motivo del cambio</label>
                        <input class="form-control" type="text" id="motivo-{{ $i }}" name="motivos[{{ $k }}]" value="{{ $motivos[$k] ?? '' }}" required minlength="10" maxlength="500" placeholder="Por qué se asigna sin seguir el orden">
                    @endif
                </div>
            </div>
        @endforeach
        <noscript><button class="btn btn-volver" type="submit" name="hacer" value="recalcular" formnovalidate>Recalcular con mis cambios</button></noscript>

        <h2 class="turnos-extra-h2">Cómo quedan las horas de {{ $p['anio'] }}</h2>
        <div class="te-horas">
            @foreach ($p['agentes'] as $a)
                <div><strong>{{ $num($a['policia']) }}</strong> {{ $a['policia']->nombre }}
                    <small>{{ $fmt($a['antes']) }} h → {{ $fmt($a['despues']) }} h</small>
                    <small>{{ $a['suman'] ? ($a['suman'] === 1 ? '1 turno' : "{$a['suman']} turnos").' en esta propuesta' : 'Ninguno en esta propuesta' }}{{ $a['quiere'] !== null ? " · quiere {$a['quiere']}" : '' }}</small>
                    @if ($a['sinContestar'])<small><strong>No ha dicho cuántos quiere</strong></small>@endif
                </div>
            @endforeach
        </div>

        <div class="tg-barra">
            <span>{{ $n === 1 ? 'Se asignará 1 turno' : "Se asignarán {$n} turnos" }}{{ $nCambios ? ' · '.($nCambios === 1 ? '1 cambio tuyo' : "{$nCambios} cambios tuyos") : '' }}</span>
            @if ($n)<button class="btn btn-primary" type="submit" id="te-confirmar-reparto" data-confirmar="¿Asignar {{ $n === 1 ? 'este turno' : "estos {$n} turnos" }} de {{ $p['nombre'] }}? Entran en los cuadrantes y se avisa a cada agente." data-confirmar-boton="Confirmar reparto">Confirmar reparto</button>@endif
        </div>
    </form>
</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var f = document.getElementById('te-propuesta');
    // Al cambiar un agente se recalcula el resto en el servidor (submit() no pide confirmación ni los motivos).
    f.querySelectorAll('.js-plaza').forEach(function (s) {
        s.addEventListener('change', function () {
            f.elements.hacer.value = 'recalcular';
            f.action = f.action.split('#')[0] + '#plaza-' + s.dataset.fila;
            f.submit();
        });
    });
    f.addEventListener('submit', function (e) {
        if (e.defaultPrevented) { return; }
        var b = document.getElementById('te-confirmar-reparto');
        b.disabled = true;
        b.textContent = 'Asignando…';
    });
})();
</script>
@endpush
