{{--
    Botón «Descargar PDF» del cuadrante: genera el PDF del mes entero en el navegador (html2pdf) y lo descarga.
    Siempre en una sola hoja A4: la captura se reduce lo que haga falta para que quepa. Lo marcado .no-pdf no sale.
--}}
@push('scripts')
<style>
    .exportando-pdf { background: #fff; padding: 0 !important; }
    .exportando-pdf .no-print,
    .exportando-pdf .no-pdf { display: none !important; }
    .exportando-pdf .cuadrante-mensual-titulo { margin: 0 0 4px !important; }
    .exportando-pdf .cuadrante-mensual-wrapper,
    .exportando-pdf .cuadrante-cal-table-wrap { overflow: visible !important; max-height: none !important; }
    .exportando-pdf .cuadrante-mensual-grid { width: 100% !important; table-layout: fixed; font-size: 9px; }
    .exportando-pdf .cuadrante-mensual-grid th,
    .exportando-pdf .cuadrante-mensual-grid td { position: static !important; padding: 2px 1px !important; min-width: 0 !important; }
    .exportando-pdf .cuadrante-mensual-grid .col-agente { width: 46px; }
    .exportando-pdf .cuadrante-mensual-grid tr { display: table-row !important; }
    .exportando-pdf .cuadrante-mensual-grid tr#cuad-nadie { display: none !important; }
    .exportando-pdf .cuadrante-mensual-grid td[data-day],
    .exportando-pdf .cuadrante-mensual-grid th[data-day] { display: table-cell !important; }
</style>
@include('partials.html2pdf')
<script>
(function () {
    var btn = document.getElementById('cuad-pdf');
    var hoja = document.querySelector('.cuadrante-mensual-page');
    if (!btn || !hoja) return;
    window.precargarHtml2pdf(btn);
    btn.addEventListener('click', function () {
        btn.disabled = true;
        window.cargarHtml2pdf().then(generar, function () { btn.disabled = false; window.print(); });
    });
    function generar() {
        hoja.classList.add('exportando-pdf');
        var fin = function () { hoja.classList.remove('exportando-pdf'); btn.disabled = false; };
        var orientacion = btn.getAttribute('data-orientacion') || 'portrait', margen = 6;
        // html2pdf hace la captura al ancho de la hoja; luego se pone entera en una sola página, reducida si no cabe.
        var trabajo = window.html2pdf().set({
            margin: margen,
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2, backgroundColor: '#ffffff', scrollX: 0, scrollY: 0 },
            jsPDF: { unit: 'mm', format: 'a4', orientation: orientacion },
            pagebreak: { mode: 'legacy' }
        }).from(hoja).toPdf();
        trabajo.get('canvas').then(function (canvas) {
            return trabajo.get('pdf').then(function (doc) {
                // Se reutiliza el PDF de html2pdf (el bundle no expone jsPDF): fuera sus páginas y una sola hoja nueva.
                for (var n = doc.internal.getNumberOfPages(); n > 0; n--) { doc.deletePage(n); }
                doc.addPage('a4', orientacion);
                var ancho = doc.internal.pageSize.getWidth(), alto = doc.internal.pageSize.getHeight();
                var k = Math.min((ancho - 2 * margen) / canvas.width, (alto - 2 * margen) / canvas.height);
                var w = canvas.width * k, h = canvas.height * k;
                doc.addImage(canvas.toDataURL('image/jpeg', 0.98), 'JPEG', (ancho - w) / 2, margen, w, h);
                doc.save(btn.getAttribute('data-archivo'));
            });
        }).then(fin, function () { fin(); window.print(); });
    }
})();
</script>
@endpush
