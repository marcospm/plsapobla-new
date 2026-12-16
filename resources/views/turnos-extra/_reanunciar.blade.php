{{-- Plazas libres: el responsable decide si vuelve a avisar a toda la plantilla (no se hace solo al desasignar). --}}
@if ($puedeReanunciar)
    @php $conPlazo = $conPlazo ?? false; @endphp
    <div class="alert alert-warning d-flex gap-2 mb-4" style="align-items:center;flex-wrap:wrap;justify-content:space-between">
        <span>{{ $plazasLibres === null ? 'Este turno sigue abierto' : ($plazasLibres === 1 ? 'Queda 1 plaza libre' : "Quedan {$plazasLibres} plazas libres") }}. Si quieres que la plantilla vuelva a recibir el aviso para apuntarse (en la app y por Telegram), pulsa el botón. Al desasignar a alguien no se avisa a nadie más que a esa persona.@if ($conPlazo && ! $plazoAbierto) El plazo para apuntarse ya terminó: pon uno nuevo para volver a publicarlo.@endif</span>
        <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'reanunciar']) }}" class="d-flex gap-2" style="align-items:flex-end;flex-wrap:wrap">@csrf {!! $hidden ?? '' !!}
            @if ($conPlazo)
                <div><label class="form-label" for="te-replazo" style="margin:0">{{ $plazoAbierto ? 'Nuevo plazo (opcional)' : 'Nuevo plazo para apuntarse' }}</label>
                    <input class="form-control" type="datetime-local" id="te-replazo" name="inscripcion_hasta" @unless ($plazoAbierto) required @endunless></div>
            @endif
            <button class="btn btn-primary con-escudo" type="submit" onclick="return confirm('¿Avisar de nuevo a toda la plantilla (app y Telegram) para que se apunte?')">Avisar de nuevo a la plantilla</button>
        </form>
    </div>
@endif
