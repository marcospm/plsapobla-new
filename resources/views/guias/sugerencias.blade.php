@extends('guias._guia')

@section('guia-titulo', 'Com usar la bústia de suggeriments')
@section('guia-subtitulo', 'Enviar un suggeriment de servei, amb el vostre nom o anònim, i seguir-lo')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Enviar un <strong>suggeriment de servei</strong> (una idea, una millora, un problema que heu vist…).</li>
        <li>Triar si surt <strong>amb el vostre nom</strong> o com a <strong>anònim</strong>.</li>
        <li>Saber si ja l'han llegit, i corregir-lo o retirar-lo.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Com s'usa aquesta guia</p>
    <ol class="mb-0">
        <li>Seguiu els passos en ordre.</li>
        <li>A cada foto, el que heu de tocar està <span class="guia-rojo">marcat en vermell</span>.</li>
        <li>Els noms dels botons es mostren tal com surten a l'app (en castellà).</li>
    </ol>
</div>
<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">La bústia és per al servei</p>
    <p class="mb-0">No és un xat ni serveix per a missatges personals. Per a coses urgents del torn, parlau amb el vostre responsable.</p>
</div>

<h2 class="guia-part">Primera part: enviar un suggeriment</h2>

<x-guia-paso numero="1" titulo="Toqueu «Buzón de sugerencias»" img="s01-inicio.png" alt="Botó Buzón de sugerencias a l'inici">
    <p>A la pantalla d'<strong>Inicio</strong>, a l'apartat <strong>Material y buzón</strong>, toqueu <strong>Buzón de sugerencias</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toqueu «Nueva sugerencia»" img="s02-nueva.png" alt="Botó Nueva sugerencia">
    <p>A dalt hi ha tres botons: <strong>Enviadas</strong> (els que ja heu enviat), <strong>Nueva sugerencia</strong> i, si rebeu la bústia, <strong>Recibidas</strong>.</p>
    <p>Toqueu <strong>Nueva sugerencia</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Triau qui surt com a autor" img="s03-formulario.png" movil alt="Formulari amb les opcions Anónimo i Con mi nombre">
    <p>A dalt del formulari surt <strong>qui el rebrà</strong> (ho decideix l'administrador).</p>
    <ul>
        <li><strong>Anónimo</strong> (surt marcat): qui el llegeix veu «Anónimo». A l'app no surt ni el vostre nom ni el vostre número.</li>
        <li><strong>Con mi nombre</strong>: surten el vostre número i el vostre nom.</li>
    </ul>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Escriviu el missatge i toqueu «Enviar»">
    <p>Explicau el suggeriment amb claredat: què passa, on i, si en teniu, quina solució proposau.</p>
    <p>Ha de tenir entre <strong>10 i 2.000 caràcters</strong>.</p>
    <p>Toqueu <strong>Enviar</strong>. Sortirà el missatge <strong>«Sugerencia enviada. Gracias.»</strong>.</p>
    <p>Qui rep la bústia té un avís a la campana de l'app (i, si el té configurat, per Telegram i per correu).</p>
</x-guia-paso>

<h2 class="guia-part">Segona part: seguir-lo</h2>

<x-guia-paso numero="5" titulo="Mirau si l'han llegit, a «Enviadas»" img="s05-enviadas.png" movil alt="Llista Mis sugerencias amb el recompte de lectures">
    <p>A <strong>Enviadas</strong> teniu tots els vostres suggeriments.</p>
    <p>A <strong>Estado</strong> (a l'ordinador, la columna <strong>Lecturas</strong>) veureu quantes persones l'han llegit, per exemple <strong>1/2 leída(s)</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="6" titulo="Corregir-lo o retirar-lo" img="s06-ver.png" movil alt="Suggeriment obert amb els botons Editar i Eliminar">
    <p>Toqueu <strong>Ver</strong> per obrir-lo. Hi trobareu dos botons:</p>
    <ul>
        <li><strong>Editar</strong>: canviau el text i toqueu <strong>Guardar</strong>. Els qui el reben tenen un avís i <strong>el tornen a veure com a no llegit</strong>.</li>
        <li><strong>Eliminar</strong>: el retirau de la bústia. L'app us demana que ho confirmeu.</li>
    </ul>
    <p>Un suggeriment anònim continua sent anònim encara que l'editeu.</p>
</x-guia-paso>

<h2 class="guia-part">Si rebeu la bústia</h2>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Per als qui reben els suggeriments</p>
    <ul class="mb-0">
        <li>Els trobareu a <strong>Recibidas</strong>. El número entre parèntesis és quants en teniu <strong>sense llegir</strong>.</li>
        <li>Toqueu <strong>Leer</strong> per obrir-ne un. En obrir-lo, queda marcat com a llegit i l'autor ho veu al seu recompte.</li>
        <li>Els anònims surten com a <strong>«Anónimo»</strong>: l'app no us diu qui els ha escrit.</li>
        <li>Qui rep la bústia es tria a <strong>Configuraciones → Responsables</strong>. Si no hi ha ningú, els reben els administradors.</li>
    </ul>
</div>

<h2 class="guia-part">Resum ràpid</h2>
<table class="guia-estados">
    <tr><td>Nueva sugerencia</td><td>Escriure i enviar un suggeriment.</td></tr>
    <tr><td>Anónimo</td><td>Ningú no veu el vostre nom a l'app.</td></tr>
    <tr><td>Con mi nombre</td><td>Surten el vostre número i el vostre nom.</td></tr>
    <tr><td>Enviadas</td><td>Els vostres suggeriments i quantes persones els han llegit.</td></tr>
    <tr><td>Editar / Eliminar</td><td>Corregir-lo (torna a sortir com a no llegit) o retirar-lo.</td></tr>
    <tr><td>Recibidas</td><td>Només per als qui reben la bústia.</td></tr>
</table>
@endsection
