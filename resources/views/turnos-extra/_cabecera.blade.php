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
                <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'cerrarplazo']) }}" data-confirmar="¿Cerrar ya el periodo de inscripción? Nadie más podrá apuntarse y podrás asignar las plazas entre los apuntados." @if ($alCerrar ?? null) data-confirmar-plantilla="te-al-cerrar" @endif @if ($alCerrar['agentes'] ?? []) data-confirmar-boton="Cerrar igualmente" data-confirmar-no="No cerrar" data-confirmar-peligro @else data-confirmar-boton="Cerrar periodo" @endif>@csrf
                    @if ($alCerrar ?? null)<template id="te-al-cerrar">@include('turnos-extra._aparte', ['aparte' => $alCerrar])</template>@endif
                    <button class="btn btn-sm btn-gestion" type="submit">Cerrar periodo de inscripción</button>
                </form>
            @endif
        </div>
    @endif
    <p><strong>Estado:</strong> <x-estado :valor="$item['estado']" />
        @if ($item['urgente'])<span class="badge badge-danger">Urgente</span>@endif
        @if ($item['yoAsignado'])<span class="badge badge-success">Estás asignado</span>@elseif ($item['yoInscrito'])<span class="badge badge-warning">Estás apuntado</span>@endif
    </p>
</div></div>
