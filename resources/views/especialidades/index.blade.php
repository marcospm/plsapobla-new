@extends('layouts.app')

@section('title', 'Especialidades · Policía Local de Sa Pobla')

@section('content')
@php
    $activas = $lista->where('activo', true);
    $inactivas = $lista->where('activo', false);
    $nombres = $agentes->mapWithKeys(fn ($a) => [(int) $a->id => 'Nº '.$a->numero_interno.($a->nombre ? ' · '.$a->nombre : '')]);
    $abrirNueva = old('_form') === 'nueva';
@endphp
<div class="container">
    <x-cabecera titulo="Especialidades" ayuda="Qué agentes pueden comunicar horas de cada especialidad en «Horas de servicios especiales»." :volver="route('dashboard')">
        <a href="#nueva-especialidad" class="btn btn-primary" onclick="document.getElementById('nueva-especialidad').open = true">+ Nueva especialidad</a>
        <x-slot:mas>
            Solo el agente que tiene una especialidad puede comunicar horas de ella. Si una especialidad ya no se usa, desactívala: deja de ofrecerse, pero se conservan sus horas comunicadas. Solo se puede eliminar si no tiene horas.
        </x-slot:mas>
    </x-cabecera>

    <details class="card mb-4 esp-nueva" id="nueva-especialidad" @if ($abrirNueva || $lista->isEmpty()) open @endif>
        <summary class="card-body"><strong>+ Nueva especialidad</strong></summary>
        <form method="POST" action="{{ route('especialidades.store') }}" class="card-body esp-form" data-codigo-auto>
            @csrf
            <input type="hidden" name="_form" value="nueva">
            <div class="form-group">
                <label class="form-label" for="nueva-nombre">Nombre</label>
                <input class="form-control" id="nueva-nombre" name="nombre" required maxlength="120" placeholder="VioGén" value="{{ $abrirNueva ? old('nombre') : '' }}" data-nombre>
            </div>
            <div class="form-group">
                <label class="form-label" for="nueva-codigo">Código</label>
                <input class="form-control" id="nueva-codigo" name="codigo" required maxlength="40" placeholder="viogen" value="{{ $abrirNueva ? old('codigo') : '' }}" data-codigo>
                <small class="text-muted">Se rellena solo a partir del nombre. Sin espacios.</small>
            </div>
            <div class="form-group esp-form-ancho">
                <label class="form-label" for="nueva-descripcion">Descripción <span class="text-muted">(opcional)</span></label>
                <input class="form-control" id="nueva-descripcion" name="descripcion" maxlength="500" placeholder="Para qué sirve o quién la lleva" value="{{ $abrirNueva ? old('descripcion') : '' }}">
            </div>
            <div class="esp-form-acciones"><button class="btn btn-primary" type="submit">Crear especialidad</button></div>
        </form>
    </details>

    @if ($lista->isNotEmpty())
        <div class="esp-barra mb-4">
            <input type="search" class="form-control esp-buscar" placeholder="Buscar especialidad o agente…" aria-label="Buscar especialidad o agente" data-esp-buscar>
            <span class="text-muted texto-peq">{{ $activas->count() }} activa(s)@if ($inactivas->isNotEmpty()) · {{ $inactivas->count() }} inactiva(s)@endif</span>
        </div>
        <p class="text-muted esp-sin-resultados" hidden data-esp-vacio>Ninguna especialidad coincide con la búsqueda.</p>
    @endif

    @forelse ($activas->concat($inactivas) as $e)
        @php
            $suyos = collect($asig[$e->id] ?? [])->pluck('policia_id')->map(fn ($i) => (int) $i)->sortBy(fn ($pid) => str_pad((string) ($nums[$pid] ?? $pid), 10, '0', STR_PAD_LEFT))->values();
            $sinElla = $agentes->filter(fn ($a) => ! $suyos->contains((int) $a->id) && ($a->activo ?? true));
            $editando = old('_form') === 'editar-'.$e->id;
        @endphp
        <section @class(['card', 'mb-4', 'esp-card', 'is-inactiva' => ! $e->activo]) id="esp-{{ $e->id }}"
                 data-esp-texto="{{ mb_strtolower($e->nombre.' '.$e->codigo.' '.$suyos->map(fn ($pid) => $nombres[$pid] ?? '')->implode(' ')) }}">
            <div class="card-body">
                <div class="esp-cab">
                    <div>
                        <h2 class="esp-titulo">{{ $e->nombre }} <code class="esp-codigo">{{ $e->codigo }}</code></h2>
                        @if ($e->descripcion)<p class="esp-desc">{{ $e->descripcion }}</p>@endif
                    </div>
                    <div class="esp-cab-estado">
                        <span @class(['estado', 'estado-ok' => $e->activo, 'estado-neutro' => ! $e->activo])>{{ $e->activo ? 'Activa' : 'Inactiva' }}</span>
                        <span class="text-muted texto-peq">{{ $suyos->count() }} agente(s)</span>
                    </div>
                </div>

                <div class="esp-agentes" aria-label="Agentes con {{ $e->nombre }}">
                    @forelse ($suyos as $pid)
                        <span class="chip esp-chip">
                            {{ $nombres[$pid] ?? 'Nº '.($nums[$pid] ?? $pid) }}
                            <form method="POST" action="{{ route('especialidades.quitar', [$e->id, $pid]) }}">@csrf
                                <button class="esp-chip-quitar" type="submit" aria-label="Quitar {{ $e->nombre }} a {{ $nombres[$pid] ?? 'este agente' }}" title="Quitar"
                                        data-confirmar="¿Quitar «{{ $e->nombre }}» a {{ $nombres[$pid] ?? 'este agente' }}? Dejará de poder comunicar horas de esta especialidad." data-confirmar-peligro>×</button>
                            </form>
                        </span>
                    @empty
                        <span class="text-muted">Nadie la tiene todavía.@if ($e->activo) Añade agentes abajo.@endif</span>
                    @endforelse
                </div>

                <div class="esp-acciones">
                    @if ($e->activo)
                        @if ($sinElla->isNotEmpty())
                            <form method="POST" action="{{ route('especialidades.asignar', $e->id) }}" class="esp-anadir">
                                @csrf
                                <label class="sr-only" for="anadir-{{ $e->id }}">Añadir agente a {{ $e->nombre }}</label>
                                <select class="form-control" id="anadir-{{ $e->id }}" name="policia_id" required>
                                    <option value="">Elige un agente…</option>
                                    @foreach ($sinElla as $a)<option value="{{ $a->id }}">{{ $nombres[(int) $a->id] }}</option>@endforeach
                                </select>
                                <button class="btn btn-sm btn-primary" type="submit">Añadir</button>
                            </form>
                            <form method="POST" action="{{ route('especialidades.asignar', $e->id) }}">
                                @csrf<input type="hidden" name="policia_id" value="todos">
                                <button class="btn btn-sm btn-secondary" type="submit" data-confirmar="¿Dar «{{ $e->nombre }}» a todos los agentes activos que aún no la tienen ({{ $sinElla->count() }})?">Añadir a todos ({{ $sinElla->count() }})</button>
                            </form>
                        @else
                            <span class="text-muted texto-peq">Todos los agentes activos la tienen.</span>
                        @endif
                    @else
                        <span class="text-muted texto-peq">Está desactivada: no se ofrece en «Horas de servicios especiales» ni se pueden añadir agentes.</span>
                    @endif

                    <details class="esp-editar" @if ($editando) open @endif>
                        <summary class="btn btn-sm btn-secondary">Editar</summary>
                        <div class="esp-editar-cuerpo">
                            <form method="POST" action="{{ route('especialidades.update', $e->id) }}" class="esp-form">
                                @csrf
                                <input type="hidden" name="_form" value="editar-{{ $e->id }}">
                                <div class="form-group">
                                    <label class="form-label" for="nombre-{{ $e->id }}">Nombre</label>
                                    <input class="form-control" id="nombre-{{ $e->id }}" name="nombre" required maxlength="120" value="{{ $editando ? old('nombre') : $e->nombre }}">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="codigo-{{ $e->id }}">Código</label>
                                    <input class="form-control" id="codigo-{{ $e->id }}" name="codigo" required maxlength="40" value="{{ $editando ? old('codigo') : $e->codigo }}">
                                </div>
                                <div class="form-group esp-form-ancho">
                                    <label class="form-label" for="descripcion-{{ $e->id }}">Descripción <span class="text-muted">(opcional)</span></label>
                                    <input class="form-control" id="descripcion-{{ $e->id }}" name="descripcion" maxlength="500" value="{{ $editando ? old('descripcion') : $e->descripcion }}">
                                </div>
                                <label class="opcion-caja esp-form-ancho">
                                    <input type="checkbox" name="activo" value="1" @checked($e->activo)>
                                    <span><strong>Activa</strong><br><small class="text-muted">Si la desactivas, deja de ofrecerse en «Horas de servicios especiales». Las horas ya comunicadas se conservan.</small></span>
                                </label>
                                <div class="esp-form-acciones"><button class="btn btn-primary" type="submit">Guardar cambios</button></div>
                            </form>
                            <div class="esp-peligro">
                                <form method="POST" action="{{ route('especialidades.destroy', $e->id) }}">@csrf
                                    <button class="btn btn-sm btn-danger" type="submit" data-confirmar="¿Eliminar «{{ $e->nombre }}»? Se quita a todos sus agentes y no se puede deshacer. Si ya tiene horas comunicadas no se podrá: desactívala en su lugar." data-confirmar-peligro>Eliminar especialidad</button>
                                </form>
                                <small class="text-muted">Solo si nunca se han comunicado horas de ella.</small>
                            </div>
                        </div>
                    </details>
                </div>
            </div>
        </section>
    @empty
        <x-aviso tipo="info">Todavía no hay especialidades. Crea la primera con el formulario de arriba.</x-aviso>
    @endforelse
</div>

<script>
(() => {
    const form = document.querySelector('[data-codigo-auto]');
    if (form) {
        const nombre = form.querySelector('[data-nombre]');
        const codigo = form.querySelector('[data-codigo]');
        let tocado = codigo.value !== '';
        codigo.addEventListener('input', () => { tocado = codigo.value !== ''; });
        nombre.addEventListener('input', () => {
            if (!tocado) {
                codigo.value = nombre.value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 40);
            }
        });
    }
    const buscar = document.querySelector('[data-esp-buscar]');
    if (buscar) {
        const vacio = document.querySelector('[data-esp-vacio]');
        buscar.addEventListener('input', () => {
            const q = buscar.value.trim().toLowerCase();
            let visibles = 0;
            document.querySelectorAll('[data-esp-texto]').forEach(c => {
                const ver = q === '' || c.dataset.espTexto.includes(q);
                c.hidden = !ver;
                visibles += ver ? 1 : 0;
            });
            vacio.hidden = visibles > 0;
        });
    }
})();
</script>
@endsection
