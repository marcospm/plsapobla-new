{{--
    Descargar PDF y Copiar texto de la hoja (informes-fds._hoja), para editar y para leer. Necesita #fds-pdf, #fds-copiar y #fds-status.
    descargasInforme(archivo, sucio): funciones que dan el nombre del PDF y si hay cambios sin guardar.
--}}
@include('partials.html2pdf')
<script>
window.avisoInforme = function (t, ok) { var s = document.getElementById('fds-status'); s.textContent = t; s.classList.toggle('err', ok === false); };
window.descargasInforme = function (archivo, sucio) {
    var aviso = window.avisoInforme;
    function el(id) { return document.getElementById(id); }
    /** Carga html2pdf si hace falta y pasa el trabajo a hacer(w): el trabajo es «thenable» y no se puede devolver tal cual en un then. */
    function pdf(hacer) {
        return window.cargarHtml2pdf().then(function (html2pdf) { return hacer(html2pdf().set({ margin: [18, 16, 20, 16], filename: archivo(), image: { type: 'jpeg', quality: 0.98 }, html2canvas: { scale: 2, backgroundColor: '#ffffff', scrollX: 0, scrollY: 0 }, jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }, pagebreak: { mode: ['css', 'legacy'], avoid: ['.fds-preview-bloque'] } })
            .from(el('fds-preview'))); });
    }
    window.precargarHtml2pdf(el('fds-pdf'));
    el('fds-pdf').addEventListener('click', function () {
        function generar() { aviso('Generando PDF…'); pdf(function (w) { return w.save(); }).then(function () { aviso('PDF descargado.'); }).catch(function (e) { aviso(e.message, false); }); }
        if (!sucio()) { generar(); return; }
        confirmarDialogo('Hay cambios sin guardar. El PDF mostrará lo que ves en la vista previa. ¿Continuar?', { boton: 'Generar PDF' }).then(function (si) { if (si) { generar(); } });
    });
    /** El comunicado en texto llano, tal como está en la vista previa. */
    function textoPlano() {
        var p = [el('fds-titulo').textContent, el('fds-sub').textContent, '', el('fds-intro').textContent, ''];
        el('fds-bloques').querySelectorAll('p, li').forEach(function (x) {
            var lista = x.tagName === 'LI' ? x.parentNode : null;
            if (x.classList.contains('fds-cabecera-turno') && p[p.length - 1] !== '') { p.push(''); }
            p.push((lista ? (lista.tagName === 'OL' ? ([].indexOf.call(lista.children, x) + 1) + '. ' : '• ') : '') + x.textContent);
            if (x.classList.contains('fds-cabecera-turno')) { p.push(''); }
        });
        return p.join('\n').trim() + '\n';
    }
    el('fds-copiar').addEventListener('click', function () {
        (navigator.clipboard ? navigator.clipboard.writeText(textoPlano()) : Promise.reject()).then(function () { aviso('Texto copiado.'); }, function () { aviso('No se pudo copiar automáticamente.', false); });
    });
};
</script>
