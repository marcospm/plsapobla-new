{{--
    Elegir el plazo para apuntarse: por días (los botones o el número que se escriba, desde hoy o antes del turno) o poniendo
    la fecha, o uniéndose al plazo de los turnos que ya están abiertos. Los días rellenan la fecha del campo, que es lo que se envía. Parámetros: $campo (name), $idCampo, $valor,
    $desde («hoy» o «turno»: cómo se cuentan los días al abrir), $requerido (sin fecha no se envía).
--}}
@php $desde ??= 'hoy'; @endphp
<div class="tg-plazo" data-te-elegir-plazo>
    @include('turnos-extra._otros-plazos')
    <div class="tg-botones" role="group" aria-label="Días de plazo">
        @foreach ([3 => '3 días', 7 => '1 semana', 10 => '10 días'] as $dias => $texto)
            <button type="button" class="btn btn-volver" data-dias="{{ $dias }}" aria-pressed="false">{{ $texto }}</button>
        @endforeach
    </div>
    <div class="tg-plazo-dias">
        <div>
            <label class="form-label" for="{{ $idCampo }}-dias">O escribe los días</label>
            <input class="form-control" type="number" inputmode="numeric" min="0" max="365" step="1" id="{{ $idCampo }}-dias" data-te-dias>
        </div>
        <div>
            <label class="form-label" for="{{ $idCampo }}-desde">Contados</label>
            <select class="form-control" id="{{ $idCampo }}-desde" data-te-desde>
                <option value="turno" @selected($desde === 'turno')>antes del turno</option>
                <option value="hoy" @selected($desde === 'hoy')>desde hoy</option>
            </select>
        </div>
    </div>
    <div>
        <label class="form-label" for="{{ $idCampo }}">Apuntarse hasta</label>
        <input class="form-control" type="datetime-local" id="{{ $idCampo }}" name="{{ $campo }}" value="{{ $valor }}" @required($requerido ?? false)>
        <p class="form-help" data-te-plazo-texto aria-live="polite">Se rellena sola al elegir los días. También puedes cambiarla a mano.</p>
    </div>
    <p class="alert alert-warning" data-te-plazo-aviso role="alert" hidden></p>
</div>
