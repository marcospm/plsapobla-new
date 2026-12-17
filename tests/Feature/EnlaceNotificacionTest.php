<?php

namespace Tests\Feature;

use App\Http\Controllers\NotificacionController;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Al pulsar un aviso se va a la pantalla de lo que trata (turnos extra, vacaciones, AP…), no al inicio. */
class EnlaceNotificacionTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string}> destino guardado => [ruta esperada, tipo]
     */
    public static function destinos(): array
    {
        return [
            'turnos extra con ancla' => ['/turnos-extra#mis-turnos', '/turnos-extra#mis-turnos', 'turnos-extra'],
            'turno extra concreto' => ['/turnos-extra/local-12', '/turnos-extra/local-12', 'turnos-extra'],
            'turno de otro municipio' => ['/turnos-extra/mun-3', '/turnos-extra/mun-3', 'turnos-extra'],
            'vacaciones' => ['/vacaciones', '/vacaciones', 'vacaciones'],
            'unas vacaciones' => ['/vacaciones/7', '/vacaciones/7', 'vacaciones'],
            'AP' => ['/ap/4', '/ap/4', 'ap'],
            'baja' => ['/bajas/2', '/bajas/2', 'bajas'],
            'cambio de turno' => ['/cambios/9', '/cambios/9', 'cambios'],
            'compensación' => ['/compensacion/5', '/compensacion/5', 'compensacion'],
            'informe de fin de semana' => ['/informes-fin-de-semana/3', '/informes-fin-de-semana/3', 'informes-fin-de-semana'],
            'cuadrante (ruta antigua)' => ['/cuadrantes', '/cuadrante', 'cuadrantes'],
            'ruta de la app anterior' => ['#/solicitudes/ap/4', '/ap/4', 'ap'],
            'subruta desconocida: a su tipo' => ['/vacaciones/7/algo?x=1', '/vacaciones', 'vacaciones'],
        ];
    }

    #[DataProvider('destinos')]
    public function test_cada_aviso_lleva_a_su_pantalla(string $hash, string $ruta, string $tipo): void
    {
        $this->assertSame(url($ruta), NotificacionController::url($hash));
        $this->assertSame($tipo, NotificacionController::tipo($hash));
    }

    public function test_sin_destino_va_al_inicio(): void
    {
        $this->assertSame(route('dashboard'), NotificacionController::url(null));
        $this->assertSame('otros', NotificacionController::tipo(null));
    }
}
