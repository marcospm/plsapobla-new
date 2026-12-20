{{-- Al imprimir el cuadrante completo (.cuadrante-imprimible), la altura de cada fila se ajusta para que el mes quepa en una hoja. --}}
@push('scripts')
<script>
(function () {
    var hoja = document.querySelector('.cuadrante-imprimible');
    var tabla = hoja && hoja.querySelector('.cuadrante-mensual-grid');
    if (!tabla) return;
    window.addEventListener('beforeprint', function () {
        // A4 apaisado: 210 mm − 12 de márgenes − 8 del título del mes, con holgura. La cabecera de días ocupa dos filas.
        var filas = tabla.querySelectorAll('tbody tr:not(#cuad-nadie):not(.fila-vacantes)').length + 2.5;
        hoja.style.setProperty('--fila-print', Math.min(4.4, 180 / filas).toFixed(2) + 'mm');
    });
})();
</script>
@endpush
