@extends('guias._guia')

@section('guia-titulo', 'Cómo hacer el informe de fin de semana')
@section('guia-subtitulo', 'El comunicado de intervenciones de viernes a domingo')

@section('guia')
@php($conHojas = \App\Services\InformeFdsService::conHojas())
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Crear el <strong>informe de un fin de semana</strong> (de viernes a domingo).</li>
        <li>Rellenarlo{{ $conHojas ? ' a partir de las hojas de servicio' : '' }}.</li>
        <li>Descargarlo en PDF o Word y notificarlo.</li>
    </ul>
</div>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Quién lo puede hacer</p>
    <p class="mb-0">Solo lo pueden crear y cambiar <strong>los agentes de servicio el domingo por la tarde</strong> de ese fin de semana, el administrador y los responsables del cuadrante. Los demás lo pueden leer y descargar.</p>
</div>

<h2 class="guia-part">Crear el informe</h2>

<x-guia-paso numero="1" titulo="Toca «Informe de fin de semana»" img="i01-inicio.png" alt="Inicio con el botón Informe de fin de semana">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Documentación e informes</strong>, toca <strong>Informe de fin de semana</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toca «Nuevo informe»" img="i02-lista.png" movil alt="Lista de informes de fin de semana">
    <p>Salen los informes que ya se han hecho. Toca <strong>Nuevo informe</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Elige el fin de semana y toca «Crear informe»" img="i03-nuevo.png" movil alt="Formulario Nuevo informe de fin de semana">
    <p>En <strong>Fin de semana</strong> pon cualquier día de viernes a domingo. Si eliges un día laborable, se toma el fin de semana siguiente.</p>
    <p>Elige el <strong>Idioma</strong> (catalán o castellano) y el <strong>Agente que redacta</strong>. El <strong>Nombre</strong> es opcional.</p>
    <p>Toca <strong>Crear informe</strong>.@if ($conHojas) Si hay hojas de servicio de esos días, sus textos se copian solos.@endif Los agentes que están de turno salen ya marcados.</p>
</x-guia-paso>

<h2 class="guia-part">Rellenarlo y enviarlo</h2>

<x-guia-paso numero="4" titulo="Escribe los servicios destacados y toca «Guardar»" img="i04-turnos.png" movil alt="Un turno del informe, con los agentes de turno y los servicios destacados">
    <p>Arriba, en <strong>Datos del comunicado</strong>, revisa el idioma, quién redacta, la fecha y la hora.</p>
    <p>En <strong>Turnos del fin de semana</strong>, el viernes sale abierto para que empieces por él. El sábado y el domingo salen plegados: tócalos para abrirlos. Los agentes que están <strong>de turno</strong> ya salen marcados según el cuadrante. Si alguno no es correcto, toca <strong>Cambiar agentes</strong>.</p>
    <p>En <strong>Servicios destacados</strong> escribe un servicio por línea. Si en un turno no hay nada que contar, déjalo vacío: no saldrá en el informe. Con los botones de arriba puedes poner negrita, cursiva, subrayado o una lista numerada.</p>
    <p>Si después cambia el cuadrante, el informe te lo dice: toca <strong>Poner los del cuadrante</strong> para actualizar los agentes.</p>
    @if ($conHojas)
    <p>Si has rellenado hojas de servicio después, puedes usar <strong>Copiar de las hojas de servicio</strong>: <strong>Rellenar turnos vacíos</strong> solo rellena los turnos vacíos, y <strong>Reemplazar con las hojas</strong> lo sustituye todo.</p>
    @endif
    <p>Al terminar, toca <strong>Guardar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="5" titulo="Notifícalo o descárgalo">
    <p><strong>Notificar</strong> avisa a las personas que lo reciben (se eligen en <strong>Configuraciones → Informe de fin de semana</strong>). Les llega en la app y, si lo tienen activado, en el móvil. Lo puede notificar quien lo ha hecho o un mando.</p>
    <p>También puedes enviarlo por WhatsApp: <strong>Descargar PDF</strong> o <strong>Word</strong> lo descargan, y <strong>Copiar texto</strong> copia el texto para pegarlo donde quieras.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si solo quieres leerlo</p>
    <p class="mb-0">En la lista, toca <strong>Leer</strong>: se abre el informe sin nada que rellenar, y desde ahí lo puedes descargar. Si te llega el aviso de que está terminado, al tocarlo se abre así. Si lo puedes cambiar, en la lista te sale también <strong>Editar</strong>.</p>
</div>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Te lo recordamos</p>
    <p class="mb-0">Si estás trabajando cuando toca el recordatorio (normalmente, el domingo a las <strong>19:30</strong>), te llega un aviso para que hagas el informe. Si ya está notificado, no se envía.</p>
</div>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si eres administrador o responsable del cuadrante</p>
    <p class="mb-0">En <strong>Informe de fin de semana</strong>, abre <strong>Recordatorio del informe de fin de semana</strong>: puedes quitar el aviso o elegir el <strong>día</strong> y la <strong>hora</strong>, y tocar <strong>Guardar recordatorio</strong>.</p>
</div>
@endsection
