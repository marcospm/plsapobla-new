{{-- El agente retira una hoja enviada que aún no se ha procesado: vuelve a borrador. --}}
<form method="POST" action="{{ route('hojas.cancelar', $h->id) }}" data-confirmar="¿Cancelar el envío de esta hoja? Volverá a borrador, con lo que has escrito, y la tendrás pendiente de enviar." data-confirmar-boton="Cancelar envío" data-confirmar-peligro>
    @csrf
    <button class="btn {{ $clase }} btn-outline-danger" type="submit">Cancelar envío</button>
</form>
