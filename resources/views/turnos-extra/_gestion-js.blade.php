@push('scripts')
<script>
// Gestión de turnos extra: selección por meses o por plazos, plazo y resumen antes de publicar, y plazo de los turnos abiertos.
(function () {
    var DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    var MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    function lista(raiz, sel) { return Array.prototype.slice.call(raiz.querySelectorAll(sel)); }
    function dos(n) { return (n < 10 ? '0' : '') + n; }
    function valorDe(d) { return d.getFullYear() + '-' + dos(d.getMonth() + 1) + '-' + dos(d.getDate()) + 'T' + dos(d.getHours()) + ':' + dos(d.getMinutes()); }
    function cuando(v) { var d = new Date(v); return DIAS[d.getDay()] + ' ' + d.getDate() + ' de ' + MESES[d.getMonth()] + ' a las ' + dos(d.getHours()) + ':' + dos(d.getMinutes()); }
    function n(c, uno, muchos) { return c + ' ' + (c === 1 ? uno : muchos); }
    function marcadas(cs) { return cs.filter(function (c) { return c.checked; }); }

    /** Pestañas (de mes o de plazo) y «Seleccionar todos los de…» de una lista; avisa con alCambiar() cada vez que cambia lo marcado. Con «soloLaVista», al pasar a otra se quitan las marcas: nunca queda marcado algo que no se ve. */
    function meses(caja, clase, alCambiar, soloLaVista) {
        var listas = lista(caja, '[data-te-mes-lista]'), cuenta = caja.querySelector('[data-te-cuenta]');
        function casillas(raiz) { return lista(raiz || caja, 'input.' + clase); }
        function actualizar() {
            listas.forEach(function (l) {
                var todos = l.querySelector('.js-todos'), cs = casillas(l), m = marcadas(cs).length;
                if (todos) { todos.checked = cs.length > 0 && m === cs.length; todos.indeterminate = m > 0 && m < cs.length; }
            });
            var total = marcadas(casillas()).length;
            var porMes = listas.map(function (l) { return { nombre: l.getAttribute('data-nombre'), m: marcadas(casillas(l)).length }; }).filter(function (x) { return x.m; });
            cuenta.textContent = total ? n(total, 'turno marcado', 'turnos marcados') + (soloLaVista ? '' : ' · ' + porMes.map(function (x) { return x.nombre + ': ' + x.m; }).join(', ')) : 'Todavía no has marcado ninguno.';
            alCambiar(total);
        }
        lista(caja, '[data-te-mes]').forEach(function (b) {
            b.addEventListener('click', function () {
                var suya = listas.filter(function (l) { return l.getAttribute('data-te-mes-lista') === b.getAttribute('data-te-mes'); })[0];
                if (!suya.hidden) { return; }
                lista(caja, '[data-te-mes]').forEach(function (o) { o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
                listas.forEach(function (l) { l.hidden = l !== suya; });
                if (soloLaVista) {
                    var todos = suya.querySelector('.js-todos');
                    casillas().forEach(function (c) { c.checked = false; });
                    todos.checked = false;
                    todos.dispatchEvent(new Event('change', { bubbles: true }));
                }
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

    /** Los plazos abiertos (los botones de «Turnos abiertos») y cuántos turnos tiene cada uno; con «sinMarcados», sin contar los marcados y diciendo cuál es el suyo («propio»). */
    function plazosAbiertos(sinMarcados) {
        return lista(document, '#card-plazo [data-te-mes][data-limite]').map(function (b) {
            var suyos = marcadas(lista(document, '#card-plazo input.js-plazo[data-periodo="' + b.getAttribute('data-te-mes') + '"]')).length;
            return { limite: b.getAttribute('data-limite'), turnos: +b.getAttribute('data-n') - (sinMarcados ? suyos : 0), propio: !!sinMarcados && suyos > 0 };
        }).filter(function (p) { return p.turnos > 0; });
    }

    /**
     * Ofrece los plazos ya abiertos (los que valen para estos turnos) para unirse con un toque, y dice si el turno se une a uno
     * o empieza otro. Los que acaban el mismo día son el mismo plazo, con la hora del que ya está abierto.
     */
    function otrosPlazos(bloque, campo, otros, vale) {
        var texto = bloque.querySelector('[data-te-otros-texto]'), botones = bloque.querySelector('[data-te-otros-lista]');
        botones.addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (b) { campo.value = b.getAttribute('data-plazo'); campo.dispatchEvent(new Event('input', { bubbles: true })); }
        });
        /** El plazo abierto que acaba el mismo día que el elegido. */
        function deEseDia() { return otros().filter(function (p) { return p.limite.slice(0, 10) === campo.value.slice(0, 10); })[0]; }
        return {
            /** El plazo que quedará: el del periodo al que se une o el elegido. */
            queda: function (v) { var p = v ? deEseDia() : null; return p && vale(p.limite) ? p.limite : v; },
            /** ¿Es el día del plazo que ya tienen? Unirse a él no cambia nada. */
            esElSuyo: function (v) { var p = v ? deEseDia() : null; return !!p && p.propio; },
            actualizar: function () {
                var plazos = otros(), valen = plazos.filter(function (p) { return !p.propio && vale(p.limite); }), clave = valen.map(function (p) { return p.limite + '·' + p.turnos; }).join();
                bloque.hidden = !plazos.length;
                if (bloque.hidden) { return; }
                bloque.querySelector('[data-te-otros-unirse]').hidden = !valen.length;
                bloque.querySelector('[data-te-otros-separador]').hidden = !valen.length;
                // Solo se rehacen si cambian, para no perder el foco del que se acaba de tocar.
                if (botones.getAttribute('data-clave') !== clave) {
                    botones.setAttribute('data-clave', clave);
                    botones.textContent = '';
                    valen.forEach(function (p) {
                        var b = document.createElement('button'), q = cuando(p.limite);
                        b.type = 'button'; b.className = 'btn btn-volver'; b.setAttribute('data-plazo', p.limite);
                        b.textContent = q.charAt(0).toUpperCase() + q.slice(1) + ' · ' + n(p.turnos, 'turno', 'turnos');
                        botones.appendChild(b);
                    });
                }
                var suyo = campo.value ? deEseDia() : null;
                lista(botones, 'button').forEach(function (b) { b.setAttribute('aria-pressed', suyo && b.getAttribute('data-plazo') === suyo.limite ? 'true' : 'false'); });
                texto.hidden = !campo.value;
                texto.textContent = !suyo ? 'Ese día no acaba ningún otro plazo: tendrá su propia lista y se repartirá aparte.'
                    : suyo.propio ? 'Ya está en el plazo que acaba ese día. Elige otro día.'
                    : (vale(suyo.limite) ? 'Se une al plazo que acaba el ' + cuando(suyo.limite) + ', con ' + (suyo.turnos === 1 ? 'otro turno' : 'otros ' + suyo.turnos + ' turnos') + ': comparten lista y se reparten juntos.'
                        : 'Ese día ya acaba otro plazo, el ' + cuando(suyo.limite) + ', después de que empiece el turno. Elige otro día.');
            }
        };
    }

    /**
     * Plazo por días (botones o el número escrito, desde hoy o antes del turno) o con la fecha puesta a mano. Los días rellenan
     * la fecha. Devuelve el valor elegido si vale para esos turnos; si no, dice por qué.
     */
    function elegirPlazo(caja, turnos, pasadoVale, otros, alCambiar) {
        var campo = caja.querySelector('input[type="datetime-local"]'), aviso = caja.querySelector('[data-te-plazo-aviso]');
        var dias = caja.querySelector('[data-te-dias]'), desde = caja.querySelector('[data-te-desde]'), explica = caja.querySelector('[data-te-plazo-texto]');
        var ayuda = explica.textContent;
        var unirse = otrosPlazos(caja.querySelector('[data-te-otros-plazos]'), campo, otros, function (v) { return turnos().every(function (c) { return c.getAttribute('data-inicio') >= v; }); });
        function primero() { return turnos().slice().sort(function (a, b) { return a.getAttribute('data-inicio') < b.getAttribute('data-inicio') ? -1 : 1; })[0]; }
        function hayDias() { return dias.value !== '' && dias.checkValidity(); }
        /** Pone en el campo la fecha que toca por los días elegidos; conserva la hora que hubiera (si no, las 14:00). */
        function rellenar() {
            lista(caja, '[data-dias]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-dias') === dias.value ? 'true' : 'false'); });
            if (!hayDias()) { return; }
            var hora = campo.value ? campo.value.slice(11, 16).split(':') : ['14', '00'], t = desde.value === 'turno' ? primero() : null;
            if (desde.value === 'turno' && !t) { return; }
            var d = t ? new Date(t.getAttribute('data-inicio')) : new Date();
            d.setDate(d.getDate() + (t ? -dias.value : +dias.value)); d.setHours(+hora[0], +hora[1], 0, 0);
            campo.value = valorDe(d);
        }
        function explicar(v) {
            if (!v) { return ayuda; }
            var t = hayDias() && desde.value === 'turno' ? primero() : null, cuantos = n(+dias.value, 'día', 'días');
            var detalle = !hayDias() ? '' : (t ? ', ' + (+dias.value === 0 ? 'el mismo día' : cuantos + ' antes') + (turnos().length > 1 ? ' del primer turno marcado (' + t.getAttribute('data-texto') + ')' : ' del turno') : (+dias.value === 0 ? ', hoy mismo' : ', dentro de ' + cuantos));
            return 'Se podrán apuntar hasta el ' + cuando(v) + detalle + '.';
        }
        function actualizar() {
            var v = campo.value, malos = v ? turnos().filter(function (c) { return c.getAttribute('data-inicio') < v; }) : [], texto = '';
            if (v && !pasadoVale && new Date(v) <= new Date()) { texto = 'Esa fecha ya ha pasado. Elige otra.'; }
            else if (malos.length) { texto = n(malos.length, 'turno empieza', 'turnos empiezan') + ' antes de que termine el plazo: ' + malos.map(function (c) { return c.getAttribute('data-texto'); }).join(', ') + '. Elige un plazo más corto.'; }
            aviso.textContent = texto; aviso.hidden = !texto;
            explica.textContent = explicar(unirse.queda(v));
            unirse.actualizar();
            alCambiar(texto || unirse.esElSuyo(v) ? '' : unirse.queda(v));
        }
        function porDias() { rellenar(); actualizar(); }
        lista(caja, '[data-dias]').forEach(function (b) { b.addEventListener('click', function () { dias.value = b.getAttribute('data-dias'); porDias(); }); });
        dias.addEventListener('input', porDias);
        desde.addEventListener('change', porDias);
        // Otra fecha a mano: los días ya no son los que mandan. Si solo cambia la hora, se conservan.
        campo.addEventListener('input', function () {
            var puesta = campo.value;
            if (hayDias() && puesta) { rellenar(); if (campo.value.slice(0, 10) !== puesta.slice(0, 10)) { dias.value = ''; } campo.value = puesta; }
            if (!puesta) { dias.value = ''; }
            lista(caja, '[data-dias]').forEach(function (b) { b.setAttribute('aria-pressed', dias.value !== '' && b.getAttribute('data-dias') === dias.value ? 'true' : 'false'); });
            actualizar();
        });
        // Al volver con otros turnos marcados, los días se cuentan otra vez.
        return { actualizar: porDias, campo: campo };
    }
    // ---- Crear un turno a mano
    (function () {
        var form = document.getElementById('te-form'), resumen = form && form.querySelector('[data-te-mano-resumen]');
        if (!resumen) { return; }
        var el = form.elements, boton = document.getElementById('te-mano-boton'), vacio = resumen.textContent;
        /** El turno que se está escribiendo, con los mismos datos que las casillas de las listas; ninguno si falta la fecha o la hora. */
        function turno() {
            var horario = el.te_horario.value, hora = horario === 'rango' ? el.hora_inicio.value : (horario === 'noche' ? '18:00' : '06:00');
            if (!el.fecha.value || !hora) { return []; }
            var inicio = el.fecha.value + 'T' + hora, d = new Date(inicio), datos = { 'data-inicio': inicio, 'data-texto': DIAS[d.getDay()] + ' ' + d.getDate() + ' de ' + MESES[d.getMonth()] };
            return [{ getAttribute: function (k) { return datos[k]; } }];
        }
        function resumir(v) {
            var t = turno()[0], horario = el.te_horario.value, horas = horario === 'rango' ? el.hora_inicio.value + '–' + el.hora_fin.value : (horario === 'noche' ? '18:00–06:00' : '06:00–18:00');
            // Con una fecha puesta que no vale no se publica; sin fecha, el navegador la pide.
            boton.disabled = !v && plazo.campo.value !== '';
            if (!t || !v || (horario === 'rango' && !el.hora_fin.value)) { resumen.textContent = vacio; return; }
            var hasta = el.fecha_fin.value, varios = horario === 'rango' && hasta > el.fecha.value && !/^sa pobla$/i.test(el.municipio.value) ? ' al ' + (+hasta.slice(8)) + ' de ' + MESES[hasta.slice(5, 7) - 1] : '';
            resumen.textContent = (horario === 'rango' ? 'Turno' : (horario === 'noche' ? 'Tarde' : 'Día')) + ' del ' + t.getAttribute('data-texto') + varios + ' (' + horas + ') en ' + el.municipio.value + ', '
                + (el.plazas.value ? n(+el.plazas.value, 'plaza', 'plazas') : 'sin límite de plazas') + '.\nSe podrán apuntar hasta el ' + cuando(v) + '.\nLa plantilla recibirá un aviso.';
        }
        var plazo = elegirPlazo(form.querySelector('[data-te-elegir-plazo]'), turno, false, plazosAbiertos, resumir);
        // Lo del plazo ya se pone al día solo; aquí, cuando cambia el turno.
        function alCambiar(e) { if (!e.target.closest('[data-te-elegir-plazo]')) { plazo.actualizar(); } }
        form.addEventListener('input', alCambiar);
        form.addEventListener('change', alCambiar);
        form.addEventListener('reset', function () { setTimeout(plazo.actualizar, 0); });
        form.addEventListener('submit', function (e) { if (boton.disabled) { e.preventDefault(); } });
        plazo.actualizar();
    })();

    // ---- Paso 1: publicar
    (function () {
        var form = document.getElementById('te-lote');
        if (!form) { return; }
        var elegir = form.querySelector('[data-te-lote-paso="elegir"]'), paso2 = form.querySelector('[data-te-lote-paso="plazo"]');
        var continuar = document.getElementById('te-lote-continuar'), boton = document.getElementById('te-lote-boton'), resumen = form.querySelector('[data-te-resumen]');
        var m = meses(elegir, 'js-lote', function (total) { continuar.disabled = total === 0; });
        function marcados() { return marcadas(m.casillas()); }
        var plazo = elegirPlazo(paso2, marcados, false, plazosAbiertos, function (v) {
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

    // ---- «Quién puede hacerlo»: se pide al abrirla y sale debajo de la fila.
    lista(document, '.js-quien-puede').forEach(function (b) {
        var caja = b.closest('.tg-turno').querySelector('.te-quien');
        function abrir() {
            caja.hidden = false;
            b.setAttribute('aria-expanded', 'true');
            caja.textContent = 'Cargando…';
            fetch(b.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(function (r) {
                if (!r.ok || r.redirected) { throw new Error(r.status); }
                return r.text();
            }).then(function (html) {
                caja.innerHTML = html;
                // En el teléfono, los que no pueden salen plegados.
                if (window.matchMedia('(max-width: 640px)').matches) { lista(caja, '[data-te-plegar]').forEach(function (d) { d.open = false; }); }
            }).catch(function () { caja.textContent = 'No se ha podido cargar. Recarga la página y vuelve a probar.'; });
        }
        function cerrar() {
            caja.hidden = true;
            b.setAttribute('aria-expanded', 'false');
        }
        b.addEventListener('click', function (e) {
            e.preventDefault();
            if (caja.hidden) { abrir(); } else { cerrar(); }
        });
        caja.addEventListener('click', function (e) {
            if (!e.target.closest('.te-quien-cerrar')) { return; }
            cerrar();
            b.closest('.tg-turno').scrollIntoView({ block: 'nearest' });
            b.focus({ preventScroll: true });
        });
        if (b.hasAttribute('data-abrir')) { abrir(); }
    });

    // ---- Paso 2: turnos abiertos
    (function () {
        var form = document.getElementById('te-plazo'), seccion = document.getElementById('card-plazo');
        if (!form) { return; }
        var titulo = document.getElementById('te-plazo-titulo'), guardar = document.getElementById('te-plazo-boton');
        var caja = seccion.querySelector('[data-te-meses]');
        function todas() { return lista(seccion, 'input.js-plazo'); }
        var m = caja ? meses(caja, 'js-plazo', function (total) {
            caja.querySelector('.js-plazo-cambiar').disabled = total === 0;
        }, true) : { actualizar: function () {} };
        // Un plazo ya pasado no se admite: para cerrarlo está «Cerrar este plazo», que lo cierra entero.
        var plazo = elegirPlazo(form, function () { return marcadas(todas()); }, false, function () { return plazosAbiertos(true); }, function (v) { guardar.disabled = !v; });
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
            titulo.textContent = 'Cambiar el plazo: ' + (sel.length === 1 ? sel[0].getAttribute('data-texto') : n(sel.length, 'turno', 'turnos'));
            form.hidden = false; plazo.actualizar();
            form.scrollIntoView({ block: 'center' }); titulo.focus({ preventScroll: true });
        }
        seccion.addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (!b) { return; }
            if (b.classList.contains('js-plazo-uno')) { soloUno(b.getAttribute('data-valor')); abrir(); }
            if (b.classList.contains('js-plazo-cambiar')) { abrir(); }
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
