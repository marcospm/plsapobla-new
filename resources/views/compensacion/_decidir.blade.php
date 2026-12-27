{{-- Cuántos días u horas da una hoja de horas extra ya procesada. $h = la hoja, $d = sus datos, $sinTurno = ya no tiene ese turno. --}}
@php
    $H = \App\Services\HojaHorasExtraService::class;
    $propuesta = \App\Services\DiasCompensacionService::propuesta($d);
    $pide = $H::TIPOS_COMP[$d['tipusCompensacio'] ?? ''][0] ?? null;
    $opcion = $H::OPCIONES[$d['opcio'] ?? ''] ?? null;
@endphp
@if ($sinTurno)<p class="mb-2" style="color:#b91c1c"><strong>Ojo:</strong> el agente ya no tiene asignado el turno de esta hoja. Compruébalo antes de darle días.</p>@endif
<p class="mb-2">En la hoja ha marcado: <strong>{{ $pide ?? 'ni cobro ni días libres' }}</strong>@if ($opcion) · {{ $opcion[0] }}: <strong>{{ $opcion[2] }}</strong>@endif. Total de horas: <strong>{{ trim((string) ($d['totalHores'] ?? '')) ?: 'sin poner' }}</strong>.
    @if ($propuesta === null)<br>La hoja no dice cuántos días le tocan: decídelo tú, en días, en horas o las dos cosas.@else<br><strong>Los días que salen escritos son solo una sugerencia</strong> según lo que marca la hoja: puedes cambiarlos. No se suma nada hasta que lo guardes.@endif</p>
@if ($dudas = \App\Services\DiasCompensacionService::dudas($d))
    <div class="alert alert-warning mb-2"><strong>Revísalo: en la hoja hay algo que no cuadra.</strong>@foreach ($dudas as $duda)<br>{{ $duda }}@endforeach</div>
@endif
<form method="POST" action="{{ route('compensacion.dias.hoja', $h->id) }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">@csrf
    <div><label class="form-label" for="dias-hoja-{{ $h->id }}">Días</label>
        <input class="form-control" style="max-width:8rem" type="number" id="dias-hoja-{{ $h->id }}" name="dias" min="0" max="{{ \App\Services\DiasCompensacionService::MAX_DIAS }}" step="1" value="{{ $propuesta }}"></div>
    <div><label class="form-label" for="horas-hoja-{{ $h->id }}">Horas</label>
        <input class="form-control" style="max-width:8rem" type="number" id="horas-hoja-{{ $h->id }}" name="horas" min="0" max="{{ \App\Services\DiasCompensacionService::MAX_HORAS }}" step="0.5"></div>
    <div style="flex:1 1 14rem"><label class="form-label" for="motivo-hoja-{{ $h->id }}">Nota para el agente (opcional)</label>
        <input class="form-control" type="text" id="motivo-hoja-{{ $h->id }}" name="motivo" maxlength="500"></div>
    <button class="btn btn-gestion" type="submit">Guardar días</button>
</form>
<p class="form-help mb-0">Se suman a su cuenta y le llega un aviso. Pon 0 días si no le corresponde nada.</p>
