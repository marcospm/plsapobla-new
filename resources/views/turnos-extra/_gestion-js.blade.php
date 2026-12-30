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

    /** Pestañas de mes y «Seleccionar todos los de…» de una lista; avisa con alCambiar() cada vez que cambia lo marcado. Con «marcan», tocar un mes marca o desmarca sus turnos. */
    function meses(caja, clase, alCambiar, marcan) {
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
                var suya = listas.filter(function (l) { return l.getAttribute('data-te-mes-lista') === b.getAttribute('data-te-mes'); })[0], seVeia = !suya.hidden;
                lista(caja, '[data-te-mes]').forEach(function (o) {
                    if (marcan) { o.classList.toggle('tg-mes-visible', o === b); } else { o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); }
                });
                listas.forEach(function (l) { l.hidden = l !== suya; });
                var todos = marcan ? suya.querySelector('.js-todos') : null;
                // Ya marcado entero: si se estaba viendo se desmarca; si no, solo se enseña.
                if (todos && (seVeia || !todos.checked)) { todos.checked = !todos.checked; todos.dispatchEvent(new Event('change', { bubbles: true })); }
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

    /** Los turnos que ya están abiertos con plazo (las casillas de «Turnos abiertos»). */
    function abiertos() { return lista(document, '#card-plazo input.js-plazo[data-limite]'); }

    /** Aviso de los turnos que siguen abiertos, con el mismo aspecto que al cerrar un plazo (turnos-extra/_aparte). Cada texto: [en negrita, lo demás]. */
    function aviso(caja, bien, numero, quedan, consejo) {
        function pon(padre, etiqueta, clase, texto) {
            var e = document.createElement(etiqueta);
            if (clase) { e.className = clase; }
            if (texto) { e.textContent = texto; }
            return padre.appendChild(e);
        }
        caja.className = 'te-aparte';
        caja.textContent = '';
        var fila = pon(caja, 'span', 'te-aparte-quedan' + (bien ? ' te-aparte-bien' : ''));
        pon(fila, 'strong', 'te-aparte-num', bien ? '✓' : String(numero));
        var texto = pon(fila, 'span');
        pon(texto, 'strong', '', quedan[0]);
        texto.appendChild(document.createTextNode(quedan[1]));
        if (consejo) {
            var c = pon(caja, 'span', 'te-aparte-consejo');
            pon(c, 'strong', '', consejo[0]);
            c.appendChild(document.createTextNode(consejo[1]));
        }
    }

    /**
     * Ofrece los plazos de los turnos ya abiertos (los que valen para estos turnos) para unirse con un toque, y avisa si se
     * elige otro: se repartirían por separado. Devuelve la función que lo pone al día.
     */
    function otrosPlazos(bloque, campo, otros, vale) {
        var texto = bloque.querySelector('[data-te-otros-texto]'), botones = bloque.querySelector('[data-te-otros-lista]');
        botones.addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (b) { campo.value = b.getAttribute('data-plazo'); campo.dispatchEvent(new Event('input', { bubbles: true })); }
        });
        return function () {
            var todos = otros().map(function (c) { return c.getAttribute('data-limite'); }), plazos = todos.filter(function (x, i, a) { return a.indexOf(x) === i; }).sort();
            function cuantos(p) { return todos.filter(function (x) { return x === p; }).length; }
            bloque.hidden = !todos.length;
            if (bloque.hidden) { return; }
            var valen = plazos.filter(vale), unido = valen.indexOf(campo.value) !== -1, clave = valen.map(function (p) { return p + '·' + cuantos(p); }).join();
            bloque.querySelector('[data-te-otros-unirse]').hidden = !valen.length;
            bloque.querySelector('[data-te-otros-separador]').hidden = !valen.length;
            // Solo se rehacen si cambian, para no perder el foco del que se acaba de tocar.
            if (botones.getAttribute('data-clave') !== clave) {
                botones.setAttribute('data-clave', clave);
                botones.textContent = '';
                valen.forEach(function (p) {
                    var b = document.createElement('button'), q = cuando(p);
                    b.type = 'button'; b.className = 'btn btn-volver'; b.setAttribute('data-plazo', p);
                    b.textContent = q.charAt(0).toUpperCase() + q.slice(1) + ' · ' + n(cuantos(p), 'turno', 'turnos');
                    botones.appendChild(b);
                });
            }
            lista(botones, 'button').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-plazo') === campo.value ? 'true' : 'false'); });
            var c = unido ? cuantos(campo.value) : todos.length, resto = todos.length - c;
            aviso(texto, unido, c, unido
                ? ['Acaba a la vez que ' + (c === 1 ? 'otro turno abierto' : 'otros ' + c + ' turnos abiertos'), ': se repartirán juntos.' + (resto ? ' ' + (resto === 1 ? 'Queda 1 turno' : 'Quedan ' + resto + ' turnos') + ' con otro plazo.' : '')]
                : ['Ojo: ya hay ' + (c === 1 ? 'otro turno abierto' : 'otros ' + c + ' turnos abiertos'), plazos.length === 1 ? ' hasta el ' + cuando(plazos[0]) : ' con plazos distintos (el último acaba el ' + cuando(plazos[plazos.length - 1]) + ')'],
                unido ? null : ['Lo más justo es repartirlos a la vez.', ' Con otro plazo, a un agente le pueden tocar turnos que prefería menos. ' + (valen.length ? 'Únete a un plazo ya abierto para que acaben todos a la vez.' : 'No te puedes unir a ninguno: acaban después de que empiece este turno.')]);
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
        var avisarOtros = otrosPlazos(caja.querySelector('[data-te-otros-plazos]'), campo, otros, function (v) { return turnos().every(function (c) { return c.getAttribute('data-inicio') >= v; }); });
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
            explica.textContent = explicar(v);
            avisarOtros();
            alCambiar(texto ? '' : v);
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
        var plazo = elegirPlazo(form.querySelector('[data-te-elegir-plazo]'), turno, false, abiertos, resumir);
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
        var plazo = elegirPlazo(paso2, marcados, false, abiertos, function (v) {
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
        /** Los turnos de un botón de mes o de plazo. */
        function suyos(b) {
            var dato = b.hasAttribute('data-te-mes') ? 'data-mes' : 'data-grupo', valor = b.getAttribute('data-te-mes') || b.getAttribute('data-grupo');
            return lista(caja, 'input.js-plazo').filter(function (c) { return c.getAttribute(dato) === valor; });
        }
        var m = caja ? meses(caja, 'js-plazo', function (total) {
            lista(caja, '.js-plazo-cambiar, .js-plazo-cerrar').forEach(function (b) { b.disabled = total === 0; });
            // En azul, los meses y plazos con todos sus turnos marcados.
            lista(caja, '[data-te-mes], .js-plazo-dia').forEach(function (b) {
                var cs = suyos(b);
                b.setAttribute('aria-pressed', cs.length > 0 && marcadas(cs).length === cs.length ? 'true' : 'false');
            });
        }, true) : { actualizar: function () {} };
        // Un plazo ya pasado cierra las inscripciones: para eso está «Cerrar ya», así que aquí no se admite.
        var plazo = elegirPlazo(form, function () { return marcadas(todas()); }, false, function () { return abiertos().filter(function (c) { return !c.checked; }); }, function (v) { guardar.disabled = !v; });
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
        var comprobando = false;
        function cerrar() {
            var sel = marcadas(todas()), url = @json(route('turnos-extra.alCerrar')) + '?' + sel.map(function (c) { return 'turnos[]=' + encodeURIComponent(c.value); }).join('&');
            if (comprobando) { return; }
            comprobando = true;
            // Antes de preguntar, a quién afecta repartirlos sin esperar a los que siguen abiertos.
            fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' }).then(function (r) {
                if (!r.ok || r.redirected) { throw new Error(r.status); }
                return r.json();
            }).catch(function () {
                return { html: '<p class="te-aparte-consejo">No se ha podido comprobar si afecta a los turnos que siguen abiertos.</p>', afecta: false };
            }).then(function (d) { comprobando = false; preguntarCerrar(sel, d); });
        }
        function preguntarCerrar(sel, d) {
            todas().forEach(function (c) { c.checked = sel.indexOf(c) !== -1; }); // los que se han comprobado
            confirmarDialogo((sel.length === 1 ? '¿Cerrar ya el plazo del ' + sel[0].getAttribute('data-texto') + '?' : '¿Cerrar ya el plazo de estos ' + sel.length + ' turnos?') + ' Nadie más podrá apuntarse y se podrá repartir.', { html: d.html, boton: d.afecta ? 'Cerrar igualmente' : 'Cerrar ya', no: d.afecta ? 'No cerrar' : null, peligro: d.afecta }).then(function (si) {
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
                var cs = suyos(b), marcar = marcadas(cs).length < cs.length;
                cs.forEach(function (c) { c.checked = marcar; });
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
