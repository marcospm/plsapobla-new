{{-- Botón «Descargar PDF» del cuadrante: genera el PDF del mes entero en el navegador (html2pdf) y lo descarga. --}}
@push('scripts')
<style>
    .exportando-pdf { background: #fff; padding: 0 !important; }
    .exportando-pdf .no-print { display: none !important; }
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
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" defer></script>
<script>
(function () {
    var btn = document.getElementById('cuad-pdf');
    var hoja = document.querySelector('.cuadrante-mensual-page');
    if (!btn || !hoja) return;
    btn.addEventListener('click', function () {
        if (typeof window.html2pdf !== 'function') { window.print(); return; }
        btn.disabled = true;
        hoja.classList.add('exportando-pdf');
        var fin = function () { hoja.classList.remove('exportando-pdf'); btn.disabled = false; };
        window.html2pdf().set({
            margin: [6, 6, 6, 6],
            filename: btn.getAttribute('data-archivo'),
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2, backgroundColor: '#ffffff' },
            jsPDF: { unit: 'mm', format: 'a4', orientation: btn.getAttribute('data-orientacion') || 'portrait' },
            pagebreak: { mode: ['css', 'legacy'], avoid: ['tr'] }
        }).from(hoja).save().then(fin, function () { fin(); window.print(); });
    });
})();
</script>
@endpush
