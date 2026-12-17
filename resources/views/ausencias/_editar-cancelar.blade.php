{{--
    Editar / eliminar / deshacer de una solicitud. $parte = 'gestion' o 'agente':
    lo propio pendiente es del agente; lo de otros, o deshacer una aprobada, es de gestión.
--}}
@php
    $enGestion = $parte === 'gestion';
    $editarAqui = $puedeEditar && $enGestion === ! $propia;
    $cancelarAqui = $puedeCancelar && $enGestion === (! $propia || $aprobada);
@endphp
@if ($editarAqui)
    <a href="{{ route($ruta.'.edit', $s->id) }}" class="btn btn-secondary">Editar</a>
    @if (!empty($cfg['eliminar']))
        <form method="POST" action="{{ route($ruta.'.destroy', $s->id) }}" data-confirmar="¿Eliminar esta solicitud? No se puede deshacer." data-confirmar-peligro>
            @csrf
            <button class="btn btn-danger" type="submit">Eliminar</button>
        </form>
    @endif
@endif
@if ($cancelarAqui)
    <details class="accion-motivo">
        <summary class="btn btn-outline-danger">{{ $aprobada ? 'Deshacer' : 'Eliminar solicitud' }}</summary>
        <form method="POST" action="{{ route($ruta.'.cancelar', $s->id) }}" class="card" style="margin-top:0.5rem"
              data-confirmar="{{ $aprobada ? $cfg['confirmarCancelarAprobada'] : '¿Eliminar esta solicitud?' }}" data-confirmar-peligro><div class="card-body">
            @csrf
            <label class="form-label" for="motivo-cancelacion">Motivo de la cancelación</label>
            <textarea class="form-control" id="motivo-cancelacion" name="motivo" rows="2" required></textarea>
            <button class="btn btn-secondary" type="submit" style="margin-top:0.5rem">Confirmar cancelación</button>
        </div></form>
    </details>
@endif
