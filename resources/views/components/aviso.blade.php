{{--
    Aviso en un recuadro. tipo: accion (algo espera tu respuesta), info, aviso (cuidado), error, ok.
    Uso: <x-aviso tipo="accion" titulo="Acción requerida">Puedes aprobarla o rechazarla.</x-aviso>
--}}
@props(['tipo' => 'info', 'titulo' => null])
@php $icono = ['accion' => 'mano', 'info' => 'info', 'aviso' => 'aviso', 'error' => 'aviso', 'ok' => 'check'][$tipo] ?? 'info'; @endphp
<div {{ $attributes->merge(['class' => 'aviso aviso-'.$tipo]) }} role="{{ in_array($tipo, ['error', 'accion'], true) ? 'alert' : 'note' }}">
    <x-icono :nombre="$icono" />
    <div class="aviso-cuerpo">
        @if ($titulo)<strong class="aviso-titulo">{{ $titulo }}</strong>@endif
        {{ $slot }}
    </div>
</div>
