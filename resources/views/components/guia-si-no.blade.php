{{-- Lo que se puede y lo que no se puede hacer en un paso de una guía. Dos listas (<li>): «si» y «no». --}}
<div class="guia-si-no">
    <div class="guia-caja guia-ok"><p class="guia-caja-titulo">✓ Puedes</p><ul>{{ $si }}</ul></div>
    <div class="guia-caja guia-alerta"><p class="guia-caja-titulo">✕ No puedes</p><ul>{{ $no }}</ul></div>
</div>
