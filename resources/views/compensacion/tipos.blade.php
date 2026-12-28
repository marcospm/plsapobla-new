@extends('layouts.app')

@section('title', 'Tipos de compensación · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera titulo="Tipos de compensación" ayuda="De qué son los días y las horas que se le dan a un agente." :volver="route('compensacion.dias')">
        <x-slot:mas>De qué son los días y las horas que se le dan a un agente. Salen al añadirlos y en el reporte de compensación. Un tipo que ya se ha usado se puede renombrar, pero no eliminar.</x-slot:mas>
    </x-cabecera>

    <div class="card mb-4"><div class="card-body">
        <h2 class="tarjeta-titulo">Nuevo tipo</h2>
        <form method="POST" action="{{ route('compensacion.tipos.store') }}" class="d-flex gap-2 flex-wrap items-end">
            @csrf
            <div class="form-group flex-1"><label class="form-label" for="tc-nombre">Nombre</label>
                <input class="form-control" id="tc-nombre" name="nombre" maxlength="120" required value="{{ old('nombre') }}" placeholder="Por ejemplo: Asistencia a juicio"></div>
            <button class="btn btn-primary" type="submit">Añadir tipo</button>
        </form>
    </div></div>

    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile" id="tipos-compensacion">
            <thead><tr><th>Nombre</th><th>Veces usado</th><th></th></tr></thead>
            <tbody>
            @foreach ($tipos as $t)
                <tr id="tipo-{{ $t->id }}">
                    <td data-label="Nombre">
                        @if ($t->fijo)
                            <strong>{{ $t->nombre }}</strong>
                        @else
                            <form method="POST" action="{{ route('compensacion.tipos.update', $t->id) }}" class="d-flex gap-2 flex-wrap items-center">
                                @csrf
                                <input class="form-control flex-1" name="nombre" maxlength="120" required value="{{ $t->nombre }}" aria-label="Nombre del tipo">
                                <button class="btn btn-sm btn-secondary" type="submit">Guardar nombre</button>
                            </form>
                        @endif
                    </td>
                    <td data-label="Veces usado">{{ $t->usos }}</td>
                    <td data-label="">
                        @if ($t->fijo)
                            <span class="text-muted texto-peq">Fijo{{ \App\Services\HojaHorasExtraService::activa() ? ': lo usan las hojas de horas extra' : '' }}</span>
                        @elseif ($t->usos === 0)
                            <form method="POST" action="{{ route('compensacion.tipos.destroy', $t->id) }}">
                                @csrf
                                <button class="btn btn-sm btn-danger" type="submit" data-confirmar="¿Eliminar el tipo «{{ $t->nombre }}»?" data-confirmar-peligro>Eliminar</button>
                            </form>
                        @else
                            <span class="text-muted texto-peq">En uso: no se puede eliminar</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
</div>
@endsection
