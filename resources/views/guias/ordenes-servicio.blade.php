@extends('guias._guia')

@section('guia-titulo', 'Cómo consultar las órdenes de servicio')
@section('guia-subtitulo', 'Encontrar y abrir el PDF de cada orden de servicio')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Encontrar una <strong>orden de servicio</strong> por fecha o por título.</li>
        <li>Abrir su <strong>PDF</strong>.</li>
    </ul>
</div>

<x-guia-paso numero="1" titulo="Toca «Órdenes de servicio»" img="o01-inicio.png" alt="Inicio con el botón Órdenes de servicio">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Documentación e informes</strong>, toca <strong>Órdenes de servicio</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Búscala y toca «Ver PDF»" img="o02-lista.png" movil alt="Lista de órdenes de servicio con el botón Ver PDF">
    <p>Salen todas las órdenes, las más nuevas primero. Puedes filtrar por fechas (<strong>Desde</strong> y <strong>Hasta</strong>) o buscar por el título: la lista se filtra sola mientras escribes.</p>
    <p>Toca <strong>Ver PDF</strong> para abrir la orden.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bueno es saberlo</p>
    <ul class="mb-0">
        <li>Las órdenes las suben el administrador, los responsables del cuadrante y las personas autorizadas en Configuraciones.</li>
        <li>Cuando se sube una nueva, recibes un aviso en la campana y, si lo tienes activado, en el móvil.</li>
        <li>Las órdenes también se pueden elegir en la hoja de servicio, en <strong>Órdenes de servicio ejecutadas</strong>.</li>
    </ul>
</div>
@endsection
