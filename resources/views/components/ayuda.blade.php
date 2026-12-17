{{-- Explicación larga plegada bajo un «Más información». --}}
@props(['titulo' => 'Más información', 'abierta' => false])
<details {{ $attributes->merge(['class' => 'ayuda-plegable']) }} @if ($abierta) open @endif>
    <summary>{{ $titulo }}</summary>
    <div class="ayuda-plegable-cuerpo">{{ $slot }}</div>
</details>
