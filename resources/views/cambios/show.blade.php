@extends('layouts.app')

@section('title', 'Cambio de turno · Policía Local de Sa Pobla')

@php
    use App\Support\Fechas as F;
    [$etq, $cls] = \App\Services\CambioTurnoService::ESTADOS[$s->estado] ?? [$s->estado, 'badge-secondary'];
    $deshecha = $s->estado === 'cancelada' && (bool) ($s->deshecha ?? false);
    if ($deshecha) {
        [$etq, $cls] = ['Deshecho', 'badge-secondary'];
    }
    $paso2 = (bool) $s->aceptada_destinatario_en;
    $paso3 = $s->estado === 'aprobada' || $deshecha;
    // Sin paso del responsable: así está configurado y la solicitud no se quedó esperándolo (aceptada sin aplicar) ni la aprobó nadie.
    $dosPasos = ! $requiereResponsable && ! $aprobador && ! ($paso2 && ! $paso3);
    $cerrada = in_array($s->estado, ['cancelada', 'rechazada'], true);
    // Estado de un paso: hecho, en curso, no llegó a darse (cancelado o rechazado) o pendiente.
    $estadoPaso = fn (bool $hecho, bool $enCurso) => $hecho ? 'hecho' : ($cerrada ? 'cancelado' : ($enCurso ? 'actual' : 'pendiente'));
    $cuando = fn ($f) => $f ? F::conDia(substr((string) $f, 0, 10)).' '.substr((string) $f, 11, 5) : '';
    $pasos = [['texto' => 'Propuesta enviada', 'estado' => 'hecho']];
    if ($registrador) {
        // Cambio hecho a mano: lo confirma un administrador o responsable del cuadrante y se aplica al momento.
        $pasos = [['texto' => 'Cambio hecho a mano por Nº '.($registrador->numero_interno ?: $registrador->username).', aprobado y aplicado en el cuadrante', 'estado' => $paso3 ? 'hecho' : 'cancelado',
            'nota' => $cuando($s->creado_en ?? null)]];
    } elseif ($dosPasos) {
        $pasos[] = ['texto' => 'El compañero acepta y se aplica en el cuadrante', 'estado' => $estadoPaso($paso3, $s->estado === 'pendiente_destinatario')];
    } else {
        $pasos[] = ['texto' => 'El compañero acepta', 'estado' => $estadoPaso($paso2, $s->estado === 'pendiente_destinatario')];
        $pasos[] = ['texto' => 'El administrador o un responsable del cuadrante lo aprueba y se aplica en el cuadrante', 'estado' => $estadoPaso($paso3, $s->estado === 'pendiente_aprobaciones'),
            'nota' => $aprobador ? 'aprobado por Nº '.$aprobador->numero_interno : null];
    }
    if ($s->estado === 'rechazada') {
        $pasos[] = ['texto' => 'Rechazado'.($rechazador ? ' por Nº '.$rechazador->numero_interno : ''), 'estado' => 'error', 'nota' => $cuando($s->rechazada_en)];
    } elseif ($deshecha) {
        $pasos[] = ['texto' => 'Deshecho'.($cancelador ? ' por Nº '.$cancelador->numero_interno : '').': el cuadrante volvió a como estaba', 'estado' => 'error', 'nota' => $cuando($s->cancelada_en ?? null)];
    } elseif ($s->estado === 'cancelada') {
        $pasos[] = ['texto' => 'Cancelado'.($cancelador ? ' por Nº '.$cancelador->numero_interno : '').': no se llegó a aplicar', 'estado' => 'error', 'nota' => $cuando($s->cancelada_en ?? null)];
    }
    $frases = implode("\n\n", \App\Services\CambioTurnoService::frases($s, (string) $sol?->numero_interno, (string) $dest?->numero_interno));
    $bajoMinimo = collect($queda['dotacion'])->filter(fn ($d) => $d['despues'] < $d['antes'] && $d['despues'] < $d['minimo'])
        ->map(fn ($d) => 'Ojo: el '.F::conDia($d['fecha']).' quedarían '.$d['despues'].' de '.$d['minimo'].' policías.')->implode("\n");
    // Para las confirmaciones: el día que cae en festivo o evento.
    $avisoFestivos = collect([[$s->fecha_solicitante, $festivoSol], [$s->fecha_destinatario, $festivoDest]])
        ->filter(fn ($x) => $x[1])->unique(fn ($x) => substr((string) $x[0], 0, 10))
        ->map(fn ($x) => 'El '.F::conDia(substr((string) $x[0], 0, 10)).' es '.\Illuminate\Support\Str::lcfirst($x[1]).'.')->implode("\n");
    $avisoFestivos = $avisoFestivos !== '' ? "\n\n".$avisoFestivos : '';
@endphp

@section('content')
<div class="container">
    <h1>Cambio de turno #{{ $s->id }}</h1>
    @if ($puedeAceptar || $puedeAprobar)
        <x-aviso tipo="accion" titulo="Acción requerida" class="aviso-arriba">{{ $puedeAceptar ? 'Tu compañero te propone este intercambio.' : (in_array((int) auth()->id(), [(int) $s->solicitante_id, (int) $s->destinatario_id], true)
            ? 'Ya está aceptado como agente. Como responsable del cuadrante, falta tu aprobación como mando.' : 'El compañero ya ha aceptado; falta tu aprobación.') }}</x-aviso>
    @elseif ($soloLee)
        <x-aviso tipo="info" titulo="Pendiente de aprobación" class="aviso-arriba">El compañero ya ha aceptado; falta que lo apruebe el administrador o un responsable del cuadrante.</x-aviso>
    @endif
    @if ($festivoSol || $festivoDest)
        <x-aviso tipo="aviso" titulo="Cae en festivo o evento">
            @if ($festivoSol)<div>{{ F::conDia($s->fecha_solicitante) }}: {{ $festivoSol }}</div>@endif
            @if ($festivoDest && substr((string) $s->fecha_destinatario, 0, 10) !== substr((string) $s->fecha_solicitante, 0, 10))<div>{{ F::conDia($s->fecha_destinatario) }}: {{ $festivoDest }}</div>@endif
        </x-aviso>
    @endif
    <div class="card"><div class="card-body">
        <p><strong>Estado:</strong> <x-estado :valor="$deshecha ? 'deshecha' : $s->estado" :etiqueta="$etq" /></p>
        @include('cambios._como-queda')
        @if (trim((string) $s->motivo) !== '')<p><strong>Motivo:</strong> {{ $s->motivo }}</p>@endif
        <x-pasos :pasos="$pasos" class="cambio-pasos" />
        @if ($s->motivo_rechazo)<p><strong>Motivo del rechazo:</strong> {{ $s->motivo_rechazo }}</p>@endif

        @php
            // Uno de los dos agentes actúa como agente; cualquier otro (responsable, admin…) gestiona.
            $interesado = in_array((int) auth()->id(), [(int) $s->solicitante_id, (int) $s->destinatario_id], true);
        @endphp
        <x-gestion>
            @if ($puedeAprobar)
                <form method="POST" action="{{ route('cambios.aprobar', $s->id) }}" data-confirmar="¿Aprobar el cambio? Se aplicará en el cuadrante.{{ "\n\n".$frases.($bajoMinimo !== '' ? "\n\n".$bajoMinimo : '').$avisoFestivos }}" data-confirmar-boton="Aprobar">@csrf<button class="btn btn-primary" type="submit">Aprobar y aplicar</button></form>
            @endif
            @unless ($interesado)
                @include('cambios._rechazar-cancelar')
            @endunless
        </x-gestion>

        <div class="actions d-flex gap-2 flex-wrap items-start mt-4">
            @if ($puedeAceptar)
                <form method="POST" action="{{ route('cambios.aceptar', $s->id) }}" data-confirmar="{{ ($dosPasos ? '¿Aceptar el intercambio? Se aplicará en el cuadrante.' : '¿Aceptar el intercambio?').$avisoFestivos }}" data-confirmar-boton="Aceptar">@csrf<button class="btn btn-primary" type="submit">Aceptar</button></form>
            @endif
            @if ($interesado)
                @include('cambios._rechazar-cancelar')
            @endif
            <a href="{{ route('cambios.index') }}" class="btn btn-volver" data-volver>← Volver</a>
        </div>
        @if ($interesado && $s->estado === 'aprobada' && ! $puedeCancelar)
            <p class="text-muted mt-3 mb-0" id="aviso-deshacer">Este cambio ya está aprobado y aplicado. Si os arrepentís, pedid al administrador o a un responsable del cuadrante que lo deshaga.</p>
        @endif
    </div></div>
</div>
@endsection
