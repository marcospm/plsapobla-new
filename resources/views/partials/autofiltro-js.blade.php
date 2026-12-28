{{--
    Listas que se filtran solas mientras se escribe en «Buscar», sin recargar la página (en el móvil se cerraría el teclado).
    El formulario GET lleva data-autofiltro y cada parte que cambia con el filtro, data-autofiltro-zona="nombre" (único en la página).
    Se pide la misma dirección que al enviar el formulario y se cambian solo esas zonas. Al terminar se lanza «autofiltro» en document.
--}}
<script>
(function () {
    var ESPERA = 400;

    function zonas(raiz) {
        var mapa = {};
        raiz.querySelectorAll('[data-autofiltro-zona]').forEach(function (z) { mapa[z.getAttribute('data-autofiltro-zona')] = z; });
        return mapa;
    }
    /** Los scripts que llegan dentro de una zona no se ejecutan solos: hay que crearlos de nuevo. */
    function ejecutar(zona) {
        zona.querySelectorAll('script:not([type="application/json"])').forEach(function (s) {
            var nuevo = document.createElement('script');
            nuevo.textContent = s.textContent;
            s.replaceWith(nuevo);
        });
    }

    document.querySelectorAll('form[data-autofiltro]').forEach(function (form) {
        var campo = form.querySelector('input[name="texto"], input[name="q"]');
        if (!campo) { return; }
        var temporizador = null, peticion = null, ultimo = campo.value.trim();
        var aviso = document.createElement('p');
        aviso.className = 'text-muted m-0 mt-2';
        aviso.setAttribute('role', 'status');
        aviso.hidden = true;
        form.appendChild(aviso);

        function ocupado(si) {
            Object.values(zonas(document)).forEach(function (z) { z.setAttribute('aria-busy', si ? 'true' : 'false'); });
        }
        function filtrar() {
            clearTimeout(temporizador);
            var texto = campo.value.trim();
            if (texto === ultimo) { return; }
            if (peticion) { peticion.abort(); }
            var esta = peticion = new AbortController();
            var url = new URL(form.getAttribute('action') || location.pathname, location.href);
            url.search = new URLSearchParams(new FormData(form)).toString();
            url.hash = '';
            ocupado(true);
            fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'text/html' }, signal: esta.signal }).then(function (r) {
                return r.text().then(function (html) { return { bien: r.ok, html: html }; });
            }).then(function (r) {
                if (esta !== peticion) { return; }
                var nuevas = zonas(new DOMParser().parseFromString(r.html, 'text/html'));
                // Sesión caducada o error: que lo enseñe la página de siempre.
                if (!r.bien || !Object.keys(nuevas).length) { form.submit(); return; }
                var actuales = zonas(document);
                Object.keys(actuales).forEach(function (n) {
                    if (!nuevas[n]) { return; }
                    actuales[n].innerHTML = nuevas[n].innerHTML;
                    ejecutar(actuales[n]);
                });
                ultimo = texto;
                aviso.hidden = true;
                ocupado(false);
                // Al recargar o al volver de una ficha se conserva la búsqueda.
                history.replaceState(history.state, '', url.pathname + url.search + location.hash);
                document.dispatchEvent(new CustomEvent('autofiltro'));
            }).catch(function (e) {
                if (e.name === 'AbortError' || esta !== peticion) { return; }
                ocupado(false);
                aviso.textContent = 'No se ha podido filtrar. Revisa la conexión y pulsa Intro para reintentarlo.';
                aviso.hidden = false;
            });
        }
        campo.addEventListener('input', function () {
            clearTimeout(temporizador);
            // Lo que se estaba pidiendo ya no vale.
            if (peticion) { peticion.abort(); peticion = null; ocupado(false); }
            temporizador = setTimeout(filtrar, ESPERA);
        });
        campo.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); filtrar(); }
        });
    });
})();
</script>
