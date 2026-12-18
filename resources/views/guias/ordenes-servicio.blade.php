@extends('guias._guia')

@section('guia-titulo', 'Com consultar les ordres de servei')
@section('guia-subtitulo', 'Trobar i obrir el PDF de cada ordre de servei')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Trobar una <strong>ordre de servei</strong> per data o per títol.</li>
        <li>Obrir-ne el <strong>PDF</strong>.</li>
    </ul>
</div>

<x-guia-paso numero="1" titulo="Toqueu «Órdenes de servicio»" img="o01-inicio.png" alt="Inici amb el botó Órdenes de servicio">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Documentación e informes</strong>, toqueu <strong>Órdenes de servicio</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Cercau-la i toqueu «Ver PDF»" img="o02-lista.png" movil alt="Llista d'ordres de servei amb el botó Ver PDF">
    <p>Surten totes les ordres, les més noves primer. Podeu filtrar per dates (<strong>Desde</strong> i <strong>Hasta</strong>) o cercar pel títol.</p>
    <p>Toqueu <strong>Ver PDF</strong> per obrir l'ordre.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bo de saber</p>
    <ul class="mb-0">
        <li>Les ordres les pugen l'administrador, els responsables del quadrant i les persones autoritzades a Configuraciones.</li>
        <li>Quan se'n puja una de nova, rebeu un avís a la campana (i per Telegram, si el teniu configurat).</li>
        <li>Les ordres també es poden triar al full de servei, a <strong>Órdenes de servicio ejecutadas</strong>.</li>
    </ul>
</div>
@endsection
