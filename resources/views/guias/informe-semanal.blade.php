@extends('guias._guia')

@section('guia-titulo', 'Cómo hacer el informe de fin de semana')
@section('guia-subtitulo', 'El comunicado de intervenciones de viernes a domingo')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Crear el <strong>informe de un fin de semana</strong> (de viernes a domingo).</li>
        <li>Rellenarlo a partir de las hojas de servicio.</li>
        <li>Descargarlo en PDF o Word y notificarlo.</li>
    </ul>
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
    <p>Toca <strong>Crear informe</strong>. Si hay hojas de servicio de esos días, sus textos se copian solos.</p>
</x-guia-paso>

<h2 class="guia-part">Rellenarlo y enviarlo</h2>

<x-guia-paso numero="4" titulo="Revisa los turnos y toca «Guardar»">
    <p>En <strong>Turnos del fin de semana</strong>, marca los agentes de cada turno y revisa el texto de las intervenciones.</p>
    <p>Si has rellenado hojas de servicio después, puedes tocar <strong>Copiar de las hojas de servicio</strong>: <strong>Rellenar turnos vacíos</strong> solo rellena los turnos vacíos, y <strong>Reemplazar con las hojas</strong> lo sustituye todo.</p>
    <p>Toca <strong>Guardar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="5" titulo="Descárgalo o notifícalo">
    <p><strong>Descargar PDF</strong> o <strong>Word</strong> lo descargan. <strong>Copiar texto</strong> copia el texto para pegarlo donde quieras.</p>
    <p><strong>Notificar</strong> avisa a las personas que lo reciben (se eligen en <strong>Configuraciones → Informe de fin de semana</strong>). Les llega en la app y, si lo tienen activado, en el móvil. Lo puede notificar quien lo ha hecho o un mando.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Te lo recordamos</p>
    <p class="mb-0">Si estás trabajando cuando toca el recordatorio (normalmente, el domingo a las <strong>19:30</strong>), te llega un aviso para que hagas el informe. Si ya está notificado, no se envía.</p>
</div>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si eres administrador o responsable del cuadrante</p>
    <p class="mb-0">En <strong>Informe de fin de semana</strong>, abre <strong>Recordatorio del informe de fin de semana</strong>: puedes quitar el aviso o elegir el <strong>día</strong> y la <strong>hora</strong>, y tocar <strong>Guardar recordatorio</strong>.</p>
</div>
@endsection
