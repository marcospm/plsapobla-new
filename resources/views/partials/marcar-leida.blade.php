{{-- «Marcar como leída»: esa solicitud deja de salirle en Inicio a quien la marca. $tipo (apartado) e $id. --}}
<form method="POST" action="{{ route('leidas.una', [$tipo, $id]) }}" class="marcar-leida">
    @csrf
    <button type="submit" class="btn btn-sm btn-volver">Marcar como leída</button>
</form>
