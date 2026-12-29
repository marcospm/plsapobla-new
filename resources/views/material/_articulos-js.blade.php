<script>
(function () {
    // Artículos de vestuario / armamento
    var k = 1000;
    function filaArt(tipo, label) {
        var i = k++, tr = document.createElement('tr'); tr.setAttribute('data-art', '');
        tr.innerHTML = '<td data-label="Nombre"><input type="hidden" name="art[' + tipo + '][' + i + '][value]" value=""><input class="form-control" name="art[' + tipo + '][' + i + '][label]" maxlength="80" required aria-label="Nombre del artículo"></td>' +
            '<td data-label="Descripción"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="art[' + tipo + '][' + i + '][requiereDetalle]" value="1"> Pedir descripción</label></td>' +
            '<td data-label="Activo"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="art[' + tipo + '][' + i + '][activo]" value="1" checked> En el formulario</label></td>' +
            '<td data-label=""><button type="button" class="btn btn-sm btn-outline-danger" data-art-del>Eliminar</button></td>';
        tr.querySelector('input[maxlength]').value = label;
        return tr;
    }
    document.querySelectorAll('[data-art-add]').forEach(function (btn) {
        var tipo = btn.dataset.artAdd, inp = document.getElementById('art-nuevo-' + tipo), body = document.getElementById('art-' + tipo);
        function add() {
            var l = inp.value.trim(); if (!l) { alert('Escribe el nombre del artículo.'); inp.focus(); return; }
            var v = body.querySelector('.art-vacio'); if (v) v.remove();
            body.appendChild(filaArt(tipo, l)); inp.value = ''; inp.focus(); body.closest('form').dispatchEvent(new Event('input', { bubbles: true }));
        }
        btn.onclick = add;
        inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); add(); } });
        // Lo escrito sin tocar «+ Añadir» también se guarda.
        body.closest('form').addEventListener('submit', function () { if (inp.value.trim()) { add(); } });
    });
    document.addEventListener('click', function (e) {
        if (!e.target.hasAttribute('data-art-del')) return;
        var tr = e.target.closest('tr'), nombre = tr.querySelector('input[maxlength]').value || 'este artículo';
        confirmarDialogo('¿Eliminar «' + nombre + '» del catálogo? Las peticiones antiguas conservarán el nombre.', { boton: 'Eliminar', peligro: true }).then(function (si) {
            if (!si) { return; }
            var body = tr.parentNode; tr.remove();
            if (!body.querySelector('tr[data-art]')) body.innerHTML = '<tr class="art-vacio"><td colspan="4" class="text-muted">Sin artículos. Añade el primero.</td></tr>';
            body.closest('form').dispatchEvent(new Event('input', { bubbles: true }));
        });
    });
})();
</script>
