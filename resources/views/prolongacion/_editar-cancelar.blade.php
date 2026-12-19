{{--
    Editar y retirar/cancelar/deshacer: en la zona del agente si es suya; si no, en la de gestión.
    Lo propio pendiente se retira sin motivo; lo de otros o lo aprobado pide motivo (le llega al agente).
    $ruta: prolongacion | turnos-especificos.
--}}
@php $retirar = $propia && $s->estado === 'pendiente_aprobacion'; @endphp
@if ($puedeEditar)<a href="{{ route($ruta.'.edit', $s->id) }}" class="btn btn-secondary">Editar</a>@endif
@if ($puedeCancelar && $retirar)
    <form method="POST" action="{{ route($ruta.'.cancelar', $s->id) }}" data-confirmar="¿Retirar esta solicitud? Quedará cancelada y ya no se podrá aprobar." data-confirmar-boton="Retirar" data-confirmar-peligro>
        @csrf
        <button class="btn btn-outline-danger" type="submit">Retirar solicitud</button>
    </form>
@elseif ($puedeCancelar)
    <details class="accion-motivo">
        <summary class="btn btn-outline-danger">{{ $s->estado === 'aprobada' ? 'Deshacer' : 'Cancelar solicitud' }}</summary>
        <form method="POST" action="{{ route($ruta.'.cancelar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
            @csrf
            <label class="form-label" for="m-canc">Motivo (le llega al agente)</label>
            <textarea class="form-control" id="m-canc" name="motivo" rows="2" required></textarea>
            <button class="btn btn-secondary" type="submit" style="margin-top:0.5rem">{{ $s->estado === 'aprobada' ? 'Confirmar y deshacer' : 'Confirmar cancelación' }}</button>
        </div></form>
    </details>
@endif
