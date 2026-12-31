<x-cabecera :titulo="'Turno extra · '.$item['municipio']" :volver="route('turnos-extra.index')" />
<div class="card mb-4"><div class="card-body">
    <p><strong>Fecha:</strong> {{ \App\Support\Fechas::conDia($item['fecha']) }}@if ($item['fechaFin'] !== $item['fecha']) – {{ \App\Support\Fechas::conDia($item['fechaFin']) }}@endif · {{ $item['horario'] }}</p>
    <p><strong>Motivo:</strong> {{ $item['motivo'] }}</p>
    <p><strong>Plazas:</strong> {{ count($item['asignados']) }} asignada(s) de {{ $item['plazas'] ?? 'sin límite' }} · {{ count($item['inscritos']) }} apuntado(s)</p>
    @if ($item['limite'])
        <div class="d-flex gap-2 flex-wrap items-center mb-2" id="te-plazo">
            <p class="mb-0"><strong>Apuntarse hasta:</strong> {{ (new DateTimeImmutable($item['limite']))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}@unless ($plazoAbierto) <span class="badge badge-secondary">Plazo terminado</span>@endunless</p>
            {{-- Cerrar ya el plazo para poder repartir, sin tener que cambiar la fecha. --}}
            @if ($plazoAbierto && ($puedeCerrarPlazo ?? false) && $item['estado'] === 'abierto')
                <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'cerrarplazo']) }}" data-confirmar="¿Cerrar ya el plazo que acaba el {{ \App\Services\PeriodosExtraService::dia($item['limite']) }}? {{ $delPlazo > 1 ? "Se cierra entero, con sus {$delPlazo} turnos. " : '' }}Nadie más podrá apuntarse ni cambiar su orden, y se avisará a los apuntados." data-confirmar-boton="Cerrar plazo">@csrf
                    <button class="btn btn-sm btn-gestion" type="submit">{{ $delPlazo > 1 ? "Cerrar plazo ({$delPlazo} turnos)" : 'Cerrar plazo' }}</button>
                </form>
            @endif
        </div>
    @endif
    <p><strong>Estado:</strong> <x-estado :valor="$item['estado']" />
        @if ($item['urgente'])<span class="badge badge-danger">Urgente</span>@endif
        @if ($item['yoAsignado'])<span class="badge badge-success">Estás asignado</span>@elseif ($item['yoInscrito'])<span class="badge badge-warning">Estás apuntado</span>@endif
    </p>
</div></div>
