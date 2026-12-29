@extends('guias._guia')

@section('guia-titulo', 'Cómo pedir un permiso')
@section('guia-subtitulo', 'Permisos por familia, traslado, exámenes… con el documento que lo justifica')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Pedir un <strong>permiso</strong> de uno o más días y elegir su <strong>tipo</strong>.</li>
        <li>Adjuntar el <strong>documento</strong> que lo justifica (o explicar por qué no lo tienes).</li>
        <li>Saber cuándo sale ya en el cuadrante.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Cómo se usa esta guía</p>
    <ol class="mb-0">
        <li>Sigue los pasos en orden.</li>
        <li>En cada foto, lo que tienes que tocar está <span class="guia-rojo">marcado en rojo</span>.</li>
    </ol>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Los permisos no gastan días</p>
    <p class="mb-0">Un permiso no descuenta días de AP, de vacaciones ni de compensación. No hace falta antelación y se puede pedir para días ya pasados. Si ese día tienes asignado un turno extra, antes te lo tiene que quitar el administrador o un responsable del cuadrante.</p>
</div>

<h2 class="guia-part">Pedir el permiso</h2>

<x-guia-paso numero="1" titulo="Toca «Permisos»" img="g01-inicio.png" alt="Inicio con el botón Permisos">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Permisos y cambios</strong>, toca <strong>Permisos</strong>.</p>
    <p>También puedes ir a <strong>Mi cuadrante</strong>, tocar un día en el que tengas turno y luego <strong>Pedir permiso</strong>: se abre el formulario del paso 3 con la fecha ya puesta. Si el día ya ha pasado, pídelo desde <strong>Permisos</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toca «Pedir permiso»" img="g02-lista.png" movil alt="Lista de permisos con el botón Pedir permiso">
    <p>Verás los permisos que ya has pedido. Toca <strong>Pedir permiso</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Elige el tipo, las fechas y el documento" img="g03-formulario.png" movil alt="Formulario para pedir un permiso">
    <p>Elige el <strong>Tipo de permiso</strong> y pon la <strong>Fecha de inicio</strong> y la <strong>Fecha de fin</strong> (si es un solo día, la misma fecha en las dos).</p>
    <p>En <strong>Documento que justifica el permiso</strong> adjunta el justificante: un PDF, un Word, una foto… cualquier archivo.</p>
    <p>Si no tienes el documento, escribe en <strong>Si no tienes documento, explica por qué</strong> el motivo (por ejemplo, que todavía te lo tienen que dar). Sin documento ni motivo no se puede enviar.</p>
    <p>Toca <strong>Enviar</strong>. El periodo tiene que tener algún día de servicio. Si no, la app te dice <strong>«No tienes turnos de trabajo asignados en ese periodo.»</strong></p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda pendiente: lo puedes corregir" img="g04-pendiente.png" movil alt="Permiso pendiente con el documento adjunto">
    <p>Mientras está pendiente puedes tocar <strong>Editar</strong> para cambiar el tipo, las fechas o el documento, o <strong>Retirar solicitud</strong> para retirarlo.</p>
    <p>En la lista de <strong>Permisos</strong>, con <strong>Tipo</strong> puedes ver solo los de un tipo (por ejemplo, <strong>Consulta médica</strong>).</p>
</x-guia-paso>

<x-guia-paso numero="5" titulo="El responsable del cuadrante lo aprueba o lo deniega">
    <p>El administrador o un responsable del cuadrante lo revisa. Si lo aprueba, recibes un aviso y en <strong>Mi cuadrante</strong> esos días salen con una <strong>P</strong>.</p>
    <p>Si lo deniega, tiene que decirte por qué: el motivo sale en la solicitud.</p>
</x-guia-paso>

@include('guias._agentes-a-cargo')

<h2 class="guia-part">Los estados de un permiso</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>Lo has enviado y falta que lo apruebe el administrador o un responsable del cuadrante. Lo puedes editar.</td></tr>
    <tr><td>Aprobada</td><td>Ya está en el cuadrante (P).</td></tr>
    <tr><td>Rechazada</td><td>No se ha aprobado. El motivo sale en la solicitud.</td></tr>
    <tr><td>Cancelada</td><td>Se ha retirado.</td></tr>
</table>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si eres administrador o responsable del cuadrante</p>
    <ul class="mb-0">
        <li>En <strong>Permisos</strong> tienes el botón <strong>Tipos de permiso</strong>: ahí puedes añadir tipos (<strong>Añadir tipo</strong>), cambiarles el nombre (<strong>Guardar nombre</strong>) y eliminarlos (<strong>Eliminar</strong>). Un tipo que ya tiene permisos no se puede eliminar, solo cambiarle el nombre.</li>
        <li>En el formulario puedes elegir otro <strong>Agente</strong> y pedirlo en su nombre: el documento no es obligatorio, queda <strong>aprobado y aplicado</strong> al guardarlo y le llega un aviso.</li>
        <li>También lo puedes poner desde el <strong>cuadrante general</strong> (toca su día, <strong>Poner una ausencia</strong> y <strong>Permiso</strong>, eligiendo el tipo): es lo mismo que registrarlo en su nombre, sin documento.</li>
        <li>Los días de permiso cuentan para la dotación mínima como cualquier ausencia, pero no impiden aprobarlo.</li>
        <li>En la lista de <strong>Permisos</strong>, <strong>Lo mío</strong> tiene los tuyos y <strong>De todos</strong>, los de la plantilla. Con <strong>Tipo</strong> los puedes filtrar por tipo.</li>
        <li>Los permisos salen en el informe <strong>Permisos, ausencias y cambios</strong>, que se puede imprimir. Si marcas <strong>Permiso</strong>, en <strong>Tipos de permiso</strong> salen todos los tipos marcados: desmarca los que no quieras (o <strong>Ninguno</strong> y elige solo uno).</li>
    </ul>
</div>
@endsection
