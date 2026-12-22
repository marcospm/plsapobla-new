{{--
    Elegir el plazo para apuntarse: «3 días», «1 semana» u «Otra fecha». Los botones escriben la fecha en el campo, que es
    lo que se envía. Parámetros: $campo (name), $idCampo, $valor.
--}}
<div class="tg-plazo" data-te-elegir-plazo>
    <div class="tg-botones" role="group" aria-label="Plazo para apuntarse">
        <button type="button" class="btn btn-volver" data-dias="3" aria-pressed="false">3 días</button>
        <button type="button" class="btn btn-volver" data-dias="7" aria-pressed="false">1 semana</button>
        <button type="button" class="btn btn-volver" data-dias="otra" aria-pressed="{{ $valor ? 'true' : 'false' }}">Otra fecha</button>
    </div>
    <div data-te-otra-fecha @if (! $valor) hidden @endif>
        <label class="form-label" for="{{ $idCampo }}">Apuntarse hasta</label>
        <input class="form-control" type="datetime-local" id="{{ $idCampo }}" name="{{ $campo }}" value="{{ $valor }}">
    </div>
    <p class="alert alert-warning" data-te-plazo-aviso role="alert" hidden></p>
</div>
