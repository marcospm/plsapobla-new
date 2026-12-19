@extends('guias._guia')

@section('guia-titulo', 'Com demanar vestuari o armament')
@section('guia-subtitulo', 'La petició de material en línia, igual que la de paper')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Demanar peces de <strong>vestuari</strong> (amb la talla) o material d'<strong>armament</strong>.</li>
        <li>Signar la petició i seguir-ne l'estat.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Vestuari i armament funcionen igual</p>
    <p class="mb-0">Les fotos són de vestuari. Per a armament, toqueu <strong>Armamento</strong> en lloc de <strong>Vestuario</strong>: els passos són els mateixos (la talla o el número és opcional).</p>
</div>

<h2 class="guia-part">Fer la petició</h2>

<x-guia-paso numero="1" titulo="Toqueu «Vestuario» o «Armamento»" img="m01-inicio.png" alt="Inici amb els botons Vestuario i Armamento">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Material y buzón</strong>, toqueu <strong>Vestuario</strong> o <strong>Armamento</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toqueu «Nueva petición»" img="m02-lista.png" movil alt="Llista Peticiones de vestuario">
    <p>A <strong>Mis peticiones</strong> teniu les que ja heu fet. Toqueu <strong>Nueva petición</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Marcau el que necessitau" img="m03-formulario.png" movil alt="Formulari Nueva petición de vestuario amb la llista d'articles">
    <p>A <strong>Articles</strong>, marcau cada peça que necessitau i posau-hi la <strong>quantitat</strong> i la <strong>talla</strong>.</p>
    <p>Si voleu, escriviu alguna cosa a <strong>Observaciones</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Signau i toqueu «Enviar petición»">
    <p>Al final, a <strong>Signatura agent</strong>, marcau la casella <strong>Signar</strong>. És la signatura electrònica: queda registrada la data i l'hora.</p>
    <p>Toqueu <strong>Enviar petición</strong>. El responsable de vestuari (o d'armament) rep un avís.</p>
</x-guia-paso>

<x-guia-paso numero="5" titulo="Seguiu-ne l'estat" img="m04-pendiente.png" movil alt="Petició de vestuari pendent d'aprovació">
    <p>La petició queda <strong>Pendiente de aprobación</strong> fins que el responsable l'aprova o la rebutja. Rebeu un avís quan ho fa.</p>
    <p>Mentre està pendent, la podeu retirar amb <strong>Retirar solicitud</strong>.</p>
    <p>El responsable de vestuari (o d'armament) també pot registrar una petició en nom d'un altre agent: queda aprovada en guardar-la, sense la seva firma, i se li avisa.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qui les resol</p>
    <p class="mb-0">Els responsables de vestuari i d'armament els tria l'administrador a <strong>Configuraciones</strong>. Si encara no n'hi ha cap, la pantalla us ho diu.</p>
</div>
@endsection
