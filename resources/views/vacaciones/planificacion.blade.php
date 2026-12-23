@extends('layouts.app')

@section('title', 'Planificar vacaciones · Policía Local de Sa Pobla')

@php
    $siguiente = collect($filas)->first();
@endphp

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Planificar vacaciones {{ $anio }}</h1>
            <p class="text-muted">Las vacaciones que introduces en nombre de un agente quedan aprobadas y aplicadas al guardarlas. Las que piden los agentes quedan pendientes: pulsa «Comprobar reglas y prioridades»
                y se revisan contra las reglas de vacaciones de Configuraciones en orden de prioridad (fecha de antigüedad si los dos la tienen; si a alguno le falta o coincide, número de agente más bajo)
                para resolverlas una a una. Al rechazar una, el agente recibe el aviso para introducir otras fechas.</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <a href="{{ route('vacaciones.planificacion', ['anio' => $anio - 1]) }}" class="btn btn-secondary">← {{ $anio - 1 }}</a>
            <a href="{{ route('vacaciones.planificacion', ['anio' => $anio + 1]) }}" class="btn btn-secondary">{{ $anio + 1 }} →</a>
            <a href="{{ route('vacaciones.index') }}" class="btn btn-volver">← Volver</a>
        </div>
    </div>

    <div class="card mb-4"><div class="card-body">
        <h2 style="margin:0 0 0.75rem;font-size:1.05rem">Introducir vacaciones de un agente</h2>
        <form method="POST" action="{{ route('vacaciones.planificacion.store') }}">
            @csrf
            <div class="form-group ancho-campo">
                <label class="form-label" for="p-agente">Agente</label>
                <select class="form-control" name="policia_id" id="p-agente" required>
                    <option value="">— Elige agente —</option>
                    @foreach ($agentes as $a)
                        <option value="{{ $a->id }}" @selected((string) old('policia_id') === (string) $a->id)>Nº {{ $a->numero_interno ?: $a->username }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>
                    @endforeach
                </select>
            </div>
            <p class="form-help" style="margin-top:0">Días sueltos o tramos (desde–hasta). Puedes poner varios del año y se introducen todos de una vez.</p>
            @include('partials.periodos-vacaciones', ['hoy' => $hoy, 'agente' => 'p-agente'])
            <input type="hidden" name="avisar_enviado" value="1">
            <label class="opcion-caja periodos-avisar">
                <input type="checkbox" name="avisar" value="1" @checked(old('avisar_enviado') ? old('avisar') : true)>
                <span><strong>Avisar al agente de que están aprobadas</strong><br><small class="text-muted">Le llega un solo aviso (campana y Telegram) con todos los tramos. Desmárcalo si prefieres decírselo en persona.</small></span>
            </label>
            <div class="form-actions"><button class="btn btn-primary" type="submit">Introducir vacaciones</button></div>
        </form>
        <p class="form-help" style="margin:0.5rem 0 0">Quedan aprobadas al momento. Antes se comprueban las reglas: cuadrante, días que le quedan, que no se solapen con otras suyas y el máximo por grupo (contando las ya aprobadas). Si algún tramo no cabe, no se guarda ninguno y se dice cuál.</p>
    </div></div>

    <div class="card"><div class="card-body">
        <div class="d-flex justify-content-between" style="flex-wrap:wrap;gap:0.75rem;align-items:center;margin-bottom:0.75rem">
            <h2 style="margin:0;font-size:1.05rem">Pendientes de {{ $anio }}: {{ count($filas) }} · ya aprobadas: {{ $aprobadas }}</h2>
            @if (count($filas))
                <a href="{{ route('vacaciones.planificacion', ['anio' => $anio, 'comprobar' => 1]) }}" class="btn btn-primary">Comprobar reglas y prioridades</a>
            @endif
        </div>
        @if ($comprobar && $siguiente)
            <p class="text-muted">Propuesta en orden de prioridad: cada una se mira contando las ya aprobadas y las que van delante y caben. Resuelve la primera; al aceptar o rechazar se recalcula el resto.</p>
        @endif
        <table class="table table-stack-mobile">
            <thead><tr>
                <th>Orden</th><th>Agente</th><th>Antigüedad</th><th>Periodo</th><th>Servicios</th>
                @if ($comprobar)<th>Propuesta</th><th></th>@endif
            </tr></thead>
            <tbody>
            @forelse ($filas as $f)
                @php
                    $s = $f['s'];
                    $a = substr($s->fecha_inicio, 0, 10);
                    $b = substr((string) ($s->fecha_fin ?: $a), 0, 10);
                    $esSiguiente = $comprobar && $siguiente && $siguiente['s']->id === $s->id;
                @endphp
                <tr @if ($esSiguiente) style="background:#eff6ff" @endif data-solicitud="{{ $s->id }}">
                    <td data-label="Orden">{{ $f['orden'] }}.º</td>
                    <td data-label="Agente">Nº {{ $f['agente']?->numero_interno ?: '—' }}{{ $f['agente']?->nombre ? ' · '.$f['agente']->nombre : '' }}</td>
                    <td data-label="Antigüedad">{{ $f['agente']?->fecha_antiguedad ? \App\Support\Fechas::corta(substr((string) $f['agente']->fecha_antiguedad, 0, 10)) : '—' }}</td>
                    <td data-label="Periodo"><a href="{{ route('vacaciones.show', $s->id) }}">{{ \App\Support\Fechas::corta($a) }}@if ($b !== $a) — {{ \App\Support\Fechas::corta($b) }}@endif</a>@if ($de = \App\Services\VacacionesService::deOtroAnio($s)) <span class="text-muted">· días {{ $de }}</span>@endif</td>
                    <td data-label="Servicios">{{ $s->dias_bloque ?: '—' }}</td>
                    @if ($comprobar)
                        <td data-label="Propuesta">
                            @if ($f['cabe'])
                                <span class="estado-ok"><x-icono nombre="check" /> Cabe: aceptar</span>
                            @else
                                <span class="estado-no"><x-icono nombre="cruz" /> No cabe: rechazar</span>
                                <div class="text-muted texto-peq">{{ $f['motivo'] }}</div>
                            @endif
                        </td>
                        <td data-label="">
                            @if ($esSiguiente)
                                <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-start">
                                    <form method="POST" action="{{ route('vacaciones.planificacion.aprobar', $s->id) }}" data-confirmar="¿Aceptar estas vacaciones? Se aplicarán en el cuadrante.">
                                        @csrf
                                        <button class="btn btn-sm {{ $f['cabe'] ? 'btn-primary' : 'btn-secondary' }}" type="submit">Aceptar</button>
                                    </form>
                                    <details class="accion-motivo" @if (! $f['cabe']) open @endif>
                                        <summary class="btn btn-sm btn-danger">Rechazar</summary>
                                        <form method="POST" action="{{ route('vacaciones.planificacion.rechazar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                                            @csrf
                                            <label class="form-label" for="motivo-{{ $s->id }}">Motivo (lo recibe el agente)</label>
                                            @include('partials.motivos-rechazo')
                                            <textarea class="form-control" id="motivo-{{ $s->id }}" name="motivo" rows="2" required>{{ $f['cabe'] ? '' : $f['motivo'] }}</textarea>
                                            <button class="btn btn-sm btn-danger" type="submit" style="margin-top:0.5rem">Confirmar rechazo</button>
                                        </div></form>
                                    </details>
                                </div>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $comprobar ? 7 : 5 }}">No hay vacaciones pendientes en {{ $anio }}.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div>
@endsection
