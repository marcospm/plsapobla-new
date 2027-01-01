{{-- Un día o tramo de vacaciones dentro de partials.periodos-vacaciones. --}}
<div class="periodo-fila" data-periodo>
    <span class="periodo-num" aria-hidden="true" data-num>{{ is_int($i) ? $i + 1 : '' }}</span>
    <div class="form-group">
        <label class="form-label">Desde</label>
        <input class="form-control" type="date" aria-label="Desde" name="periodos[{{ $i }}][inicio]" min="{{ $hoy }}" value="{{ $inicio }}" required data-ini>
    </div>
    <div class="form-group">
        <label class="form-label">Hasta <span class="text-muted">(vacío: un solo día)</span></label>
        <input class="form-control" type="date" aria-label="Hasta (vacío: un solo día)" name="periodos[{{ $i }}][fin]" min="{{ $inicio ?: $hoy }}" value="{{ $fin }}" data-fin>
    </div>
    <div class="form-group periodo-anio">
        <label class="form-label">Año de las vacaciones</label>
        @php
            $anios = \App\Support\AnioCupo::posibles($inicio ?: null);
            // El agente solo pide de los años con cupo; los demás los pone quien gestiona el cuadrante.
            if (! auth()->user()->gestionaCuadrante()) {
                $anios = array_values(array_filter($anios, fn ($y) => \App\Support\AnioCupo::conCupo($y))) ?: [\App\Support\AnioCupo::primero()];
            }
            $anioElegido = (int) ($anio ?: ($inicio ? substr($inicio, 0, 4) : \App\Support\AnioCupo::primero()));
        @endphp
        <select class="form-control" aria-label="Año de las vacaciones" name="periodos[{{ $i }}][anio]" data-anio data-elegido="{{ $anio }}" title="De qué año son los días que se gastan">
            @foreach ($anios as $y)
                <option value="{{ $y }}" @selected($y === $anioElegido)>{{ \App\Support\AnioCupo::etiqueta($y) }}</option>
            @endforeach
        </select>
    </div>
    <button type="button" class="periodo-quitar" aria-label="Quitar este tramo" title="Quitar este tramo" data-quitar>×</button>
    <div class="periodo-info form-help" data-info aria-live="polite"></div>
</div>
