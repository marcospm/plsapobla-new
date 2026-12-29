@extends('guias._guia')

@section('guia-titulo', 'Cómo pedir vestuario o armamento')
@section('guia-subtitulo', 'La petición de material en línea, igual que la de papel')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Pedir prendas de <strong>vestuario</strong> (con la talla) o material de <strong>armamento</strong>.</li>
        <li>Firmar la petición y seguir su estado.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Vestuario y armamento funcionan igual</p>
    <p class="mb-0">Las fotos son de vestuario. Para armamento, toca <strong>Armamento</strong> en lugar de <strong>Vestuario</strong>: los pasos son los mismos (la talla o el número es opcional).</p>
</div>

<h2 class="guia-part">Hacer la petición</h2>

<x-guia-paso numero="1" titulo="Toca «Vestuario» o «Armamento»" img="m01-inicio.png" alt="Inicio con los botones Vestuario y Armamento">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Material y buzón</strong>, toca <strong>Vestuario</strong> o <strong>Armamento</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toca «Nueva petición»" img="m02-lista.png" movil alt="Lista Peticiones de vestuario">
    <p>En <strong>Mis peticiones</strong> tienes las que ya has hecho. Toca <strong>Nueva petición</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Marca lo que necesitas" img="m03-formulario.png" movil alt="Formulario Nueva petición de vestuario con la lista de artículos">
    <p>En <strong>Artículos</strong>, marca cada prenda que necesitas y pon la <strong>cantidad</strong> y la <strong>talla</strong>.</p>
    <p>¿No está en la lista? En vestuario marca <strong>Altre uniformitat</strong>, y en armamento, <strong>Otro</strong>. Escribe lo que necesitas en <strong>Describe el artículo</strong>.</p>
    <p>Si quieres, escribe algo en <strong>Observaciones</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Firma y toca «Enviar petición»">
    <p>Al final, en <strong>Firma del agente</strong>, marca la casilla <strong>Firmar</strong>. Es la firma electrónica: quedan registradas la fecha y la hora.</p>
    <p>Toca <strong>Enviar petición</strong>. El responsable de vestuario (o de armamento) recibe un aviso.</p>
</x-guia-paso>

<x-guia-paso numero="5" titulo="Sigue su estado" img="m04-pendiente.png" movil alt="Petición de vestuario pendiente de aprobación">
    <p>La petición queda <strong>Pendiente de aprobación</strong> hasta que el responsable la aprueba o la rechaza. Recibes un aviso cuando lo hace.</p>
    <p>Mientras está pendiente, la puedes retirar con <strong>Retirar solicitud</strong>.</p>
    <p>El responsable de vestuario (o de armamento) también puede registrar una petición en nombre de otro agente: queda aprobada al guardarla, sin su firma, y se le avisa. Las suyas también quedan aprobadas al enviarlas.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Quién las resuelve</p>
    <p class="mb-0">Los responsables de vestuario y de armamento los elige el administrador o un responsable del cuadrante en <strong>Configuraciones</strong>. Si todavía no hay ninguno, la pantalla te lo dice. Cada responsable cambia la lista de su material con el botón <strong>Artículos</strong> de esa misma pantalla. El administrador y los responsables del cuadrante también ven las peticiones pendientes, pero las aprueba el responsable de ese material.</p>
</div>
@endsection
