{{-- Cuántos días u horas da una hoja de horas extra ya procesada: los pone quien la gestiona. $h = la hoja, $d = sus datos, $sinTurno = ya no tiene ese turno, $porExtras = minutos que lleva por horas extra, $minutosDia = los que son un día. --}}
@php
    $H = \App\Services\HojaHorasExtraService::class;
    $D = \App\Services\DiasCompensacionService::class;
    $pide = $H::TIPOS_COMP[$d['tipusCompensacio'] ?? ''][0] ?? null;
    $opcion = $H::opciones((string) ($d['opcio'] ?? ''))[$d['opcio'] ?? ''] ?? null;
    $horasDia = str_replace('.', ',', (string) round($minutosDia / 60, 2));
@endphp
@if ($sinTurno)<p class="mb-2" style="color:#b91c1c"><strong>Ojo:</strong> el agente ya no tiene asignado el turno de esta hoja. Compruébalo antes de darle días.</p>@endif
<p class="mb-2">En la hoja ha marcado: <strong>{{ $pide ?? 'ni cobro ni días libres' }}</strong>@if ($opcion) · {{ $opcion[0] }}: <strong>{{ $opcion[2] }}</strong>@endif. Total de horas: <strong>{{ trim((string) ($d['totalHores'] ?? '')) ?: 'sin poner' }}</strong>.</p>
@if ($dudas = $D::dudas($d))
    <div class="alert alert-warning mb-2"><strong>Revísalo: en la hoja hay algo que no cuadra.</strong>@foreach ($dudas as $duda)<br>{{ $duda }}@endforeach</div>
@endif
<div class="alert alert-info mb-2">
    <p class="mb-0">Total que se le ha dado por horas extra: <strong>{{ ($porExtras < 0 ? '−' : '').$D::texto(intdiv($porExtras, $minutosDia), $porExtras % $minutosDia) }}</strong>. Incluye lo que ya haya gastado y no cuenta formación ni otros motivos.<br>
        <strong>{{ $horasDia }} horas son un día.</strong> <a href="{{ route('configuraciones') }}#cfg-ausencias">Cambiarlo</a><br>
        <a href="{{ route('compensacion.dias', ['policia' => $h->policia_id]) }}">Ver el desglose de toda su compensación</a></p>
    <p class="mb-0" data-comp-total hidden>Con lo que pongas, ese total será: <strong></strong></p>
</div>
<form method="POST" action="{{ route('compensacion.dias.hoja', $h->id) }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end" data-comp-lleva="{{ $porExtras }}" data-comp-dia="{{ $minutosDia }}">@csrf
    <div><label class="form-label" for="dias-hoja-{{ $h->id }}">Días</label>
        <input class="form-control" style="max-width:8rem" type="number" id="dias-hoja-{{ $h->id }}" name="dias" min="0" max="{{ $D::MAX_DIAS }}" step="1"></div>
    <div><label class="form-label" for="horas-hoja-{{ $h->id }}">Horas</label>
        <input class="form-control" style="max-width:8rem" type="number" id="horas-hoja-{{ $h->id }}" name="horas" min="0" max="{{ $D::MAX_HORAS }}" step="0.5"></div>
    <div style="flex:1 1 14rem"><label class="form-label" for="motivo-hoja-{{ $h->id }}">Nota para el agente (opcional)</label>
        <input class="form-control" type="text" id="motivo-hoja-{{ $h->id }}" name="motivo" maxlength="500"></div>
    <button class="btn btn-gestion" type="submit">Guardar días</button>
</form>
<p class="form-help mb-0">Decide tú cuántos días, horas o las dos cosas le corresponden. Se suman a su cuenta y le llega un aviso. Pon 0 días si no le corresponde nada.</p>
@once
@push('scripts')
<script>
// Al escribir los días o las horas se ve cuánto llevará por horas extra, juntando las horas en días.
document.querySelectorAll('form[data-comp-lleva]').forEach(function (f) {
    var linea = f.previousElementSibling.querySelector('[data-comp-total]');
    f.addEventListener('input', function () {
        var dias = parseInt(f.elements.dias.value, 10) || 0, horas = parseFloat(f.elements.horas.value) || 0, dia = +f.dataset.compDia;
        linea.hidden = !dias && !horas;
        var total = +f.dataset.compLleva + dias * dia + Math.round(horas * 60), abs = Math.abs(total);
        var d = Math.floor(abs / dia), h = abs % dia, partes = [];
        if (d || !h) partes.push(d === 1 ? '1 día' : d + ' días');
        if (h) partes.push(String(Math.round(h / 60 * 100) / 100).replace('.', ',') + ' h');
        linea.querySelector('strong').textContent = (total < 0 ? '−' : '') + partes.join(' y ');
    });
});
</script>
@endpush
@endonce
