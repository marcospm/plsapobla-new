{{-- Hora de inicio y de fin de una prolongación o de un servicio especial; la duración se calcula sola. Recibe $id (prefijo) y $s. --}}
<div class="d-flex gap-2" style="flex-wrap:wrap">
    <div class="form-group" style="min-width:9rem">
        <label class="form-label" for="{{ $id }}-desde">Hora de inicio</label>
        <input class="form-control" type="time" id="{{ $id }}-desde" name="hora_inicio" required value="{{ old('hora_inicio', $s->hora_inicio ?? '') }}">
    </div>
    <div class="form-group" style="min-width:9rem">
        <label class="form-label" for="{{ $id }}-hasta">Hora de fin</label>
        <input class="form-control" type="time" id="{{ $id }}-hasta" name="hora_fin" required value="{{ old('hora_fin', $s->hora_fin ?? '') }}">
    </div>
</div>
@isset($ayuda)<p class="form-help">{{ $ayuda }}</p>@endisset
@if ($s && ! $s->hora_inicio)
    <p class="form-help">Se guardó sin horas: solo se sabe que fueron {{ \App\Services\ProlongacionService::duracion((int) $s->minutos) }}.</p>
@endif
<p class="form-help" id="{{ $id }}-total" aria-live="polite" hidden></p>
@push('scripts')
<script>
(function () {
    var desde = document.getElementById(@json($id.'-desde')), hasta = document.getElementById(@json($id.'-hasta')), total = document.getElementById(@json($id.'-total'));
    function minutos(v) { var p = v.split(':'); return Number(p[0]) * 60 + Number(p[1]); }
    function calcular() {
        total.hidden = !desde.value || !hasta.value;
        if (total.hidden) return;
        var m = (minutos(hasta.value) - minutos(desde.value) + 1440) % 1440, h = Math.floor(m / 60), r = m % 60;
        total.textContent = m ? 'En total: ' + (h ? h + ' h' : '') + (h && r ? ' ' : '') + (r ? r + ' min' : '') + (hasta.value < desde.value ? ' (acaba al día siguiente)' : '') : 'La hora de fin tiene que ser distinta de la de inicio.';
    }
    desde.addEventListener('input', calcular); hasta.addEventListener('input', calcular); calcular();
})();
</script>
@endpush
