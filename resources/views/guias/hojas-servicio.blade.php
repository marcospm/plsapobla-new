@extends('guias._guia')

@section('guia-titulo', 'Com omplir el full de servei')
@section('guia-subtitulo', 'El full de cada dia i torn: agents, ordres executades, serveis i signatura')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Crear o obrir el <strong>full de servei</strong> del vostre torn.</li>
        <li>Anotar-hi els serveis i les ordres executades.</li>
        <li><strong>Signar-lo</strong> i imprimir-lo en PDF.</li>
    </ul>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bo de saber</p>
    <ul class="mb-0">
        <li>Hi ha <strong>un sol full per dia i torn</strong> (anvers i revers, 10 serveis). Si ja existeix, s'obre el mateix.</li>
        <li><strong>Qualsevol agent</strong> el pot continuar omplint: no cal que l'acabi qui l'ha creat.</li>
        <li>Els agents del torn s'omplen sols a partir del quadrant.</li>
    </ul>
</div>

<h2 class="guia-part">Obrir el full</h2>

<x-guia-paso numero="1" titulo="Toqueu «Hojas de servicio»" img="h01-inicio.png" alt="Inici amb el botó Hojas de servicio">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Documentación e informes</strong>, toqueu <strong>Hojas de servicio</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Triau dia i torn i toqueu «Crear / abrir hoja»" img="h02-nueva.png" movil alt="Quadre Nueva hoja amb la data i el torn">
    <p>Al quadre <strong>Nueva hoja</strong>, la <strong>Fecha</strong> és avui. Triau el <strong>Turno</strong> (Día o Tarde).</p>
    <p>Toqueu <strong>Crear / abrir hoja</strong>. Més avall hi ha la llista dels fulls del mes.</p>
</x-guia-paso>

<h2 class="guia-part">Omplir-lo</h2>

<x-guia-paso numero="3" titulo="Agents, ordres i serveis" img="h03-editar.png" movil alt="Full de servei en mode edició">
    <p>A <strong>Personal de servei</strong> surten els agents del torn segons el quadrant. Si en falta algun, triau-lo a <strong>Añadir agente</strong> i toqueu <strong>Añadir</strong>. Afegir un agent guarda al moment: guardau abans el que hàgiu escrit. Per llevar algú, demanau-ho a un responsable del quadrant.</p>
    <p>A <strong>Órdenes de servicio ejecutadas</strong>, triau l'ordre del catàleg (o escriviu una referència lliure) amb l'hora d'inici, de final i el lloc.</p>
    <p>A cada servei (1 a 10) posau l'<strong>Hora</strong> i el <strong>Servei / incidències</strong>. A sota hi ha les <strong>Observacions</strong>.</p>
    <p>Toqueu <strong>Guardar</strong> sovint. Si intentau sortir sense guardar, l'app us avisa.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Signau la vostra casella">
    <p>A la llista d'agents, marcau la casella <strong>Signar</strong> del vostre número i toqueu <strong>Guardar</strong>. Passarà a <strong>Signat</strong>.</p>
    <p>Només podeu signar la vostra casella, i només si aquell dia estau de torn segons el quadrant.</p>
</x-guia-paso>

<x-guia-paso numero="5" titulo="Consultar i imprimir">
    <p><strong>Consultar</strong> mostra el full sense poder-lo modificar. <strong>Editar</strong> torna al mode d'edició.</p>
    <p><strong>Imprimir / PDF</strong> el treu en paper o en PDF, amb el format del full de sempre.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Instruccions previstes</p>
    <p class="mb-0">Si els responsables han previst ordres o instruccions per al vostre torn, ja surten al full. També us poden arribar per Telegram uns minuts abans de començar.</p>
</div>
@endsection
