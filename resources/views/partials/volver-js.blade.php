{{--
    Volver atrás: la flecha de la barra y los botones «Volver» (data-volver) llevan a la pantalla de la que se venía, con sus
    filtros. Si no se venía de ninguna (se abrió desde un aviso, un icono…), van al enlace que ya lleva cada botón.
    El recorrido se guarda en la pestaña: volver a una pantalla por la que ya se pasó no la repite, cambiar de mes o de filtro
    no cuenta como otra pantalla y a un formulario ya enviado no se vuelve.
--}}
<script>
(function () {
    var CLAVE = 'recorrido-{{ auth()->id() }}', ENVIADO = CLAVE + '-enviado', INICIO = @json(route('dashboard', [], false));
    var FORMULARIO = /\/(nueva|nuevo|editar|asignar|manual|pin)$|^\/hojas-horas-extra\/(local|municipal|especifico|prolongacion)\//;
    var barra = document.querySelector('[data-volver-barra]');

    // «Mi cuadrante» y la plantilla tienen la misma dirección: solo cambia «mine».
    function pantalla(url) { return url.split(/[?#]/)[0] + (/[?&]mine=1(&|#|$)/.test(url) ? '?mine' : ''); }
    function aqui() { return location.pathname + location.search + location.hash; }
    function leer() { try { var r = JSON.parse(sessionStorage.getItem(CLAVE)); return Array.isArray(r) ? r : []; } catch (e) { return []; } }
    function guardar(r) { try { sessionStorage.setItem(CLAVE, JSON.stringify(r.slice(-30))); } catch (e) {} }

    function apuntar() {
        var r = leer(), actual = pantalla(aqui()), enviado = null;
        try { enviado = sessionStorage.getItem(ENVIADO); sessionStorage.removeItem(ENVIADO); } catch (e) {}
        if (enviado && enviado !== actual && r.length && pantalla(r[r.length - 1]) === enviado) { r.pop(); }
        var antes = r.map(pantalla).indexOf(actual);
        if (antes >= 0) { r = r.slice(0, antes); }
        if (actual === INICIO) { r = []; }
        r.push(aqui());
        guardar(r);
    }
    apuntar();
    // Con el «atrás» del navegador la página puede salir de memoria, sin volver a cargarse.
    window.addEventListener('pageshow', function (e) { if (e.persisted) { apuntar(); } });
    // Al salir se guarda también la pestaña o el apartado en que estaba (#…).
    window.addEventListener('pagehide', function () {
        var r = leer();
        if (r.length && pantalla(r[r.length - 1]) === pantalla(aqui())) { r[r.length - 1] = aqui(); guardar(r); }
    });
    window.addEventListener('submit', function (e) {
        if (e.defaultPrevented || (e.target.getAttribute('method') || '').toLowerCase() !== 'post') { return; }
        if (e.target.id === 'form-logout') { try { sessionStorage.removeItem(CLAVE); } catch (err) {} return; }
        if (FORMULARIO.test(location.pathname)) { try { sessionStorage.setItem(ENVIADO, pantalla(aqui())); } catch (err) {} }
    });

    document.addEventListener('click', function (e) {
        var enlace = e.target.closest('a[data-volver], a[data-volver-barra]');
        if (!enlace || e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
        var r = leer(), destino = r.length > 1 ? r[r.length - 2] : null;
        if (!destino && enlace === barra) {
            var boton = document.querySelector('a[data-volver]');
            destino = boton ? boton.getAttribute('href') : null;
        }
        if (destino) { e.preventDefault(); location.href = destino; }
    });
})();
</script>
