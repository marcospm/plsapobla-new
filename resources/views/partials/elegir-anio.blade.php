{{--
    ponerAnios(select, fecha, anios): años que se pueden elegir para la fecha (el suyo y, si se puede, el anterior), con el
    texto del servidor («2027 (te quedan 5)»); hasta que llega, solo el de la fecha. Respeta el que haya elegido la persona mientras valga.
--}}
@pushOnce('scripts', 'elegir-anio')
<script>
window.ponerAnios = function (sel, fecha, anios) {
    if (!sel || !/^\d{4}-\d{2}-\d{2}$/.test(fecha || '')) return;
    if (!sel.dataset.listo) {
        sel.dataset.listo = '1';
        sel.addEventListener('change', function () { sel.dataset.elegido = sel.value; });
    }
    var y = parseInt(fecha.slice(0, 4), 10), elegido = parseInt(sel.dataset.elegido, 10);
    var lista = anios && anios.length ? anios : [{ anio: y, texto: String(y) }];
    var valor = lista.some(function (a) { return a.anio === elegido; }) ? elegido : y;
    sel.innerHTML = '';
    lista.forEach(function (a) { sel.add(new Option(a.texto, a.anio, false, a.anio === valor)); });
};
</script>
@endPushOnce
