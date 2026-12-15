@extends('layouts.app')

@section('title', 'Ajuste manual · Policía Local de Sa Pobla')

@php $tipoTxt = ['libre' => 'Libre', 'ap' => 'AP', 'baja' => 'Baja', 'vacaciones' => 'Vacaciones', 'compensacion' => 'Compensación']; @endphp

@section('content')
<div class="container">
    <h1>Ajustar un día a mano</h1>
    <p class="text-muted">Sustituye el día de un agente sin cupos, descansos ni antelación. No crea ni cancela solicitudes: solo cambia el cuadrante. Queda en auditoría.</p>
    <form method="GET" class="card mb-4"><div class="card-body d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
        <div class="form-group"><label class="form-label">Agente</label><select class="form-control" name="policia" required><option value="">— Elige —</option>@foreach ($agentes as $a)<option value="{{ $a->id }}" @selected($p && $p->id === $a->id)>Nº {{ $a->numero_interno }} {{ $a->nombre }}</option>@endforeach</select></div>
        <div class="form-group"><label class="form-label">Fecha</label><input class="form-control" type="date" name="fecha" value="{{ $fecha }}" required></div>
        <button class="btn btn-secondary" type="submit">Ver día</button>
    </div></form>

    @if ($p)
        <div class="card"><div class="card-body">
            <p><strong>Nº {{ $p->numero_interno }}</strong> · {{ \App\Support\Fechas::conDia($fecha) }} · Ahora:
                {{ $dias->isEmpty() ? 'sin cuadrante' : $dias->map(fn ($d) => $d->tipo === 'trabajo' ? \App\Support\CuadranteMensual::labelTurno($d->turno) : ($tipoTxt[$d->tipo] ?? $d->tipo))->implode(' + ') }}
                @if ($aj)<span class="badge badge-warning">Ajuste manual{{ $aj['motivo'] ? ': '.$aj['motivo'] : '' }}</span>@endif
                @if ($tutor)<span class="badge badge-warning">Policía tutor {{ $tutor->hora_inicio }}–{{ $tutor->hora_fin }}</span>@endif</p>
            @if ($tutor)
                <form method="POST" action="{{ route('cuadrantes.quitarTutor', $tutor->id) }}" class="d-flex gap-2" style="align-items:center;flex-wrap:wrap;margin-bottom:0.75rem">@csrf
                    <input type="hidden" name="fecha" value="{{ $fecha }}">
                    <span class="text-muted">Policía tutor
                        @if (substr($tutor->fecha_inicio, 0, 10) !== substr($tutor->fecha_fin, 0, 10)) del {{ \App\Support\Fechas::corta($tutor->fecha_inicio) }} al {{ \App\Support\Fechas::corta($tutor->fecha_fin) }}@endif.</span>
                    <button class="btn btn-sm btn-secondary" type="submit" onclick="return confirm('¿Quitar el policía tutor de este día? Su turno vuelve a contar.')">Quitar policía tutor este día</button>
                </form>
            @endif
            <p class="text-muted">Restantes {{ substr($fecha, 0, 4) }}: AP {{ $cupos['ap']['restantes'] ?? '—' }} · vacaciones {{ $cupos['vacaciones']['restantes'] ?? '—' }} · compensación {{ $cupos['compensacion']['restantes'] ?? '—' }}</p>
            <form method="POST" action="{{ route('cuadrantes.aplicarAjuste') }}">
                @csrf
                <input type="hidden" name="policia_id" value="{{ $p->id }}"><input type="hidden" name="fecha" value="{{ $fecha }}">
                <fieldset class="form-group"><legend class="form-label">Poner</legend>
                    <div class="d-flex gap-2" style="flex-wrap:wrap">
                        @foreach (\App\Services\CuadranteAdminService::MODOS as $k => [$l, $det])
                            <label class="d-flex gap-2" style="align-items:center;border:1px solid #e5e7eb;border-radius:8px;padding:0.4rem 0.6rem"><input type="radio" name="modo" value="{{ $k }}" required @checked(old('modo', $aj['modo'] ?? null) === $k)> <span><strong>{{ $l }}</strong><br><small class="text-muted">{{ $det }}</small></span></label>
                        @endforeach
                        @if (! $tutor && $esTutor)
                            <label class="d-flex gap-2" style="align-items:center;border:1px solid #e5e7eb;border-radius:8px;padding:0.4rem 0.6rem"><input type="radio" name="modo" value="tutor" required @checked(old('modo') === 'tutor')> <span><strong>Policía tutor</strong><br><small class="text-muted">Se ve «PT» y el turno deja de contar</small></span></label>
                        @endif
                    </div>
                </fieldset>
                <div id="aj-tutor" @if (old('modo') !== 'tutor') hidden @endif>
                    <div class="d-flex gap-2" style="flex-wrap:wrap">
                        <div class="form-group"><label class="form-label" for="aj-hi">Hora inicio</label><input class="form-control" type="time" id="aj-hi" name="hora_inicio" value="{{ old('hora_inicio', '08:00') }}"></div>
                        <div class="form-group"><label class="form-label" for="aj-hf">Hora fin</label><input class="form-control" type="time" id="aj-hf" name="hora_fin" value="{{ old('hora_fin', '15:00') }}"></div>
                    </div>
                    <label class="d-flex gap-2" style="align-items:center;margin-bottom:0.75rem"><input type="checkbox" name="publicar_extras" value="1"> Si tapa un turno de trabajo, crear ahora el turno extra para cubrirlo</label>
                </div>
                <div class="form-group"><label class="form-label">Motivo</label><input class="form-control" name="motivo" maxlength="300" value="{{ old('motivo') }}"></div>
                <label class="d-flex gap-2" style="align-items:center;margin-bottom:0.75rem"><input type="checkbox" name="sin_cupo" value="1"> Aplicar sin cupo (si no le quedan días de AP, vacaciones o compensación)</label>
                <div class="actions d-flex gap-2" style="flex-wrap:wrap">
                    <button class="btn btn-primary" type="submit">Aplicar</button>
                </div>
            </form>
            @if ($aj)
                <form method="POST" action="{{ route('cuadrantes.quitarAjuste') }}" style="margin-top:0.75rem">@csrf
                    <input type="hidden" name="policia_id" value="{{ $p->id }}"><input type="hidden" name="fecha" value="{{ $fecha }}">
                    <button class="btn btn-secondary" type="submit" onclick="return confirm('¿Quitar el ajuste y devolver el día a como estaba?')">Quitar ajuste (volver al ciclo)</button>
                </form>
            @endif
        </div></div>
    @endif
    <p style="margin-top:1rem">
        <a href="{{ route('cuadrante', ['mes' => substr($fecha, 0, 7)]) }}" class="btn btn-secondary">Volver al cuadrante</a>
        @if (auth()->user()->isAdmin())<a href="{{ route('cuadrantes.admin') }}" class="btn btn-secondary">Gestión de cuadrantes</a>@endif
    </p>
</div>
@endsection

@push('scripts')
<script>
// Las horas de policía tutor solo aparecen con esa opción marcada.
document.querySelectorAll('input[name=modo]').forEach(function (r) {
    r.addEventListener('change', function () {
        var caja = document.getElementById('aj-tutor');
        if (caja) caja.hidden = document.querySelector('input[name=modo]:checked').value !== 'tutor';
    });
});
</script>
@endpush
