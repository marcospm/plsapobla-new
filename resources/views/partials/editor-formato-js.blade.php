<script>
// Editor con formato (mensajes-generales.editor): la barra aplica el formato a lo seleccionado y lo escrito se copia al campo oculto.
document.querySelectorAll('[data-mg-editor]').forEach(function (editor) {
    var area = editor.querySelector('.mg-editor-area');
    var campo = editor.querySelector('textarea');
    var form = editor.closest('form');
    var sencillo = editor.hasAttribute('data-mg-sencillo');
    // Sin ninguna etiqueta se manda el texto tal cual: así «&» no llega como «&amp;».
    var copiar = function () { campo.value = area.children.length ? area.innerHTML : area.textContent; };
    var aplicar = function (cmd, valor) {
        area.focus();
        document.execCommand('styleWithCSS', false, false);
        document.execCommand(cmd, false, valor);
        copiar();
    };
    // Sin perder la selección del texto al pulsar un botón.
    editor.querySelectorAll('.mg-editor-barra button').forEach(function (b) {
        b.addEventListener('mousedown', function (e) { e.preventDefault(); });
    });
    editor.querySelectorAll('[data-mg-cmd]').forEach(function (b) {
        b.addEventListener('click', function () {
            var cmd = b.dataset.mgCmd;
            if (cmd === 'createLink') {
                var url = window.prompt('Dirección del enlace (https://…):', 'https://');
                if (!url || url === 'https://') { return; }
                if (!/^(https?:\/\/|mailto:)/i.test(url)) { url = 'https://' + url; }
                aplicar('createLink', url);
                return;
            }
            if (cmd === 'removeFormat') {
                aplicar('removeFormat');
                aplicar('unlink');
                return;
            }
            aplicar(cmd);
        });
    });
    editor.querySelectorAll('[data-mg-color]').forEach(function (b) {
        b.addEventListener('click', function () { aplicar('foreColor', b.dataset.mgColor); });
    });
    area.addEventListener('input', copiar);
    if (sencillo) {
        area.addEventListener('paste', function (e) {
            e.preventDefault();
            document.execCommand('insertText', false, (e.clipboardData || window.clipboardData).getData('text/plain'));
        });
    }
    form.addEventListener('submit', function (e) {
        copiar();
        if (!sencillo && !area.innerText.trim()) {
            e.preventDefault();
            e.stopImmediatePropagation();
            alert('Escribe el mensaje.');
            area.focus();
        }
    }, true);
});
</script>
