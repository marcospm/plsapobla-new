{{-- Un día o tramo de vacaciones dentro de partials.periodos-vacaciones. --}}
<div class="periodo-fila" data-periodo>
    <span class="periodo-num" aria-hidden="true" data-num>{{ is_int($i) ? $i + 1 : '' }}</span>
    <div class="form-group">
        <label class="form-label">Desde</label>
        <input class="form-control" type="date" name="periodos[{{ $i }}][inicio]" min="{{ $hoy }}" value="{{ $inicio }}" required data-ini>
    </div>
    <div class="form-group">
        <label class="form-label">Hasta <span class="text-muted">(vacío: un solo día)</span></label>
        <input class="form-control" type="date" name="periodos[{{ $i }}][fin]" min="{{ $inicio ?: $hoy }}" value="{{ $fin }}" data-fin>
    </div>
    <button type="button" class="periodo-quitar" aria-label="Quitar este tramo" title="Quitar este tramo" data-quitar>×</button>
    <div class="periodo-info form-help" data-info aria-live="polite"></div>
</div>
