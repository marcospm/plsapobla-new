@extends('layouts.app')

@php
    $titulo = ['nuevo' => 'Reportar horas de especialidad', 'asignar' => 'Asignar turno específico', 'editar' => 'Editar turno específico'][$modo];
    $accion = ['nuevo' => route('turnos-especificos.store'), 'asignar' => route('turnos-especificos.asignar'), 'editar' => $s ? route('turnos-especificos.update', $s->id) : ''][$modo];
    $min = $s ? (int) $s->minutos : null;
@endphp

@section('title', $titulo.' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>{{ $titulo }}</h1>
    @if ($modo === 'nuevo')
        <p class="text-muted">Se reporta cuando el turno ya se ha hecho, dentro de las {{ app(\App\Support\Reglas::class)->turnoEspecifico()['maxHorasPlazoSolicitud'] }} horas siguientes al fin de tu último turno de ese día (la cifra se cambia en Configuraciones). Queda pendiente hasta que la apruebe tu responsable, un administrador o un responsable del cuadrante (estos dos también pueden aprobar la suya).</p>
        <div class="alert alert-info" id="aviso-plazo">
            @forelse ($enPlazo as $p)
                @if ($loop->first)<strong>Aún estás a tiempo de reportar horas del:</strong><ul style="margin:0.25rem 0 0">@endif
                <li>{{ \App\Support\Fechas::corta($p['fecha']) }}: hasta el {{ $p['limite']->format('d/m/Y H:i') }}</li>
                @if ($loop->last)</ul>@endif
            @empty
                Ahora mismo no tienes ningún día de trabajo dentro de plazo para reportar horas.
            @endforelse
        </div>
    @endif
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ $accion }}" id="ts-form">
            @csrf
            @if ($modo === 'asignar')
                <div class="form-group">
                    <label class="form-label" for="ts-agente">Agente</label>
                    <select class="form-control" id="ts-agente" name="policia_id" required>
                        <option value="">— Elige agente —</option>
                        @foreach ($agentes as $a)<option value="{{ $a->id }}" @selected(old('policia_id') == $a->id)>Nº {{ $a->numero_interno }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>@endforeach
                    </select>
                    <p class="form-help" id="ts-agente-ayuda">Se registra en nombre del agente: queda aprobado al guardarlo y se le avisa. El administrador y los responsables del cuadrante pueden elegir a cualquier agente con especialidad; el responsable del agente, solo a los que dependen de él.</p>
                    @if (! count($agentes))<p class="form-help">Ningún agente de tu equipo tiene especialidades asignadas.</p>@endif
                </div>
            @endif
            <div class="form-group">
                <label class="form-label" for="ts-esp">Especialidad</label>
                <select class="form-control" id="ts-esp" name="especialidad_id" required>
                    @foreach ($especialidades as $e)<option value="{{ $e->id }}" @selected(old('especialidad_id', $s->especialidad_id ?? null) == $e->id)>{{ $e->nombre }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="ts-fecha">Fecha</label>
                <input class="form-control" type="date" id="ts-fecha" name="fecha" required value="{{ old('fecha', $s ? substr($s->fecha, 0, 10) : '') }}" @if ($modo === 'nuevo') max="{{ \App\Support\Fechas::hoy() }}" @endif>
            </div>
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group" style="max-width:9rem"><label class="form-label" for="ts-h">Horas</label><input class="form-control" type="number" min="0" max="{{ app(\App\Support\Reglas::class)->maxHorasPosible() }}" step="1" id="ts-h" name="horas" value="{{ old('horas', $min !== null ? intdiv($min, 60) : '') }}"></div>
                <div class="form-group" style="max-width:9rem"><label class="form-label" for="ts-m">Minutos</label><input class="form-control" type="number" min="0" max="59" step="1" id="ts-m" name="minutos" value="{{ old('minutos', $min !== null ? $min % 60 : '') }}"></div>
            </div>
            <div class="form-group">
                <label class="form-label" for="ts-motivo">Detalle (opcional)</label>
                <textarea class="form-control" id="ts-motivo" name="motivo" rows="2" maxlength="1000">{{ old('motivo', $s->motivo ?? '') }}</textarea>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Guardar</button>
                <a href="{{ $s ? route('turnos-especificos.show', $s->id) : route('turnos-especificos.index') }}" class="btn btn-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var ag = document.getElementById('ts-agente'), esp = document.getElementById('ts-esp'), mapa = @json($mapa);
    if (ag && esp) {
        var f2 = function () {
            var ok = mapa[ag.value] || [];
            Array.prototype.forEach.call(esp.options, function (o) { o.hidden = ag.value && ok.indexOf(Number(o.value)) < 0; });
            if (esp.selectedOptions[0] && esp.selectedOptions[0].hidden) { var v = Array.prototype.find.call(esp.options, function (o) { return !o.hidden; }); esp.value = v ? v.value : ''; }
        };
        ag.addEventListener('change', f2); f2();
    }
})();
</script>
@endpush
