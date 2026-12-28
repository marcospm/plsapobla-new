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

    /** En el móvil los filtros van plegados tras un botón, que dice cuántos hay puestos (componentes.css los oculta). */
    function plegar(form) {
        if (!form.querySelector('.balance-toolbar')) { return; }
        var barra = document.createElement('div');
        barra.className = 'filtro-barra';
        var boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'btn btn-secondary filtro-boton';
        barra.appendChild(boton);
        function puestos() {
            return [].filter.call(form.elements, function (c) {
                return c.name && c.type !== 'hidden' && c.type !== 'submit' && !c.disabled && c.name !== 'anio'
                    && (c.type === 'checkbox' || c.type === 'radio' ? c.checked !== c.defaultChecked : String(c.value).trim() !== '' && c.value !== 'all');
            }).length;
        }
        function pintar() {
            var n = puestos(), abierto = form.classList.contains('filtro-abierto');
            boton.textContent = abierto ? 'Ocultar filtros' : 'Filtrar' + (n ? ' (' + n + ')' : '');
            boton.setAttribute('aria-expanded', abierto ? 'true' : 'false');
            boton.classList.toggle('filtro-puesto', !abierto && n > 0);
        }
        boton.addEventListener('click', function () { form.classList.toggle('filtro-abierto'); pintar(); });
        form.addEventListener('input', pintar);
        if (puestos()) {
            var quitar = document.createElement('a'), oculto = form.elements.ver;
            quitar.className = 'filtro-quitar';
            quitar.textContent = 'Quitar filtros';
            var destino = (form.getAttribute('action') || location.pathname).split('#');
            quitar.href = destino[0].split('?')[0] + (oculto ? '?ver=' + encodeURIComponent(oculto.value) : '') + (destino[1] ? '#' + destino[1] : '');
            barra.appendChild(quitar);
        }
        form.parentNode.insertBefore(barra, form);
        pintar();
    }

    document.querySelectorAll('form[data-autofiltro]').forEach(function (form) {
        plegar(form);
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
