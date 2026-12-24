{{--
    Varios días o tramos de vacaciones en un mismo envío (periodos[n][inicio|fin|anio]). Sin «Hasta», es un solo día.
    Cada tramo enseña los días de vacaciones que gasta y los conflictos; el total va abajo.
    Uso: @include('partials.periodos-vacaciones', ['hoy' => $hoy, 'agente' => 'p-agente', 'inicial' => '2027-03-10'])
    agente: id del <select> de agente (planificación) o null para uno mismo.
--}}
@php
    $filas = collect(old('periodos', []))->filter(fn ($p) => is_array($p) && (($p['inicio'] ?? '') !== '' || ($p['fin'] ?? '') !== ''))->values()->all();
    if (! $filas) {
        $filas = [['inicio' => $inicial ?? '', 'fin' => '', 'anio' => '']];
    }
@endphp
<div class="periodos" data-periodos data-url="{{ route('vacaciones.turnos') }}" @if (! empty($agente)) data-agente="{{ $agente }}" @endif data-max="{{ \App\Services\VacacionesService::MAX_PERIODOS }}">
    <div class="periodos-lista" data-periodos-lista>
        @foreach ($filas as $i => $p)
            @include('partials.periodo-fila', ['i' => $i, 'inicio' => $p['inicio'] ?? '', 'fin' => $p['fin'] ?? '', 'anio' => $p['anio'] ?? '', 'hoy' => $hoy])
        @endforeach
    </div>
    <template data-periodo-plantilla>
        @include('partials.periodo-fila', ['i' => '__I__', 'inicio' => '', 'fin' => '', 'anio' => '', 'hoy' => $hoy])
    </template>
    <div class="periodos-pie">
        <button type="button" class="btn btn-sm btn-secondary" data-periodo-anadir>+ Añadir otro día o tramo</button>
        <span class="form-help periodos-total" data-periodos-total aria-live="polite"></span>
    </div>
</div>

@include('partials.elegir-anio')

@push('scripts')
<script>
(function () {
    var caja = document.querySelector('[data-periodos]');
    if (!caja) return;
    var lista = caja.querySelector('[data-periodos-lista]');
    var plantilla = caja.querySelector('[data-periodo-plantilla]');
    var total = caja.querySelector('[data-periodos-total]');
    var anadir = caja.querySelector('[data-periodo-anadir]');
    var form = caja.closest('form');
    var enviar = form ? form.querySelector('[type=submit]') : null;
    var agente = caja.dataset.agente ? document.getElementById(caja.dataset.agente) : null;
    var max = parseInt(caja.dataset.max, 10) || 12;
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function filas() { return Array.prototype.slice.call(lista.querySelectorAll('[data-periodo]')); }

    function renumerar() {
        filas().forEach(function (f, i) {
            f.querySelector('[data-num]').textContent = i + 1;
            f.querySelectorAll('input, select').forEach(function (inp) { inp.name = inp.name.replace(/periodos\[[^\]]*\]/, 'periodos[' + i + ']'); });
            f.querySelector('[data-quitar]').hidden = filas().length === 1;
        });
        anadir.hidden = filas().length >= max;
    }

    function rango(f) {
        var ini = f.querySelector('[data-ini]').value, fin = f.querySelector('[data-fin]').value;
        return ini ? [ini, fin && fin >= ini ? fin : ini] : null;
    }

    function resumen() {
        var servicios = 0, tramos = 0, malos = 0, rangos = [];
        filas().forEach(function (f) {
            var r = rango(f);
            f.classList.remove('se-pisa');
            if (!r) return;
            rangos.push([r, f]);
            tramos++;
            servicios += parseInt(f.dataset.servicios || '0', 10);
            if (f.dataset.ok === '0') malos++;
        });
        rangos.sort(function (a, b) { return a[0][0] < b[0][0] ? -1 : 1; });
        for (var i = 1; i < rangos.length; i++) {
            if (rangos[i][0][0] <= rangos[i - 1][0][1]) { rangos[i][1].classList.add('se-pisa'); rangos[i - 1][1].classList.add('se-pisa'); malos++; }
        }
        total.className = 'form-help periodos-total' + (malos ? ' turno-hint-warning' : '');
        total.textContent = !tramos ? '' : (malos
            ? 'Revisa los tramos marcados: así no se puede enviar.'
            : 'Total: ' + servicios + ' día' + (servicios === 1 ? '' : 's') + ' de vacaciones en ' + tramos + (tramos === 1 ? ' tramo.' : ' tramos. Cada tramo se aprueba por separado.'));
        if (enviar) enviar.disabled = malos > 0 || !tramos;
    }

    function comprobar(f) {
        var r = rango(f), info = f.querySelector('[data-info]');
        f.dataset.ok = ''; f.dataset.servicios = '0';
        if (!r) { info.innerHTML = ''; resumen(); return; }
        var turno = (parseInt(f.dataset.turno || '0', 10) || 0) + 1;
        f.dataset.turno = turno;
        info.textContent = 'Comprobando…';
        fetch(caja.dataset.url + '?fecha=' + encodeURIComponent(r[0]) + '&hasta=' + encodeURIComponent(r[1]) + (agente && agente.value ? '&policia_id=' + encodeURIComponent(agente.value) : ''), { headers: { 'Accept': 'application/json' } })
            .then(function (res) { return res.json(); })
            .then(function (d) {
                if (String(turno) !== f.dataset.turno) return; // ya hay otra fecha elegida
                var p = d.periodo || { ok: false, mensaje: '', lineas: [], servicios: 0 };
                f.dataset.ok = p.ok ? '1' : '0';
                ponerAnios(f.querySelector('[data-anio]'), r[0], d.anios);
                if (window.ponerSaldos) ponerSaldos(d.saldos);
                f.dataset.servicios = p.servicios || 0;
                var html = '<strong>' + esc(p.mensaje) + '</strong>';
                if (p.lineas && p.lineas.length) html += ' <details class="periodo-detalle"><summary>Ver días</summary>' + p.lineas.map(esc).join('<br>') + '</details>';
                if (d.conflictos && d.conflictos.length) html += '<br>' + d.conflictos.map(function (c) { return '• ' + esc(c); }).join('<br>');
                info.innerHTML = html;
                info.className = 'periodo-info form-help' + (p.ok && !(d.conflictos || []).length ? '' : ' turno-hint-warning');
                resumen();
            })
            .catch(function () { info.textContent = ''; resumen(); });
    }

    function preparar(f) {
        var ini = f.querySelector('[data-ini]'), fin = f.querySelector('[data-fin]');
        ini.addEventListener('change', function () { if (fin.value && fin.value < ini.value) fin.value = ''; fin.min = ini.value || fin.min; ponerAnios(f.querySelector('[data-anio]'), ini.value); comprobar(f); });
        fin.addEventListener('change', function () { comprobar(f); });
        f.querySelector('[data-quitar]').addEventListener('click', function () { f.remove(); renumerar(); resumen(); });
        if (ini.value) comprobar(f);
    }

    anadir.addEventListener('click', function () {
        var div = document.createElement('div');
        div.innerHTML = plantilla.innerHTML.trim();
        var f = div.firstElementChild;
        lista.appendChild(f);
        renumerar();
        preparar(f);
        f.querySelector('[data-ini]').focus();
        resumen();
    });
    if (agente) agente.addEventListener('change', function () { filas().forEach(comprobar); });
    filas().forEach(preparar);
    renumerar();
    resumen();
})();
</script>
@endpush
