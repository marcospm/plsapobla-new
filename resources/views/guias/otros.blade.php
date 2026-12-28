@extends('guias._guia')

@section('guia-titulo', 'Farmacias de guardia y otras consultas')
@section('guia-subtitulo', 'Qué hay en el botón «Otros» de Inicio')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Saber qué farmacia está <strong>de guardia ahora</strong> en sa Pobla.</li>
        <li>Mirar las de <strong>otro día</strong> o de <strong>otro municipio</strong> de Mallorca.</li>
        <li>Abrir el <strong>RIACIB</strong> (registro de animales de compañía), el <strong>Catastro</strong> y los <strong>avisos de AEMET</strong>.</li>
    </ul>
</div>

<x-guia-paso numero="1" titulo="Toca «Otros»" img="f01-inicio.png" alt="Inicio con el botón Otros">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Ayuda</strong>, toca <strong>Otros</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Elige qué quieres consultar" img="f02-otros.png" movil alt="Pantalla Otros con Farmacias de guardia, RIACIB, Catastro y Avisos de AEMET">
    <p>Toca <strong>Farmacias de guardia</strong> para ver quién está de guardia.</p>
    <p>Los demás abren su web en otra pestaña:</p>
    <ul>
        <li><strong>RIACIB</strong>: Registro de Identificación de Animales de Compañía de las Islas Baleares.</li>
        <li><strong>Catastro</strong>: buscar una parcela o un inmueble y verlo en el mapa.</li>
        <li><strong>Avisos de AEMET</strong>: los avisos de mal tiempo de hoy en Baleares.</li>
    </ul>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Mira quién está de guardia" img="f03-hoy.png" movil alt="Farmacias de guardia de hoy en sa Pobla">
    <p>Al entrar salen las de <strong>hoy</strong> en sa Pobla. Arriba, en <strong>De guardia ahora</strong>, la que está abierta en este momento. Debajo, las del día: <strong>De día</strong> y <strong>De noche</strong>, con su horario.</p>
    <p>La de noche puede ser de otro municipio: mira la dirección.</p>
    <p>Toca <strong>Llamar al…</strong> para llamarla o <strong>Ver en el mapa</strong> para saber dónde está.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Cambia el día o el municipio">
    <p>Elige el <strong>Día</strong> y toca <strong>Ver</strong>, o usa <strong>Día anterior</strong> y <strong>Día siguiente</strong>. En <strong>Municipio</strong> puedes elegir cualquiera de Mallorca.</p>
</x-guia-paso>

<div class="guia-caja guia-nota" id="farmacias-pin">
    <p class="guia-caja-titulo">Verlas sin iniciar sesión</p>
    <p>Abre <strong>policialocalsapobla.es/farmacias</strong>, escribe el <strong>PIN</strong> y toca <strong>Ver farmacias</strong>. Es la misma página y se actualiza sola cada minuto.</p>
    <p>El PIN es <strong>el mismo que el de la vista directa del cuadrante</strong> (policialocalsapobla.es/vista): si ya lo has puesto en una, la otra se abre sin pedirlo. En el mismo móvil <strong>no te lo volverá a pedir en 12 horas</strong>.</p>
    <p>Puedes poner esa dirección como icono en la pantalla del móvil, igual que la app.</p>
</div>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bueno es saberlo</p>
    <ul class="mb-0">
        <li>Los datos son del <strong>Colegio Oficial de Farmacéuticos</strong>. Puede haber cambios de última hora: si es urgente, llama antes de ir.</li>
        <li>Si no se pueden consultar, la app te lo dice y te da el botón para abrir su web.</li>
        <li>El municipio que sale al entrar lo eligen el administrador o un responsable del cuadrante en <strong>Configuraciones</strong> → <strong>General</strong> → <strong>Farmacias de guardia</strong>.</li>
    </ul>
</div>
@endsection
