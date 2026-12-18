@extends('layouts.app')

@section('title', 'Confirmar cambio manual · Policía Local de Sa Pobla')

@php
    use App\Support\CuadranteMensual as CM;
    use App\Support\Fechas as F;
    $num = fn ($p) => 'Nº '.($p->numero_interno ?: $p->username).($p->nombre ? ' · '.$p->nombre : '');
    $festivo = fn (?string $f) => $f ? ' <span class="badge-dia-especial" title="'.e($f).'">★ '.e($f).'</span>' : '';
@endphp

@section('content')
<div class="container">
    <h1>¿Confirmas este cambio de turno?</h1>
    <x-aviso tipo="aviso" titulo="Revisa antes de confirmar" id="aviso-confirmar-manual">
        Cumple todas las reglas. Al pulsar «Confirmar el cambio» queda <strong>aprobado y aplicado en el cuadrante</strong> al momento y se avisa a los dos agentes.
    </x-aviso>
    <div class="card"><div class="card-body">
        <p><strong>{{ $num($sol) }}</strong> deja su {{ CM::labelTurno($d['turno_solicitante']) }} del {{ F::conDia($d['fecha_solicitante']) }}{!! $festivo($festivoSol) !!}
            y pasa a hacer el {{ CM::labelTurno($d['turno_destinatario']) }} del {{ F::conDia($d['fecha_destinatario']) }}.</p>
        <p><strong>{{ $num($dest) }}</strong> deja su {{ CM::labelTurno($d['turno_destinatario']) }} del {{ F::conDia($d['fecha_destinatario']) }}{!! $festivo($festivoDest) !!}
            y pasa a hacer el {{ CM::labelTurno($d['turno_solicitante']) }} del {{ F::conDia($d['fecha_solicitante']) }}.</p>
        @if (! empty($d['motivo']))<p><strong>Motivo:</strong> {{ $d['motivo'] }}</p>@endif

        <div class="form-actions" style="flex-wrap:wrap">
            <form method="POST" action="{{ route('cambios.manual.store') }}" id="form-confirmar-manual">
                @csrf
                @foreach (['solicitante_id', 'destinatario_id', 'fecha_solicitante', 'turno_solicitante', 'fecha_destinatario', 'turno_destinatario', 'motivo'] as $campo)
                    <input type="hidden" name="{{ $campo }}" value="{{ $d[$campo] ?? '' }}">
                @endforeach
                <button class="btn btn-primary" type="submit">Confirmar el cambio</button>
            </form>
            <form method="GET" action="{{ route('cambios.manual') }}">
                @foreach (['solicitante_id', 'destinatario_id', 'fecha_solicitante', 'turno_solicitante', 'fecha_destinatario', 'turno_destinatario', 'motivo'] as $campo)
                    <input type="hidden" name="{{ $campo }}" value="{{ $d[$campo] ?? '' }}">
                @endforeach
                <button class="btn btn-secondary" type="submit">Volver y corregir</button>
            </form>
        </div>
    </div></div>
</div>
@endsection
