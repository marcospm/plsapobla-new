{{--
    Por agente: se escribe el número o el nombre y se elige de la lista. Sale su recuento y se filtran «Publicar turnos»
    (los turnos en que falta él) y «Todos los turnos convocados» (los que cubren sus ausencias, asignado y apuntado).
--}}
@php
    $etiquetaAgente = fn ($a) => ($a->numero_interno ?: $a->username).($a->nombre ? ' · '.$a->nombre : '');
@endphp
<form method="GET" action="{{ route('turnos-extra.index') }}#te-agente-resumen" class="card card-gestion mb-4 te-por-agente" id="te-agente-resumen">
    <div class="te-por-agente-cab">
        <label class="form-label" for="te-ver-agente-texto">Ver por agente</label>
        <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:center">
            <input class="form-control" type="search" id="te-ver-agente-texto" list="te-ver-agente-lista" autocomplete="off" style="max-width:22rem"
                placeholder="Escribe el número o el nombre…" value="{{ $filtroAgente ? $etiquetaAgente($filtroAgente) : '' }}" aria-describedby="te-ver-agente-ayuda">
            <datalist id="te-ver-agente-lista">
                @foreach ($agentes as $a)<option value="{{ $etiquetaAgente($a) }}" data-id="{{ $a->id }}"></option>@endforeach
            </datalist>
            <input type="hidden" name="agente" id="te-ver-agente" value="{{ $filtroAgente?->id ?? 'all' }}">
            <button type="submit" class="btn btn-sm btn-primary">Ver</button>
            @if ($filtroAgente)<a class="btn btn-sm btn-secondary" href="{{ route('turnos-extra.index') }}#te-agente-resumen">Quitar</a>@endif
        </div>
        <p class="form-help" id="te-ver-agente-ayuda" style="margin:0.35rem 0 0">@if ($filtroAgente)Las listas de abajo solo muestran lo de Nº {{ $filtroAgente->numero_interno ?: $filtroAgente->username }}.@else Todo lo de un agente: turnos extra que han generado sus ausencias, los que le faltan por publicar, y dónde está asignado o apuntado.@endif</p>
        <p class="text-danger" id="te-ver-agente-error" style="margin:0.35rem 0 0" hidden>No hay ningún agente con ese número o nombre: elígelo de la lista.</p>
    </div>
    @if ($filtroAgente && $resumenAgente)
        @php $r = $resumenAgente; $numAg = $filtroAgente->numero_interno ?: $filtroAgente->username; @endphp
        <div class="te-resumen te-resumen-agente" aria-label="Turnos extra de Nº {{ $numAg }}" style="margin-top:0.75rem">
            <a class="te-resumen-caja" href="#te-lista" ><span class="te-resumen-num">{{ $r['generados'] }}</span><span class="te-resumen-texto">generados por sus ausencias</span>
                <span class="te-resumen-pie">{{ $r['plazas'] }} plaza(s) · {{ $r['cubiertas'] }} ya con agente →</span></a>
            <a class="te-resumen-caja {{ $r['porPublicar'] ? 'te-resumen-aviso' : '' }}" href="#card-por-cubrir" ><span class="te-resumen-num">{{ $r['porPublicar'] }}</span><span class="te-resumen-texto">ausencias suyas por publicar</span>
                <span class="te-resumen-pie">Publicar turnos →</span></a>
            <a class="te-resumen-caja" href="#te-lista" ><span class="te-resumen-num">{{ $r['asignado'] }}</span><span class="te-resumen-texto">asignado</span><span class="te-resumen-pie">Turnos extra que hace →</span></a>
            <a class="te-resumen-caja" href="#te-lista" ><span class="te-resumen-num">{{ $r['apuntado'] }}</span><span class="te-resumen-texto">apuntado sin asignar</span><span class="te-resumen-pie">Esperan el reparto →</span></a>
        </div>
        <p class="form-help" style="margin-bottom:0">Con los filtros de estado y fechas de «Todos los turnos convocados», el recuento cambia.</p>
    @endif
</form>
<script>
(function () {
    var texto = document.getElementById('te-ver-agente-texto'), id = document.getElementById('te-ver-agente'), error = document.getElementById('te-ver-agente-error');
    if (!texto) return;
    var opciones = Array.prototype.slice.call(document.querySelectorAll('#te-ver-agente-lista option'));
    // Coincide con la etiqueta exacta, o con el número escrito solo («105»).
    function buscar(v) {
        v = v.trim().toLowerCase();
        if (!v) return null;
        return opciones.find(function (o) { return o.value.toLowerCase() === v; })
            || opciones.find(function (o) { return o.value.split(' · ')[0].toLowerCase() === v; })
            || (function () { var f = opciones.filter(function (o) { return o.value.toLowerCase().indexOf(v) !== -1; }); return f.length === 1 ? f[0] : null; })();
    }
    texto.addEventListener('input', function () {
        error.hidden = true;
        var o = opciones.find(function (o) { return o.value === texto.value; });
        if (o) { id.value = o.getAttribute('data-id'); texto.form.submit(); }
    });
    texto.form.addEventListener('submit', function (e) {
        if (!texto.value.trim()) { id.value = 'all'; return; }
        var o = buscar(texto.value);
        if (!o) { e.preventDefault(); error.hidden = false; texto.focus(); return; }
        id.value = o.getAttribute('data-id');
    });
})();
</script>
