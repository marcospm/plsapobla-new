@extends('layouts.app')

@section('title', $cfg['corto'].' · Policía Local de Sa Pobla')

@php
    $aprobada = $s->estado === 'aprobada';
    $rango = $cfg['modo'] === 'rango';
    $ruta = $cfg['ruta'];
    // Quién la registró, aprobó, rechazó, canceló o retiró, y cuándo (como en los cambios de turno).
    $pasos = \App\Support\TrazaSolicitud::pasos($s, 'El administrador o un responsable del cuadrante la aprueba y se aplica en el cuadrante');
@endphp

@section('content')
<div class="container">
    <h1>{{ $cfg['corto'] }} · {{ $agente?->numero_interno ?: '—' }}</h1>
    @if ($puedeAprobar)
        <x-aviso tipo="accion" titulo="Acción requerida" class="aviso-arriba">Esta solicitud está pendiente: puedes aprobarla o rechazarla.</x-aviso>
    @endif
    @if ($soloLee && $s->estado === 'pendiente_aprobacion')
        <x-aviso tipo="info" titulo="Pendiente de aprobación" class="aviso-arriba">Es de un agente a tu cargo. Falta que la apruebe el administrador o un responsable del cuadrante.</x-aviso>
    @endif
    <div class="card"><div class="card-body">
        @if (! empty($cfg['permiso']))
            <p id="permiso-tipo"><strong>Tipo de permiso:</strong> {{ app(\App\Services\PermisoService::class)->nombreTipo($s) }}</p>
        @endif
        @if ($rango)
            <p><strong>Desde:</strong> {{ \App\Support\Fechas::conDia($s->fecha_inicio) }}</p>
            <p><strong>Hasta:</strong> {{ \App\Support\Fechas::conDia($s->fecha_fin) }}</p>
        @else
            <p><strong>Fecha:</strong> {{ \App\Support\Fechas::conDia($s->fecha) }}
                @if (!empty($diaEspecial))<span class="badge-dia-especial" title="Marcado en Configuraciones → Festivos y eventos">★ {{ $diaEspecial }}</span>@endif
            </p>
            <p><strong>Turno:</strong> {{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}</p>
            @if ($cfg['anio'] ?? false)
                <p id="ap-anio"><strong>Año de los AP:</strong> {{ \App\Services\ApService::anioDe($s) }}</p>
            @endif
        @endif
        @if (isset($s->dias_bloque) && $s->dias_bloque)<p><strong>Servicios:</strong> {{ $s->dias_bloque }}</p>@endif
        @if (! empty($cfg['permiso']))
            <p id="permiso-documento"><strong>Documento:</strong>
                @if (! empty($s->documento_ruta))@if ($soloLee)adjuntado <span class="text-muted">(lo ven el agente y quien aprueba)</span>@else<a href="{{ route('permisos.documento', $s->id) }}">{{ $s->documento_nombre ?: 'Descargar' }}</a>@endif @else<span class="text-muted">sin documento</span>@endif</p>
            @if (trim((string) ($s->motivo ?? '')) !== '')<p><strong>{{ empty($s->documento_ruta) ? 'Por qué no hay documento' : 'Motivo' }}:</strong> {{ $s->motivo }}</p>@endif
        @elseif (trim((string) ($s->motivo ?? '')) !== '')<p><strong>Motivo:</strong> {{ $s->motivo }}</p>@endif
        @if (trim((string) ($s->excepcion_union ?? '')) !== '')<p id="excepcion-union"><strong>Registrado con más de 2 AP unidos (Art. 42 bis.3). Justificación:</strong> {{ $s->excepcion_union }}</p>@endif
        @if (!empty($prioridad))
            <p class="text-muted">Prioridad por antigüedad en este periodo: {{ $prioridad['rank'] }}.º de {{ $prioridad['total'] }}.</p>
        @endif
        <p><strong>Estado:</strong> @include('partials.estado', ['estado' => $s->estado])</p>
        <x-pasos :pasos="$pasos" class="cambio-pasos" />
        @php $propia = (int) $s->solicitante_id === (int) auth()->id(); @endphp
        @if ($s->estado === 'pendiente_aprobacion' && !$puedeAprobar && $propia)
            <p class="text-muted">Tu solicitud está pendiente de que la revise el administrador o un responsable del cuadrante. Mientras tanto puedes editarla o retirarla.</p>
        @endif
        @if ($aprobada && $propia && ! $puedeCancelar)
            <p class="text-muted" id="aviso-deshacer">Ya está aprobada y aplicada. Si necesitas deshacerla, pídeselo al administrador o a un responsable del cuadrante.</p>
        @endif

        @if ($s->motivo_rechazo)<p><strong>Motivo rechazo:</strong> {{ $s->motivo_rechazo }}</p>@endif
        @if (!empty($s->motivo_cancelacion))<p><strong>Motivo cancelación:</strong> {{ $s->motivo_cancelacion }}</p>@endif
        @if ($avisos)
            <x-aviso tipo="aviso" titulo="Antes de aprobar"><ul>@foreach ($avisos as $a)<li>{{ $a }}</li>@endforeach</ul></x-aviso>
        @endif

        {{-- Lo que hace quien gestiona (aprobar, rechazar y tocar solicitudes de otros) va aparte del agente. --}}
        <x-gestion>
            @if ($puedeAprobar)
                <form method="POST" action="{{ route($ruta.'.aprobar', $s->id) }}"
                      data-confirmar="{{ $avisos ? $cfg['confirmarAprobar']."\n\nAvisos:\n- ".implode("\n- ", $avisos) : $cfg['confirmarAprobar'] }}" data-confirmar-boton="Aprobar">
                    @csrf
                    <button class="btn btn-primary" type="submit">{{ ($cfg['flujoAprobacion'] ?? false) ? 'Aprobar y aplicar' : 'Aprobar' }}</button>
                </form>
                <details class="accion-motivo">
                    <summary class="btn btn-danger">Rechazar</summary>
                    <form method="POST" action="{{ route($ruta.'.rechazar', $s->id) }}" class="card mt-2"><div class="card-body">
                        @csrf
                        <label class="form-label" for="motivo-rechazo">Motivo del rechazo</label>
                        @include('partials.motivos-rechazo')
                        <textarea class="form-control" id="motivo-rechazo" name="motivo" rows="2" required></textarea>
                        <button class="btn btn-danger mt-2" type="submit">Confirmar rechazo</button>
                    </div></form>
                </details>
            @endif
            @include('ausencias._editar-cancelar', ['parte' => 'gestion'])
            @if (($cfg['anio'] ?? false) && auth()->user()->gestionaCuadrante() && $s->fecha && in_array($s->estado, ['pendiente_aprobacion', 'aprobada'], true))
                {{-- Cambiar el año también con el AP aprobado: así uno que se arrastra del año pasado no gasta días del nuevo. --}}
                <details class="accion-motivo" id="cambiar-anio">
                    <summary class="btn btn-secondary">Cambiar año</summary>
                    <form method="POST" action="{{ route('ap.anio', $s->id) }}" class="card mt-2"><div class="card-body">
                        @csrf
                        <label class="form-label" for="ap-anio-nuevo">Año de los AP</label>
                        <select class="form-control" id="ap-anio-nuevo" name="anio">
                            @foreach (\App\Services\ApService::aniosPosibles(substr((string) $s->fecha, 0, 10)) as $y)
                                <option value="{{ $y }}" @selected($y === \App\Services\ApService::anioDe($s))>{{ $y }}</option>
                            @endforeach
                        </select>
                        <p class="form-help">Descuenta un día de AP de ese año y no del otro. No cambia nada del cuadrante.</p>
                        <button class="btn btn-primary mt-2" type="submit">Guardar año</button>
                    </div></form>
                </details>
            @endif
        </x-gestion>

        <div class="actions d-flex gap-2 flex-wrap items-start mt-4">
            @include('ausencias._editar-cancelar', ['parte' => 'agente'])
            <a href="{{ route($ruta.'.index') }}" class="btn btn-volver">← Volver</a>
        </div>
    </div></div>
</div>
@endsection
