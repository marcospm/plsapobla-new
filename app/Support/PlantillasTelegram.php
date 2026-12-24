<?php

namespace App\Support;

/**
 * Textos de los mensajes de Telegram, editables en Configuraciones → Telegram → Textos.
 * Cada texto lleva marcadores {asi} que se sustituyen al enviar. Una línea cuyos marcadores
 * quedan todos vacíos (p. ej. «📝 {motivo}» sin motivo) no se envía.
 * Lo guardado está en meta.rules.telegram.plantillas[clave]; vacío = el texto original de aquí.
 */
class PlantillasTelegram
{
    private const IR_CAMBIOS = '➡️ Cuadrante → Solicitudes / Cambios';

    private const IR_EXTRA = '➡️ Cuadrante → Turnos extra';

    private const CEDES = ['cedes' => 'Día y turno que cede quien lo recibe', 'recibes' => 'Día y turno que recibe quien lo recibe'];

    /**
     * @var array<string, array{grupo: string, titulo: string, texto: string, marcadores: array<string, string>}>
     */
    public const CATALOGO = [
        // ---------------------------------------------------------------- cambios de turno
        'cambio.solicitado.solicitante' => ['grupo' => 'Cambios de turno', 'titulo' => 'Al pedir un cambio · a quien lo pide',
            'texto' => "✅ Cambio de turno solicitado\nHas pedido un intercambio a Nº {companero}.\n📤 Cedes: {cedes}\n📥 Recibes: {recibes}\nEstado: pendiente de que tu compañero acepte.\n".self::IR_CAMBIOS,
            'marcadores' => ['companero' => 'Nº del compañero'] + self::CEDES],
        'cambio.solicitado.companero' => ['grupo' => 'Cambios de turno', 'titulo' => 'Al pedir un cambio · al compañero (lleva los botones Aceptar / Rechazar)',
            'texto' => "📨 Te han solicitado un cambio de turno\nNº {solicitante} te propone intercambiar turnos.\n📤 Cedes: {cedes}\n📥 Recibes: {recibes}\n📝 Motivo: {motivo}\nPulsa un botón para aceptar o rechazar (si rechazas, te pedirá confirmarlo).\nTambién puedes hacerlo en la app: Cuadrante → Solicitudes / Cambios",
            'marcadores' => ['solicitante' => 'Nº de quien lo pide'] + self::CEDES + ['motivo' => 'Motivo escrito al pedirlo']],
        'cambio.aceptado.solicitante' => ['grupo' => 'Cambios de turno', 'titulo' => 'El compañero acepta y falta aprobarlo · a quien lo pidió',
            'texto' => "👍 Tu compañero ha aceptado el cambio de turno\nNº {companero} ha aceptado tu solicitud.\n📤 Cedes: {cedes}\n📥 Recibes: {recibes}\nEstado: pendiente de que lo apruebe el administrador o un responsable del cuadrante.\n".self::IR_CAMBIOS,
            'marcadores' => ['companero' => 'Nº del compañero'] + self::CEDES],
        'cambio.pendiente.responsable' => ['grupo' => 'Cambios de turno', 'titulo' => 'Pendiente de aprobación · a quien puede aprobarlo: administradores y responsables del cuadrante (lleva los botones Aprobar / Rechazar)',
            'texto' => "⏳ Cambio de turno pendiente de aprobación\nNº {solicitante} cede: {cede_solicitante}\nNº {companero} cede: {cede_companero}\nMotivo: {motivo}\nEl compañero ya ha aceptado.\nPulsa ✅ Aprobar o ❌ Rechazar (si rechazas, te pedirá confirmarlo), o hazlo en la app.",
            'marcadores' => ['solicitante' => 'Nº de quien lo pide', 'cede_solicitante' => 'Día y turno que cede quien lo pide', 'companero' => 'Nº del compañero', 'cede_companero' => 'Día y turno que cede el compañero', 'motivo' => 'Motivo escrito al pedirlo']],
        'cambio.pendiente.supervisor' => ['grupo' => 'Cambios de turno', 'titulo' => 'Pendiente de aprobación · a los supervisores (sin botones)',
            'texto' => "⏳ Cambio de turno pendiente de aprobación\nNº {solicitante} cede: {cede_solicitante}\nNº {companero} cede: {cede_companero}\nMotivo: {motivo}\nEl compañero ya ha aceptado. Falta que lo apruebe el administrador o un responsable del cuadrante.\n".self::IR_CAMBIOS,
            'marcadores' => ['solicitante' => 'Nº de quien lo pide', 'cede_solicitante' => 'Día y turno que cede quien lo pide', 'companero' => 'Nº del compañero', 'cede_companero' => 'Día y turno que cede el compañero', 'motivo' => 'Motivo escrito al pedirlo']],
        'cambio.aplicado' => ['grupo' => 'Cambios de turno', 'titulo' => 'Cambio aplicado en el cuadrante · a los dos',
            'texto' => "✅ Cambio de turno {como} y aplicado\nIntercambio con Nº {otro} ya está en el cuadrante.\n📤 Cedes: {cedes}\n📥 Recibes: {recibes}\n".self::IR_CAMBIOS,
            'marcadores' => ['como' => '«aceptado» o «aprobado»', 'otro' => 'Nº del otro agente'] + self::CEDES],
        'cambio.rechazado' => ['grupo' => 'Cambios de turno', 'titulo' => 'Cambio rechazado · a los interesados',
            'texto' => "❌ Cambio de turno rechazado\nQuién rechaza: Nº {quien}\n🔁 {intercambio}\nMotivo: {motivo}\n".self::IR_CAMBIOS,
            'marcadores' => ['quien' => 'Nº de quien rechaza', 'intercambio' => 'Los dos días y turnos', 'motivo' => 'Motivo del rechazo']],
        'cambio.cancelado' => ['grupo' => 'Cambios de turno', 'titulo' => 'Solicitud cancelada antes de aplicarse · al compañero',
            'texto' => "🚫 Cambio de turno cancelado\nNº {quien} ha cancelado el intercambio.\n📤 Cedes: {cedes}\n📥 Recibes: {recibes}\nYa no hace falta que la aceptes ni la rechaces.\n".self::IR_CAMBIOS,
            'marcadores' => ['quien' => 'Nº de quien cancela'] + self::CEDES],
        'cambio.deshecho' => ['grupo' => 'Cambios de turno', 'titulo' => 'Cambio ya aplicado que se deshace · a los interesados',
            'texto' => "↩️ Cambio de turno deshecho\nNº {quien} ha deshecho el intercambio.\n📤 Cedes: {cedes}\n📥 Recibes: {recibes}\nEl cambio ya estaba en el cuadrante y se ha revertido.\n".self::IR_CAMBIOS,
            'marcadores' => ['quien' => 'Nº de quien lo deshace'] + self::CEDES],

        // ---------------------------------------------------------------- turnos extra
        'extra.nuevo.puede' => ['grupo' => 'Turnos extra', 'titulo' => 'Turno extra en Sa Pobla · a cada agente que puede apuntarse (lleva los botones)',
            'texto' => "📢 {aviso} · Sa Pobla\n{urgente}\n📅 {fecha}\n🕒 {turno}\n👥 {plazas}\n📝 {motivo}\n⏳ Apúntate hasta: {limite}\n📋 Tu turno ese día: {tu_turno}\nPulsa un botón para apuntarte o declinar:",
            'marcadores' => ['aviso' => '«Nuevo turno extra», «Plaza libre» o «URGENTE · Nuevo turno extra»', 'urgente' => 'Aviso de urgencia (vacío si no es urgente)', 'fecha' => 'Día', 'turno' => 'Turno u horario', 'plazas' => 'Plazas', 'motivo' => 'Motivo', 'limite' => 'Fecha y hora límite para apuntarse', 'tu_turno' => 'Lo que tiene el agente ese día']],
        'extra.nuevo.no_puede' => ['grupo' => 'Turnos extra', 'titulo' => 'Turno extra en Sa Pobla · a cada agente que NO puede apuntarse (sin botones)',
            'texto' => "📢 {aviso} · Sa Pobla\n{urgente}\n📅 {fecha}\n🕒 {turno}\n👥 {plazas}\n📝 {motivo}\n📋 Tu turno ese día: {tu_turno}\n⛔ No puedes apuntarte: {razon}.",
            'marcadores' => ['aviso' => '«Nuevo turno extra», «Plaza libre» o «URGENTE · Nuevo turno extra»', 'urgente' => 'Aviso de urgencia (vacío si no es urgente)', 'fecha' => 'Día', 'turno' => 'Turno u horario', 'plazas' => 'Plazas', 'motivo' => 'Motivo', 'tu_turno' => 'Lo que tiene el agente ese día', 'razon' => 'Por qué no puede apuntarse']],
        'extra.nuevo.grupo' => ['grupo' => 'Turnos extra', 'titulo' => 'Turno extra en Sa Pobla · al grupo de la plantilla',
            'texto' => "📢 {aviso} · Sa Pobla\n{urgente}\n📅 {fecha}\n🕒 {turno}\n👥 {plazas}\n📝 {motivo}\n⏳ Apúntate hasta: {limite}\n➡️ Entra en Cuadrante → Turnos extra para apuntarte.",
            'marcadores' => ['aviso' => '«Nuevo turno extra», «Plaza libre» o «URGENTE · Nuevo turno extra»', 'urgente' => 'Aviso de urgencia (vacío si no es urgente)', 'fecha' => 'Día', 'turno' => 'Turno u horario', 'plazas' => 'Plazas', 'motivo' => 'Motivo', 'limite' => 'Fecha y hora límite para apuntarse']],
        'extra.lote' => ['grupo' => 'Turnos extra', 'titulo' => 'Varios turnos extra publicados a la vez en Sa Pobla · a cada agente (un solo mensaje)',
            'texto' => "📢 Se han publicado {cantidad} turnos extra · Sa Pobla ({meses})\n{lista}\n⏳ Apúntate y ordénalos por preferencia hasta: {limite}\n➡️ Entra en la app → Turnos extra → «Apúntate y ordena tus turnos extra». Cuando termine el plazo se reparten respetando la prioridad y tu orden.",
            'marcadores' => ['cantidad' => 'Número de turnos', 'plazas' => 'Número total de plazas', 'meses' => 'Mes o meses de los turnos', 'lista' => 'Un renglón por turno (día y turno)', 'limite' => 'Fecha y hora límite para apuntarse']],
        'extra.lote.grupo' => ['grupo' => 'Turnos extra', 'titulo' => 'Varios turnos extra publicados a la vez en Sa Pobla · al grupo de la plantilla',
            'texto' => "📢 Se han publicado {cantidad} turnos extra · Sa Pobla ({meses})\n{lista}\n⏳ Apuntaos y ordenadlos por preferencia hasta: {limite}\n➡️ Entrad en la app → Turnos extra.",
            'marcadores' => ['cantidad' => 'Número de turnos', 'plazas' => 'Número total de plazas', 'meses' => 'Mes o meses de los turnos', 'lista' => 'Un renglón por turno (día y turno)', 'limite' => 'Fecha y hora límite para apuntarse']],
        'extra_mun.nuevo.puede' => ['grupo' => 'Turnos extra', 'titulo' => 'Turno extra en otro municipio · a cada agente que puede apuntarse (lleva los botones)',
            'texto' => "📢 {aviso} · {municipio}\n{urgente}\n📅 {fechas}\n🕒 {horario}\n👥 {plazas}\n📝 {detalle}\n⏳ Apúntate hasta: {limite}\n📋 Tu turno ese día: {tu_turno}\nPulsa un botón para apuntarte o declinar:",
            'marcadores' => ['aviso' => '«Nuevo turno extra», «Plaza libre» o «URGENTE · Nuevo turno extra»', 'municipio' => 'Municipio', 'urgente' => 'Aviso de urgencia (vacío si no es urgente)', 'fechas' => 'Día o días', 'horario' => 'Hora de inicio y fin', 'plazas' => 'Plazas', 'detalle' => 'Detalle', 'limite' => 'Fecha y hora límite para apuntarse', 'tu_turno' => 'Lo que tiene el agente ese día']],
        'extra_mun.nuevo.no_puede' => ['grupo' => 'Turnos extra', 'titulo' => 'Turno extra en otro municipio · a cada agente que NO puede apuntarse (sin botones)',
            'texto' => "📢 {aviso} · {municipio}\n{urgente}\n📅 {fechas}\n🕒 {horario}\n👥 {plazas}\n📝 {detalle}\n📋 Tu turno ese día: {tu_turno}\n⛔ No puedes apuntarte: {razon}.",
            'marcadores' => ['aviso' => '«Nuevo turno extra», «Plaza libre» o «URGENTE · Nuevo turno extra»', 'municipio' => 'Municipio', 'urgente' => 'Aviso de urgencia (vacío si no es urgente)', 'fechas' => 'Día o días', 'horario' => 'Hora de inicio y fin', 'plazas' => 'Plazas', 'detalle' => 'Detalle', 'tu_turno' => 'Lo que tiene el agente ese día', 'razon' => 'Por qué no puede apuntarse']],
        'extra_mun.nuevo.grupo' => ['grupo' => 'Turnos extra', 'titulo' => 'Turno extra en otro municipio · al grupo de la plantilla',
            'texto' => "📢 {aviso} · {municipio}\n{urgente}\n📅 {fechas}\n🕒 {horario}\n👥 {plazas}\n📝 {detalle}\n⏳ Apúntate hasta: {limite}\n➡️ Entra en Cuadrante → Turnos extra para apuntarte.",
            'marcadores' => ['aviso' => '«Nuevo turno extra», «Plaza libre» o «URGENTE · Nuevo turno extra»', 'municipio' => 'Municipio', 'urgente' => 'Aviso de urgencia (vacío si no es urgente)', 'fechas' => 'Día o días', 'horario' => 'Hora de inicio y fin', 'plazas' => 'Plazas', 'detalle' => 'Detalle', 'limite' => 'Fecha y hora límite para apuntarse']],

        'extra.asignado' => ['grupo' => 'Turnos extra', 'titulo' => 'Asignación en Sa Pobla · al agente',
            'texto' => "✅ Te han asignado un turno extra\n📅 {fecha}\n🕒 {turno}\n".self::IR_EXTRA,
            'marcadores' => ['fecha' => 'Día', 'turno' => 'Turno']],
        'extra.cubierto.grupo' => ['grupo' => 'Turnos extra', 'titulo' => 'Turno extra cubierto en Sa Pobla · al grupo',
            'texto' => "✅ Turno extra cubierto · Sa Pobla\n📅 {fecha}\n🕒 {turno}\n👮 Asignados: {asignados}",
            'marcadores' => ['fecha' => 'Día', 'turno' => 'Turno', 'asignados' => 'Nº de los asignados']],
        'extra.desasignado' => ['grupo' => 'Turnos extra', 'titulo' => 'Desasignación en Sa Pobla · al agente',
            'texto' => "↩️ Te han desasignado de un turno extra\n📅 {fecha}\n🕒 {turno}\nEse servicio ya no figura en tu cuadrante.\n".self::IR_EXTRA,
            'marcadores' => ['fecha' => 'Día', 'turno' => 'Turno']],
        'extra.eliminado.grupo' => ['grupo' => 'Turnos extra', 'titulo' => 'Convocatoria eliminada en Sa Pobla · al grupo',
            'texto' => "🚫 Turno extra cancelado · Sa Pobla\n📅 {fecha}\n🕒 {turno}\n📝 {motivo}\nLa convocatoria ha quedado anulada.",
            'marcadores' => ['fecha' => 'Día', 'turno' => 'Turno', 'motivo' => 'Motivo de la convocatoria']],
        'extra.actualizado.grupo' => ['grupo' => 'Turnos extra', 'titulo' => 'Convocatoria editada en Sa Pobla · al grupo',
            'texto' => "✏️ Turno extra actualizado · Sa Pobla\n📅 {fecha}\n🕒 {turno}\n👥 {plazas}\n📝 {motivo}\n➡️ Revisa Cuadrante → Turnos extra.",
            'marcadores' => ['fecha' => 'Día', 'turno' => 'Turno', 'plazas' => 'Plazas', 'motivo' => 'Motivo']],
        'extra.modificado.asignado' => ['grupo' => 'Turnos extra', 'titulo' => 'Convocatoria editada en Sa Pobla · a cada asignado',
            'texto' => "✏️ Han modificado tu turno extra asignado\n📅 {fecha}\n🕒 {turno}\nRevisa el nuevo horario en la app.\n".self::IR_EXTRA,
            'marcadores' => ['fecha' => 'Día', 'turno' => 'Turno']],
        'extra.intercambio' => ['grupo' => 'Turnos extra', 'titulo' => 'Intercambio de turno extra (Art. 13) · a cada agente',
            'texto' => "🔄 Intercambio de turno extra (Art. 13)\nSe ha intercambiado tu servicio extraordinario.\n• Antes: {antes}\n• Ahora: {ahora}\n".self::IR_EXTRA,
            'marcadores' => ['antes' => 'Día y turno que tenía', 'ahora' => 'Día y turno que tiene ahora']],
        'extra_mun.asignado' => ['grupo' => 'Turnos extra', 'titulo' => 'Asignación en otro municipio · al agente',
            'texto' => "✅ Te han asignado un turno extra\n📍 {municipio}\n📅 {fecha}\n🕒 {horario}\n".self::IR_EXTRA,
            'marcadores' => ['municipio' => 'Municipio', 'fecha' => 'Día', 'horario' => 'Hora de inicio y fin']],
        'extra_mun.cubierto.grupo' => ['grupo' => 'Turnos extra', 'titulo' => 'Turno extra cubierto en otro municipio · al grupo',
            'texto' => "✅ Turno extra cubierto · {municipio}\n📅 {fechas}\n🕒 {horario}\n👮 Asignados: {asignados}",
            'marcadores' => ['municipio' => 'Municipio', 'fechas' => 'Día o días', 'horario' => 'Hora de inicio y fin', 'asignados' => 'Nº de los asignados']],
        'extra_mun.desasignado' => ['grupo' => 'Turnos extra', 'titulo' => 'Desasignación en otro municipio · al agente',
            'texto' => "↩️ Te han desasignado de un turno extra\n📍 {municipio}\n📅 {fecha}\n🕒 {horario}\n".self::IR_EXTRA,
            'marcadores' => ['municipio' => 'Municipio', 'fecha' => 'Día', 'horario' => 'Hora de inicio y fin']],
        'extra_mun.rechazada' => ['grupo' => 'Turnos extra', 'titulo' => 'Inscripción no seleccionada en otro municipio · al agente',
            'texto' => "❌ Inscripción a turno extra rechazada\n📍 {municipio}\n📅 {fechas}\n🕒 {horario}\nTu inscripción no ha sido seleccionada.\n".self::IR_EXTRA,
            'marcadores' => ['municipio' => 'Municipio', 'fechas' => 'Día o días', 'horario' => 'Hora de inicio y fin']],
        'extra_mun.actualizado.grupo' => ['grupo' => 'Turnos extra', 'titulo' => 'Convocatoria editada en otro municipio · al grupo',
            'texto' => "✏️ Turno extra actualizado · {municipio}\n📅 {fechas}\n🕒 {horario}\n👥 {plazas}\n📝 {detalle}\n➡️ Revisa Cuadrante → Turnos extra.",
            'marcadores' => ['municipio' => 'Municipio', 'fechas' => 'Día o días', 'horario' => 'Hora de inicio y fin', 'plazas' => 'Plazas', 'detalle' => 'Detalle']],
        'extra_mun.modificado.asignado' => ['grupo' => 'Turnos extra', 'titulo' => 'Convocatoria editada en otro municipio · a cada asignado',
            'texto' => "✏️ Han modificado tu turno extra asignado\n📍 {municipio}\n📅 {fecha}\n🕒 {horario}\nRevisa el nuevo horario en la app.\n".self::IR_EXTRA,
            'marcadores' => ['municipio' => 'Municipio', 'fecha' => 'Día', 'horario' => 'Hora de inicio y fin']],
        'extra_mun.cerrado.grupo' => ['grupo' => 'Turnos extra', 'titulo' => 'Convocatoria cerrada en otro municipio · al grupo',
            'texto' => "🔒 Convocatoria cerrada · {municipio}\n📅 {fechas}\n🕒 {horario}\n📝 {detalle}\nYa no se admiten más inscripciones.",
            'marcadores' => ['municipio' => 'Municipio', 'fechas' => 'Día o días', 'horario' => 'Hora de inicio y fin', 'detalle' => 'Detalle']],

        // ---------------------------------------------------------------- AP, bajas, vacaciones y compensación
        'ap.pendiente' => ['grupo' => 'Asuntos propios (AP)', 'titulo' => 'Nueva AP · a quien la aprueba',
            'texto' => "⏳ Nueva solicitud de AP pendiente\nAgente: Nº {agente}\n📅 {fecha}\n🕒 {turno}\n📝 Motivo: {motivo}\n➡️ Apruébala o recházala en Cuadrante → Solicitudes / AP",
            'marcadores' => ['agente' => 'Nº del agente', 'fecha' => 'Día', 'turno' => 'Turno', 'motivo' => 'Motivo']],
        'ap.aprobada' => ['grupo' => 'Asuntos propios (AP)', 'titulo' => 'AP aprobada · al agente',
            'texto' => "✅ Tu AP ha sido aprobada\n📅 {fecha} · {turno}\n📝 Motivo: {motivo}\n➡️ Cuadrante → Solicitudes / AP",
            'marcadores' => ['fecha' => 'Día', 'turno' => 'Turno', 'motivo' => 'Motivo']],
        'ap.rechazada' => ['grupo' => 'Asuntos propios (AP)', 'titulo' => 'AP rechazada · al agente',
            'texto' => "❌ Tu solicitud de AP ha sido rechazada\n📅 {fecha} · {turno}\n📝 Motivo: {motivo}\nMotivo rechazo: {motivo_rechazo}\n➡️ Cuadrante → Solicitudes / AP",
            'marcadores' => ['fecha' => 'Día', 'turno' => 'Turno', 'motivo' => 'Motivo', 'motivo_rechazo' => 'Motivo del rechazo']],
        'ap.cancelada_agente' => ['grupo' => 'Asuntos propios (AP)', 'titulo' => 'El agente cancela su AP · a quien la aprueba',
            'texto' => "🚫 AP cancelada por el agente\nAgente: Nº {agente}\n📅 {fecha} · {turno}\n📝 Motivo: {motivo}\nMotivo cancelación: {motivo_cancelacion}\n➡️ Cuadrante → Solicitudes / AP",
            'marcadores' => ['agente' => 'Nº del agente', 'fecha' => 'Día', 'turno' => 'Turno', 'motivo' => 'Motivo', 'motivo_cancelacion' => 'Motivo de la cancelación']],
        'ap.cancelada' => ['grupo' => 'Asuntos propios (AP)', 'titulo' => 'Un mando cancela la AP · al agente',
            'texto' => "🚫 Tu solicitud de AP ha sido cancelada\n📅 {fecha} · {turno}\n📝 Motivo: {motivo}\nMotivo cancelación: {motivo_cancelacion}\n➡️ Cuadrante → Solicitudes / AP",
            'marcadores' => ['fecha' => 'Día', 'turno' => 'Turno', 'motivo' => 'Motivo', 'motivo_cancelacion' => 'Motivo de la cancelación']],
        'baja.pendiente' => ['grupo' => 'Bajas', 'titulo' => 'Nueva baja · a quien la aprueba',
            'texto' => "⏳ Nueva solicitud de baja pendiente\nAgente: Nº {agente}\n📅 {fechas}\n📝 Motivo: {motivo}\n➡️ Cuadrante → Solicitudes / Bajas",
            'marcadores' => ['agente' => 'Nº del agente', 'fechas' => 'Del … al …', 'motivo' => 'Motivo']],
        'baja.aprobada' => ['grupo' => 'Bajas', 'titulo' => 'Baja aprobada · al agente',
            'texto' => "✅ Tu baja ha sido aprobada\n📅 {fechas}\n📝 Motivo: {motivo}\n➡️ Cuadrante → Solicitudes / Bajas",
            'marcadores' => ['fechas' => 'Del … al …', 'motivo' => 'Motivo']],
        'baja.registrada' => ['grupo' => 'Bajas', 'titulo' => 'Un mando registra la baja del agente (queda aprobada) · al agente',
            'texto' => "🩺 Se te ha registrado una baja\n📅 {fechas}\n📝 Motivo: {motivo}\n➡️ Cuadrante → Solicitudes / Bajas",
            'marcadores' => ['fechas' => 'Del … al …', 'motivo' => 'Motivo']],
        'baja.modificada' => ['grupo' => 'Bajas', 'titulo' => 'Un mando cambia las fechas de una baja aprobada · al agente',
            'texto' => "🩺 Se ha modificado tu baja\n📅 {fechas}\n📝 Motivo: {motivo}\n➡️ Cuadrante → Solicitudes / Bajas",
            'marcadores' => ['fechas' => 'Del … al …', 'motivo' => 'Motivo']],
        'baja.rechazada' => ['grupo' => 'Bajas', 'titulo' => 'Baja rechazada · al agente',
            'texto' => "❌ Tu solicitud de baja ha sido rechazada\n📅 {fechas}\n📝 Motivo: {motivo}\nMotivo rechazo: {motivo_rechazo}\n➡️ Cuadrante → Solicitudes / Bajas",
            'marcadores' => ['fechas' => 'Del … al …', 'motivo' => 'Motivo', 'motivo_rechazo' => 'Motivo del rechazo']],
        'baja.cancelada_agente' => ['grupo' => 'Bajas', 'titulo' => 'El agente cancela su baja · a quien la aprueba',
            'texto' => "🚫 Baja cancelada por el agente\nAgente: Nº {agente}\n📅 {fechas}\n📝 Motivo: {motivo}\nMotivo cancelación: {motivo_cancelacion}\n➡️ Cuadrante → Solicitudes / Bajas",
            'marcadores' => ['agente' => 'Nº del agente', 'fechas' => 'Del … al …', 'motivo' => 'Motivo', 'motivo_cancelacion' => 'Motivo de la cancelación']],
        'baja.cancelada' => ['grupo' => 'Bajas', 'titulo' => 'Un mando cancela la baja · al agente',
            'texto' => "🚫 Tu solicitud de baja ha sido cancelada\n📅 {fechas}\n📝 Motivo: {motivo}\nMotivo cancelación: {motivo_cancelacion}\n➡️ Cuadrante → Solicitudes / Bajas",
            'marcadores' => ['fechas' => 'Del … al …', 'motivo' => 'Motivo', 'motivo_cancelacion' => 'Motivo de la cancelación']],
        'permiso.pendiente' => ['grupo' => 'Permisos', 'titulo' => 'Nuevo permiso · a quien lo aprueba',
            'texto' => "⏳ Nueva solicitud de permiso pendiente\nAgente: Nº {agente}\n🏷️ {tipo}\n📅 {fechas}\n➡️ Cuadrante → Permisos",
            'marcadores' => ['agente' => 'Nº del agente', 'tipo' => 'Tipo de permiso', 'fechas' => 'Del … al …']],
        'permiso.aprobada' => ['grupo' => 'Permisos', 'titulo' => 'Permiso aprobado · al agente',
            'texto' => "✅ Tu permiso ha sido aprobado\n🏷️ {tipo}\n📅 {fechas}\n➡️ Cuadrante → Permisos",
            'marcadores' => ['tipo' => 'Tipo de permiso', 'fechas' => 'Del … al …']],
        'permiso.registrada' => ['grupo' => 'Permisos', 'titulo' => 'Un mando registra el permiso del agente (queda aprobado) · al agente',
            'texto' => "📌 Se te ha registrado un permiso\n🏷️ {tipo}\n📅 {fechas}\n➡️ Cuadrante → Permisos",
            'marcadores' => ['tipo' => 'Tipo de permiso', 'fechas' => 'Del … al …']],
        'permiso.rechazada' => ['grupo' => 'Permisos', 'titulo' => 'Permiso rechazado · al agente',
            'texto' => "❌ Tu solicitud de permiso ha sido rechazada\n🏷️ {tipo}\n📅 {fechas}\nMotivo rechazo: {motivo_rechazo}\n➡️ Cuadrante → Permisos",
            'marcadores' => ['tipo' => 'Tipo de permiso', 'fechas' => 'Del … al …', 'motivo_rechazo' => 'Motivo del rechazo']],
        'permiso.cancelada_agente' => ['grupo' => 'Permisos', 'titulo' => 'El agente cancela su permiso · a quien lo aprueba',
            'texto' => "🚫 Permiso cancelado por el agente\nAgente: Nº {agente}\n🏷️ {tipo}\n📅 {fechas}\nMotivo cancelación: {motivo_cancelacion}\n➡️ Cuadrante → Permisos",
            'marcadores' => ['agente' => 'Nº del agente', 'tipo' => 'Tipo de permiso', 'fechas' => 'Del … al …', 'motivo_cancelacion' => 'Motivo de la cancelación']],
        'permiso.cancelada' => ['grupo' => 'Permisos', 'titulo' => 'Un mando cancela el permiso · al agente',
            'texto' => "🚫 Tu solicitud de permiso ha sido cancelada\n🏷️ {tipo}\n📅 {fechas}\nMotivo cancelación: {motivo_cancelacion}\n➡️ Cuadrante → Permisos",
            'marcadores' => ['tipo' => 'Tipo de permiso', 'fechas' => 'Del … al …', 'motivo_cancelacion' => 'Motivo de la cancelación']],
        'vacaciones.pendiente' => ['grupo' => 'Vacaciones y compensación', 'titulo' => 'Nuevas vacaciones · a quien las aprueba',
            'texto' => "⏳ Nueva solicitud de vacaciones pendiente\nAgente: Nº {agente}\n📅 {fechas} ({dias})\n➡️ Cuadrante → Solicitudes / Vacaciones",
            'marcadores' => ['agente' => 'Nº del agente', 'fechas' => 'Del … al …', 'dias' => 'Días de servicio']],
        'vacaciones.aprobada' => ['grupo' => 'Vacaciones y compensación', 'titulo' => 'Vacaciones aprobadas · al agente',
            'texto' => "✅ Tus vacaciones han sido aprobadas\n📅 {fechas}\n➡️ Cuadrante → Solicitudes / Vacaciones",
            'marcadores' => ['fechas' => 'Del … al …']],
        'vacaciones.rechazada' => ['grupo' => 'Vacaciones y compensación', 'titulo' => 'Vacaciones rechazadas · al agente',
            'texto' => "❌ Tu solicitud de vacaciones ha sido rechazada\n📅 {fechas}\nMotivo rechazo: {motivo_rechazo}\n➡️ Cuadrante → Solicitudes / Vacaciones",
            'marcadores' => ['fechas' => 'Del … al …', 'motivo_rechazo' => 'Motivo del rechazo']],
        'vacaciones.cancelada_agente' => ['grupo' => 'Vacaciones y compensación', 'titulo' => 'El agente cancela sus vacaciones · a quien las aprueba',
            'texto' => "🚫 Vacaciones canceladas por el agente\nAgente: Nº {agente}\n📅 {fechas}\nMotivo cancelación: {motivo_cancelacion}\n➡️ Cuadrante → Solicitudes / Vacaciones",
            'marcadores' => ['agente' => 'Nº del agente', 'fechas' => 'Del … al …', 'motivo_cancelacion' => 'Motivo de la cancelación']],
        'vacaciones.cancelada' => ['grupo' => 'Vacaciones y compensación', 'titulo' => 'Un mando cancela las vacaciones · al agente',
            'texto' => "🚫 Tu solicitud de vacaciones ha sido cancelada\n📅 {fechas}\nMotivo cancelación: {motivo_cancelacion}\n➡️ Cuadrante → Solicitudes / Vacaciones",
            'marcadores' => ['fechas' => 'Del … al …', 'motivo_cancelacion' => 'Motivo de la cancelación']],
        'compensacion.pendiente' => ['grupo' => 'Vacaciones y compensación', 'titulo' => 'Nuevo día de compensación · a quien lo aprueba',
            'texto' => "⏳ Nuevo día de compensación pendiente\nAgente: Nº {agente}\n📅 {fecha}\n🕒 {turno}\n📝 Motivo: {motivo}\n➡️ Cuadrante → Solicitudes / Compensación",
            'marcadores' => ['agente' => 'Nº del agente', 'fecha' => 'Día', 'turno' => 'Turno', 'motivo' => 'Motivo']],

        // ---------------------------------------------------------------- prolongaciones y turnos específicos
        'prolongacion.pendiente' => ['grupo' => 'Prolongación de jornada', 'titulo' => 'Nueva prolongación · a quien la aprueba (lleva botones)',
            'texto' => "⏳ Nueva prolongación de jornada pendiente\nAgente: Nº {agente}\n📅 {fecha} · {turno}\n⏱️ {duracion}\n📝 Motivo: {motivo}\n➡️ Cuadrante → Prolongación de jornada",
            'marcadores' => ['agente' => 'Nº del agente', 'fecha' => 'Día', 'turno' => 'Turno', 'duracion' => 'Duración', 'motivo' => 'Motivo']],
        'prolongacion.grupo' => ['grupo' => 'Prolongación de jornada', 'titulo' => 'Prolongación pedida · a los compañeros de grupo (si está activado)',
            'texto' => "ℹ️ Prolongación de jornada en tu grupo\nNº {agente} · {fecha} · {duracion}",
            'marcadores' => ['agente' => 'Nº del agente', 'fecha' => 'Día', 'duracion' => 'Duración']],
        'prolongacion.asignada' => ['grupo' => 'Prolongación de jornada', 'titulo' => 'Prolongación asignada por un mando · al agente',
            'texto' => "📌 Se te ha asignado una prolongación de jornada\n📅 {fecha} · {turno}\n⏱️ {duracion}\n📝 Motivo: {motivo}\n➡️ Cuadrante → Prolongación de jornada",
            'marcadores' => ['fecha' => 'Día', 'turno' => 'Turno', 'duracion' => 'Duración', 'motivo' => 'Motivo']],
        'prolongacion.aprobada' => ['grupo' => 'Prolongación de jornada', 'titulo' => 'Prolongación aprobada · al agente',
            'texto' => "✅ Tu prolongación de jornada ha sido aprobada\n📅 {fecha} · {duracion}\n➡️ Cuadrante → Prolongación de jornada",
            'marcadores' => ['fecha' => 'Día', 'duracion' => 'Duración']],
        'prolongacion.rechazada' => ['grupo' => 'Prolongación de jornada', 'titulo' => 'Prolongación rechazada · al agente',
            'texto' => "❌ Tu prolongación de jornada ha sido rechazada\n📅 {fecha}\nMotivo rechazo: {motivo_rechazo}\n➡️ Cuadrante → Prolongación de jornada",
            'marcadores' => ['fecha' => 'Día', 'motivo_rechazo' => 'Motivo del rechazo']],
        'prolongacion.cancelada' => ['grupo' => 'Prolongación de jornada', 'titulo' => 'Un mando cancela la prolongación · al agente',
            'texto' => "🚫 Tu prolongación de jornada ha sido cancelada\n📅 {fecha}\nMotivo: {motivo_cancelacion}",
            'marcadores' => ['fecha' => 'Día', 'motivo_cancelacion' => 'Motivo de la cancelación']],
        'especifico.pendiente' => ['grupo' => 'Turnos específicos', 'titulo' => 'Nuevo turno específico · a quien lo aprueba (lleva botones)',
            'texto' => "⏳ Nuevo turno extra específico pendiente\nAgente: Nº {agente}\n🏷️ Especialidad: {especialidad}\n📅 {fecha}\n⏱️ {duracion}\n📝 Motivo: {motivo}\n➡️ Cuadrante → Turnos específicos",
            'marcadores' => ['agente' => 'Nº del agente', 'especialidad' => 'Especialidad', 'fecha' => 'Día', 'duracion' => 'Duración', 'motivo' => 'Motivo']],
        'especifico.asignado' => ['grupo' => 'Turnos específicos', 'titulo' => 'Turno específico asignado por un mando · al agente',
            'texto' => "📌 Se te ha asignado un turno extra específico\n🏷️ {especialidad}\n📅 {fecha}\n⏱️ {duracion}\nCuando esté hecho, rellena y envía su hoja de horas extra.\n➡️ Cuadrante → Turnos específicos",
            'marcadores' => ['especialidad' => 'Especialidad', 'fecha' => 'Día', 'duracion' => 'Duración']],
        'especifico.aprobado' => ['grupo' => 'Turnos específicos', 'titulo' => 'Turno específico aprobado · al agente',
            'texto' => "✅ Tu turno extra específico ha sido aprobado\n🏷️ {especialidad}\n📅 {fecha}\n⏱️ {duracion}\nRellena y envía su hoja de horas extra.\n➡️ Cuadrante → Turnos específicos",
            'marcadores' => ['especialidad' => 'Especialidad', 'fecha' => 'Día', 'duracion' => 'Duración']],
        'especifico.rechazado' => ['grupo' => 'Turnos específicos', 'titulo' => 'Turno específico rechazado · al agente',
            'texto' => "❌ Tu turno extra específico ha sido rechazado\n🏷️ {especialidad}\n📅 {fecha}\nMotivo rechazo: {motivo_rechazo}\n➡️ Cuadrante → Turnos específicos",
            'marcadores' => ['especialidad' => 'Especialidad', 'fecha' => 'Día', 'motivo_rechazo' => 'Motivo del rechazo']],
        'especifico.cancelado' => ['grupo' => 'Turnos específicos', 'titulo' => 'Un mando cancela el turno específico · al agente',
            'texto' => "🚫 Tu turno extra específico ha sido cancelado\n🏷️ {especialidad}\n📅 {fecha}\nMotivo cancelación: {motivo_cancelacion}\n➡️ Cuadrante → Turnos específicos",
            'marcadores' => ['especialidad' => 'Especialidad', 'fecha' => 'Día', 'motivo_cancelacion' => 'Motivo de la cancelación']],

        // ---------------------------------------------------------------- vestuario y armamento
        'material.nueva' => ['grupo' => 'Vestuario y armamento', 'titulo' => 'Nueva petición · al responsable (lleva los botones Aprobar / Rechazar)',
            'texto' => "📦 Nueva petición de {material}\nAgente: Nº {agente}\n📅 {fecha}\n{articulos}\n📝 Observaciones: {observaciones}\nPulsa ✅ Aprobar o ❌ Rechazar (si rechazas, te pedirá confirmarlo), o hazlo en la app.\n➡️ Cuadrante → {seccion}",
            'marcadores' => ['material' => '«vestuario» o «armamento»', 'agente' => 'Nº de quien la pide', 'fecha' => 'Fecha', 'articulos' => 'Lista de artículos (una línea cada uno)', 'observaciones' => 'Observaciones', 'seccion' => '«Vestuario» o «Armamento»']],
        'material.aprobada' => ['grupo' => 'Vestuario y armamento', 'titulo' => 'Petición aprobada · a quien la pidió',
            'texto' => "✅ Tu petición de {material} ha sido aprobada\n📅 {fecha}\n{articulos}\n➡️ Cuadrante → {seccion}",
            'marcadores' => ['material' => '«vestuario» o «armamento»', 'fecha' => 'Fecha', 'articulos' => 'Lista de artículos', 'seccion' => '«Vestuario» o «Armamento»']],
        'material.rechazada' => ['grupo' => 'Vestuario y armamento', 'titulo' => 'Petición rechazada · a quien la pidió',
            'texto' => "❌ Tu petición de {material} ha sido rechazada\n📅 {fecha}\nMotivo: {motivo_rechazo}\n➡️ Cuadrante → {seccion}",
            'marcadores' => ['material' => '«vestuario» o «armamento»', 'fecha' => 'Fecha', 'motivo_rechazo' => 'Motivo del rechazo', 'seccion' => '«Vestuario» o «Armamento»']],
        'material.cancelada.responsable' => ['grupo' => 'Vestuario y armamento', 'titulo' => 'Petición cancelada o deshecha · al responsable',
            'texto' => "🚫 Petición de {material} anulada\nNº {quien} la ha {como}.\nAgente: Nº {agente}\n📅 {fecha}\n{articulos}\nYa no hace falta que la atiendas.\n➡️ Cuadrante → {seccion}",
            'marcadores' => ['material' => '«vestuario» o «armamento»', 'como' => '«cancelado» o «deshecho»', 'quien' => 'Nº de quien la cancela', 'agente' => 'Nº de quien la pidió', 'fecha' => 'Fecha', 'articulos' => 'Lista de artículos', 'seccion' => '«Vestuario» o «Armamento»']],
        'material.cancelada.agente' => ['grupo' => 'Vestuario y armamento', 'titulo' => 'Otro cancela o deshace la petición · a quien la pidió',
            'texto' => "🚫 Tu petición de {material} ha sido {como}\nPor: Nº {quien}\n📅 {fecha}\n{articulos}\n➡️ Cuadrante → {seccion}",
            'marcadores' => ['material' => '«vestuario» o «armamento»', 'como' => '«cancelada» o «deshecha»', 'quien' => 'Nº de quien la cancela', 'fecha' => 'Fecha', 'articulos' => 'Lista de artículos', 'seccion' => '«Vestuario» o «Armamento»']],

        // ---------------------------------------------------------------- buzón y órdenes
        'sugerencia.nueva' => ['grupo' => 'Buzón y órdenes de servicio', 'titulo' => 'Nueva sugerencia · a quien recibe el buzón',
            'texto' => "📬 Nueva sugerencia de servicio\nDe: {de}\n📝 {mensaje}\nPara marcarla como leída, entra en la app.\n➡️ Cuadrante → Buzón de sugerencias",
            'marcadores' => ['de' => 'Quién la envía (o «Anónimo»)', 'mensaje' => 'Texto de la sugerencia']],
        'informe.notificado' => ['grupo' => 'Buzón y órdenes de servicio', 'titulo' => 'Informe semanal terminado · a sus destinatarios (lleva el botón para abrirlo)',
            'texto' => "📑 Informe semanal listo\n{titulo}\n📅 {periodo}\n📝 {nombre}\nLo ha hecho Nº {quien}.\nPulsa el botón para abrirlo (o entra en Cuadrante → Informe semanal).",
            'marcadores' => ['titulo' => 'Título del comunicado', 'periodo' => 'Del viernes al domingo', 'nombre' => 'Nombre del informe', 'quien' => 'Nº de quien lo notifica']],
        'orden.nueva' => ['grupo' => 'Buzón y órdenes de servicio', 'titulo' => 'Nueva orden de servicio · a cada agente y al grupo (lleva el botón del PDF)',
            'texto' => "📋 Nueva orden de servicio\n📅 {fecha}\n📌 {titulo}\n📝 {descripcion}\nPulsa el botón para abrir el PDF (o entra en Cuadrante → Órdenes de servicio).",
            'marcadores' => ['fecha' => 'Fecha de la orden', 'titulo' => 'Título', 'descripcion' => 'Descripción']],

        // ---------------------------------------------------------------- avisos automáticos del turno
        'turno.instrucciones' => ['grupo' => 'Avisos automáticos del turno', 'titulo' => 'Órdenes e instrucciones del turno · a los agentes del turno, antes de empezar (solo si hay alguna prevista)',
            'texto' => "📋 Órdenes e instrucciones para tu turno\n📅 {fecha} · {turno} (empieza a las {inicio})\n{lista}\n➡️ Cuadrante → Hojas de servicio",
            'marcadores' => ['fecha' => 'Fecha del turno', 'turno' => '«Día» o «Tarde»', 'inicio' => 'Hora de inicio', 'lista' => 'Órdenes e instrucciones previstas, una por línea']],
        'turno.parte' => ['grupo' => 'Avisos automáticos del turno', 'titulo' => 'Recordatorio del parte diario · a los agentes del turno, antes de acabar',
            'texto' => "📝 Recuerda rellenar el parte diario de servicio\n📅 {fecha} · {turno} (acaba a las {fin})\n➡️ Cuadrante → Hojas de servicio",
            'marcadores' => ['fecha' => 'Fecha del turno', 'turno' => '«Día» o «Tarde»', 'fin' => 'Hora de fin']],
    ];

    /** Reglas actuales, leídas en cada uso: quien guarde esta clase (un controlador reutilizado) no se queda con un estado antiguo. */
    private function rules(): array
    {
        return app(AppState::class)->rules();
    }

    /** Texto guardado en Configuraciones o, si no hay, el original. */
    public function texto(string $clave): string
    {
        $guardado = trim((string) ($this->rules()['telegram']['plantillas'][$clave] ?? ''));

        return $guardado !== '' ? $guardado : self::CATALOGO[$clave]['texto'];
    }

    /**
     * ¿Se envía este mensaje? Interruptor de cada texto en Configuraciones. El interruptor general
     * de Telegram manda por encima: si está apagado no sale nada, esté como esté este.
     * Todos nacen apagados: solo sale el que el administrador encienda (meta.rules.telegram.activados).
     */
    public function activo(string $clave): bool
    {
        return in_array($clave, (array) ($this->rules()['telegram']['activados'] ?? []), true);
    }

    /**
     * Texto listo para enviar, o '' si ese mensaje está desactivado (Avisos no envía textos vacíos).
     *
     * @param  array<string, string|int|null>  $valores
     */
    public function render(string $clave, array $valores): string
    {
        if (! $this->activo($clave)) {
            return '';
        }
        // Nunca falla: si el texto guardado da problemas, se usa el original.
        try {
            return self::rellenar($this->texto($clave), $valores);
        } catch (\Throwable $e) {
            report($e);

            return self::rellenar(self::CATALOGO[$clave]['texto'], $valores);
        }
    }

    /**
     * Sustituye los marcadores. Las líneas con marcadores que quedan todos vacíos se quitan.
     *
     * @param  array<string, string|int|null>  $valores
     */
    public static function rellenar(string $texto, array $valores): string
    {
        $lineas = [];
        foreach (preg_split('/\R/u', $texto) as $linea) {
            preg_match_all('/\{([a-z_]+)\}/', $linea, $m);
            $usados = array_unique($m[1]);
            if ($usados && collect($usados)->every(fn ($k) => trim((string) ($valores[$k] ?? '')) === '')) {
                continue;
            }
            $lineas[] = preg_replace_callback('/\{([a-z_]+)\}/', fn ($x) => array_key_exists($x[1], $valores) ? trim((string) $valores[$x[1]]) : $x[0], $linea);
        }

        return trim(implode("\n", $lineas));
    }

    /**
     * Marcadores que no existen en ese mensaje (para avisar al guardar).
     *
     * @return list<string>
     */
    public static function marcadoresDesconocidos(string $clave, string $texto): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $texto, $m);

        return array_values(array_diff(array_unique($m[1]), array_keys(self::CATALOGO[$clave]['marcadores'])));
    }
}
