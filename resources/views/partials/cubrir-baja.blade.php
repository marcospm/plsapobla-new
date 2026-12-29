{{--
    Pregunta al registrar la baja de otro: ¿la cubre alguien por urgencia? $turnos: valor => etiqueta (un desplegable por turno,
    «sustitutos[turno]») o null (uno solo, «sustituto»). $agentes; $excluir: el agente de baja; $delDia: qué tiene cada uno ese día.
    La página la enseña u oculta con window.verCubrirBaja(sí/no).
--}}
<fieldset class="form-group" id="cubrir-baja" hidden disabled>
    <legend class="form-label">¿Se va a cubrir por urgencia?</legend>
    <div class="d-flex gap-2 flex-wrap">
        <label class="d-flex gap-2 items-center opcion-caja"><input type="radio" name="cubrir" value="0" required @checked(old('cubrir') === '0')> <span><strong>No</strong><br><small class="text-muted">Se queda solo la baja</small></span></label>
        <label class="d-flex gap-2 items-center opcion-caja"><input type="radio" name="cubrir" value="1" required @checked(old('cubrir') === '1')> <span><strong>Sí, la cubre otro agente</strong><br><small class="text-muted">Se le asigna ya, como turno extra</small></span></label>
    </div>
    <fieldset id="cubrir-baja-quien" class="mt-2" style="border:0;padding:0;margin-inline:0;min-width:0" hidden disabled>
        @foreach ($turnos ?? ['' => null] as $valor => $etiqueta)
            <div class="form-group">
                <label class="form-label" for="cubrir-quien-{{ $loop->index }}">Quién cubre {{ $etiqueta ?? 'el turno' }}</label>
                <select class="form-control" id="cubrir-quien-{{ $loop->index }}" name="{{ $etiqueta === null ? 'sustituto' : "sustitutos[{$valor}]" }}" @required(count($turnos ?? [1]) === 1)>
                    <option value="">{{ count($turnos ?? [1]) === 1 ? '— Elige —' : '— Nadie —' }}</option>
                    @foreach ($agentes as $a)
                        @continue((int) $a->id === (int) ($excluir ?? 0) || ! ($a->activo ?? true))
                        <option value="{{ $a->id }}" @selected((string) ($etiqueta === null ? old('sustituto') : (old('sustitutos')[$valor] ?? '')) === (string) $a->id)>Nº {{ $a->numero_interno ?: $a->username }}{{ $a->nombre ? ' '.$a->nombre : '' }}{{ isset($delDia[$a->id]) ? ' · '.$delDia[$a->id] : '' }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <label class="d-flex gap-2 items-center"><input type="checkbox" name="cubrir_forzar" value="1" @checked(old('cubrir_forzar') === '1')> <span style="flex:1"><strong>Asignar igualmente</strong> aunque no cumpla el descanso o las horas máximas</span></label>
        <p class="form-help">{{ $turnos === null ? 'Cubre solo el turno del primer día de la baja. ' : '' }}Se le pone en el cuadrante, cuenta como turno extra con sus horas y se le avisa. Si ese día está de vacaciones, AP, baja u otra ausencia, no se le puede asignar.</p>
    </fieldset>
</fieldset>

@push('scripts')
<script>
(function () {
    var caja = document.getElementById('cubrir-baja'), quien = document.getElementById('cubrir-baja-quien');
    function pintar() {
        var si = caja.querySelector('input[name=cubrir][value="1"]').checked;
        quien.hidden = !si;
        quien.disabled = !si;
    }
    caja.querySelectorAll('input[name=cubrir]').forEach(function (r) { r.addEventListener('change', pintar); });
    window.verCubrirBaja = function (ver) { caja.hidden = !ver; caja.disabled = !ver; pintar(); };
})();
</script>
@endpush