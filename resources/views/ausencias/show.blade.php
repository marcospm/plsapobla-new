@extends('layouts.app')

@section('title', $cfg['corto'].' · Policía Local de Sa Pobla')

@php
    $resuelta = in_array($s->estado, ['aprobada', 'rechazada', 'cancelada'], true);
    $aprobada = $s->estado === 'aprobada';
    $rango = $cfg['modo'] === 'rango';
    $ruta = $cfg['ruta'];
    $pendiente = $s->estado === 'pendiente_aprobacion';
    $cerrada = in_array($s->estado, ['rechazada', 'cancelada'], true);
    $paso = fn (bool $hecho) => $hecho ? 'hecho' : ($cerrada ? 'cancelado' : ($pendiente ? 'actual' : 'pendiente'));
    if ($cfg['flujoAprobacion'] ?? false) {
        $pasos = [['texto' => 'Solicitud enviada', 'estado' => 'hecho'], ['texto' => 'El responsable aprueba y se aplica en el cuadrante', 'estado' => $paso($aprobada)]];
    } else {
        $pasos = [['texto' => 'Solicitud registrada', 'estado' => 'hecho'], ['texto' => 'El responsable (o un administrador o responsable del cuadrante) revisa y decide', 'estado' => $resuelta ? 'hecho' : $paso(false)],
            ['texto' => $cfg['aplicada'], 'estado' => $aprobada ? 'hecho' : ($cerrada ? 'cancelado' : 'pendiente')]];
    }
    if ($s->estado === 'rechazada') {
        $pasos[] = ['texto' => 'Rechazada', 'estado' => 'error'];
    } elseif ($s->estado === 'cancelada') {
        $pasos[] = ['texto' => 'Cancelada', 'estado' => 'error'];
    }
@endphp

@section('content')
<div class="container">
    <h1>{{ $cfg['corto'] }} · {{ $agente?->numero_interno ?: '—' }}</h1>
    @if ($puedeAprobar)
        <x-aviso tipo="accion" titulo="Acción requerida" class="aviso-arriba">Esta solicitud está pendiente: puedes aprobarla o rechazarla.</x-aviso>
    @endif
    <div class="card"><div class="card-body">
        @if ($rango)
            <p><strong>Desde:</strong> {{ \App\Support\Fechas::conDia($s->fecha_inicio) }}</p>
            <p><strong>Hasta:</strong> {{ \App\Support\Fechas::conDia($s->fecha_fin) }}</p>
        @else
            <p><strong>Fecha:</strong> {{ \App\Support\Fechas::conDia($s->fecha) }}
                @if (!empty($diaEspecial))<span class="badge-dia-especial" title="Marcado en Configuraciones → Festivos y eventos">★ {{ $diaEspecial }}</span>@endif
            </p>
            <p><strong>Turno:</strong> {{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}</p>
        @endif
        @if (isset($s->dias_bloque) && $s->dias_bloque)<p><strong>Servicios:</strong> {{ $s->dias_bloque }}</p>@endif
        @if (trim((string) ($s->motivo ?? '')) !== '')<p><strong>Motivo:</strong> {{ $s->motivo }}</p>@endif
        @if (!empty($prioridad))
            <p class="text-muted">Prioridad por antigüedad en este periodo: {{ $prioridad['rank'] }}.º de {{ $prioridad['total'] }}.</p>
        @endif
        <p><strong>Estado:</strong> @include('partials.estado', ['estado' => $s->estado])</p>
        <x-pasos :pasos="$pasos" class="cambio-pasos" />
        @if ($s->estado === 'pendiente_aprobacion' && !$puedeAprobar)
            <p class="text-muted">Tu solicitud está pendiente de revisión por el responsable.</p>
        @endif

        @if ($s->motivo_rechazo)<p><strong>Motivo rechazo:</strong> {{ $s->motivo_rechazo }}</p>@endif
        @if (!empty($s->motivo_cancelacion))<p><strong>Motivo cancelación:</strong> {{ $s->motivo_cancelacion }}</p>@endif
        @if ($avisos)
            <x-aviso tipo="aviso" titulo="Antes de aprobar"><ul>@foreach ($avisos as $a)<li>{{ $a }}</li>@endforeach</ul></x-aviso>
        @endif

        @php $propia = (int) $s->solicitante_id === (int) auth()->id(); @endphp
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
        </x-gestion>

        <div class="actions d-flex gap-2 flex-wrap items-start mt-4">
            @include('ausencias._editar-cancelar', ['parte' => 'agente'])
            <a href="{{ route($ruta.'.index') }}" class="btn btn-volver">← Volver</a>
        </div>
    </div></div>
</div>
@endsection
