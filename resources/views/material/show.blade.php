@extends('layouts.app')

@section('title', 'Petición de '.$tipo.' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>Petición de {{ $tipo }} · Nº {{ $agente?->numero_interno }}</h1>
    <div class="card"><div class="card-body">
        <p><strong>Fecha:</strong> {{ \App\Support\Fechas::conDia($s->fecha) }} · @include('partials.estado', ['estado' => $s->estado])</p>
        <ul>@foreach (\App\Services\MaterialService::lineas($s) as $l)<li>{{ $l['cantidad'] }} × {{ $l['label'] }}{{ ! empty($l['talla']) ? ' ('.$l['talla'].')' : '' }}{{ ! empty($l['detalle']) ? ' – '.$l['detalle'] : '' }}</li>@endforeach</ul>
        @if ($s->observaciones)<p><strong>Observaciones:</strong> {{ $s->observaciones }}</p>@endif
        @if ($s->firmado_agente)
            <p class="text-muted">Firmada por el agente{{ $s->firmado_en ? ' el '.(new DateTimeImmutable($s->firmado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') : '' }}.</p>
        @endif
        @php
            $propia = (int) $s->solicitante_id === (int) auth()->id();
            $pendiente = $s->estado === 'pendiente_aprobacion';
        @endphp
        <x-pasos :pasos="\App\Support\TrazaSolicitud::pasos($s, 'El responsable de '.$tipo.' la aprueba')" class="cambio-pasos" />
        @if ($s->estado === 'aprobada' && $propia && ! $puedeCancelar)
            <p class="text-muted" id="aviso-deshacer">Ya está aprobada. Si necesitas deshacerla, pídeselo al administrador o a un responsable del cuadrante.</p>
        @endif
        @if ($s->motivo_rechazo)<p><strong>Motivo rechazo:</strong> {{ $s->motivo_rechazo }}</p>@endif
        <x-gestion>
            @if ($s->estado === 'pendiente_aprobacion' && $responsable)
                <form method="POST" action="{{ route('material.accion', [$tipo, $s->id, 'aprobar']) }}">@csrf<button class="btn btn-primary" type="submit">Aprobar</button></form>
                <details class="accion-motivo"><summary class="btn btn-danger">Rechazar</summary>
                    <form method="POST" action="{{ route('material.accion', [$tipo, $s->id, 'rechazar']) }}" class="card" style="margin-top:0.5rem"><div class="card-body">@csrf
                        @include('partials.motivos-rechazo')
                        <textarea class="form-control" name="motivo" rows="2" required placeholder="Motivo"></textarea><button class="btn btn-danger" type="submit" style="margin-top:0.5rem">Confirmar rechazo</button></div></form></details>
            @endif
            @if ($puedeCancelar && $pendiente && ! $propia)
                <form method="POST" action="{{ route('material.accion', [$tipo, $s->id, 'cancelar']) }}">@csrf<button class="btn btn-outline-danger" type="submit" data-confirmar="¿Cancelar esta petición? Se avisará al agente y al responsable." data-confirmar-peligro>Cancelar solicitud</button></form>
            @endif
            @if ($puedeCancelar && $s->estado === 'aprobada')
                <form method="POST" action="{{ route('material.accion', [$tipo, $s->id, 'cancelar']) }}">@csrf<button class="btn btn-outline-danger" type="submit" data-confirmar="¿Deshacer esta petición aprobada? Se avisará al agente y al responsable." data-confirmar-peligro>Deshacer</button></form>
            @endif
        </x-gestion>
        <div class="actions d-flex gap-2" style="margin-top:1rem;flex-wrap:wrap;align-items:flex-start">
            @if ($puedeCancelar && $pendiente && $propia)
                <form method="POST" action="{{ route('material.accion', [$tipo, $s->id, 'cancelar']) }}">@csrf<button class="btn btn-outline-danger" type="submit" data-confirmar="¿Retirar esta petición? Quedará cancelada y se avisará al responsable." data-confirmar-boton="Retirar" data-confirmar-peligro>Retirar solicitud</button></form>
            @endif
            <a href="{{ route('material.index', $tipo) }}" class="btn btn-volver" data-volver>← Volver</a>
        </div>
    </div></div>
</div>
@endsection
