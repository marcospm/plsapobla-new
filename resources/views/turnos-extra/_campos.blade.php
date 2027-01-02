@php
    // Solo se recupera lo escrito si lo que volvió con error fue este formulario (lleva «modalidad»);
    // así no se cuelan la fecha y el turno de los botones «Crear turno extra» de las ausencias.
    $deEsteFormulario = old('modalidad') !== null;
    $v = fn ($k, $def = '') => $deEsteFormulario ? old($k, $d[$k] ?? $def) : ($d[$k] ?? $def);
    $esLocal = $origen === 'local';
    $variosDias = $modo !== 'nuevo' && ! empty($d['fecha_fin']) && $d['fecha_fin'] !== $d['fecha'];
    $horario = $v('modalidad', 'turno12') === 'rango' ? 'rango' : ($v('turno', 'dia') === 'noche' ? 'noche' : 'dia');
@endphp
@if ($modo === 'nuevo')
        <div class="tg-caja">
            <h3>1. El turno</h3>
@endif
            <div class="form-group">
                <label class="form-label" for="te-mun">Municipio</label>
                @if ($modo === 'nuevo' && $puedeMunicipal)
                    @php $municipio = $v('municipio', 'Sa Pobla') ?: 'Sa Pobla'; @endphp
                    <select class="form-control" id="te-mun" name="municipio" required>
                        <option value="Sa Pobla" @selected($municipio === 'Sa Pobla')>Sa Pobla</option>
                        <optgroup label="Otros municipios">
                            @foreach (array_unique([...array_diff(\App\Services\TurnoMunicipalService::MUNICIPIOS, ['Sa Pobla']), ...($municipio === 'Sa Pobla' ? [] : [$municipio])]) as $m)<option value="{{ $m }}" @selected($municipio === $m)>{{ $m }}</option>@endforeach
                        </optgroup>
                    </select>
                    <p class="form-help">«Sa Pobla» entra en el cuadrante. Otro municipio no entra en el cuadrante, pero cuenta horas y se reparte junto con los demás de su plazo.</p>
                @elseif ($modo === 'nuevo')
                    <input class="form-control" id="te-mun" value="Sa Pobla" disabled><input type="hidden" name="municipio" value="Sa Pobla">
                    <p class="form-help">Los turnos en otros municipios los crea el administrador o un responsable del cuadrante.</p>
                @else
                    <input class="form-control" id="te-mun" name="municipio" value="{{ $v('municipio') }}" {{ $esLocal ? 'readonly' : 'required' }}>
                @endif
            </div>
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group">
                    <label class="form-label" for="te-fecha">Fecha</label>
                    <input class="form-control" type="date" id="te-fecha" name="fecha" required value="{{ $v('fecha') }}">
                </div>
                {{-- Solo en los de varios días que ya estaban creados: los nuevos son de un solo día. --}}
                @if ($variosDias)
                    <div class="form-group">
                        <label class="form-label" for="te-ffin">Hasta (varios días)</label>
                        <input class="form-control" type="date" id="te-ffin" name="fecha_fin" value="{{ $v('fecha_fin') }}">
                    </div>
                @endif
            </div>
            {{-- Un toque: día, tarde u otras horas. Lo que se envía (modalidad y turno) lo pone _campos-js. --}}
            <div class="form-group">
                <span class="form-label" id="te-horario-titulo">Horario</span>
                <div class="tg-opciones" role="radiogroup" aria-labelledby="te-horario-titulo">
                    @foreach (['dia' => ['Día', '06:00–18:00'], 'noche' => ['Tarde', '18:00–06:00'], 'rango' => ['Otras horas', 'Las pones tú']] as $valorHorario => [$nombreHorario, $horasHorario])
                        <label class="tg-opcion" @if ($valorHorario !== 'rango') data-turno-pobla @endif><input type="radio" name="te_horario" value="{{ $valorHorario }}" @checked($horario === $valorHorario)> <span><strong>{{ $nombreHorario }}</strong><small>{{ $horasHorario }}</small></span></label>
                    @endforeach
                </div>
                <input type="hidden" name="modalidad" value="{{ $horario === 'rango' ? 'rango' : 'turno12' }}">
                <input type="hidden" name="turno" value="{{ $horario === 'noche' ? 'noche' : 'dia' }}">
            </div>
            <div class="d-flex gap-2" style="flex-wrap:wrap" data-modo="rango">
                <div class="form-group"><label class="form-label" for="te-hi">Desde</label><input class="form-control" type="time" id="te-hi" name="hora_inicio" value="{{ $v('hora_inicio') }}"></div>
                <div class="form-group"><label class="form-label" for="te-hf">Hasta</label><input class="form-control" type="time" id="te-hf" name="hora_fin" value="{{ $v('hora_fin') }}"></div>
            </div>
            <p class="form-help" data-modo="rango">Si la hora de fin es anterior a la de inicio, el turno acaba al día siguiente. Por ejemplo, de 23:00 a 04:00.</p>
            @if ($variosDias)<p class="form-help">Este es el horario de cada día: se cuentan esas horas por cada uno.</p>@endif
            <div class="form-group">
                <label class="form-label" for="te-plazas">Plazas</label>
                <input class="form-control" style="max-width:8rem" type="number" inputmode="numeric" min="1" max="50" id="te-plazas" name="plazas" value="{{ $v('plazas', $modo === 'nuevo' ? 1 : '') }}">
                <p class="form-help">Déjalo vacío si no hay límite: lo marcarás cubierto tú, a mano.</p>
            </div>
            <div class="form-group">
                <label class="form-label" for="te-motivo">Motivo</label>
                <textarea class="form-control" id="te-motivo" name="motivo" rows="2" required maxlength="500" placeholder="Por ejemplo: refuerzo por la feria">{{ $v('motivo') }}</textarea>
            </div>
            <label class="d-flex gap-2" style="align-items:center;margin-bottom:1rem" data-solo-mun="1"><input type="checkbox" name="urgente" value="1" @checked($v('urgente'))> Urgente</label>
@if ($modo === 'nuevo')
        </div>
        <div class="tg-caja">
            <h3>2. ¿Hasta cuándo se pueden apuntar?</h3>
            @include('turnos-extra._elegir-plazo', ['campo' => 'inscripcion_hasta', 'idCampo' => 'te-limite', 'valor' => $v('inscripcion_hasta'), 'requerido' => true])
        </div>
@else
            <div class="form-group" style="max-width:22rem">
                <label class="form-label" for="te-limite">Apuntarse hasta</label>
                <input class="form-control" type="datetime-local" id="te-limite" name="inscripcion_hasta" value="{{ $v('inscripcion_hasta') }}" required>
                <p class="form-help">Cuando termina el plazo se reparte, por prioridad y por el orden de preferencia de cada agente.</p>
            </div>
@endif
