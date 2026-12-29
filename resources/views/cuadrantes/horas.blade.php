@extends('layouts.app')

@section('title', 'Añadir horas extra · Policía Local de Sa Pobla')

@php
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $datosDia = ['policia' => $p->id, 'fecha' => $fecha];
@endphp

@section('content')
<div class="container">
    <x-cabecera titulo="Añadir horas extra" ayuda="Horas de más para un agente un día concreto. Se suman a sus horas extra." :volver="route('cuadrante', ['mes' => substr($fecha, 0, 7)])">
        <x-slot:mas>Es un turno extra que ya queda asignado: sale en el cuadrante, en el reporte y en sus turnos extra, y se le avisa. No se convoca a nadie ni se avisa a la plantilla. Vale para un día libre y para alargar o completar un día en que ya trabaja; en ese caso pon solo las horas de más.</x-slot:mas>
        <x-slot:mas>Se comprueban el descanso y las horas máximas. Si no se cumplen, te lo dice y puedes marcar «Asignar igualmente». Lo que no se puede ni así es que las horas se pisen con otro servicio suyo ni juntar Día y Tarde el mismo día.</x-slot:mas>
    </x-cabecera>

    <div class="card mb-4"><div class="card-body">
        <p><strong>Nº {{ $p->numero_interno }}</strong> {{ $p->nombre }} · {{ $F::conDia($fecha) }}
            @if ($esp = app(\App\Support\Reglas::class)->etiquetaDiaEspecial($fecha))<span class="badge-dia-especial">★ {{ $esp }}</span>@endif</p>

        <h2 class="tarjeta-titulo mt-3">Sus días alrededor</h2>
        <table class="mini-cuadrante" aria-label="Nº {{ $p->numero_interno }}: 3 días antes y 3 después">
            <tr>@foreach ($alrededor as $c)<th>{{ substr($F::corta($c['fecha']), 0, 5) }}</th>@endforeach</tr>
            <tr>@foreach ($alrededor as $c)<td class="{{ $c['clase'] }} {{ $c['elegido'] ? 'es-dia-elegido' : '' }}" @if ($c['elegido']) aria-current="date" @endif>{{ $c['codigo'] }}</td>@endforeach</tr>
        </table>

        @if ($extras->isNotEmpty())
            <h2 class="tarjeta-titulo mt-3">Horas extra que ya tiene ese día</h2>
            @foreach ($extras as $v)
                <div class="d-flex gap-2 items-center flex-wrap mb-2" id="extra-{{ $v->id }}">
                    <span>{{ $CM::labelTurno($v->turno) }}{{ $v->motivo ? ' · '.$v->motivo : '' }}</span>
                    <a class="btn btn-sm btn-secondary" href="{{ route('turnos-extra.show', 'local-'.$v->id) }}">Ver</a>
                    @if (\App\Services\TurnoExtraService::esDelCuadrante($v))
                        <form method="POST" action="{{ route('cuadrantes.quitarHoras', $v->id) }}">@csrf
                            <button class="btn btn-sm btn-outline-danger" type="submit" data-confirmar="¿Quitar estas horas extra? Dejan de contar y se avisa al agente." data-confirmar-peligro>Quitar</button>
                        </form>
                    @endif
                </div>
            @endforeach
        @endif

        <form method="POST" action="{{ route('cuadrantes.anadirHoras') }}" id="form-horas" class="mt-3" data-resumen="{{ route('cuadrantes.resumenHoras', $datosDia) }}">
            @csrf
            <input type="hidden" name="policia_id" value="{{ $p->id }}"><input type="hidden" name="fecha" value="{{ $fecha }}">
            @if ($libre)
                <div class="d-flex gap-2 flex-wrap mb-3">
                    <button class="btn btn-secondary" type="button" data-horas="06:00-18:00">Día completo</button>
                    <button class="btn btn-secondary" type="button" data-horas="18:00-06:00">Tarde completa</button>
                </div>
            @endif
            <div class="d-flex gap-2 flex-wrap">
                <div class="form-group"><label class="form-label" for="ho-ini">Empieza</label><input class="form-control" type="time" id="ho-ini" name="hora_inicio" value="{{ old('hora_inicio') }}" required></div>
                <div class="form-group"><label class="form-label" for="ho-fin">Termina</label><input class="form-control" type="time" id="ho-fin" name="hora_fin" value="{{ old('hora_fin') }}" required></div>
            </div>
            <p class="form-help">Pon solo las horas de más. Si termina antes de empezar, acaba al día siguiente.</p>
            <div class="form-group"><label class="form-label" for="ho-motivo">Motivo</label><input class="form-control" id="ho-motivo" name="motivo" maxlength="300" value="{{ old('motivo') }}" required></div>
            <div id="ho-resumen" class="alert alert-info" role="status" hidden></div>
            <div id="ho-problema" class="alert alert-warning" role="alert" hidden></div>
            <label class="d-flex gap-2 casilla-texto mb-3" id="ho-forzar" @if (! old('forzar')) hidden @endif><input type="checkbox" name="forzar" value="1" @checked(old('forzar'))> Asignar igualmente aunque no cumpla el descanso o las horas máximas</label>
            <div class="actions d-flex gap-2 flex-wrap">
                <button class="btn btn-primary" type="submit" id="ho-guardar">Añadir horas extra</button>
                <a class="btn btn-secondary" href="{{ route('cuadrantes.ajuste', $datosDia) }}">Otras opciones</a>
            </div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('form-horas'), ini = document.getElementById('ho-ini'), fin = document.getElementById('ho-fin');
    var resumen = document.getElementById('ho-resumen'), problema = document.getElementById('ho-problema'), forzar = document.getElementById('ho-forzar'), guardar = document.getElementById('ho-guardar');
    var pedido = 0;
    // Lo calcula el servidor con las mismas reglas que al guardar.
    function pintar() {
        var este = ++pedido;
        if (!ini.value || !fin.value) { resumen.hidden = problema.hidden = true; guardar.disabled = false; return; }
        fetch(form.dataset.resumen + '&hora_inicio=' + encodeURIComponent(ini.value) + '&hora_fin=' + encodeURIComponent(fin.value), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (este !== pedido) return; // ya se han cambiado las horas
                resumen.textContent = d.texto || ''; resumen.hidden = !d.texto;
                problema.textContent = d.problema || ''; problema.hidden = !d.problema;
                forzar.hidden = !d.forzable;
                if (!d.forzable) forzar.querySelector('input').checked = false;
                guardar.disabled = !!d.problema && !d.forzable;
            })
            .catch(function () { if (este === pedido) { resumen.hidden = problema.hidden = true; guardar.disabled = false; } });
    }
    [ini, fin].forEach(function (c) { c.addEventListener('input', pintar); });
    document.querySelectorAll('[data-horas]').forEach(function (b) {
        b.addEventListener('click', function () { var h = b.dataset.horas.split('-'); ini.value = h[0]; fin.value = h[1]; pintar(); });
    });
    pintar();
})();
</script>
@endpush
