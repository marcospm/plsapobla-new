@extends('layouts.app')

@section('title', 'Servicio especial · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera :titulo="'Servicio especial · Nº '.($agente?->numero_interno ?: '—')" :volver="route('turnos-especificos.index')" />
    @if ($soloLee && $s->estado === 'pendiente_aprobacion')
        <x-aviso tipo="info" titulo="Pendiente de aprobación" class="aviso-arriba">Es de un agente a tu cargo. Falta que lo apruebe el administrador o un responsable del cuadrante.</x-aviso>
    @endif
    <div class="card"><div class="card-body">
        <p><strong>Especialidad:</strong> {{ $esp }}</p>
        <p><strong>Fecha:</strong> {{ \App\Support\Fechas::conDia($s->fecha) }}</p>
        @if ($horario = \App\Services\ProlongacionService::horario($s))<p><strong>Horario:</strong> {{ $horario }}</p>@endif
        <p><strong>Duración:</strong> {{ \App\Services\ProlongacionService::duracion((int) $s->minutos) }}</p>
        @if ($s->motivo)<p><strong>Detalle:</strong> {{ $s->motivo }}</p>@endif
        <p><strong>Origen:</strong> {{ $s->origen === 'asignacion' ? 'Asignado por Nº '.($creador?->numero_interno ?: '—') : 'Comunicado por el agente' }}</p>
        <p><strong>Estado:</strong> @include('partials.estado', ['estado' => $s->estado])</p>
        @php $propia = (int) $s->solicitante_id === (int) auth()->id(); @endphp
        <x-pasos :pasos="\App\Support\TrazaSolicitud::pasos($s, 'El administrador o un responsable del cuadrante lo aprueba')" class="cambio-pasos" />
        @if ($s->estado === 'pendiente_aprobacion' && ! $puedeAprobar && ! $soloLee)
            <p class="text-muted">Pendiente de que la apruebe el administrador o un responsable del cuadrante.</p>
        @endif
        @if ($s->estado === 'aprobada' && $propia && ! $puedeCancelar)
            <p class="text-muted" id="aviso-deshacer">Ya está aprobado. Si necesitas deshacerlo, pídeselo al administrador o a un responsable del cuadrante.</p>
        @endif
        @if ($conHoja)
            <p id="hoja-horas"><strong>Hoja de horas extra:</strong> @include('hojas-horas-extra._estado', ['estado' => $hoja->estado ?? null])
                @if (! \App\Services\HojaHorasExtraService::rellenable($conHoja))<span class="text-muted">{{ \App\Services\HojaHorasExtraService::motivoTodaviaNo($conHoja) }}</span>@endif</p>
        @endif
        @if ($s->motivo_rechazo)<p><strong>Motivo rechazo:</strong> {{ $s->motivo_rechazo }}</p>@endif
        @if ($s->motivo_cancelacion)<p><strong>Motivo cancelación:</strong> {{ $s->motivo_cancelacion }}</p>@endif

        <x-gestion>
            @if ($puedeAprobar)
                <form method="POST" action="{{ route('turnos-especificos.aprobar', $s->id) }}">
                    @csrf
                    <button class="btn btn-primary" type="submit">Aprobar</button>
                </form>
                <details class="accion-motivo">
                    <summary class="btn btn-danger">Rechazar</summary>
                    <form method="POST" action="{{ route('turnos-especificos.rechazar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                        @csrf
                        <label class="form-label" for="m-rech">Motivo del rechazo</label>
                        @include('partials.motivos-rechazo')
                        <textarea class="form-control" id="m-rech" name="motivo" rows="2" required></textarea>
                        <button class="btn btn-danger" type="submit" style="margin-top:0.5rem">Confirmar rechazo</button>
                    </div></form>
                </details>
            @endif
            @unless ($propia)@include('turnos-especificos._editar-cancelar')@endunless
        </x-gestion>

        <div class="actions d-flex gap-2" style="margin-top:1rem;flex-wrap:wrap;align-items:flex-start">
            @if ($hoja && $hoja->estado !== 'borrador')
                <a href="{{ route('hojas.show', $hoja->id) }}" class="btn btn-secondary">Ver hoja de horas extra</a>
            @elseif ($conHoja && \App\Services\HojaHorasExtraService::rellenable($conHoja))
                <a href="{{ route('hojas.form', ['especifico', $s->id]) }}" class="btn btn-primary">Rellenar hoja de horas extra</a>
            @endif
            @if ($propia)@include('turnos-especificos._editar-cancelar')@endif
        </div>
    </div></div>
</div>
@endsection
