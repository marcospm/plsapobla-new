@extends('guias._guia')

@section('guia-titulo', 'Cómo comunicar una baja')
@section('guia-subtitulo', 'Registrar los días de baja para que salgan en el cuadrante')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Comunicar una <strong>baja</strong> de uno o más días.</li>
        <li>Corregir las fechas mientras todavía no está aprobada.</li>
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
<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">La app no sustituye el aviso</p>
    <p class="mb-0">Si estás de baja para un turno que empieza pronto, avisa también a tu responsable por teléfono. La app sirve para que quede registrada y salga en el cuadrante.</p>
</div>

<h2 class="guia-part">Comunicar la baja</h2>

<x-guia-paso numero="1" titulo="Toca «Bajas»" img="k01-inicio.png" alt="Inicio con el botón Bajas">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Permisos y cambios</strong>, toca <strong>Bajas</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toca «Nueva baja»" img="k02-lista.png" movil alt="Lista de bajas con el botón Nueva baja">
    <p>Verás las bajas que ya has comunicado. Toca <strong>Nueva baja</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Pon las fechas y el motivo" img="k03-formulario.png" movil alt="Formulario Nueva baja">
    <p>Pon la <strong>Fecha de inicio</strong> y la <strong>Fecha de fin</strong>. Si todavía no sabes cuándo acaba, pon la fecha prevista: después la podrás corregir. Una baja puede durar <strong>dos años como máximo</strong>: si pones más, la app te pide que revises el año.</p>
    <p>Puede empezar en días ya pasados: si te pones enfermo hoy, la puedes comunicar mañana. Los días pasados solo se marcan como baja en el cuadrante.</p>
    <p>Escribe el <strong>Motivo</strong> y toca <strong>Enviar</strong>.</p>
    <p>El periodo tiene que tener algún día de servicio. Si no, la app te dice <strong>«No tienes turnos de trabajo asignados en ese periodo.»</strong></p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda pendiente: la puedes corregir" img="k04-pendiente.png" movil alt="Baja pendiente con los botones Editar y Retirar solicitud">
    <p>Saldrá el mensaje <strong>«Solicitud de baja creada. Queda pendiente hasta que la apruebe el administrador o un responsable del cuadrante.»</strong></p>
    <p>Mientras está pendiente puedes tocar <strong>Editar</strong> para cambiar las fechas o el motivo, o <strong>Retirar solicitud</strong> para retirarla (sin motivo).</p>
</x-guia-paso>

<x-guia-paso numero="5" titulo="El responsable del cuadrante la aprueba">
    <p>El administrador o un responsable del cuadrante toca <strong>Aprobar y aplicar</strong>.</p>
    <p>Recibes un aviso y, en <strong>Mi cuadrante</strong>, esos días salen con una <strong>B</strong>.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si la baja la registra un responsable del cuadrante</p>
    <p class="mb-0">Un administrador o un responsable del cuadrante puede registrar tu baja directamente. En ese caso queda aprobada al momento y recibes un aviso. Si hay que cambiarla cuando ya está aprobada, lo hacen ellos.</p>
</div>

@include('guias._agentes-a-cargo')

<h2 class="guia-part">Los estados de una baja</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>La has enviado y falta que la apruebe el administrador o un responsable del cuadrante. La puedes editar.</td></tr>
    <tr><td>Aprobada</td><td>Ya está en el cuadrante (B).</td></tr>
    <tr><td>Rechazada</td><td>No se ha aprobado. El motivo sale en la solicitud.</td></tr>
    <tr><td>Cancelada</td><td>Se ha retirado. Si al aprobarla perdiste turnos extra, no vuelven solos: habla con el administrador o un responsable del cuadrante.</td></tr>
</table>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si eres administrador o responsable del cuadrante</p>
    <ul class="mb-0">
        <li>En el formulario puedes elegir otro <strong>agente</strong> y pedirlo <strong>en su nombre</strong>: se comprueban las mismas reglas que si lo pidiera él, queda <strong>aprobado y aplicado</strong> al guardarlo y le llega un aviso.</li>
        <li>Encima de la lista, <strong>Lo mío</strong> tiene lo tuyo y <strong>De todos</strong>, lo de la plantilla.</li>
        <li>Si pones una baja directamente en el <strong>cuadrante general</strong> (toca su día, <strong>Poner una ausencia</strong> y <strong>Baja</strong>), es lo mismo que registrarla en su nombre, con las mismas reglas (motivo, turnos de trabajo en esos días, otras ausencias…). Si falla alguna, no se pone y te dice por qué; si no, sale en esta lista <strong>aprobada</strong> (los días seguidos, en una sola baja) y le llega un aviso. Si la cancelas desde la lista, los días del cuadrante vuelven a como estaban.</li>
        <li>Si el turno le venía de un <strong>cambio de turno</strong>, vuelve a quien se lo cedió (Art. 10) y no cuenta como hora extra. Si a esa persona no le queda el descanso o pasaría de las horas máximas, no se le pone: os llega un aviso para que decidáis quién lo cubre.</li>
        <li>Al poner la baja de otro agente, la app te pregunta <strong>¿Se va a cubrir por urgencia?</strong> Si marcas <strong>Sí, la cubre otro agente</strong> y eliges quién, se le asigna el turno al momento: sale en su cuadrante, <strong>cuenta como turno extra</strong> con sus horas y le llega un aviso. Si esa persona no cumple las reglas (descanso, horas máximas, ausencias…), la app te dice por qué: elige a otra o, si es decisión tuya, marca <strong>Asignar igualmente</strong> (queda guardado en Auditoría). No sirve para quien ese día está de vacaciones, AP, baja u otra ausencia, ni si el turno se pisa con otro suyo. Si la baja es de varios días, cubre el primero. Si marcas <strong>No</strong>, se queda solo la baja. Si después cancelas la baja, el turno extra de quien la cubría no se quita solo.</li>
        <li>Si cancelas una baja ya aprobada, los <strong>turnos extra y los AP</strong> que se quitaron al aprobarla <strong>no vuelven solos</strong>: avisa la app a quien los perdió, pero los tienes que volver a poner tú.</li>
        <li>Tus propias solicitudes quedan pendientes y las puedes <strong>aprobar tú mismo</strong> cuando quieras.</li>
    </ul>
</div>
@endsection
