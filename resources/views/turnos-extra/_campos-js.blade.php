<script>
(function () {
    var f = document.getElementById('te-form'), mun = document.getElementById('te-mun');
    var enPobla = null;
    function act() {
        var local = !mun || /^\s*(sa pobla)?\s*$/i.test(mun.value), elegido = f.querySelector('input[name=te_horario]:checked');
        // En otro municipio no hay Día ni Tarde: siempre de una hora a otra. Al volver a Sa Pobla, lo que estaba elegido.
        if (!local && elegido && elegido.value !== 'rango') { enPobla = elegido; f.querySelector('input[name=te_horario][value=rango]').checked = true; }
        if (local && enPobla) { enPobla.checked = true; enPobla = null; }
        f.querySelectorAll('[data-turno-pobla]').forEach(function (el) { el.style.display = local ? '' : 'none'; });
        var horario = (f.querySelector('input[name=te_horario]:checked') || {}).value, modo = horario === 'rango' ? 'rango' : 'turno12';
        f.elements.modalidad.value = modo;
        if (modo === 'turno12') f.elements.turno.value = horario;
        f.querySelectorAll('[data-modo]').forEach(function (el) { el.style.display = el.getAttribute('data-modo') === modo ? '' : 'none'; });
        ['te-hi', 'te-hf'].forEach(function (id) { document.getElementById(id).required = modo === 'rango'; });
        f.querySelectorAll('[data-solo=otro]').forEach(function (el) { el.style.display = (!local && modo === 'rango') ? '' : 'none'; });
        f.querySelectorAll('[data-solo-mun]').forEach(function (el) { el.style.display = (el.getAttribute('data-solo-mun') === '1') === !local ? '' : 'none'; });
    }
    f.addEventListener('change', act); if (mun) mun.addEventListener('input', act); act();
    f.addEventListener('reset', function () { setTimeout(act, 0); });
    f.addEventListener('submit', function (e) { if (!e.defaultPrevented) f.querySelector('button[type=submit]').disabled = true; });
})();
</script>
