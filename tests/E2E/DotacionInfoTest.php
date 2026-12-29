<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Panel «Dotación» de Inicio: quién falta y los turnos extra publicados no salen en línea, sino detrás de un botón «i»
 * en el día, que abre una ventana con las plazas, los apuntados, el plazo y el estado.
 */
class DotacionInfoTest extends E2ETestCase
{
    private const AGENTE = 3;

    private const RESPONSABLE = 2;

    private static string $conPlaza = '';

    private static ?int $apuntado = null;

    protected function preparar(): void
    {
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE]]]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 3]);
        // Un día de los que enseña el panel (desde pasado mañana, por el plazo) en que el apuntado descansa antes y después.
        self::$apuntado = collect([4, 5, 6, 7])->first(fn ($pid) => $this->diaLibreHolgado($pid, $this->dia(2)) <= $this->dia(7));
        self::$conPlaza = $this->diaLibreHolgado(self::$apuntado, $this->dia(2));
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'modalidad' => 'turno12', 'fecha' => self::$conPlaza, 'turno' => 'dia', 'plazas' => 2, 'motivo' => 'Feria', 'inscripcion_hasta' => $this->plazo()]);
        $this->ok(self::$apuntado, '/turnos-extra/apuntarme', ['turnos' => [(int) $this->ultimo('app_vacantes')->id]]);
    }

    public function test_quien_gestiona_ve_la_i_y_la_ventana_con_apuntados_y_plazo_solo_en_el_dia_con_plaza(): void
    {
        $this->assertLessThanOrEqual($this->dia(7), self::$conPlaza, 'El día con plaza debe salir en el panel (8 días)');
        $this->assertNotNull(self::$apuntado, 'Ningún agente descansa alrededor de un día del panel');
        $p = Policia::findOrFail(self::$apuntado);
        $plazo = DB::table('app_vacantes')->where('fecha', self::$conPlaza)->value('inscripcion_hasta');
        $plazoTexto = (new \DateTimeImmutable($plazo))->setTimezone(Fechas::tz())->format('d/m/Y H:i');
        $sinNada = collect(range(0, 7))->map(fn ($n) => $this->dia($n))->first(fn ($f) => $f !== self::$conPlaza);

        foreach ([1, self::RESPONSABLE] as $quien) {
            $html = $this->puedeVer($quien, '/inicio')->getContent();
            $this->assertStringContainsString('data-ventana="dotacion-info-'.self::$conPlaza.'"', $html, "Usuario {$quien}: el día con plaza lleva la «i»");
            $this->assertStringNotContainsString('data-ventana="dotacion-info-'.$sinNada.'"', $html, "Usuario {$quien}: un día sin nada no lleva «i»");
            $this->assertStringNotContainsString('plaza(s) publicada(s)', $html, 'Ya no sale en línea');

            $ventana = $this->ventana($html, self::$conPlaza);
            $this->assertStringContainsString('Turnos extra publicados', $ventana);
            $this->assertStringContainsString('Día (06:00–18:00)', $ventana);
            $this->assertStringContainsString('2 de 2 por asignar', $ventana);
            $this->assertStringContainsString('Nº '.$p->numero_interno.($p->nombre ? ' · '.e($p->nombre) : ''), $ventana, 'Salen los apuntados');
            $this->assertStringContainsString($plazoTexto, $ventana, 'Sale cuándo termina el plazo');
            $this->assertStringContainsString('Plazo para apuntarse abierto', $ventana);
            $this->assertStringContainsString('Feria', $ventana);
            $this->assertStringContainsString('>Ver y editar</a>', $ventana);
            $this->assertStringContainsString('>Cerrar</button>', $ventana);
            $this->assertStringContainsString('#card-por-cubrir', $ventana);
            $this->assertStringNotContainsString('id="dotacion-info-'.$sinNada.'"', $html);
        }

        $agente = $this->puedeVer(self::AGENTE, '/inicio')->getContent();
        $this->assertStringNotContainsString('dotacion-info', $agente, 'Un agente normal no ve la «i» ni la ventana');
    }

    /** HTML de la ventana del día $fecha. */
    private function ventana(string $html, string $fecha): string
    {
        $this->assertMatchesRegularExpression('#<div class="app-modal-root dotacion-info-modal" id="dotacion-info-'.$fecha.'"[^>]*hidden>#', $html, 'La ventana empieza escondida');

        return Str::between($html, 'id="dotacion-info-'.$fecha.'"', '</div>
    </div>');
    }
}
