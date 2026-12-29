@extends('layouts.app')

@section('title', ($historial ? 'Historial de cambios' : 'Cambios de turno').' · Policía Local de Sa Pobla')

@php
    $reglasDia = app(\App\Support\Reglas::class);
    // Fecha con su día y, si cae en festivo o evento, la estrella.
    $dia = function ($f) use ($reglasDia) {
        $esp = $reglasDia->etiquetaDiaEspecial(substr((string) $f, 0, 10));

        return e(\App\Support\Fechas::conDia($f)).($esp ? ' <span class="badge-dia-especial" title="'.e($esp).'">★ '.e($esp).'</span>' : '');
    };
    $resumen = function ($s) use ($dia, $reglasDia) {
        $g = fn ($n, $grupo) => e($n ?: '—').($grupo !== null ? ' · G'.$grupo : '');
        if (($s->tipo ?? '') === 'cobertura') {
            return 'Nº '.$g($s->num_sol, $s->grupo_sol).' '.e(\App\Support\CuadranteMensual::labelTurno($s->turno_solicitante)).' ('.$dia($s->fecha_solicitante).')'
                .' ← cubre Nº '.$g($s->num_dest, $s->grupo_dest).' <em>(cobertura)</em>';
        }
        $especiales = collect([$s->fecha_solicitante, $s->fecha_destinatario])->map(fn ($f) => $reglasDia->etiquetaDiaEspecial(substr((string) $f, 0, 10)))->filter()->unique();

        return view('cambios._lados', ['lados' => \App\Services\CambioTurnoService::lados($s, ($s->num_sol ?: '—').($s->grupo_sol !== null ? ' · G'.$s->grupo_sol : ''), ($s->num_dest ?: '—').($s->grupo_dest !== null ? ' · G'.$s->grupo_dest : ''))])->render()
            .$especiales->map(fn ($e) => '<span class="badge-dia-especial">★ '.e($e).'</span>')->implode(' ');
    };
    $deshecha = fn ($s) => $s->estado === 'cancelada' && ($s->deshecha ?? false);
    $yo = (int) auth()->id();
    $pide = fn ($s) => str_starts_with((string) $s->estado, 'pendiente') ? 'pide' : 'pidió';
    // En amarillo solo lo que sigue pendiente.
    $tono = fn ($s) => str_starts_with((string) $s->estado, 'pendiente') ? 'cambio-de-otro' : 'cambio-cerrado';
    // De quién es cada cambio, dicho para quien lo mira, y a quién se espera.
    $deQuien = fn ($s) => match (true) {
        ! empty($s->registrado_por_id) => ['Lo registró un responsable', 'cambio-cerrado'],
        (int) $s->solicitante_id === $yo => ['Lo pediste tú', 'cambio-mio'],
        (int) $s->destinatario_id === $yo => ['Te lo '.$pide($s).' Nº '.($s->num_sol ?: '—'), $tono($s)],
        default => ['Nº '.($s->num_sol ?: '—').' se lo '.$pide($s).' a Nº '.($s->num_dest ?: '—'), $tono($s)],
    };
    $falta = fn ($s) => match (true) {
        $s->estado === 'pendiente_destinatario' => (int) $s->destinatario_id === $yo ? 'Falta que respondas tú' : 'Falta que responda Nº '.($s->num_dest ?: '—'),
        $s->estado === 'pendiente_aprobaciones' => $pendientes->contains('id', $s->id) ? 'Falta que lo apruebes tú' : 'Falta que lo apruebe un responsable del cuadrante',
        default => null,
    };
    $nPendientes = $pendientes->count() + $paraLeer->count();
@endphp

@section('content')
<div class="container">
    <x-cabecera :titulo="$historial ? 'Historial de cambios de turno' : 'Cambios de turno'" :volver="route('dashboard')">
        @unless ($historial)<a href="{{ route('cambios.create') }}" class="btn btn-primary">Nuevo cambio</a>@endunless
        @if (! $historial && ($puedeManual ?? false))<a href="{{ route('cambios.manual') }}" class="btn btn-gestion" id="btn-cambio-manual">Cambio manual entre dos agentes</a>@endif
    </x-cabecera>

    {{-- Primero la lista con lo suyo; lo que espera respuesta va debajo y desde aquí se llega con un toque. --}}
    @if ($nPendientes)
        <p class="cambios-ir-pendientes"><a class="btn" href="{{ $pendientes->count() ? '#cambios-por-responder' : '#cambios-para-leer' }}">Ver pendientes de otros agentes ({{ $nPendientes }}) ↓</a></p>
    @endif

    @unless ($historial)@include('partials.pestanas-lista')@endunless
    <form method="GET" class="card mb-3" data-autofiltro><div class="card-body"><div class="balance-toolbar">
        @if (! $historial && $pestanas->etiqueta)<input type="hidden" name="ver" value="{{ $pestanas->otros ? 'otros' : 'mias' }}">@endif
        @if ($historial)
            <div class="balance-toolbar-field">
                <label class="form-label" for="flt-policia">Policía</label>
                <select class="form-control" id="flt-policia" name="policia" onchange="this.form.submit()">
                    <option value="all">Todos</option>
                    @foreach ($agentes as $a)<option value="{{ $a->id }}" @selected($q['policia'] == $a->id)>{{ $a->numero_interno }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>@endforeach
                </select>
            </div>
        @endif
        <div class="balance-toolbar-field">
            <label class="form-label" for="flt-estado">Estado</label>
            <select class="form-control" id="flt-estado" name="estado" onchange="this.form.submit()">
                <option value="all">Todos</option>
                @foreach (\App\Services\CambioTurnoService::ESTADOS as $v => [$etq])<option value="{{ $v }}" @selected($q['estado'] === $v)>{{ $etq }}</option>@endforeach
            </select>
        </div>
        <div class="balance-toolbar-field"><label class="form-label" for="flt-desde">Desde</label><input class="form-control" type="date" id="flt-desde" name="desde" value="{{ $q['desde'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field"><label class="form-label" for="flt-hasta">Hasta</label><input class="form-control" type="date" id="flt-hasta" name="hasta" value="{{ $q['hasta'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field balance-toolbar-search"><label class="form-label" for="flt-texto">Buscar</label><input class="form-control" type="search" id="flt-texto" name="texto" value="{{ $q['texto'] }}" placeholder="{{ $historial ? 'ID, nº, nombre o motivo' : 'Nº agente, motivo…' }}"></div>
    </div>
    @if ($historial)<div class="balance-list-meta" data-autofiltro-zona="total"><span>{{ $lista->total() }} resultado(s)</span> <span class="text-muted">·</span> <span class="text-muted">Total historial: {{ $total }}</span></div>@endif
    </div></form>

    <div class="card" data-autofiltro-zona="lista"><div class="card-body">
        @if ($historial)
            <table class="table table-stack-mobile">
                <thead><tr><th>ID</th><th>Agentes</th><th>Fechas</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @forelse ($lista as $s)
                    @php $cob = ($s->tipo ?? '') === 'cobertura'; @endphp
                    <tr>
                        <td data-label="ID">{{ $s->id }}</td>
                        <td data-label="Agentes">{{ $s->num_sol ?: '—' }} {{ $cob ? '←' : '↔' }} {{ $s->num_dest ?: '—' }}@if ($cob) <em>(cobertura)</em>@endif</td>
                        <td data-label="Fechas">{!! $dia($s->fecha_solicitante) !!}@unless ($cob) ↔ {!! $dia($s->fecha_destinatario) !!}@endunless</td>
                        <td data-label="Estado"><x-estado :valor="$deshecha($s) ? 'deshecha' : $s->estado" tipo="cambio" /></td>
                        <td data-label=""><a href="{{ route('cambios.show', $s->id) }}" class="btn btn-sm btn-secondary">Ver</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5">Vacío.</td></tr>
                @endforelse
                </tbody>
            </table>
        @else
            <h2 class="cambios-titulo">{{ $pestanas->otros ? 'Cambios de todos' : 'Mis cambios' }}</h2>
            <table class="table table-stack-mobile">
                <thead><tr><th>Resumen</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @forelse ($lista as $s)
                    <tr>
                        <td data-label="Resumen"><span class="cambio-quien {{ $deQuien($s)[1] }}">{{ $deQuien($s)[0] }}</span>{!! $resumen($s) !!}</td>
                        <td data-label="Estado"><x-estado :valor="$deshecha($s) ? 'deshecha' : $s->estado" tipo="cambio" />@if ($falta($s))<small class="cambio-falta">{{ $falta($s) }}</small>@endif</td>
                        <td data-label="" class="nowrap"><a href="{{ route('cambios.show', $s->id) }}" class="btn btn-sm {{ $pendientes->contains('id', $s->id) ? 'btn-primary' : 'btn-secondary' }}">{{ $pendientes->contains('id', $s->id) ? 'Ver y responder' : 'Ver' }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="3">{{ $pestanas->otros ? 'Sin solicitudes.' : 'No tienes cambios de turno aquí.' }}{{ $nPendientes ? ' Abajo tienes los pendientes de otros agentes.' : '' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        @endif
        @include('partials.paginador', ['p' => $lista])
    </div></div>

    @if ($pendientes->count())
        <div class="card" id="cambios-por-responder"><div class="card-body">
            <h2 class="cambios-titulo">De otros agentes: esperan tu respuesta ({{ $pendientes->count() }})</h2>
            <table class="table table-stack-mobile">
                <thead><tr><th>Resumen</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @foreach ($pendientes as $s)
                    <tr>
                        <td data-label="Resumen"><span class="cambio-quien {{ $deQuien($s)[1] }}">{{ $deQuien($s)[0] }}</span>{!! $resumen($s) !!}</td>
                        <td data-label="Estado"><x-estado :valor="$s->estado" tipo="cambio" :etiqueta="$s->estado === 'pendiente_destinatario' ? 'Espera tu respuesta' : 'Espera tu aprobación'" /></td>
                        <td data-label="" class="nowrap"><a href="{{ route('cambios.show', $s->id) }}" class="btn btn-sm btn-primary">Ver y responder</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div></div>
    @endif

    @if ($paraLeer->count())
        <div class="card" id="cambios-para-leer"><div class="card-body">
            <h2 class="cambios-titulo">De otros agentes: pendientes de aprobación ({{ $paraLeer->count() }})</h2>
            <table class="table table-stack-mobile">
                <thead><tr><th>Resumen</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @foreach ($paraLeer as $s)
                    <tr>
                        <td data-label="Resumen"><span class="cambio-quien {{ $deQuien($s)[1] }}">{{ $deQuien($s)[0] }}</span>{!! $resumen($s) !!}</td>
                        <td data-label="Estado"><x-estado :valor="$s->estado" tipo="cambio" />@if ($falta($s))<small class="cambio-falta">{{ $falta($s) }}</small>@endif</td>
                        <td data-label="" class="nowrap"><a href="{{ route('cambios.show', $s->id) }}" class="btn btn-sm btn-primary">Ver</a>@include('partials.marcar-leida', ['tipo' => 'cambios', 'id' => $s->id])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div></div>
    @endif
</div>
@endsection
