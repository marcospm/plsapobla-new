@extends('layouts.app')

@section('title', 'Prolongación · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera :titulo="'Prolongación · Nº '.($agente?->numero_interno ?: '—')" :volver="route('prolongacion.index')" />
    @if ($soloLee && $s->estado === 'pendiente_aprobacion')
        <x-aviso tipo="info" titulo="Pendiente de aprobación" class="aviso-arriba">Es de un agente a tu cargo. Falta que la apruebe el administrador o un responsable del cuadrante.</x-aviso>
    @endif
    <div class="card"><div class="card-body">
        <p><strong>Fecha:</strong> {{ \App\Support\Fechas::conDia($s->fecha) }} · {{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}</p>
        @if ($horario = \App\Services\ProlongacionService::horario($s))<p><strong>Horario:</strong> {{ $horario }}</p>@endif
        <p><strong>Duración:</strong> {{ \App\Services\ProlongacionService::duracion((int) $s->minutos) }}</p>
        <p><strong>Motivo:</strong> {{ $s->motivo }}</p>
        <p><strong>Origen:</strong> {{ $s->origen === 'asignacion' ? 'Asignada por Nº '.($creador?->numero_interno ?: '—') : 'Comunicada por el agente' }}</p>
        <p><strong>Estado:</strong> @include('partials.estado', ['estado' => $s->estado])</p>
        @if ($s->estado === 'aprobada')
            <p id="prolongacion-cuenta"><strong>Horas extra:</strong> {{ $s->cuenta_para_prioridad ? 'Cuenta para las horas extra' : 'No cuenta para las horas extra' }}</p>
        @endif
        @php $propia = (int) $s->solicitante_id === (int) auth()->id(); $ruta = 'prolongacion'; @endphp
        <x-pasos :pasos="\App\Support\TrazaSolicitud::pasos($s, 'El administrador o un responsable del cuadrante la aprueba')" class="cambio-pasos" />
        @if ($s->estado === 'pendiente_aprobacion' && ! $puedeAprobar)
            <p class="text-muted">Pendiente de que la apruebe el administrador o un responsable del cuadrante. Quien la apruebe decide si cuenta para las horas extra.</p>
        @endif
        @if ($s->estado === 'aprobada' && $propia && ! $puedeCancelar)
            <p class="text-muted" id="aviso-deshacer">Ya está aprobada. Si necesitas deshacerla, pídeselo al administrador o a un responsable del cuadrante.</p>
        @endif
        @if ($conHoja)
            <p id="hoja-horas"><strong>Hoja de horas extra:</strong> @include('hojas-horas-extra._estado', ['estado' => $hoja->estado ?? null])
                @if (! \App\Services\HojaHorasExtraService::rellenable($conHoja))<span class="text-muted">{{ \App\Services\HojaHorasExtraService::motivoTodaviaNo($conHoja) }}</span>@endif</p>
        @endif
        @if ($s->motivo_rechazo)<p><strong>Motivo rechazo:</strong> {{ $s->motivo_rechazo }}</p>@endif
        @if ($s->motivo_cancelacion)<p><strong>Motivo cancelación:</strong> {{ $s->motivo_cancelacion }}</p>@endif

        <x-gestion>
            @if ($puedeAprobar)
                <form method="POST" action="{{ route('prolongacion.aprobar', $s->id) }}" class="d-flex gap-2" style="align-items:center;flex-wrap:wrap">
                    @csrf
                    <input type="hidden" name="cuenta_para_prioridad" value="0">
                    <label class="d-flex gap-2" style="align-items:center;width:100%"><input type="checkbox" name="cuenta_para_prioridad" value="1" id="p-cuenta"> Cuenta para horas extra</label>
                    <p class="form-help" style="margin:0;width:100%">Normalmente no cuenta, porque suele ser por fuerza mayor. Márcalo solo si esta prolongación tiene que sumar en sus horas extra.</p>
                    <button class="btn btn-primary" type="submit">Aprobar</button>
                </form>
                <details class="accion-motivo">
                    <summary class="btn btn-danger">Rechazar</summary>
                    <form method="POST" action="{{ route('prolongacion.rechazar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                        @csrf
                        <label class="form-label" for="m-rech">Motivo del rechazo</label>
                        @include('partials.motivos-rechazo')
                        <textarea class="form-control" id="m-rech" name="motivo" rows="2" required></textarea>
                        <button class="btn btn-danger" type="submit" style="margin-top:0.5rem">Confirmar rechazo</button>
                    </div></form>
                </details>
            @endif
            @unless ($propia)@include('prolongacion._editar-cancelar')@endunless
        </x-gestion>

        <div class="actions d-flex gap-2" style="margin-top:1rem;flex-wrap:wrap;align-items:flex-start">
            @if ($hoja && $hoja->estado !== 'borrador')
                <a href="{{ route('hojas.show', $hoja->id) }}" class="btn btn-secondary">Ver hoja de horas extra</a>
            @elseif ($conHoja && \App\Services\HojaHorasExtraService::rellenable($conHoja))
                <a href="{{ route('hojas.form', ['prolongacion', $s->id]) }}" class="btn btn-primary">Rellenar hoja de horas extra</a>
            @endif
            @if ($propia)@include('prolongacion._editar-cancelar')@endif
        </div>
    </div></div>
</div>
@endsection
