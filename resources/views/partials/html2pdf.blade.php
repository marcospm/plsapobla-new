{{--
    html2pdf (~900 KB) no se descarga en cada visita: solo cuando hace falta un PDF. cargarHtml2pdf() lo pide una
    vez y devuelve una promesa; precargarHtml2pdf(boton) lo va pidiendo al acercar el dedo o el ratón al botón.
    En html2canvas van siempre scrollX: 0 y scrollY: 0: sin ellos, con la página bajada el PDF sale cortado o en blanco.
--}}
@once
<script>
window.cargarHtml2pdf = function () {
    if (typeof window.html2pdf === 'function') { return Promise.resolve(window.html2pdf); }
    if (!window.__html2pdfCargando) {
        window.__html2pdfCargando = new Promise(function (ok, mal) {
            var s = document.createElement('script');
            s.src = 'https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js';
            s.async = true;
            s.onload = function () {
                if (typeof window.html2pdf === 'function') { ok(window.html2pdf); } else { mal(new Error('No se pudo cargar el generador de PDF.')); }
            };
            s.onerror = function () {
                window.__html2pdfCargando = null;
                s.remove();
                mal(new Error('No se pudo cargar el generador de PDF. Revisa la conexión y vuelve a probar.'));
            };
            document.head.appendChild(s);
        });
    }
    return window.__html2pdfCargando;
};
window.precargarHtml2pdf = function (boton) {
    if (!boton) { return; }
    var pedir = function () { window.cargarHtml2pdf().catch(function () {}); };
    ['pointerenter', 'touchstart', 'focus'].forEach(function (ev) { boton.addEventListener(ev, pedir, { once: true, passive: true }); });
};
</script>
@endonce
