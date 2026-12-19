{{-- Rechazar y cancelar/deshacer un cambio (en la zona del agente o en la de gestión, según quién lo mire). --}}
@if ($puedeRechazar)
    <details class="accion-motivo">
        <summary class="btn btn-danger">Rechazar</summary>
        <form method="POST" action="{{ route('cambios.rechazar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
            @csrf
            <label class="form-label" for="motivo-rechazo">Motivo del rechazo</label>
            @include('partials.motivos-rechazo')
            <textarea class="form-control" id="motivo-rechazo" name="motivo" rows="2" required></textarea>
            <button class="btn btn-danger" type="submit" style="margin-top:0.5rem">Confirmar rechazo</button>
        </div></form>
    </details>
@endif
@if ($puedeCancelar)
    {{-- Quien lo propuso y aún no está aplicado lo retira, como el resto de solicitudes. --}}
    @php $retira = $s->estado !== 'aprobada' && (int) $s->solicitante_id === (int) auth()->id(); @endphp
    <form method="POST" action="{{ route('cambios.cancelar', $s->id) }}"
          data-confirmar="{{ $s->estado === 'aprobada' ? '¿Deshacer el cambio? El cuadrante volverá a como estaba.' : ($retira ? '¿Retirar esta solicitud? Quedará cancelada.' : '¿Cancelar esta solicitud?') }}" data-confirmar-peligro>
        @csrf<button class="btn btn-outline-danger" type="submit">{{ $s->estado === 'aprobada' ? 'Deshacer cambio' : ($retira ? 'Retirar solicitud' : 'Cancelar solicitud') }}</button>
    </form>
@endif
