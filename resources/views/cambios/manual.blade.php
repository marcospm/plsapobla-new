@extends('layouts.app')

@section('title', 'Cambio manual entre dos agentes · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera titulo="Cambio manual entre dos agentes" :volver="route('cambios.index')" ayuda="Intercambias un turno de un agente por uno de otro.">
        <x-slot:mas>Intercambias un turno de trabajo de un agente por uno de otro, como si se lo hubieran pedido entre ellos. Un turno extra solo se cambia por otro turno extra. Se comprueban las mismas reglas (antelación mínima de {{ $horas }} h, descanso, jornada máxima, policías mínimos, ausencias…). Antes de aplicarlo te enseña un resumen para que lo confirmes; al confirmarlo queda aprobado y aplicado en el cuadrante, y se avisa a los dos.</x-slot:mas>
    </x-cabecera>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ route('cambios.manual.revisar') }}" id="form-cambio-manual">
            @csrf
            @foreach ([['sol', 'solicitante', 'Primer agente'], ['dest', 'destinatario', 'Segundo agente']] as [$k, $campo, $titulo])
                <h2 style="font-size:1.05rem;margin:{{ $k === 'sol' ? '0' : '1.25rem' }} 0 0.75rem">{{ $titulo }}</h2>
                <div class="form-group">
                    <label class="form-label" for="m-{{ $k }}">Agente</label>
                    <select class="form-control" id="m-{{ $k }}" name="{{ $campo }}_id" required>
                        <option value="">— Elige agente —</option>
                        @foreach ($agentes as $a)
                            <option value="{{ $a->id }}" @selected(old($campo.'_id', request()->query($campo.'_id')) == $a->id)>Nº {{ $a->numero_interno }}{{ $a->grupo !== null ? ' · Grupo '.$a->grupo : '' }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="m-f{{ $k }}">Día que cede</label>
                    <input class="form-control" type="date" id="m-f{{ $k }}" name="fecha_{{ $campo }}" min="{{ $minFecha }}" required value="{{ old('fecha_'.$campo, request()->query('fecha_'.$campo)) }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="m-t{{ $k }}">Turno que cede ese día</label>
                    <select class="form-control" id="m-t{{ $k }}" name="turno_{{ $campo }}" required data-old="{{ old('turno_'.$campo, request()->query('turno_'.$campo)) }}"><option value="">— Elige agente y fecha —</option></select>
                    <p class="form-help" id="m-t{{ $k }}-msg"></p>
                </div>
            @endforeach
            <div class="form-group">
                <label class="form-label" for="m-motivo">Motivo (opcional)</label>
                <textarea class="form-control" id="m-motivo" name="motivo" rows="2" maxlength="1000">{{ old('motivo', request()->query('motivo')) }}</textarea>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit" id="m-revisar">Revisar el cambio</button>
                <a href="{{ route('cambios.index') }}" class="btn btn-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var url = @json(route('cambios.asignaciones'));
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    // Del segundo agente solo salen los turnos que se pueden cambiar por el del primero: un extra por otro extra y uno normal por otro normal.
    var delPrimero = [], recargar = {}, turnoSol = document.getElementById('m-tsol');
    function tipoDelPrimero() { var o = delPrimero.filter(function (x) { return x.value === turnoSol.value; })[0]; return o ? '&por=' + (o.esExtra ? 'extra' : 'normal') : ''; }
    ['sol', 'dest'].forEach(function (k) {
        var ag = document.getElementById('m-' + k), f = document.getElementById('m-f' + k), sel = document.getElementById('m-t' + k), msg = document.getElementById('m-t' + k + '-msg');
        var peticion = 0;
        function cargar() {
            if (!ag.value || !f.value) return Promise.resolve();
            var mia = ++peticion, antes = sel.value;
            return fetch(url + '?fecha=' + encodeURIComponent(f.value) + '&policia=' + encodeURIComponent(ag.value) + (k === 'dest' ? tipoDelPrimero() : ''), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (info) {
                    if (mia !== peticion) return;
                    var previo = sel.getAttribute('data-old') || antes;
                    sel.innerHTML = info.opciones.length
                        ? info.opciones.map(function (o) { return '<option value="' + esc(o.value) + '"' + (o.value === previo ? ' selected' : '') + '>' + esc(o.label) + '</option>'; }).join('')
                        : '<option value="">—</option>';
                    msg.textContent = info.mensaje || info.dia || '';
                    msg.className = info.opciones.length ? 'form-help' : 'form-help turno-hint-warning';
                    if (info.festivo) msg.textContent += ' ★ ' + info.festivo;
                    if (k === 'sol') { delPrimero = info.opciones; return recargar.dest(); }
                });
        }
        recargar[k] = cargar;
        ag.addEventListener('change', cargar);
        f.addEventListener('change', cargar);
    });
    turnoSol.addEventListener('change', function () { recargar.dest(); });
    if (document.getElementById('m-sol').value && document.getElementById('m-fsol').value) recargar.sol(); else recargar.dest();
})();
</script>
@endpush
