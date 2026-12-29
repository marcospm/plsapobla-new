{{-- Tabla para cambiar la lista de artículos, en Configuraciones y en la pantalla del responsable. Parámetros: $tipo, $articulos. El JS va en _articulos-js. --}}
<div class="table-responsive">
    <table class="table table-stack-mobile cfg-art-tabla">
        <thead><tr><th>Nombre</th><th>Descripción extra</th><th>Visible</th><th></th></tr></thead>
        <tbody id="art-{{ $tipo }}" data-tipo="{{ $tipo }}">
        @forelse ($articulos as $i => $a)
            <tr data-art>
                <td data-label="Nombre"><input type="hidden" name="art[{{ $tipo }}][{{ $i }}][value]" value="{{ $a['value'] }}"><input class="form-control" name="art[{{ $tipo }}][{{ $i }}][label]" value="{{ $a['label'] }}" maxlength="80" required aria-label="Nombre del artículo"></td>
                <td data-label="Descripción"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="art[{{ $tipo }}][{{ $i }}][requiereDetalle]" value="1" @checked($a['requiereDetalle'])> Pedir descripción</label></td>
                <td data-label="Activo"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="art[{{ $tipo }}][{{ $i }}][activo]" value="1" @checked($a['activo'])> En el formulario</label></td>
                <td data-label=""><button type="button" class="btn btn-sm btn-outline-danger" data-art-del>Eliminar</button></td>
            </tr>
        @empty
            <tr class="art-vacio"><td colspan="4" class="text-muted">Sin artículos. Añade el primero.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="cfg-art-nuevo">
    <div class="form-group" style="margin:0;flex:1;min-width:180px"><label class="form-label" for="art-nuevo-{{ $tipo }}">Nuevo artículo</label>
        <input class="form-control" id="art-nuevo-{{ $tipo }}" maxlength="80" placeholder="{{ $tipo === 'vestuario' ? 'Nombre (ej. Polo hivern)' : 'Nombre (ej. Cargador)' }}"></div>
    <button type="button" class="btn btn-volver" data-art-add="{{ $tipo }}">+ Añadir</button>
</div>
<p class="form-help">Las peticiones antiguas conservan el nombre aunque elimines el artículo.</p>
