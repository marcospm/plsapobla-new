{{-- Editar y cancelar/deshacer: en la zona del agente si es suya; si no, en la de gestión. --}}
@if ($puedeEditar)<a href="{{ route('turnos-especificos.edit', $s->id) }}" class="btn btn-secondary">Editar</a>@endif
@if ($puedeCancelar)
    <details class="accion-motivo">
        <summary class="btn btn-outline-danger">{{ $s->estado === 'aprobada' ? 'Deshacer' : 'Eliminar solicitud' }}</summary>
        <form method="POST" action="{{ route('turnos-especificos.cancelar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
            @csrf
            <label class="form-label" for="m-canc">Motivo de la cancelación</label>
            <textarea class="form-control" id="m-canc" name="motivo" rows="2" required></textarea>
            <button class="btn btn-secondary" type="submit" style="margin-top:0.5rem">Confirmar cancelación</button>
        </div></form>
    </details>
@endif
