@extends('layouts.app')

@section('title', $cfg['nueva'].' · Policía Local de Sa Pobla')

@php $rango = $cfg['modo'] === 'rango'; $variosPeriodos = $rango && ! $s && ! empty($cfg['variosPeriodos']); @endphp

@section('content')
<div class="container">
    <h1>{{ $cfg['nueva'] }}</h1>
    @if ($s && $s->estado === 'aprobada')
        <p class="alert alert-info" id="aviso-aprobada">Esta baja ya está aprobada y aplicada en el cuadrante. Al guardar se vuelve a aplicar con las fechas nuevas: los días que salgan vuelven a ser de trabajo y se avisa al agente.</p>
    @elseif (($cfg['flujoAprobacion'] ?? false) && (! $s || (int) $s->solicitante_id === (int) auth()->id()))
        <div id="aviso-propia">
        @if (! \App\Support\Responsable::tiene(auth()->user()))
            <p class="text-muted">Como no dependes de nadie, queda aprobada al enviarla.</p>
        @elseif (auth()->user()->gestionaCuadrante())
            <p class="text-muted" id="aviso-aprobar-propia">Queda pendiente y la puedes aprobar tú mismo desde la solicitud.</p>
        @else
            <p class="text-muted">Queda pendiente hasta que la apruebe el administrador o un responsable del cuadrante.</p>
        @endif
        </div>
    @endif
    @if (! $s && ! empty($agentes))
        {{-- Con otro agente elegido (JS): se habla de él y el botón dice lo que pasa al guardar. --}}
        <p class="alert alert-info" id="aviso-otro" hidden>Se registra en nombre de <strong id="aviso-otro-agente"></strong> con las mismas reglas que si la pidiera él: queda aprobada y aplicada en el cuadrante al guardarla, y se le avisa.</p>
    @endif
    @if (! $s && ! empty($cfg['plazo']))
        <p class="alert alert-info" id="aviso-plazo">{!! $cfg['plazo'] !!}</p>
    @endif
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ $s ? route($cfg['ruta'].'.update', $s->id) : route($cfg['ruta'].'.store') }}" id="form-ausencia" @if (! empty($cfg['permiso'])) enctype="multipart/form-data" @endif>
            @csrf
            @if ($s && (int) $s->solicitante_id !== (int) auth()->id())
                {{-- Editando la de otro agente: los turnos y avisos que salen son los suyos. --}}
                <input type="hidden" id="f-agente" value="{{ $s->solicitante_id }}" data-etiqueta="Nº {{ \App\Models\Policia::find($s->solicitante_id)?->etiqueta() }}">
                @if ($s->estado === 'pendiente_aprobacion')<p class="text-muted" id="aviso-editar-otro">Estás cambiando la solicitud del agente Nº {{ \App\Models\Policia::find($s->solicitante_id)?->etiqueta() }}. Sigue pendiente de aprobación y se comprueban las mismas reglas que si la pidiera él.</p>@endif
            @endif
            @if (! $s && ! empty($agentes))
                <div class="form-group acciones-gestion" style="margin-top:0">
                    <label class="form-label" for="f-agente"><span class="etiqueta-gestion">Gestión</span> Agente</label>
                    <select class="form-control" name="policia_id" id="f-agente">
                        <option value="">— Yo ({{ auth()->user()->numero_interno ? 'Nº '.auth()->user()->numero_interno : auth()->user()->username }}) —</option>
                        @foreach ($agentes as $a)
                            @continue((int) $a->id === (int) auth()->id())
                            <option value="{{ $a->id }}" @selected((string) old('policia_id', request()->query('policia')) === (string) $a->id)>Nº {{ $a->numero_interno ?: $a->username }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>
                        @endforeach
                    </select>
                    @if (! empty($cfg['eligeAgente']))
                        <p class="form-help">{{ $cfg['eligeAgente'] }}</p>
                    @endif
                </div>
            @endif
            @if (isset($cfg['anio']))
                @include('partials.saldo-anios', ['s' => $s])
            @endif
            @if (! empty($cfg['permiso']))
                <div class="form-group">
                    <label class="form-label" for="f-tipo">Tipo de permiso</label>
                    <select class="form-control" name="tipo_permiso_id" id="f-tipo" required>
                        <option value="">— Elige —</option>
                        @foreach ($tipos ?? [] as $idTipo => $nombreTipo)
                            <option value="{{ $idTipo }}" @selected((string) old('tipo_permiso_id', $s->tipo_permiso_id ?? '') === (string) $idTipo)>{{ $nombreTipo }}</option>
                        @endforeach
                    </select>
                    @if (empty($tipos))<p class="form-help turno-hint-warning">Todavía no hay tipos de permiso. Pide al administrador o a un responsable del cuadrante que los cree.</p>@endif
                </div>
            @endif
            @if ($variosPeriodos)
                <p class="form-help" style="margin-top:0">{{ $cfg['variosPeriodos'] }}</p>
                @include('partials.periodos-vacaciones', ['hoy' => $hoy, 'agente' => ! empty($agentes) ? 'f-agente' : null, 'inicial' => $fechaInicial ?? ''])
            @elseif ($rango)
                <div class="form-group">
                    <label class="form-label" for="f-inicio">Fecha de inicio</label>
                    <input class="form-control" type="date" name="fecha_inicio" id="f-inicio" required @unless($s || ! empty($cfg['fechasPasadas'])) min="{{ $hoy }}" @endunless
                           value="{{ old('fecha_inicio', $s ? substr($s->fecha_inicio, 0, 10) : ($fechaInicial ?? '')) }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="f-fin">Fecha de fin</label>
                    <input class="form-control" type="date" name="fecha_fin" id="f-fin" required
                           value="{{ old('fecha_fin', $s ? substr($s->fecha_fin, 0, 10) : ($fechaInicial ?? '')) }}">
                </div>
            @else
                <div class="form-group">
                    <label class="form-label" for="f-fecha">Fecha</label>
                    <input class="form-control" type="date" name="fecha" id="f-fecha" required min="{{ $hoy }}" @if (! empty($cfg['fechaMax'])) max="{{ $cfg['fechaMax'] }}" @endif value="{{ old('fecha', $s ? substr((string) $s->fecha, 0, 10) : ($fechaInicial ?? '')) }}">
                    <p class="form-help" id="f-fecha-dia"></p>
                    @unless ($s)@include('partials.dias-con-turno', ['dias' => $diasConTurno ?? [], 'para' => 'f-fecha'])@endunless
                </div>
                <div class="form-group">
                    <label class="form-label" for="f-turno">Turno</label>
                    <select class="form-control" name="turno" id="f-turno" required data-old="{{ old('turno', $s && ! $rango ? \App\Support\CuadranteMensual::normalizar((string) $s->turno) : '') }}">
                        <option value="">— Elige fecha primero —</option>
                    </select>
                    <p class="form-help" id="f-turno-hint"></p>
                </div>
            @endif
            @if (isset($cfg['anio']) && ! $variosPeriodos)
                @php
                    $anioFijo = $cfg['ruta'] === 'ap'; // El de los AP lo decide la app: primero los que quedan del año anterior.
                    $anioGuardado = $s ? (int) ($s->anio ?? substr((string) ($rango ? $s->fecha_inicio : $s->fecha), 0, 4)) : null;
                    $fechaAnio = old($rango ? 'fecha_inicio' : 'fecha', $s ? substr((string) ($rango ? $s->fecha_inicio : $s->fecha), 0, 10) : ($fechaInicial ?? ''));
                    $fechaAnio = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $fechaAnio) ? $fechaAnio : '';
                    $deQuien = $s ? (int) $s->solicitante_id : (auth()->user()->gestionaCuadrante() ? (int) old('policia_id', request('policia')) : 0);
                    $anios = $fechaAnio
                        ? app($anioFijo ? \App\Services\ApService::class : \App\Services\VacacionesService::class)->opcionesPara(auth()->user(), \App\Models\Policia::find($deQuien) ?? auth()->user(), $fechaAnio, $s ? (int) $s->id : null)
                        : [];
                    $anioElegido = (int) old('anio', $anioGuardado ?? substr($fechaAnio, 0, 4));
                @endphp
                <div class="form-group">
                    <label class="form-label" for="f-anio">{{ $cfg['anio'] }}</label>
                    @if ($anioFijo)
                        <div><output id="f-anio"><strong>{{ reset($anios) ?: 'Elige la fecha' }}</strong></output></div>
                        <p class="form-help">Lo pone la app: primero se gastan los que quedan del año anterior y, cuando se acaban, los del año de la fecha.</p>
                    @else
                        <select class="form-control" name="anio" id="f-anio" data-elegido="{{ old('anio', $anioGuardado ?? '') }}">
                            @foreach ($anios as $y => $texto)
                                <option value="{{ $y }}" @selected($y === $anioElegido)>{{ $texto }}</option>
                            @endforeach
                        </select>
                        <p class="form-help">De qué año son los días que se gastan.</p>
                    @endif
                </div>
            @endif
            @if (!empty($cfg['periodo']) && ! $variosPeriodos)
                <div id="f-periodo" class="form-help" style="display:none"></div>
            @endif
            <p class="form-help" id="f-conflictos"></p>
            @if (! empty($cfg['permiso']))
                {{-- Documento obligatorio para el agente; sin documento, el motivo de no tenerlo. Quien registra en nombre de otro, ninguno de los dos. --}}
                <div class="form-group" id="f-documento-grupo">
                    <label class="form-label" for="f-documento">Documento que justifica el permiso</label>
                    @if ($s && ! empty($s->documento_nombre))
                        <p class="form-help" id="f-documento-actual">Ya adjuntado: <a href="{{ route('permisos.documento', $s->id) }}">{{ $s->documento_nombre }}</a>. Si adjuntas otro, sustituye a este.</p>
                    @endif
                    <input class="form-control" type="file" name="documento" id="f-documento" data-tiene="{{ $s && ! empty($s->documento_ruta) ? 1 : 0 }}">
                    <p class="form-help">Cualquier tipo de archivo: PDF, Word, una foto… Como mucho {{ (int) (\App\Services\PermisoService::MAX_KB / 1024) }} MB.</p>
                </div>
                <div class="form-group">
                    <label class="form-label" for="f-motivo">Si no tienes documento, explica por qué</label>
                    <textarea class="form-control" name="motivo" id="f-motivo" rows="3" maxlength="1000">{{ old('motivo', $s->motivo ?? '') }}</textarea>
                    <p class="form-help" id="f-motivo-ayuda">Hace falta el documento o este motivo (mínimo 5 caracteres).</p>
                </div>
            @endif
            @unless (!empty($cfg['sinMotivo']) || ! empty($cfg['permiso']))
            <div class="form-group">
                <label class="form-label" for="f-motivo">Motivo{{ ($cfg['motivoObligatorio'] ?? true) ? '' : ' (opcional)' }}</label>
                <textarea class="form-control" name="motivo" id="f-motivo" rows="3"
                          @if ($cfg['motivoObligatorio'] ?? true) required minlength="5" @endif>{{ old('motivo', $s->motivo ?? '') }}</textarea>
            </div>
            @endunless
            @if (! $s && ! empty($agentes) && $cfg['ruta'] === 'bajas')
                @include('partials.cubrir-baja', ['agentes' => $agentes, 'turnos' => null])
            @endif
            <div class="form-actions">
                <button class="btn btn-primary" type="submit" id="f-enviar">{{ $s ? 'Guardar' : 'Enviar' }}</button>
                <a href="{{ $s ? route($cfg['ruta'].'.show', $s->id) : route($cfg['ruta'].'.index') }}" class="btn btn-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection

@include('partials.elegir-anio')

@push('scripts')
<script>
(function () {
    var url = @json(route($cfg['ruta'].'.turnos'));
    var rango = @json($rango);
    var varios = @json($cfg['varios'] ?? '');
    var editando = @json($s ? (int) $s->id : 0); // la propia solicitud no cuenta como conflicto
    var conf = document.getElementById('f-conflictos'), enviar = document.getElementById('f-enviar');
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function pintarConflictos(lista) {
        conf.innerHTML = lista.map(function (c) { return '• ' + esc(c); }).join('<br>');
        conf.className = lista.length ? 'form-help turno-hint-warning' : 'form-help';
    }
    var agente = document.getElementById('f-agente');
    // Nombre del agente en cuyo nombre se pide ('' si es para uno mismo).
    function otro() {
        if (!agente || !agente.value) return '';
        if (agente.dataset.etiqueta) return agente.dataset.etiqueta;
        return agente.options[agente.selectedIndex].text.split(' · ')[0];
    }
    // En nombre de otro: aviso propio fuera, aviso de registro dentro y el botón dice que queda aprobada.
    var avisoPropia = document.getElementById('aviso-propia'), avisoOtro = document.getElementById('aviso-otro');
    var textoEnviar = enviar.textContent;
    function modoAgente() {
        if (!avisoOtro) return;
        var nombre = otro();
        avisoOtro.hidden = !nombre;
        if (avisoPropia) avisoPropia.hidden = !!nombre;
        document.getElementById('aviso-otro-agente').textContent = nombre;
        enviar.textContent = nombre ? 'Registrar y aprobar' : textoEnviar;
        if (window.verCubrirBaja) verCubrirBaja(!!nombre);
    }
    if (agente && agente.tagName === 'SELECT') agente.addEventListener('change', modoAgente);
    modoAgente();
    // Permisos: sin documento, el motivo es obligatorio (no si se registra en nombre de otro agente).
    var doc = document.getElementById('f-documento'), motivoPermiso = document.getElementById('f-motivo-ayuda') ? document.getElementById('f-motivo') : null;
    function pideMotivo() {
        if (!doc || !motivoPermiso) return;
        var hace = !otro() && !(doc.files && doc.files.length) && doc.getAttribute('data-tiene') !== '1';
        motivoPermiso.required = hace;
        if (hace) motivoPermiso.setAttribute('minlength', '5'); else motivoPermiso.removeAttribute('minlength');
        document.getElementById('f-motivo-ayuda').textContent = otro()
            ? 'Al registrarlo en nombre de otro agente, el documento y el motivo son opcionales.'
            : (hace ? 'Hace falta el documento o este motivo (mínimo 5 caracteres).' : 'Con el documento adjunto, el motivo es opcional.');
    }
    if (doc) doc.addEventListener('change', pideMotivo);
    if (agente && agente.tagName === 'SELECT') agente.addEventListener('change', pideMotivo);
    pideMotivo();
    function pedir(desde, hasta, cb) {
        fetch(url + '?fecha=' + encodeURIComponent(desde) + (hasta ? '&hasta=' + encodeURIComponent(hasta) : '') + (agente && agente.value ? '&policia_id=' + encodeURIComponent(agente.value) : '') + (editando ? '&excluir=' + editando : ''), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); }).then(cb);
    }
    // AP: el año que toca, lo dice el servidor. Vacaciones: sale de la fecha y se respeta el que haya elegido la persona si vale.
    var anio = document.getElementById('f-anio');
    if (rango) {
        var ini = document.getElementById('f-inicio'), fin = document.getElementById('f-fin');
        var per = document.getElementById('f-periodo');
        if (!ini) return; // varios tramos: los comprueba partials.periodos-vacaciones
        var turnoPeticion = 0;
        var act = function () {
            if (!ini.value || !fin.value) return;
            var mia = ++turnoPeticion;
            pedir(ini.value, fin.value, function (i) {
                if (mia !== turnoPeticion) return; // llegó tarde: ya hay otra fecha elegida

                ponerAnios(anio, ini.value, i.anios);
                if (window.ponerSaldos) ponerSaldos(i.saldos);
                pintarConflictos(i.conflictos);
                // Un periodo sin ningún día con turno no se puede pedir.
                enviar.disabled = !!(i.periodo && !i.periodo.ok);
                if (per && i.periodo) {
                    per.style.display = '';
                    per.className = 'form-help' + (i.periodo.ok ? '' : ' turno-hint-warning');
                    per.innerHTML = '<strong>' + esc(i.periodo.mensaje) + '</strong>' + (i.periodo.lineas.length ? '<br>' + i.periodo.lineas.map(esc).join('<br>') : '');
                }
            });
        };
        ini.addEventListener('change', function () { if (!fin.value || fin.value < ini.value) fin.value = ini.value; fin.min = ini.value; ponerAnios(anio, ini.value); act(); });
        fin.addEventListener('change', act);
        if (agente) agente.addEventListener('change', act);
        act();
        return;
    }
    var fecha = document.getElementById('f-fecha'), sel = document.getElementById('f-turno');
    var hint = document.getElementById('f-turno-hint'), dia = document.getElementById('f-fecha-dia');
    // Los accesos rápidos «tus días con turno» son tuyos: con otro agente elegido se esconden.
    var misDias = fecha.parentNode.querySelector('.dias-turno');
    if (agente) agente.addEventListener('change', function () { if (misDias) misDias.hidden = !!agente.value; cargar(); });
    function cargar() {
        if (!fecha.value) return;
        pedir(fecha.value, null, function (info) {
            dia.textContent = info.dia;
            ponerAnios(anio, fecha.value, info.anios);
            if (window.ponerSaldos) ponerSaldos(info.saldos);
            var previo = sel.getAttribute('data-old');
            sel.innerHTML = info.turnos.length
                ? info.turnos.map(function (t) { return '<option value="' + esc(t.value) + '"' + (t.value === previo ? ' selected' : '') + '>' + esc(t.label) + ' · ' + esc(info.dia) + '</option>'; }).join('')
                : '<option value="">—</option>';
            // En un día libre no se pide nada: sin turno no se puede enviar.
            enviar.disabled = !info.turnos.length;
            var quien = otro();
            if (!info.turnos.length) {
                hint.textContent = quien
                    ? 'Ese día ' + quien + ' no tiene turno (libra): no se puede pedir. Elige uno de sus días con turno.'
                    : 'Ese día no tienes turno (libras): no se puede pedir. Elige uno de tus días con turno.';
                hint.className = 'form-help turno-hint-warning';
            }
            else if (info.turnos.length > 1) { hint.textContent = info.dia + ': ' + (quien ? quien + ' ' + varios.replace(/^tienes /, 'tiene ') : varios); hint.className = 'form-help'; }
            else { hint.textContent = 'Turno en cuadrante: ' + info.turnos[0].label + ' · ' + info.dia; hint.className = 'form-help'; }
            pintarConflictos(info.conflictos);
        });
    }
    fecha.addEventListener('change', function () { ponerAnios(anio, fecha.value); });
    fecha.addEventListener('change', cargar);
    cargar();
})();
</script>
@endpush
