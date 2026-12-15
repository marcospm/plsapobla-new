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
        'cambio.aceptado.solicitante' => ['grupo' => 'Cambios de turno', 'titulo' => 'El compañero acepta y falta el responsable · a quien lo pidió',
            'texto' => "👍 Tu compañero ha aceptado el cambio de turno\nNº {companero} ha aceptado tu solicitud.\n📤 Cedes: {cedes}\n📥 Recibes: {recibes}\nEstado: pendiente de que el responsable lo apruebe.\n".self::IR_CAMBIOS,
            'marcadores' => ['companero' => 'Nº del compañero'] + self::CEDES],
        'cambio.pendiente.responsable' => ['grupo' => 'Cambios de turno', 'titulo' => 'Pendiente de aprobación · al responsable (lleva los botones Aprobar / Rechazar)',
            'texto' => "⏳ Cambio de turno pendiente de aprobación\nNº {solicitante} cede: {cede_solicitante}\nNº {companero} cede: {cede_companero}\nMotivo: {motivo}\nEl compañero ya ha aceptado.\nPulsa ✅ Aprobar o ❌ Rechazar (si rechazas, te pedirá confirmarlo), o hazlo en la app.",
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
        'extra_mun.nuevo.puede' => ['grupo' => 'Turnos extra', 'titulo' => 'Turno extra en otro municipio · a cada agente que puede apuntarse (lleva los botones)',
            'texto' => "📢 {aviso} · {municipio}\n{urgente}\n📅 {fechas}\n🕒 {horario}\n👥 {plazas}\n📝 {detalle}\n⏳ Apúntate hasta: {limite}\n📋 Tu turno ese día: {tu_turno}\nPulsa un botón para apuntarte o declinar:",
            'marcadores' => ['aviso' => '«Nuevo turno extra», «Plaza libre» o «URGENTE · Nuevo turno extra»', 'municipio' => 'Municipio', 'urgente' => 'Aviso de urgencia (vacío si no es urgente)', 'fechas' => 'Día o días', 'horario' => 'Hora de inicio y fin', 'plazas' => 'Plazas', 'detalle' => 'Detalle', 'limite' => 'Fecha y hora límite para apuntarse', 'tu_turno' => 'Lo que tiene el agente ese día']],
        'extra_mun.nuevo.no_puede' => ['grupo' => 'Turnos extra', 'titulo' => 'Turno extra en otro municipio · a cada agente que NO puede apuntarse (sin botones)',
            'texto' => "📢 {aviso} · {municipio}\n{urgente}\n📅 {fechas}\n🕒 {horario}\n👥 {plazas}\n📝 {detalle}\n📋 Tu turno ese día: {tu_turno}\n⛔ No puedes apuntarte: {razon}.",
            'marcadores' => ['aviso' => '«Nuevo turno extra», «Plaza libre» o «URGENTE · Nuevo turno extra»', 'municipio' => 'Municipio', 'urgente' => 'Aviso de urgencia (vacío si no es urgente)', 'fechas' => 'Día o días', 'horario' => 'Hora de inicio y fin', 'plazas' => 'Plazas', 'detalle' => 'Detalle', 'tu_turno' => 'Lo que tiene el agente ese día', 'razon' => 'Por qué no puede apuntarse']],
        'extra_mun.nuevo.grupo' => ['grupo' => 'Turnos extra', 'titulo' => 'Turno extra en otro municipio · al grupo de la plantilla',
            'texto' => "📢 {aviso} · {municipio}\n{urgente}\n📅 {fechas}\n🕒 {horario}\n👥 {plazas}\n📝 {detalle}\n⏳ Apúntate hasta: {limite}\n➡️ Entra en Cuadrante → Turnos extra para apuntarte.",
            'marcadores' => ['aviso' => '«Nuevo turno extra», «Plaza libre» o «URGENTE · Nuevo turno extra»', 'municipio' => 'Municipio', 'urgente' => 'Aviso de urgencia (vacío si no es urgente)', 'fechas' => 'Día o días', 'horario' => 'Hora de inicio y fin', 'plazas' => 'Plazas', 'detalle' => 'Detalle', 'limite' => 'Fecha y hora límite para apuntarse']],

        // ---------------------------------------------------------------- buzón y órdenes
        'sugerencia.nueva' => ['grupo' => 'Buzón y órdenes de servicio', 'titulo' => 'Nueva sugerencia · a quien recibe el buzón',
            'texto' => "📬 Nueva sugerencia de servicio\nDe: {de}\n📝 {mensaje}\nPara marcarla como leída, entra en la app.\n➡️ Cuadrante → Buzón de sugerencias",
            'marcadores' => ['de' => 'Quién la envía (o «Anónimo»)', 'mensaje' => 'Texto de la sugerencia']],
        'orden.nueva' => ['grupo' => 'Buzón y órdenes de servicio', 'titulo' => 'Nueva orden de servicio · a cada agente y al grupo (lleva el botón del PDF)',
            'texto' => "📋 Nueva orden de servicio\n📅 {fecha}\n📌 {titulo}\n📝 {descripcion}\nPulsa el botón para abrir el PDF (o entra en Cuadrante → Órdenes de servicio).",
            'marcadores' => ['fecha' => 'Fecha de la orden', 'titulo' => 'Título', 'descripcion' => 'Descripción']],
    ];

    public function __construct(private AppState $state) {}

    /** Texto guardado en Configuraciones o, si no hay, el original. */
    public function texto(string $clave): string
    {
        $guardado = trim((string) ($this->state->rules()['telegram']['plantillas'][$clave] ?? ''));

        return $guardado !== '' ? $guardado : self::CATALOGO[$clave]['texto'];
    }

    /** @param  array<string, string|int|null>  $valores */
    public function render(string $clave, array $valores): string
    {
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
