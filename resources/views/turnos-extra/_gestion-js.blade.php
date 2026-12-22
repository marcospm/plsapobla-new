@push('scripts')
<script>
// Gestión de turnos extra: selección por meses, plazo y resumen antes de publicar, y plazo de los turnos abiertos.
(function () {
    var DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    var MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    function lista(raiz, sel) { return Array.prototype.slice.call(raiz.querySelectorAll(sel)); }
    function dos(n) { return (n < 10 ? '0' : '') + n; }
    function valorDe(d) { return d.getFullYear() + '-' + dos(d.getMonth() + 1) + '-' + dos(d.getDate()) + 'T' + dos(d.getHours()) + ':' + dos(d.getMinutes()); }
    function cuando(v) { var d = new Date(v); return DIAS[d.getDay()] + ' ' + d.getDate() + ' de ' + MESES[d.getMonth()] + ' a las ' + dos(d.getHours()) + ':' + dos(d.getMinutes()); }
    function n(c, uno, muchos) { return c + ' ' + (c === 1 ? uno : muchos); }
    function marcadas(cs) { return cs.filter(function (c) { return c.checked; }); }

    /** Pestañas de mes y «Seleccionar todos los de…» de una lista; avisa con alCambiar() cada vez que cambia lo marcado. */
    function meses(caja, clase, alCambiar) {
        var listas = lista(caja, '[data-te-mes-lista]'), cuenta = caja.querySelector('[data-te-cuenta]');
        function casillas(raiz) { return lista(raiz || caja, 'input.' + clase); }
        function actualizar() {
            listas.forEach(function (l) {
                var todos = l.querySelector('.js-todos'), cs = casillas(l), m = marcadas(cs).length;
                if (todos) { todos.checked = cs.length > 0 && m === cs.length; todos.indeterminate = m > 0 && m < cs.length; }
            });
            var total = marcadas(casillas()).length;
            var porMes = listas.map(function (l) { return { nombre: l.getAttribute('data-nombre'), m: marcadas(casillas(l)).length }; }).filter(function (x) { return x.m; });
            cuenta.textContent = total ? n(total, 'turno marcado', 'turnos marcados') + ' · ' + porMes.map(function (x) { return x.nombre + ': ' + x.m; }).join(', ') : 'Todavía no has marcado ninguno.';
            alCambiar(total);
        }
        lista(caja, '[data-te-mes]').forEach(function (b) {
            b.addEventListener('click', function () {
                lista(caja, '[data-te-mes]').forEach(function (o) { o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
                listas.forEach(function (l) { l.hidden = l.getAttribute('data-te-mes-lista') !== b.getAttribute('data-te-mes'); });
            });
        });
        caja.addEventListener('change', function (e) {
            if (e.target.classList.contains('js-todos')) {
                casillas(e.target.closest('[data-te-mes-lista]')).forEach(function (c) { c.checked = e.target.checked; });
            }
            actualizar();
        });
        return { actualizar: actualizar, casillas: casillas };
    }

    /** «3 días», «1 semana» u «Otra fecha». Devuelve el valor elegido si vale para esos turnos; si no, dice por qué. */
    function elegirPlazo(caja, turnos, pasadoVale, alCambiar) {
        var campo = caja.querySelector('input[type="datetime-local"]'), otra = caja.querySelector('[data-te-otra-fecha]'), aviso = caja.querySelector('[data-te-plazo-aviso]');
        function actualizar() {
            var v = campo.value, malos = v ? turnos().filter(function (c) { return c.getAttribute('data-inicio') < v; }) : [], texto = '';
            if (v && !pasadoVale && new Date(v) <= new Date()) { texto = 'Esa fecha ya ha pasado. Elige otra.'; }
            else if (malos.length) { texto = n(malos.length, 'turno empieza', 'turnos empiezan') + ' antes de que termine el plazo: ' + malos.map(function (c) { return c.getAttribute('data-texto'); }).join(', ') + '. Elige un plazo más corto.'; }
            aviso.textContent = texto; aviso.hidden = !texto;
            alCambiar(texto ? '' : v);
        }
        lista(caja, '[data-dias]').forEach(function (b) {
            b.addEventListener('click', function () {
                lista(caja, '[data-dias]').forEach(function (o) { o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
                var dias = b.getAttribute('data-dias');
                otra.hidden = dias !== 'otra';
                if (dias === 'otra') { campo.focus(); } else { var d = new Date(); d.setDate(d.getDate() + (+dias)); d.setHours(14, 0, 0, 0); campo.value = valorDe(d); }
                actualizar();
            });
        });
        campo.addEventListener('input', actualizar);
        return { actualizar: actualizar, campo: campo };
    }

    // ---- Paso 1: publicar
    (function () {
        var form = document.getElementById('te-lote');
        if (!form) { return; }
        var elegir = form.querySelector('[data-te-lote-paso="elegir"]'), paso2 = form.querySelector('[data-te-lote-paso="plazo"]');
        var continuar = document.getElementById('te-lote-continuar'), boton = document.getElementById('te-lote-boton'), resumen = form.querySelector('[data-te-resumen]');
        var m = meses(elegir, 'js-lote', function (total) { continuar.disabled = total === 0; });
        function marcados() { return marcadas(m.casillas()); }
        var plazo = elegirPlazo(paso2, marcados, false, function (v) {
            resumen.hidden = !v;
            if (!v) { return; }
            var sel = marcados(), plazas = sel.reduce(function (s, c) { return s + (+c.getAttribute('data-plazas')); }, 0);
            var deMes = sel.map(function (c) { return c.closest('[data-te-mes-lista]').getAttribute('data-nombre'); }).filter(function (x, i, a) { return a.indexOf(x) === i; });
            form.querySelector('[data-te-resumen-texto]').textContent = n(sel.length, 'turno', 'turnos') + ' de ' + deMes.join(' y ') + ' (' + n(plazas, 'plaza', 'plazas') + ').\nSe podrán apuntar hasta el ' + cuando(v) + '.\nLa plantilla recibirá un solo aviso.';
            boton.textContent = 'Publicar ' + n(sel.length, 'turno', 'turnos');
        });
        function ver(segundo) {
            elegir.hidden = segundo; paso2.hidden = !segundo;
            if (segundo) { plazo.actualizar(); paso2.querySelector('.tg-pregunta').focus(); }
            form.scrollIntoView({ block: 'start' });
        }
        continuar.addEventListener('click', function () { ver(true); });
        document.getElementById('te-lote-atras').addEventListener('click', function () { ver(false); });
        // Intro no publica: solo el botón del resumen, que ya dice qué se publica.
        form.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); } });
        form.addEventListener('submit', function (e) { if (resumen.hidden || paso2.hidden) { e.preventDefault(); return; } boton.disabled = true; boton.textContent = 'Publicando…'; });
        m.actualizar();
    })();

    // ---- Paso 2: turnos abiertos
    (function () {
        var form = document.getElementById('te-plazo'), seccion = document.getElementById('card-plazo');
        if (!form) { return; }
        var titulo = document.getElementById('te-plazo-titulo'), guardar = document.getElementById('te-plazo-boton');
        var caja = seccion.querySelector('[data-te-meses]');
        function todas() { return lista(seccion, 'input.js-plazo'); }
        var m = caja ? meses(caja, 'js-plazo', function (total) {
            lista(caja, '.js-plazo-cambiar, .js-plazo-cerrar').forEach(function (b) { b.disabled = total === 0; });
        }) : { actualizar: function () {} };
        // Un plazo ya pasado cierra las inscripciones: para eso está «Cerrar ya», así que aquí no se admite.
        var plazo = elegirPlazo(form, function () { return marcadas(todas()); }, false, function (v) { guardar.disabled = !v; });
        // Con alguno marcado sale la barra para todos ellos y se esconden los botones de plazo de cada fila.
        function ponerVarios(si) { seccion.classList.toggle('tg-varios', si); }
        function alMarcar() {
            form.hidden = true;
            todas().forEach(function (c) { if (!caja || !caja.contains(c)) { c.checked = false; } }); // los de plazo terminado van solo de uno en uno
            ponerVarios(marcadas(todas()).length > 0);
        }
        function soltarUno() { if (!seccion.classList.contains('tg-varios')) { todas().forEach(function (c) { c.checked = false; }); m.actualizar(); } }
        function soloUno(valor) { ponerVarios(false); todas().forEach(function (c) { c.checked = c.value === valor; }); m.actualizar(); }
        function abrir() {
            var sel = marcadas(todas());
            document.getElementById('te-plazo-cerrar').value = '';
            titulo.textContent = 'Cambiar el plazo: ' + (sel.length === 1 ? sel[0].getAttribute('data-texto') : n(sel.length, 'turno', 'turnos'));
            form.hidden = false; plazo.actualizar();
            form.scrollIntoView({ block: 'center' }); titulo.focus({ preventScroll: true });
        }
        function cerrar() {
            var sel = marcadas(todas());
            confirmarDialogo((sel.length === 1 ? '¿Cerrar ya el plazo del ' + sel[0].getAttribute('data-texto') + '?' : '¿Cerrar ya el plazo de estos ' + sel.length + ' turnos?') + ' Nadie más podrá apuntarse y se podrá repartir.', { boton: 'Cerrar ya' }).then(function (si) {
                if (!si) { soltarUno(); return; }
                document.getElementById('te-plazo-cerrar').value = 'marcados';
                form.submit();
            });
        }
        seccion.addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (!b) { return; }
            if (b.classList.contains('js-plazo-uno')) { soloUno(b.getAttribute('data-valor')); abrir(); }
            if (b.classList.contains('js-plazo-cerrar-uno')) { soloUno(b.getAttribute('data-valor')); form.hidden = true; cerrar(); }
            if (b.classList.contains('js-plazo-cambiar')) { abrir(); }
            if (b.classList.contains('js-plazo-cerrar')) { form.hidden = true; cerrar(); }
            if (b.classList.contains('js-plazo-dia')) {
                lista(caja, 'input.js-plazo').forEach(function (c) { if (c.getAttribute('data-grupo') === b.getAttribute('data-grupo')) { c.checked = true; } });
                alMarcar(); m.actualizar();
            }
        });
        seccion.addEventListener('change', function (e) { if (e.target.classList.contains('js-plazo') || e.target.classList.contains('js-todos')) { alMarcar(); } });
        document.getElementById('te-plazo-cancelar').addEventListener('click', function () { form.hidden = true; soltarUno(); });
        form.addEventListener('submit', function (e) { if (guardar.disabled) { e.preventDefault(); return; } guardar.disabled = true; guardar.textContent = 'Guardando…'; });
        ponerVarios(caja !== null && marcadas(lista(caja, 'input.js-plazo')).length > 0);
        m.actualizar();
        if (!form.hidden) { abrir(); }
    })();
})();
</script>
@endpush
