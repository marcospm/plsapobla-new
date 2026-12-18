@extends('guias._guia')

@section('guia-titulo', 'Com fer l\'informe de cap de setmana')
@section('guia-subtitulo', 'El comunicat d\'intervencions de divendres a diumenge')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Crear l'<strong>informe d'un cap de setmana</strong> (de divendres a diumenge).</li>
        <li>Omplir-lo a partir dels fulls de servei.</li>
        <li>Descarregar-lo en PDF o Word i notificar-lo.</li>
    </ul>
</div>

<h2 class="guia-part">Crear l'informe</h2>

<x-guia-paso numero="1" titulo="Toqueu «Informe semanal»" img="i01-inicio.png" alt="Inici amb el botó Informe semanal">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Documentación e informes</strong>, toqueu <strong>Informe semanal</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toqueu «Nuevo informe»" img="i02-lista.png" movil alt="Llista d'informes de cap de setmana">
    <p>Surten els informes que ja s'han fet. Toqueu <strong>Nuevo informe</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Triau el cap de setmana i toqueu «Crear informe»" img="i03-nuevo.png" movil alt="Formulari Nuevo informe de fin de semana">
    <p>A <strong>Fin de semana</strong> posau qualsevol dia de divendres a diumenge. Si triau un dia feiner, s'agafa el cap de setmana següent.</p>
    <p>Triau l'<strong>Idioma</strong> (català o castellà) i l'<strong>Agente que redacta</strong>. El <strong>Nombre</strong> és opcional.</p>
    <p>Toqueu <strong>Crear informe</strong>. Si hi ha fulls de servei d'aquells dies, els seus textos es copien sols.</p>
</x-guia-paso>

<h2 class="guia-part">Omplir-lo i enviar-lo</h2>

<x-guia-paso numero="4" titulo="Revisau els torns i toqueu «Guardar»">
    <p>A <strong>Turnos del fin de semana</strong>, marcau els agents de cada torn i revisau el text de les intervencions.</p>
    <p>Si heu omplert fulls de servei després, podeu tocar <strong>Copiar de las hojas de servicio</strong>: <strong>Rellenar turnos vacíos</strong> només omple els torns buits, i <strong>Reemplazar con las hojas</strong> ho substitueix tot.</p>
    <p>Toqueu <strong>Guardar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="5" titulo="Descarregau-lo o notificau-lo">
    <p><strong>Descargar PDF</strong> o <strong>Word</strong> el descarreguen. <strong>Copiar texto</strong> copia el text per enganxar-lo on vulgueu.</p>
    <p><strong>Notificar</strong> avisa les persones que el reben (es trien a <strong>Configuraciones → Informe semanal</strong>), a l'app i, si està activat, per Telegram. El pot notificar qui l'ha fet o un comandament.</p>
</x-guia-paso>
@endsection
