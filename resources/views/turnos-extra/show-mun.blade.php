@extends('layouts.app')

@section('title', 'Turno extra · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    @include('turnos-extra._cabecera')
    @include('turnos-extra._no-tocado')
    @include('turnos-extra._reanunciar', ['conPlazo' => true])

    <div class="actions d-flex gap-2 mb-4" style="flex-wrap:wrap;align-items:flex-start">
        @if ($mia && $mia->estado === 'asignado')
            <p class="alert alert-info" style="margin:0">Si necesitas cambiar tu turno extra asignado, habla con el responsable del cuadrante.</p>
        @elseif ($mia && $mia->estado === 'inscrito')
            <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'desapuntarse']) }}">@csrf<button class="btn btn-secondary" type="submit">Desapuntarme</button></form>
        @elseif ($mia && $mia->estado === 'rechazado')
            <p class="alert alert-warning" style="margin:0">Tu inscripción no fue seleccionada.</p>
        @elseif ($estado === 'abierto' && ! $empezado)
            @if (! $plazoAbierto)
                <p class="text-muted">El plazo para apuntarse ha terminado.</p>
            @elseif ($miBloqueo)
                <p class="alert alert-warning" style="margin:0">{{ $miBloqueo }}</p>
            @else
                <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'apuntarse']) }}">@csrf<button class="btn btn-primary" type="submit">Apuntarme</button></form>
            @endif
        @endif
        @if ($semana === null && ! $empezado && ! auth()->user()->esCuentaAdmin())
            <a href="{{ route('turnos-extra.show', [$ref, 'semana' => 1]) }}#mi-semana" class="btn btn-secondary">Ver mi semana en el cuadrante</a>
        @endif
    </div>
    @if ($semana !== null)
        @include('turnos-extra._mi-semana')
    @endif

    <div class="card mb-4"><div class="card-body">
        <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Asignados</h2>
        @forelse ($g['asignadas'] as $v)
            <div class="d-flex gap-2" style="align-items:center;flex-wrap:wrap;margin-bottom:0.4rem">
                <span>Nº {{ $nums[$v->policia_asignado_id] ?? $v->policia_asignado_id }}</span>
                @include('turnos-extra._fuera-de-orden')
                @if ($puedeAsignar)
                    <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'desasignar']) }}">@csrf
                        <input type="hidden" name="inscripcion_id" value="{{ $v->id }}">
                        <button class="btn btn-sm btn-gestion" type="submit" data-confirmar="¿Desasignar a este agente?" data-confirmar-peligro>Desasignar</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="text-muted" style="margin:0">Todavía nadie.</p>
        @endforelse
    </div></div>

    @include('turnos-extra._candidatos', ['oculto' => '', 'rechazados' => array_map(fn ($i) => $nums[$i] ?? $i, $g['rechazados'])])

    @if ($puedeApuntarOtros && $estado === 'abierto' && $plazoAbierto && ! $empezado)
        @include('turnos-extra._apuntar-otro', ['hidden' => '',
            'excluir' => $insc->whereIn('estado', ['inscrito', 'asignado', 'rechazado'])->map(fn ($i) => (int) $i->policia_id)->values()->all()])
    @endif

    @if ($estado !== 'abierto')
        @include('turnos-extra._snapshot', ['snap' => $g['snapshot']])
    @endif

    @if ($puedeAsignar || $puedeEditar)
        <div class="card card-gestion"><div class="card-body">
            <h2 style="font-size:1.05rem;margin:0 0 0.75rem;color:var(--gestion-oscuro)"><span class="etiqueta-gestion">Gestión</span> Administración y responsables</h2>
            <div class="actions d-flex gap-2" style="flex-wrap:wrap;align-items:flex-start">
                @if ($puedeAsignar && $t->activo)
                    @include('turnos-extra._urgencia')
                    @if ($t->plazas === null && ! $t->cubierto_en)
                        <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'cubrir']) }}">@csrf
                            <button class="btn btn-secondary" type="submit" data-confirmar="¿Dar el turno por cubierto?">Marcar cubierto</button>
                        </form>
                    @endif
                @endif
                @if ($puedeEditar)
                    <a href="{{ route('turnos-extra.edit', $ref) }}" class="btn btn-secondary">Editar</a>
                    @if ($t->activo)
                        <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'cerrar']) }}">@csrf
                            <button class="btn btn-danger" type="submit" data-confirmar="¿Cerrar la convocatoria? No se admitirán más inscripciones." data-confirmar-peligro>Cerrar convocatoria</button>
                        </form>
                    @endif
                @endif
            </div>
        </div></div>
    @endif
</div>
@endsection
