{{--
    Etiqueta de estado con los mismos colores en toda la aplicación (App\Support\Estados).
    Uso: <x-estado :valor="$s->estado" />  ·  <x-estado valor="aprobada" etiqueta="Aprobado y aplicado" />
--}}
@props(['valor', 'etiqueta' => null, 'tipo' => 'solicitud'])
<span {{ $attributes->merge(['class' => 'estado estado-'.\App\Support\Estados::tono((string) $valor)]) }}>{{ $etiqueta ?? \App\Support\Estados::etiqueta((string) $valor, $tipo) }}</span>
