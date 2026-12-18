<?php

namespace Tests\Unit;

use App\Models\Policia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Qué le falta al agente en Mi perfil (el aviso de la cabecera, de Inicio y de la propia página). */
class DatosPerfilPendientesTest extends TestCase
{
    /** @return array<string, array{?string, array<string, string>}> */
    public static function emails(): array
    {
        return [
            'sin email' => [null, ['email' => 'Email']],
            'email vacío' => ['', ['email' => 'Email']],
            'solo espacios' => ['   ', ['email' => 'Email']],
            'con email' => ['agente@ejemplo.com', []],
        ];
    }

    #[DataProvider('emails')]
    public function test_avisa_si_falta_el_email(?string $email, array $faltan): void
    {
        $p = new Policia;
        $p->setAttribute('email', $email);
        $p->setAttribute('fecha_antiguedad', '2010-01-01');

        $this->assertSame($faltan, $p->datosPerfilPendientes());
    }

    public function test_avisa_si_falta_la_antiguedad(): void
    {
        $p = new Policia;
        $p->setAttribute('email', 'agente@ejemplo.com');
        $this->assertSame(['fecha_antiguedad' => 'Antigüedad'], $p->datosPerfilPendientes());

        $p->setAttribute('email', null);
        $this->assertSame(['email' => 'Email', 'fecha_antiguedad' => 'Antigüedad'], $p->datosPerfilPendientes());
    }
}
