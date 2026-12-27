@extends('guias._guia')

@section('guia-titulo', 'Avisos de AEMET en Inicio')
@section('guia-subtitulo', 'Saber si hay un aviso de mal tiempo que afecte a sa Pobla')

@section('guia')
<x-guia-paso numero="1" titulo="Mira el aviso en Inicio" img="f04-aemet.png" movil alt="Aviso AEMET en la pantalla de Inicio">
    <p>Si AEMET tiene un aviso para la zona de sa Pobla, sale arriba en <strong>Inicio</strong> como <strong>Aviso AEMET</strong>, con su nivel (amarillo, naranja o rojo), qué se espera y a qué horas.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Ver más detalles o marcarlo como leído">
    <p><strong>Ver más detalles</strong> abre los avisos en la web de AEMET.</p>
    <p><strong>Marcar como leído</strong> lo quita de tu Inicio. A los demás les sigue saliendo.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bueno es saberlo</p>
    <ul class="mb-0">
        <li>Se mira cada hora. El aviso se quita solo cuando caduca o AEMET lo retira.</li>
        <li>Si sube o baja de nivel, vuelve a salir aunque lo hubieras leído.</li>
        <li>AEMET avisa por zonas, no por pueblos: la de sa Pobla es <strong>Norte y nordeste de Mallorca</strong>. Los avisos que son solo de la costa no salen.</li>
        <li>Los más graves pueden llegarte también como notificación. En <strong>Mis notificaciones</strong> puedes quitar los <strong>Avisos de AEMET</strong>.</li>
    </ul>
</div>
@endsection
