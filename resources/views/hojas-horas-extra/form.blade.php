@extends('layouts.app')

@php $H = \App\Services\HojaHorasExtraService::class; $v = fn ($k) => old("d.$k", $d[$k] ?? ''); @endphp

@section('title', 'Hoja de horas extra · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera :titulo="'Hoja de horas extra'.($procesada ? ' · Nº '.($agente?->numero_interno ?: '—') : '')" :volver="$procesada ? route('hojas.show', $h->id) : route('hojas.index')"><x-slot:extra><p class="text-muted mb-0">{{ $a['municipio'] }} · {{ \App\Support\Fechas::conDia($a['fecha']) }} · {{ $H::textoTurno($a) }}
        @if ($h) · @include('hojas-horas-extra._estado', ['estado' => $h->estado])@endif</p></x-slot:extra></x-cabecera>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ $procesada ? route('hojas.corregir', $h->id) : route('hojas.guardar', [$a['origen'], $a['referencia_id']]) }}">
            @csrf
            @if ($procesada)
                <p class="form-help">Esta hoja ya está procesada. Lo que corrijas queda guardado en Auditoría y la hoja sigue procesada.</p>
            @else
                <p class="form-help">Ningún campo es obligatorio. Puedes guardarla a medias y enviarla cuando quieras. Mientras no esté procesada la puedes corregir y volver a enviar. La parte del sotinspector queda en blanco.</p>
            @endif
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group" style="max-width:7rem"><label class="form-label" for="hoja-d-any">Año</label><input class="form-control" id="hoja-d-any" name="d[any]" maxlength="4" value="{{ $v('any') }}"></div>
                <div class="form-group" style="max-width:5rem"><label class="form-label" for="hoja-d-mes">Mes</label><input class="form-control" id="hoja-d-mes" name="d[mes]" maxlength="2" value="{{ $v('mes') }}"></div>
                <div class="form-group" style="max-width:5rem"><label class="form-label" for="hoja-d-dia">Día</label><input class="form-control" id="hoja-d-dia" name="d[dia]" maxlength="2" value="{{ $v('dia') }}"></div>
            </div>
            <div class="form-group"><label class="form-label" for="hoja-d-nombre">Nombre y apellidos</label><input class="form-control" id="hoja-d-nombre" name="d[nombre]" maxlength="160" value="{{ $v('nombre') }}"></div>
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group"><label class="form-label" for="hoja-d-cpIntern">Nº interno</label><input class="form-control" id="hoja-d-cpIntern" name="d[cpIntern]" maxlength="40" value="{{ $v('cpIntern') }}"></div>
                <div class="form-group"><label class="form-label" for="hoja-d-categoria">Categoría</label><input class="form-control" id="hoja-d-categoria" name="d[categoria]" maxlength="80" value="{{ $v('categoria') }}"></div>
            </div>
            <fieldset class="form-group"><legend class="form-label">Día de realización del servicio</legend>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    @foreach ($H::DIAS as $k => [$label])
                        <label class="d-flex gap-2" style="align-items:center"><input type="checkbox" name="d[dias][{{ $k }}]" value="1" @checked(old("d.dias.$k", $d['dias'][$k] ?? false))> {{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>
            <div class="form-group"><label class="form-label" for="hoja-d-motivoTareas">Motivo y tareas realizadas</label><textarea class="form-control" id="hoja-d-motivoTareas" name="d[motivoTareas]" rows="3" maxlength="2000">{{ $v('motivoTareas') }}</textarea></div>
            <div class="form-group" style="max-width:10rem"><label class="form-label" for="hoja-d-totalHores">Total horas</label><input class="form-control" id="hoja-d-totalHores" name="d[totalHores]" maxlength="20" value="{{ $v('totalHores') }}"></div>
            <fieldset class="form-group"><legend class="form-label">Tipo de horas</legend>
                @foreach ($H::TIPOS_HORAS as $k => [$label])<label class="d-flex gap-2" style="align-items:center"><input type="radio" name="d[tipusHores]" value="{{ $k }}" @checked($v('tipusHores') === $k)> {{ $label }}</label>@endforeach
            </fieldset>
            <fieldset class="form-group"><legend class="form-label">Tipo de compensación</legend>
                @foreach ($H::TIPOS_COMP as $k => [$label])<label class="d-flex gap-2" style="align-items:center"><input type="radio" name="d[tipusCompensacio]" value="{{ $k }}" @checked($v('tipusCompensacio') === $k)> {{ $label }}</label>@endforeach
            </fieldset>
            @foreach (collect($H::opciones((string) ($d['opcio'] ?? '')))->groupBy(fn ($o) => $o[0], true) as $grupo => $ops)
                <fieldset class="form-group"><legend class="form-label">{{ $grupo }}</legend>
                    @foreach ($ops as $k => $o)<label class="d-flex gap-2" style="align-items:center"><input type="radio" name="d[opcio]" value="{{ $k }}" @checked($v('opcio') === $k)> {{ $o[2] }}</label>@endforeach
                </fieldset>
            @endforeach
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group"><label class="form-label" for="hoja-d-signatura">Firma (nombre)</label><input class="form-control" id="hoja-d-signatura" name="d[signatura]" maxlength="160" value="{{ $v('signatura') }}"></div>
                <div class="form-group"><label class="form-label" for="hoja-d-dataSignatura">Fecha de firma</label><input class="form-control" type="date" id="hoja-d-dataSignatura" name="d[dataSignatura]" value="{{ $v('dataSignatura') }}"></div>
            </div>
            <div class="form-actions">
                @if ($procesada)
                    <button class="btn btn-primary" type="submit">Guardar corrección</button>
                @else
                <button class="btn btn-primary" type="submit" name="accion" value="enviar" data-confirmar="{{ $h && $h->estado !== 'borrador' ? '¿Enviar de nuevo la hoja corregida?' : '¿Enviar la hoja? Quedará disponible para quien gestiona los turnos extra.' }}" data-confirmar-boton="Enviar">{{ $h && $h->estado !== 'borrador' ? 'Guardar y reenviar' : 'Enviar' }}</button>
                @if (! $h || $h->estado === 'borrador')<button class="btn btn-secondary" type="submit" name="accion" value="borrador">Guardar borrador</button>@endif
                @endif
            </div>
        </form>
    </div></div>
</div>
@endsection
