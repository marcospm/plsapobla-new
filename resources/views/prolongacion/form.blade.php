@extends('layouts.app')

@php
    $titulo = ['nueva' => 'Comunicar prolongación', 'asignar' => 'Asignar prolongación', 'editar' => 'Editar prolongación'][$modo];
    $accion = ['nueva' => route('prolongacion.store'), 'asignar' => route('prolongacion.asignar'), 'editar' => $s ? route('prolongacion.update', $s->id) : ''][$modo];
@endphp

@section('title', $titulo.' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>{{ $titulo }}</h1>
    @if ($modo === 'nueva')
        <p class="text-muted">Tienes {{ app(\App\Support\Reglas::class)->prolongacion()['maxHorasPlazoSolicitud'] }} horas desde que acaba el turno para comunicarlo.</p>
        <x-ayuda>Se comunica cuando el turno ya se ha hecho, dentro de las {{ app(\App\Support\Reglas::class)->prolongacion()['maxHorasPlazoSolicitud'] }} horas siguientes a su fin (la cifra se cambia en Configuraciones). Queda pendiente hasta que la apruebe el administrador o un responsable del cuadrante, que decide si cuenta para las horas extra (normalmente no, porque suele ser por fuerza mayor).</x-ayuda>
        <div class="alert alert-info" id="aviso-plazo">
            @forelse ($enPlazo as $p)
                @if ($loop->first)<strong>Aún estás a tiempo de comunicarla para:</strong><ul style="margin:0.25rem 0 0">@endif
                <li>{{ \App\Support\CuadranteMensual::labelTurno($p['turno']) }} del {{ \App\Support\Fechas::corta($p['fecha']) }}: hasta el {{ $p['limite']->format('d/m/Y H:i') }}</li>
                @if ($loop->last)</ul>@endif
            @empty
                Ahora mismo no tienes ningún turno dentro de plazo para comunicar una prolongación.
            @endforelse
        </div>
    @endif
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ $accion }}">
            @csrf
            @if ($modo === 'asignar')
                <div class="form-group">
                    <label class="form-label" for="p-agente">Agente</label>
                    <select class="form-control" id="p-agente" name="policia_id" required>
                        <option value="">— Elige agente —</option>
                        @foreach ($agentes as $a)<option value="{{ $a->id }}" @selected(old('policia_id') == $a->id)>Nº {{ $a->numero_interno }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>@endforeach
                    </select>
                    <p class="form-help" id="p-agente-ayuda">Se registra en nombre del agente: queda aprobada al guardarla y se le avisa. La pueden asignar el administrador y los responsables del cuadrante.</p>
                </div>
            @endif
            <div class="form-group">
                <label class="form-label" for="p-fecha">Fecha del turno prolongado</label>
                <input class="form-control" type="date" id="p-fecha" name="fecha" required @if ($modo === 'nueva') max="{{ $hoy }}" @endif value="{{ old('fecha', $s ? substr($s->fecha, 0, 10) : '') }}">
            </div>
            <div class="form-group">
                <label class="form-label" for="p-turno">Turno</label>
                <select class="form-control" id="p-turno" name="turno" required data-old="{{ old('turno', $s->turno ?? '') }}">
                    <option value="dia" @selected(old('turno', $s->turno ?? '') === 'dia')>Día (06:00–18:00)</option>
                    <option value="noche" @selected(old('turno', $s->turno ?? '') === 'noche')>Tarde (18:00–06:00)</option>
                </select>
                <p class="form-help" id="p-turno-msg"></p>
            </div>
            @include('partials.horas-desde-hasta', ['id' => 'p', 's' => $s, 'ayuda' => 'La prolongación empieza a la hora a la que acaba el turno.'])
            <div class="form-group">
                <label class="form-label" for="p-motivo">Motivo</label>
                <textarea class="form-control" id="p-motivo" name="motivo" rows="2" required minlength="5">{{ old('motivo', $s->motivo ?? '') }}</textarea>
            </div>
            {{-- Si cuenta para las horas extra lo decide quien la aprueba: al editar una pendiente no se toca. --}}
            @if ($modo === 'asignar' || ($modo === 'editar' && $s && $s->estado === 'aprobada'))
                <div class="form-group">
                    <input type="hidden" name="cuenta_para_prioridad" value="0">
                    <label class="d-flex gap-2" style="align-items:center"><input type="checkbox" name="cuenta_para_prioridad" value="1" id="p-cuenta" @checked(old('cuenta_para_prioridad', $s ? (int) $s->cuenta_para_prioridad : 0) == 1)> Cuenta para horas extra</label>
                    <p class="form-help">Normalmente no cuenta, porque suele ser por fuerza mayor. Márcalo solo si esta prolongación tiene que sumar en sus horas extra.</p>
                </div>
            @endif
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Guardar</button>
                <a href="{{ $s ? route('prolongacion.show', $s->id) : route('prolongacion.index') }}" class="btn btn-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var f = document.getElementById('p-fecha'), sel = document.getElementById('p-turno'), msg = document.getElementById('p-turno-msg'), ag = document.getElementById('p-agente');
    var desde = document.getElementById('p-desde'), puesta = '', turnos = [];
    // La hora de inicio sale puesta con la hora a la que acaba el turno, salvo que ya se haya escrito otra.
    function ponerInicio() {
        var t = turnos.filter(function (x) { return x.value === sel.value; })[0], fin = t ? t.fin : (sel.value === 'dia' ? '18:00' : '06:00');
        if (!f.value || (desde.value && desde.value !== puesta)) return;
        desde.value = puesta = fin; desde.dispatchEvent(new Event('input'));
    }
    sel.addEventListener('change', ponerInicio);
    function cargar() {
        if (!f.value || (ag && !ag.value)) return;
        fetch(@json(route('prolongacion.turnos')) + '?fecha=' + encodeURIComponent(f.value) + (ag ? '&policia=' + encodeURIComponent(ag.value) : ''), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (i) {
                msg.textContent = i.turnos.length ? 'Turno en cuadrante: ' + i.turnos.map(function (t) { return t.label; }).join(', ') : 'Sin turno de trabajo en el cuadrante ese día.';
                msg.className = i.turnos.length ? 'form-help' : 'form-help turno-hint-warning';
                turnos = i.turnos;
                if (i.turnos.length === 1) sel.value = i.turnos[0].value;
                ponerInicio();
            });
    }
    f.addEventListener('change', cargar); if (ag) ag.addEventListener('change', cargar); cargar();
})();
</script>
@endpush
