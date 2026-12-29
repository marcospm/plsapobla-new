<script>
(function () {
    var f = document.getElementById('te-form'), mun = document.getElementById('te-mun');
    function act() {
        var horario = (f.querySelector('input[name=te_horario]:checked') || {}).value, modo = horario === 'rango' ? 'rango' : 'turno12';
        f.elements.modalidad.value = modo;
        if (modo === 'turno12') f.elements.turno.value = horario;
        var local = !mun || /^\s*(sa pobla)?\s*$/i.test(mun.value);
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
