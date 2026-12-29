{{--
    Ventanas «i» del panel de dotación de Inicio: una por día con algo que contar (quién falta y los turnos extra publicados,
    con sus plazas, apuntados, plazo y estado). Se abren con el botón «i» del día y se cierran con «Cerrar», Escape o pulsando fuera.
--}}
@php
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $verPorCubrir = app(\App\Services\TurnoExtraService::class)->puedeEnlaceDotacion(auth()->user());
@endphp
@foreach ($dotacion as $d)
    @php $faltan = collect($d['turnos'])->filter(fn ($t) => $t['faltan']); @endphp
    @continue(! $d['convocatorias'] && $faltan->isEmpty())
    <div class="app-modal-root dotacion-info-modal" id="dotacion-info-{{ $d['fecha'] }}" role="dialog" aria-modal="true" aria-labelledby="dotacion-info-{{ $d['fecha'] }}-titulo" hidden>
        <div class="app-modal-backdrop js-dotacion-info-cerrar"></div>
        <div class="app-modal-panel dotacion-info-panel">
            <h2 class="app-modal-title" id="dotacion-info-{{ $d['fecha'] }}-titulo">{{ $d['esHoy'] ? 'Hoy, ' : '' }}{{ $F::conDia($d['fecha']) }}</h2>
            <div class="app-modal-body dotacion-info-cuerpo">
                @if ($faltan->isNotEmpty())
                    <h3 class="dotacion-info-sub">Quién falta</h3>
                    <ul class="app-modal-list">
                        @foreach ($faltan as $turno => $t)
                            <li><strong>{{ $CM::labelTurno($turno) }}</strong> ({{ $t['disponibles'] }}/{{ $t['minimo'] }}): {{ implode(', ', $t['faltan']) }}</li>
                        @endforeach
                    </ul>
                @endif
                @if ($d['convocatorias'])
                    <h3 class="dotacion-info-sub">Turnos extra publicados</h3>
                    @foreach ($d['convocatorias'] as $c)
                        <div class="dotacion-info-plaza">
                            <div class="dotacion-info-plaza-cab">
                                <strong>{{ $c['turno'] }}</strong>
                                <span @class(['badge', 'badge-success' => ! $c['abierta'], 'badge-warning' => $c['abierta'] && $c['plazoAbierto'], 'badge-danger' => $c['abierta'] && ! $c['plazoAbierto']])>{{ $c['estado'] }}</span>
                            </div>
                            <dl class="dotacion-info-datos">
                                <dt>Motivo</dt><dd>{{ $c['motivo'] }}</dd>
                                <dt>Plazas</dt><dd>{{ $c['totales'] === null ? $c['quedan'].' por asignar (sin límite de plazas)' : $c['quedan'].' de '.$c['totales'].' por asignar' }}</dd>
                                @if ($c['abierta'])
                                    <dt>Apuntados</dt><dd>@if ($c['apuntados']){{ count($c['apuntados']) }}: {{ implode(', ', $c['apuntados']) }}@else<span class="text-muted">Nadie todavía</span>@endif</dd>
                                    <dt>Apuntarse hasta</dt><dd>{{ $c['limite'] ?? 'Sin plazo' }}@if ($c['limite'] && ! $c['plazoAbierto']) <span class="text-muted">(ya terminó)</span>@endif</dd>
                                @endif
                                @if ($c['asignados'])
                                    <dt>Asignados</dt><dd>{{ implode(', ', $c['asignados']) }}</dd>
                                @endif
                            </dl>
                            <a class="btn btn-sm btn-secondary" href="{{ $c['url'] }}">{{ app(\App\Services\TurnoExtraService::class)->textoFicha(auth()->user()) }}</a>
                        </div>
                    @endforeach
                @endif
            </div>
            <div class="app-modal-footer">
                @if ($verPorCubrir && ($faltan->isNotEmpty() || collect($d['convocatorias'])->contains('abierta', true)))
                    <a class="btn btn-secondary" href="{{ route('turnos-extra.index') }}#card-por-cubrir">Publicar turnos</a>
                @endif
                <button type="button" class="btn btn-primary js-dotacion-info-cerrar">Cerrar</button>
            </div>
        </div>
    </div>
@endforeach

@push('scripts')
<script>
(function () {
    var abierta = null, origen = null;
    function cerrar() {
        if (!abierta) return;
        abierta.hidden = true;
        abierta = null;
        document.body.classList.remove('app-modal-open');
        if (origen) { origen.focus(); origen = null; }
    }
    document.querySelectorAll('.js-dotacion-info').forEach(function (b) {
        b.addEventListener('click', function () {
            var v = document.getElementById(b.getAttribute('data-ventana'));
            if (!v) return;
            cerrar();
            origen = b;
            abierta = v;
            v.hidden = false;
            document.body.classList.add('app-modal-open');
            v.querySelector('.app-modal-footer .js-dotacion-info-cerrar').focus();
        });
    });
    document.querySelectorAll('.js-dotacion-info-cerrar').forEach(function (b) { b.addEventListener('click', cerrar); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && abierta) { e.preventDefault(); cerrar(); } });
})();
</script>
@endpush
