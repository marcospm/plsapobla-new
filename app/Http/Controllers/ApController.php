<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\ApService;
use App\Services\AusenciaService;
use App\Support\AnioCupo;
use App\Support\Fechas;
use App\Support\Reglas;

class ApController extends AusenciaController
{
    public function __construct(private ApService $ap) {}

    protected function servicio(): AusenciaService
    {
        return $this->ap;
    }

    protected function cfg(): array
    {
        $r = app(Reglas::class)->ap();
        $ahora = new \DateTimeImmutable('now', Fechas::tz());
        $desde = $ahora->modify("+{$r['minHorasAntelacion']} hours");
        $hasta = $ahora->modify("+{$r['maxHorasAntelacion']} hours");

        return [
            'plazo' => 'Hoy puedes pedir AP para turnos que empiecen entre el <strong>'.$desde->format('d/m/Y H:i').'</strong> y el <strong>'.$hasta->format('d/m/Y H:i').'</strong>'
                .' (de '.self::duracion($r['minHorasAntelacion']).' a '.self::duracion($r['maxHorasAntelacion']).' de antelación).'
                .' <span id="aviso-urgente">'.(auth()->user()?->gestionaCuadrante()
                    ? 'En nombre de otro agente no hace falta la antelación mínima (urgencias).'
                    : ApService::URGENTE).'</span>',
            'fechaMax' => $hasta->format('Y-m-d'),
            'inicioMinimo' => $desde,
            'ruta' => 'ap', 'modo' => 'turno', 'clave' => 'ap', 'excluir' => 'apId',
            'titulo' => 'Asuntos personales (AP)', 'corto' => 'AP', 'nueva' => 'Nueva solicitud de AP',
            'flujoAprobacion' => true, 'anio' => 'Año de los AP',
            'boton' => 'Pedir AP', 'aplicada' => 'Si se aprueba, se aplica en el cuadrante como AP',
            'creada' => 'Solicitud de AP enviada. Queda pendiente de aprobación.', 'creadaAprobada' => 'Solicitud de AP creada y aprobada.',
            'aprobada' => 'AP aprobada y aplicada.', 'confirmarAprobar' => '¿Aprobar esta solicitud de AP? Se aplicará en el cuadrante.',
            'confirmarCancelarAprobada' => '¿Cancelar la AP aprobada? Se restaurará el día a trabajo.',
            'varios' => 'tienes varios turnos; elige cuál solicitas como AP.',
            'motivoObligatorio' => false,
            'eligeAgente' => 'Si eliges a otro agente, el AP queda aprobado y aplicado al guardarlo (con las mismas reglas que si lo pidiera él, salvo la antelación mínima, por si es urgente) y se le avisa.',
        ];
    }

    /** 24 → «24 horas», 720 → «30 días». */
    private static function duracion(int $horas): string
    {
        if ($horas >= 48 && $horas % 24 === 0) {
            return ($horas / 24).' días';
        }

        return $horas === 1 ? '1 hora' : "{$horas} horas";
    }

    protected function resumen(Policia $user): ?string
    {
        $anio = (int) substr(Fechas::hoy(), 0, 4);
        $partes = AnioCupo::conCupo($anio) ? ['Días que aún puedes pedir este año: <strong>'.$this->ap->diasRestantes($user, $anio).'</strong>'] : [];
        // En diciembre ya se piden días del año siguiente: se enseñan los dos saldos.
        if (substr(Fechas::hoy(), 5, 2) === '12') {
            $partes[] = ($partes ? 'en ' : 'Días que aún puedes pedir en ').($anio + 1).': <strong>'.$this->ap->diasRestantes($user, $anio + 1).'</strong>';
        }

        // Los que quedan del año que se arrastra, mientras se puedan pedir.
        $arrastrado = AnioCupo::arrastrado();
        if ($arrastrado >= $anio - 1 && ! $this->ap->plazoCerrado($user, $arrastrado) && ($quedan = $this->ap->diasRestantes($user, $arrastrado)) > 0) {
            $partes[] = "de {$arrastrado}: <strong>{$quedan}</strong> (hasta el ".Fechas::corta($this->ap->limiteDe($user, $arrastrado)).')';
        }

        return ucfirst(implode(' · ', $partes)) ?: null;
    }

    /** Con policia_id de otro agente, en su nombre (lo comprueba el servicio: admin o responsable del cuadrante). */
    protected function crear(Policia $user, array $data): object
    {
        $agenteId = (int) ($data['policia_id'] ?? 0);
        if ($agenteId > 0 && $agenteId !== (int) $user->id) {
            return $this->ap->crearEnNombreDe($user, $agenteId, $data['fecha'], $data['turno'], (string) ($data['motivo'] ?? ''));
        }

        return $this->ap->crear($user, $data['fecha'], $data['turno'], (string) ($data['motivo'] ?? ''));
    }
}
