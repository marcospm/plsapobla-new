{{--
    Publicar a la vez los turnos marcados en las dos listas de arriba (cada casilla lleva form="te-lote").
    Con uno solo, aviso normal de ese turno; con varios, un único aviso a la plantilla.
--}}
@php
    $mesesLote = collect($pocosAgentes)->where('faltan', '>', 0)->pluck('fecha')
        ->merge(collect($ausencias)->where('cubierto', false)->where('pasado', false)->pluck('fecha'))
        ->map(fn ($f) => substr($f, 0, 7))->unique()->sort()->values();
@endphp
<div class="card card-gestion mb-4 te-lote" id="card-lote">
    <div class="card-body">
        <h2 class="turnos-extra-h2" style="margin-top:0"><span class="etiqueta-gestion">Gestión</span> Publicar los turnos marcados</h2>
        @if ($mesesLote->isEmpty())
            <p class="text-muted" style="margin:0">No hay turnos por cubrir pendientes de publicar.</p>
        @else
            <p class="text-muted" style="margin-top:0">Marca en las listas de arriba los turnos que quieras publicar, o selecciona todos los de un mes. Todos llevan el mismo plazo para apuntarse. Si publicas varios, la plantilla recibe un único aviso para apuntarse y ordenarlos por preferencia; cuando termine el plazo los repartes en «Repartir turnos extra».</p>
            <div class="d-flex gap-2 mb-3" style="flex-wrap:wrap">
                @foreach ($mesesLote as $ym)
                    <button type="button" class="btn btn-sm btn-secondary js-lote-mes" data-mes="{{ $ym }}">Seleccionar {{ \App\Services\RepartoExtraService::nombreMes($ym) }}</button>
                @endforeach
                <button type="button" class="btn btn-sm btn-volver js-lote-ninguno">Quitar la selección</button>
            </div>
            <form method="POST" action="{{ route('turnos-extra.publicarLote') }}" id="te-lote" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                @csrf
                <div class="form-group" style="margin:0;max-width:16rem">
                    <label class="form-label" for="te-lote-plazo">Apuntarse hasta</label>
                    <input class="form-control" type="datetime-local" id="te-lote-plazo" name="inscripcion_hasta" value="{{ old('inscripcion_hasta') }}" required>
                </div>
                <button class="btn btn-primary" type="submit" id="te-lote-boton" disabled>Publicar los turnos marcados</button>
                <span class="text-muted" id="te-lote-cuenta" aria-live="polite">Ningún turno marcado.</span>
            </form>
        @endif
    </div>
</div>

@push('scripts')
<script>
(function () {
    var form = document.getElementById('te-lote');
    if (!form) return;
    var boton = document.getElementById('te-lote-boton'), cuenta = document.getElementById('te-lote-cuenta');
    function casillas() { return Array.prototype.slice.call(document.querySelectorAll('input.js-lote')); }
    function actualizar() {
        var n = casillas().filter(function (c) { return c.checked; }).length;
        boton.disabled = n === 0;
        boton.textContent = n === 0 ? 'Publicar los turnos marcados' : (n === 1 ? 'Publicar 1 turno' : 'Publicar ' + n + ' turnos (un solo aviso)');
        cuenta.textContent = n === 0 ? 'Ningún turno marcado.' : (n === 1 ? '1 turno marcado: sale con su aviso normal.' : n + ' turnos marcados.');
    }
    document.querySelectorAll('.js-lote-mes').forEach(function (b) {
        b.addEventListener('click', function () {
            casillas().forEach(function (c) { if (c.getAttribute('data-mes') === b.getAttribute('data-mes')) c.checked = true; });
            actualizar();
        });
    });
    document.querySelector('.js-lote-ninguno').addEventListener('click', function () { casillas().forEach(function (c) { c.checked = false; }); actualizar(); });
    document.addEventListener('change', function (e) { if (e.target.classList && e.target.classList.contains('js-lote')) actualizar(); });
    form.addEventListener('submit', function (e) {
        var n = casillas().filter(function (c) { return c.checked; }).length;
        if (!confirm(n === 1 ? '¿Publicar este turno extra? Se avisará a la plantilla.' : '¿Publicar ' + n + ' turnos extra? La plantilla recibirá un único aviso.')) { e.preventDefault(); return; }
        boton.disabled = true;
    });
    actualizar();
})();
</script>
@endpush
