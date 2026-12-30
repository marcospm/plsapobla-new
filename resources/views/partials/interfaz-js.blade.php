{{--
    Comportamiento común de la interfaz:
    1) Confirmaciones con un diálogo propio (Aceptar / Cancelar) en lugar del confirm() del navegador.
       En un botón, enlace o formulario: data-confirmar="¿Pregunta?" · data-confirmar-boton="Aprobar" · data-confirmar-peligro (botón rojo).
    2) Los errores de un campo concreto salen también junto a ese campo.
--}}
<dialog class="dlg-confirmar" id="dlg-confirmar" aria-labelledby="dlg-confirmar-titulo" aria-describedby="dlg-confirmar-texto dlg-confirmar-extra">
    <form method="dialog">
        <div class="dlg-confirmar-cuerpo">
            <h2 class="dlg-confirmar-titulo" id="dlg-confirmar-titulo">Confirmar</h2>
            <p class="dlg-confirmar-texto" id="dlg-confirmar-texto"></p>
            <div id="dlg-confirmar-extra" hidden></div>
        </div>
        <div class="dlg-confirmar-pie">
            <button type="submit" value="cancelar" class="btn btn-volver" id="dlg-confirmar-no">Cancelar</button>
            <button type="submit" value="aceptar" class="btn btn-primary" id="dlg-confirmar-si">Aceptar</button>
        </div>
    </form>
</dialog>
<script>
(function () {
    var dlg = document.getElementById('dlg-confirmar');
    var texto = document.getElementById('dlg-confirmar-texto');
    var si = document.getElementById('dlg-confirmar-si');
    var no = document.getElementById('dlg-confirmar-no');
    var extra = document.getElementById('dlg-confirmar-extra');
    var alAceptar = null;

    /** Abre el diálogo; si el navegador no tiene <dialog>, usa el confirm() de siempre. */
    function preguntar(origen, accion) {
        var pregunta = origen.getAttribute('data-confirmar') || '¿Seguro?';
        if (!dlg || typeof dlg.showModal !== 'function') {
            if (window.confirm(pregunta)) { accion(); }
            return;
        }
        texto.textContent = pregunta;
        si.textContent = origen.getAttribute('data-confirmar-boton') || 'Aceptar';
        no.textContent = origen.getAttribute('data-confirmar-no') || 'Cancelar';
        // Explicación con formato: la de un <template> de la página o la que ha dado el servidor.
        var plantilla = document.getElementById(origen.getAttribute('data-confirmar-plantilla') || '');
        extra.innerHTML = plantilla ? plantilla.innerHTML : (origen.explicacion || '');
        extra.hidden = !extra.innerHTML;
        dlg.classList.toggle('dlg-confirmar-ancha', !extra.hidden);
        var peligro = origen.hasAttribute('data-confirmar-peligro');
        si.className = 'btn ' + (peligro ? 'btn-danger' : 'btn-primary');
        alAceptar = accion;
        dlg.returnValue = '';
        dlg.showModal();
        (peligro ? no : si).focus();
    }
    /**
     * Para los scripts de cada pantalla: confirmarDialogo('¿Pregunta?', { boton: 'Publicar', no: 'Cancelar', peligro: false, html: '' }).then(function (si) { … }).
     */
    window.confirmarDialogo = function (pregunta, opciones) {
        opciones = opciones || {};
        var origen = document.createElement('span');
        origen.setAttribute('data-confirmar', pregunta);
        if (opciones.boton) { origen.setAttribute('data-confirmar-boton', opciones.boton); }
        if (opciones.no) { origen.setAttribute('data-confirmar-no', opciones.no); }
        origen.explicacion = opciones.html || '';
        if (opciones.peligro) { origen.setAttribute('data-confirmar-peligro', ''); }
        return new Promise(function (resolver) {
            var respondido = false;
            preguntar(origen, function () { respondido = true; resolver(true); });
            if (dlg && typeof dlg.showModal === 'function') {
                dlg.addEventListener('close', function () { setTimeout(function () { if (!respondido) { resolver(false); } }, 0); }, { once: true });
            } else if (!respondido) {
                resolver(false);
            }
        });
    };

    /** Envía un formulario después de confirmar, sin volver a preguntar (para scripts con su propia validación). */
    window.enviarConfirmado = function (form, submitter) {
        form.dataset.confirmado = '1';
        if (submitter) { submitter.dataset.confirmado = '1'; }
        if (typeof form.requestSubmit === 'function') { form.requestSubmit(submitter || undefined); } else { form.submit(); }
        if (submitter) { setTimeout(function () { delete submitter.dataset.confirmado; }, 0); }
    };

    if (dlg) {
        dlg.addEventListener('close', function () {
            var hacer = alAceptar;
            alAceptar = null;
            if (dlg.returnValue === 'aceptar' && hacer) { hacer(); }
        });
    }

    // Botones y enlaces con data-confirmar.
    document.addEventListener('click', function (e) {
        var el = e.target.closest('[data-confirmar]');
        if (!el || el.tagName === 'FORM' || el.dataset.confirmado === '1') { return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        preguntar(el, function () {
            if (el.tagName === 'A') { window.location.href = el.href; return; }
            var form = el.form || el.closest('form');
            if (!form) { return; }
            el.dataset.confirmado = '1';
            if (typeof form.requestSubmit === 'function') { form.requestSubmit(el.type === 'submit' ? el : undefined); } else { form.submit(); }
            setTimeout(function () { delete el.dataset.confirmado; }, 0);
        });
    }, true);

    // Formularios con data-confirmar (se pregunta al enviarlos, con cualquier botón).
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.hasAttribute || !form.hasAttribute('data-confirmar')) { return; }
        if (form.dataset.confirmado === '1') { delete form.dataset.confirmado; return; }
        var boton = e.submitter && e.submitter.dataset.confirmado === '1';
        if (boton) { return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        var submitter = e.submitter;
        preguntar(form, function () {
            form.dataset.confirmado = '1';
            if (typeof form.requestSubmit === 'function') { form.requestSubmit(submitter || undefined); } else { form.submit(); }
        });
    }, true);

    // Motivos de rechazo ya escritos: rellenan el campo «motivo» del mismo formulario (se puede retocar).
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.motivo-rapido');
        if (!b) { return; }
        var form = b.closest('form');
        var campo = form && form.querySelector('[name="motivo"]');
        if (!campo) { return; }
        campo.value = b.getAttribute('data-texto');
        campo.focus();
    });

    // Errores junto a su campo.
    var errores = @json($errors->getMessages());
    var generales = ['solicitud', 'msg', 'error', 'general', 'plazo', 'turnos'];
    Object.keys(errores || {}).forEach(function (clave) {
        if (generales.indexOf(clave) >= 0) { return; }
        var partes = clave.split('.');
        var nombre = partes[0] + partes.slice(1).map(function (p) { return '[' + p + ']'; }).join('');
        var campo = document.querySelector('[name="' + nombre + '"]') || document.querySelector('[name="' + partes[0] + '[]"]');
        if (!campo || campo.type === 'hidden') { return; }
        campo.classList.add('is-invalid');
        campo.setAttribute('aria-invalid', 'true');
        var msg = document.createElement('span');
        msg.className = 'campo-error';
        msg.id = 'error-' + nombre.replace(/[^\w-]/g, '-');
        msg.textContent = errores[clave][0];
        var ancla = (campo.type === 'checkbox' || campo.type === 'radio') && campo.closest('label') ? campo.closest('label') : campo;
        ancla.insertAdjacentElement('afterend', msg);
        campo.setAttribute('aria-describedby', ((campo.getAttribute('aria-describedby') || '') + ' ' + msg.id).trim());
    });
    var primero = document.querySelector('.is-invalid');
    if (primero) { try { primero.focus({ preventScroll: false }); } catch (err) {} }

    // Mensajes de la página que no se ven (la acción te dejó más abajo, en una tarjeta o en un campo con error):
    // flotan abajo en pantalla. Los de «hecho» se van solos; los errores, al cerrarlos. Al irse vuelven arriba.
    function avisoFlotante() {
        var caja = document.querySelector('.mensajes-pagina');
        if (!caja || !caja.children.length) { return; }
        var r = caja.getBoundingClientRect();
        if (r.top >= 0 && r.bottom <= window.innerHeight) { return; }
        var toast = document.createElement('div');
        toast.className = 'toast-mensajes';
        var cerrar = document.createElement('button');
        cerrar.type = 'button';
        cerrar.className = 'toast-mensajes-cerrar';
        cerrar.setAttribute('aria-label', 'Cerrar el aviso');
        cerrar.textContent = '×';
        toast.appendChild(cerrar);
        var alertas = [].slice.call(caja.children);
        alertas.forEach(function (a) { toast.appendChild(a); });
        // Sin tapar las barras fijas de abajo (Guardar de Configuraciones, barra de la planificación…).
        var abajo = 0;
        document.querySelectorAll('.cfg-savebar, .plan-barra').forEach(function (b) {
            var rb = b.getBoundingClientRect();
            if (rb.height && rb.bottom >= window.innerHeight - 2 && rb.top < window.innerHeight) { abajo = Math.max(abajo, window.innerHeight - rb.top); }
        });
        if (abajo) { toast.style.bottom = (abajo + 12) + 'px'; }
        document.body.appendChild(toast);
        requestAnimationFrame(function () { toast.classList.add('is-visible'); });

        var temporizador = null;
        function quitar() {
            clearTimeout(temporizador);
            toast.classList.remove('is-visible');
            setTimeout(function () {
                alertas.forEach(function (a) { caja.appendChild(a); });
                toast.remove();
            }, 200);
        }
        function programar() {
            if (!toast.querySelector('.alert-danger')) { temporizador = setTimeout(quitar, 8000); }
        }
        cerrar.addEventListener('click', quitar);
        ['mouseenter', 'focusin'].forEach(function (ev) { toast.addEventListener(ev, function () { clearTimeout(temporizador); }); });
        ['mouseleave', 'focusout'].forEach(function (ev) { toast.addEventListener(ev, function () { if (!toast.contains(document.activeElement)) { clearTimeout(temporizador); programar(); } }); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && toast.isConnected) { quitar(); } });
        programar();
    }
    // Después de que el navegador baje al ancla (#…) o al campo con error.
    if (document.readyState === 'complete') { setTimeout(avisoFlotante, 150); } else { window.addEventListener('load', function () { setTimeout(avisoFlotante, 150); }); }
})();
</script>
