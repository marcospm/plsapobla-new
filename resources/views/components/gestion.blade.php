{{--
    Acciones de gestión (administrador, responsables del cuadrante, responsables): recuadro morado con escudo,
    el mismo color que «Administración» en Inicio, para no confundirlas con las del agente.
    Si no hay ningún botón dentro, no se pinta nada.
--}}
@props(['titulo' => 'Gestión · administrador y responsables'])
@if (trim((string) $slot) !== '')
    <div {{ $attributes->merge(['class' => 'acciones-gestion']) }} role="group" aria-label="{{ $titulo }}">
        <p class="acciones-gestion-titulo">{{ $titulo }}</p>
        <div class="acciones-gestion-botones">{{ $slot }}</div>
    </div>
@endif
