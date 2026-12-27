@extends('guias._guia')

@section('guia-titulo', 'Avisos de AEMET')
@section('guia-subtitulo', 'Saber si hay un aviso de mal tiempo que afecte a sa Pobla')

@section('guia')
<x-guia-paso numero="1" titulo="Te llega como una notificación más" img="f04-aemet.png" movil alt="Aviso AEMET en las notificaciones de Inicio">
    <p>Si AEMET tiene un aviso para la zona de sa Pobla, te llega como <strong>Aviso AEMET</strong>, con su nivel (amarillo, naranja o rojo), las horas y qué se espera.</p>
    <p>Lo ves en <strong>Inicio</strong>, en <strong>Ver mis notificaciones</strong>, en la campana y, si lo tienes activado, en el móvil.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Tócalo para ver más detalles">
    <p>Al tocarlo se abren los avisos en la web de AEMET y queda como leído. Si no necesitas verla, toca <strong>Marcar como leída</strong>.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bueno es saberlo</p>
    <ul class="mb-0">
        <li>Se mira <strong>dos veces al día</strong>, cada 12 horas, así que un aviso puede tardar en llegarte. Cuando caduca o AEMET lo retira, deja de salir como pendiente de leer en la siguiente revisión.</li>
        <li>Si sube o baja de nivel, te llega otro.</li>
        <li>AEMET avisa por zonas, no por pueblos: la de sa Pobla es <strong>Norte y nordeste de Mallorca</strong>. Los avisos que son solo de la costa no llegan.</li>
        <li>Si no los quieres, quita los <strong>Avisos de AEMET</strong> en <strong>Mis notificaciones</strong>.</li>
    </ul>
</div>
@endsection
