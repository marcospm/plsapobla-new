{{--
    Cuadro informativo de AP y vacaciones: lo que queda de cada año, también de los que ahora no se pueden elegir.
    Sale con lo de quien pide y se actualiza con ponerSaldos(saldos) al cambiar la fecha o el agente.
--}}
@php
    $svcSaldo = app($cfg['ruta'] === 'ap' ? \App\Services\ApService::class : \App\Services\VacacionesService::class);
    $deSaldo = $s ? (int) $s->solicitante_id : (auth()->user()->gestionaCuadrante() ? (int) old('policia_id', request('policia')) : 0);
    $fechaSaldo = (string) old('fecha', old('fecha_inicio', $s ? substr((string) ($s->fecha ?? $s->fecha_inicio), 0, 10) : ($fechaInicial ?? '')));
    $fechaSaldo = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaSaldo) ? $fechaSaldo : null;
    $saldos = $svcSaldo->saldos(auth()->user(), \App\Models\Policia::find($deSaldo) ?? auth()->user(), $fechaSaldo, $s ? (int) $s->id : null);
@endphp
<div class="saldo-anios" id="saldo-anios" aria-live="polite">
    <strong>{{ $cfg['ruta'] === 'ap' ? 'Días de AP por año' : 'Días de vacaciones por año' }}</strong>
    <ul>
        @foreach ($saldos as $a)
            <li @class(['toca' => $a['toca']])><strong>{{ $a['anio'] }}</strong>: {{ $a['texto'] }}@if ($a['toca']) <span class="badge badge-info">Se gasta de este año</span>@endif</li>
        @endforeach
    </ul>
</div>

@push('scripts')
<script>
(function () {
    var lista = document.querySelector('#saldo-anios ul'), agente = document.getElementById('f-agente');
    window.ponerSaldos = function (saldos) {
        if (!saldos || !saldos.length) return;
        lista.textContent = '';
        saldos.forEach(function (a) {
            var li = document.createElement('li'), y = document.createElement('strong');
            y.textContent = a.anio;
            li.append(y, ': ' + a.texto);
            if (a.toca) {
                var marca = document.createElement('span');
                marca.className = 'badge badge-info';
                marca.textContent = 'Se gasta de este año';
                li.className = 'toca';
                li.append(' ', marca);
            }
            lista.appendChild(li);
        });
    };
    // Al elegir otro agente sin fecha todavía, nadie más pregunta al servidor: se piden aquí los suyos.
    if (agente && agente.tagName === 'SELECT') agente.addEventListener('change', function () {
        var conFecha = Array.prototype.some.call(document.querySelectorAll('#f-fecha, #f-inicio, [data-ini]'), function (i) { return i.value; });
        if (conFecha) return;
        var elegido = agente.value;
        fetch(@json(route($cfg['ruta'].'.turnos')) + '?fecha=' + @json(\App\Support\Fechas::hoy()) + (elegido ? '&policia_id=' + encodeURIComponent(elegido) : ''), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (agente.value !== elegido) return; // ya hay otro agente elegido
                ponerSaldos((d.saldos || []).map(function (a) { return { anio: a.anio, texto: a.texto, toca: false }; }));
            });
    });
})();
</script>
@endpush