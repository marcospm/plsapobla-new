{{--
    Editar / retirar / cancelar / deshacer de una solicitud. $parte = 'gestion' o 'agente':
    lo propio pendiente es del agente (editar y «Retirar solicitud», sin motivo); lo de otros, o deshacer
    una aprobada, es de gestión y pide motivo (le llega al agente).
--}}
@php
    $enGestion = $parte === 'gestion';
    $editarAqui = $puedeEditar && $enGestion === ! $propia;
    $retirarAqui = $puedeCancelar && ! $enGestion && $propia && ! $aprobada;
    $cancelarAqui = $puedeCancelar && $enGestion && (! $propia || $aprobada);
@endphp
@if ($editarAqui)
    <a href="{{ route($ruta.'.edit', $s->id) }}" class="btn btn-secondary">Editar</a>
    @if (!empty($cfg['eliminar']) && auth()->user()->gestionaCuadrante() && ! $aprobada)
        <form method="POST" action="{{ route($ruta.'.destroy', $s->id) }}" data-confirmar="¿Eliminar esta solicitud? No se puede deshacer." data-confirmar-peligro>
            @csrf
            <button class="btn btn-danger" type="submit">Eliminar</button>
        </form>
    @endif
@endif
@if ($retirarAqui)
    <form method="POST" action="{{ route($ruta.'.cancelar', $s->id) }}" data-confirmar="¿Retirar esta solicitud? Quedará cancelada y ya no se podrá aprobar." data-confirmar-boton="Retirar" data-confirmar-peligro>
        @csrf
        <button class="btn btn-outline-danger" type="submit">Retirar solicitud</button>
    </form>
@endif
@if ($cancelarAqui)
    <details class="accion-motivo">
        <summary class="btn btn-outline-danger">{{ $aprobada ? 'Deshacer' : 'Cancelar solicitud' }}</summary>
        <form method="POST" action="{{ route($ruta.'.cancelar', $s->id) }}" class="card" style="margin-top:0.5rem"
              data-confirmar="{{ $aprobada ? $cfg['confirmarCancelarAprobada'] : '¿Cancelar esta solicitud? Se avisará al agente.' }}" data-confirmar-peligro><div class="card-body">
            @csrf
            <label class="form-label" for="motivo-cancelacion">Motivo (le llega al agente)</label>
            <textarea class="form-control" id="motivo-cancelacion" name="motivo" rows="2" required></textarea>
            <button class="btn btn-secondary" type="submit" style="margin-top:0.5rem">{{ $aprobada ? 'Confirmar y deshacer' : 'Confirmar cancelación' }}</button>
        </div></form>
    </details>
@endif
