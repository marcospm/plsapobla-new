@extends('layouts.app')

@section('title', 'Tipos de permiso · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera titulo="Tipos de permiso" ayuda="Los tipos entre los que elige el agente al pedir un permiso." :volver="route('permisos.index')">
        <x-slot:mas>Los tipos entre los que elige el agente al pedir un permiso. Un tipo que ya tiene permisos se puede renombrar, pero no eliminar.</x-slot:mas>
    </x-cabecera>

    <div class="card mb-4"><div class="card-body">
        <h2 class="tarjeta-titulo">Nuevo tipo</h2>
        <form method="POST" action="{{ route('permisos.tipos.store') }}" class="d-flex gap-2 flex-wrap items-end">
            @csrf
            <div class="form-group flex-1"><label class="form-label" for="tp-nombre">Nombre</label>
                <input class="form-control" id="tp-nombre" name="nombre" maxlength="120" required value="{{ old('nombre') }}" placeholder="Por ejemplo: Permiso por mudanza"></div>
            <button class="btn btn-primary" type="submit">Añadir tipo</button>
        </form>
    </div></div>

    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile" id="tipos-permiso">
            <thead><tr><th>Nombre</th><th>Permisos</th><th></th></tr></thead>
            <tbody>
            @forelse ($tipos as $t)
                <tr id="tipo-{{ $t->id }}">
                    <td data-label="Nombre">
                        <form method="POST" action="{{ route('permisos.tipos.update', $t->id) }}" class="d-flex gap-2 flex-wrap items-center">
                            @csrf
                            <input class="form-control flex-1" name="nombre" maxlength="120" required value="{{ $t->nombre }}" aria-label="Nombre del tipo">
                            <button class="btn btn-sm btn-secondary" type="submit">Guardar nombre</button>
                        </form>
                    </td>
                    <td data-label="Permisos">{{ $t->usos }}</td>
                    <td data-label="">
                        @if ($t->usos === 0)
                            <form method="POST" action="{{ route('permisos.tipos.destroy', $t->id) }}">
                                @csrf
                                <button class="btn btn-sm btn-danger" type="submit" data-confirmar="¿Eliminar el tipo «{{ $t->nombre }}»?" data-confirmar-peligro>Eliminar</button>
                            </form>
                        @else
                            <span class="text-muted texto-peq" title="Ya hay permisos de este tipo">En uso: no se puede eliminar</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="3">Todavía no hay tipos de permiso.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>

</div>
@endsection
