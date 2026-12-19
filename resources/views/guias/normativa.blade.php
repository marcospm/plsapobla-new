@extends('guias._guia')

@section('guia-titulo', 'Com cercar a les ordenances')
@section('guia-subtitulo', 'Saber en un moment si una cosa surt a l\'ordenança i a quin article')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Saber si una conducta està <strong>recollida a l'ordenança</strong> i a quin <strong>article</strong>.</li>
        <li>Llegir el <strong>text vigent</strong>, amb les modificacions del BOIB ja incorporades.</li>
    </ul>
</div>

<x-guia-paso numero="1" titulo="Toqueu «Normativa»" img="u01-inicio.png" alt="Inici amb el botó Normativa">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Documentación e informes</strong>, toqueu <strong>Normativa</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Triau l'ordenança" img="u02-lista.png" movil alt="Llista d'ordenances">
    <p>Hi ha l'<strong>Ordenanza General de Circulación</strong>, la de <strong>Bon Govern</strong>, la de <strong>VMP (patinetes)</strong> i la de <strong>publicidad dinámica</strong>. Toqueu la que vulgueu.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Escriviu què cercau" img="u03-buscar.png" movil alt="Cercador amb la resposta Sí, está en la ordenanza">
    <p>Escriviu-ho com ho diríeu: «perro», «doble fila», «dar de comer palomas»… Podeu escriure en castellà o en català, i sense accents. Entre cometes, cerca la frase exacta. També podeu tocar una de les paraules de davall el cercador.</p>
    <p>A dalt surt la resposta: <strong>✓ Sí, está en la ordenanza</strong>, amb els articles (toqueu-los per anar-hi), o <strong>✗ No sale en la ordenanza</strong>. A sota teniu els articles amb les paraules marcades.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bo de saber</p>
    <ul class="mb-0">
        <li>El que surt <strong>en vermell</strong> té un avís amb el perquè. A la de VMP, el que pot <strong>contradir la normativa estatal</strong>. A la de Bon Govern, el capítol IV, que està <strong>derogat</strong> per l'Ordenança de Circulació.</li>
        <li>L'etiqueta <strong>Modificat</strong> indica que l'article ha canviat i quina publicació del BOIB el va canviar. El botó <strong>Modificados</strong> els mostra tots.</li>
        <li>La de VMP també porta un resum de la <strong>normativa estatal i autonòmica</strong>. És orientatiu: davant el dubte, consultau el text oficial.</li>
    </ul>
</div>
@endsection
