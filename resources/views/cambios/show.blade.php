@extends('layouts.app')

@section('title', 'Cambio de turno · Policía Local de Sa Pobla')

@php
    use App\Support\CuadranteMensual as CM;
    use App\Support\Fechas as F;
    [$etq, $cls] = \App\Services\CambioTurnoService::ESTADOS[$s->estado] ?? [$s->estado, 'badge-secondary'];
    $deshecha = $s->estado === 'cancelada' && (bool) ($s->deshecha ?? false);
    if ($deshecha) {
        [$etq, $cls] = ['Deshecho', 'badge-secondary'];
    }
    $lbl = fn ($t) => $t === 'libre' ? 'Libre' : CM::labelTurno($t);
    $paso2 = (bool) $s->aceptada_destinatario_en;
    $paso3 = $s->estado === 'aprobada' || $deshecha;
    // Sin paso del responsable: así está configurado y la solicitud no se quedó esperándolo (aceptada sin aplicar) ni la aprobó nadie.
    $dosPasos = ! $requiereResponsable && ! $aprobador && ! ($paso2 && ! $paso3);
    $cerrada = in_array($s->estado, ['cancelada', 'rechazada'], true);
    // Estilo de un paso: hecho (verde), no llegó a darse por cancelación o rechazo (tachado y gris) o pendiente.
    $estiloPaso = fn (bool $hecho) => $hecho ? 'color:#166534' : ($cerrada ? 'color:#6b7280;text-decoration:line-through' : '');
    $marcaPaso = fn (bool $hecho, int $n) => $hecho ? '✓' : ($cerrada ? '–' : "{$n}.");
    $cuando = fn ($f) => $f ? ' · '.F::conDia(substr((string) $f, 0, 10)).' '.substr((string) $f, 11, 5) : '';
@endphp

@section('content')
<div class="container">
    <h1>Cambio de turno #{{ $s->id }}</h1>
    <div class="card"><div class="card-body">
        <p><strong>Estado:</strong> <span class="badge {{ $cls }}">{{ $etq }}</span></p>
        <div class="d-flex gap-2" style="flex-wrap:wrap;margin:1rem 0">
            <div class="card" style="flex:1 1 16rem"><div class="card-body">
                <h3 style="margin:0 0 0.5rem;font-size:1rem">Nº {{ $sol?->numero_interno }} (solicitante)</h3>
                <p style="margin:0">Cede: <strong>{{ $lbl($s->turno_solicitante) }}</strong> · {{ F::conDia($s->fecha_solicitante) }}</p>
                <p style="margin:0">Recibe: <strong>{{ $lbl($s->turno_destinatario) }}</strong> · {{ F::conDia($s->fecha_destinatario) }}</p>
            </div></div>
            <div class="card" style="flex:1 1 16rem"><div class="card-body">
                <h3 style="margin:0 0 0.5rem;font-size:1rem">Nº {{ $dest?->numero_interno }} (compañero)</h3>
                <p style="margin:0">Cede: <strong>{{ $lbl($s->turno_destinatario) }}</strong> · {{ F::conDia($s->fecha_destinatario) }}</p>
                <p style="margin:0">Recibe: <strong>{{ $lbl($s->turno_solicitante) }}</strong> · {{ F::conDia($s->fecha_solicitante) }}</p>
            </div></div>
        </div>
        @if (trim((string) $s->motivo) !== '')<p><strong>Motivo:</strong> {{ $s->motivo }}</p>@endif
        <ol class="cambio-pasos" style="margin:1rem 0;padding-left:0;list-style:none;line-height:1.6">
            <li style="color:#166534">✓ Propuesta enviada</li>
            @if ($dosPasos)
            <li style="{{ $estiloPaso($paso3) }}">{{ $marcaPaso($paso3, 2) }} El compañero acepta y se aplica en el cuadrante @if ($s->estado === 'pendiente_destinatario')<em>(en curso)</em>@endif</li>
            @else
            <li style="{{ $estiloPaso($paso2) }}">{{ $marcaPaso($paso2, 2) }} El compañero acepta @if ($s->estado === 'pendiente_destinatario')<em>(en curso)</em>@endif</li>
            <li style="{{ $estiloPaso($paso3) }}">{{ $marcaPaso($paso3, 3) }} Un responsable aprueba y se aplica en el cuadrante
                @if ($s->estado === 'pendiente_aprobaciones')<em>(en curso)</em>@endif
                @if ($aprobador)<span class="text-muted"> · aprobado por Nº {{ $aprobador->numero_interno }}</span>@endif
            </li>
            @endif
            @if ($s->estado === 'rechazada')
            <li style="color:#b91c1c">✗ Rechazado @if ($rechazador)por Nº {{ $rechazador->numero_interno }}@endif<span class="text-muted">{{ $cuando($s->rechazada_en) }}</span></li>
            @elseif ($deshecha)
            <li style="color:#b91c1c">↩ Deshecho @if ($cancelador)por Nº {{ $cancelador->numero_interno }}@endif<span class="text-muted">{{ $cuando($s->cancelada_en ?? null) }}</span>: el cuadrante volvió a como estaba</li>
            @elseif ($s->estado === 'cancelada')
            <li style="color:#b91c1c">✗ Cancelado @if ($cancelador)por Nº {{ $cancelador->numero_interno }}@endif<span class="text-muted">{{ $cuando($s->cancelada_en ?? null) }}</span>: no se llegó a aplicar</li>
            @endif
        </ol>
        @if ($s->motivo_rechazo)<p><strong>Motivo del rechazo:</strong> {{ $s->motivo_rechazo }}</p>@endif
        @if ($puedeAceptar || $puedeAprobar)
            <div class="alert" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;padding:0.85rem 1rem;border-radius:8px;margin:1rem 0">
                <strong>Acción requerida:</strong> {{ $puedeAceptar ? 'tu compañero te propone este intercambio.' : 'el compañero ya ha aceptado; falta tu aprobación.' }}
            </div>
        @endif

        @php
            // Uno de los dos agentes actúa como agente; cualquier otro (responsable, admin…) gestiona.
            $interesado = in_array((int) auth()->id(), [(int) $s->solicitante_id, (int) $s->destinatario_id], true);
        @endphp
        <x-gestion>
            @if ($puedeAprobar)
                <form method="POST" action="{{ route('cambios.aprobar', $s->id) }}" onsubmit="return confirm('¿Aprobar el cambio? Se aplicará en el cuadrante.')">@csrf<button class="btn btn-primary" type="submit">Aprobar y aplicar</button></form>
            @endif
            @unless ($interesado)
                @include('cambios._rechazar-cancelar')
            @endunless
        </x-gestion>

        <div class="actions d-flex gap-2" style="margin-top:1rem;flex-wrap:wrap;align-items:flex-start">
            @if ($puedeAceptar)
                <form method="POST" action="{{ route('cambios.aceptar', $s->id) }}" onsubmit="return confirm(@js($dosPasos ? '¿Aceptar el intercambio? Se aplicará en el cuadrante.' : '¿Aceptar el intercambio?'))">@csrf<button class="btn btn-primary" type="submit">Aceptar</button></form>
            @endif
            @if ($interesado)
                @include('cambios._rechazar-cancelar')
            @endif
            <a href="{{ route('cambios.index') }}" class="btn btn-volver">← Volver</a>
        </div>
        @if ($interesado && $s->estado === 'aprobada' && ! $puedeCancelar)
            <p class="text-muted" id="aviso-deshacer" style="margin:0.75rem 0 0">Este cambio ya está aprobado y aplicado. Si os arrepentís, pedid al administrador o a un responsable del cuadrante que lo deshaga.</p>
        @endif
    </div></div>
</div>
@endsection
