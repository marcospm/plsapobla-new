{{--
    «Recordármelo» de una nota: casilla y, si se marca, cuántos días antes y a qué hora. A esa hora sale un aviso en
    «Mi cuadrante». $id = prefijo de los ids (vacío en la plantilla de editar, que rellena el JS).
--}}
@php($id = $id ?? '')
<div class="nota-recordar">
    <label class="nota-recordar-casilla">
        <input type="checkbox" name="recordar" value="1" @if ($id) id="{{ $id }}-recordar" @endif @checked(old('recordar') && $id === 'mi-dia-nota') data-recordar-casilla>
        Recordármelo
    </label>
    <div class="nota-recordar-cuando" data-recordar-cuando @unless (old('recordar') && $id === 'mi-dia-nota') hidden @endunless>
        <label>
            <span>Días antes</span>
            <input class="form-control" type="number" name="recordar_dias" min="0" max="{{ \App\Http\Controllers\NotaDiaController::MAX_DIAS_ANTES }}" inputmode="numeric"
                   value="{{ $id === 'mi-dia-nota' ? old('recordar_dias', 1) : 1 }}" @if ($id) id="{{ $id }}-dias" @endif>
        </label>
        <label>
            <span>A las</span>
            <input class="form-control" type="time" name="recordar_hora" value="{{ $id === 'mi-dia-nota' ? old('recordar_hora', '09:00') : '09:00' }}" @if ($id) id="{{ $id }}-hora" @endif>
        </label>
        <p class="form-help nota-recordar-ayuda">0 = el mismo día. A esa hora te saldrá un aviso en tu cuadrante.</p>
    </div>
</div>
