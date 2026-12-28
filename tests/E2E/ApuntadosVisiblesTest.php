<?php

namespace Tests\E2E;

/** Al apuntarse a un turno extra, cada agente ve en la tarjeta quién se ha apuntado ya (Sa Pobla y otros municipios). */
class ApuntadosVisiblesTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(90), 'fase' => 0]);
    }

    /** Texto de «Apuntados» de cada tarjeta que ve el agente. */
    private function apuntados(int $pid): array
    {
        preg_match_all('#<span class="te-tarjeta-apuntados">(.*?)</span>#s', (string) $this->puedeVer($pid, '/turnos-extra')->getContent(), $m);

        return array_map(fn ($t) => trim(html_entity_decode(strip_tags($t))), $m[1]);
    }

    public function test_01_en_un_turno_de_sa_pobla(): void
    {
        $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $this->diaLibreHolgado(3, $this->dia(20)), 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $id = $this->ultimo('app_vacantes')->id;
        $this->assertSame(['Todavía no se ha apuntado nadie.'], $this->apuntados(3));

        $this->ok(4, '/turnos-extra/apuntarme', ['turnos' => [$id]]);
        $this->assertSame(['Apuntados (1): Nº 103'], $this->apuntados(3));
        $this->ok(3, '/turnos-extra/apuntarme', ['turnos' => [$id]]);
        $this->assertSame(['Apuntados (2): tú, Nº 103'], $this->apuntados(3));
        $this->assertSame(['Apuntados (2): tú, Nº 102'], $this->apuntados(4));

        // Quien se quita deja de salir.
        $this->ok(4, "/turnos-extra/local-{$id}/desapuntarse");
        $this->assertSame(['Apuntados (1): tú'], $this->apuntados(3));
        $this->ok(3, "/turnos-extra/local-{$id}/desapuntarse");
        $this->ok(1, "/turnos-extra/local-{$id}/eliminar");
    }

    public function test_02_en_un_turno_de_otro_municipio(): void
    {
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $this->diaLibreHolgado(3, $this->dia(30)), 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Fira', 'inscripcion_hasta' => $this->plazo()]);
        $id = $this->ultimo('turnos_municipales')->id;
        $this->assertSame(['Todavía no se ha apuntado nadie.'], $this->apuntados(3));
        $this->ok(4, "/turnos-extra/mun-{$id}/apuntarse");
        $this->assertSame(['Apuntados (1): Nº 103'], $this->apuntados(3));
    }

    public function test_03_en_otro_municipio_se_apunta_igual_que_en_sa_pobla(): void
    {
        $id = $this->ultimo('turnos_municipales')->id;
        $this->puedeVer(3, '/turnos-extra')->assertSee('<span class="te-tarjeta-municipio">En Muro</span>', false)->assertSee('id="te-turno-mun-'.$id.'"', false)
            ->assertSee('>Apuntarme</button>', false)->assertDontSee('Ver y apuntarme');

        // Se apunta desde la lista y vuelve a ese turno; si ya no se puede, se lo dice en la misma pantalla.
        $this->como(3)->post("/turnos-extra/mun-{$id}/apuntarse", ['volver' => 'mis'])->assertRedirect("/turnos-extra#te-turno-mun-{$id}")->assertSessionHas('status', 'Te has apuntado.');
        $this->assertSame(['Apuntados (2): tú, Nº 103'], $this->apuntados(3));
        $this->como(3)->post("/turnos-extra/mun-{$id}/apuntarse", ['volver' => 'mis'])->assertRedirect('/turnos-extra#mis-turnos')->assertSessionHasErrors('mis');

        // Y se quita desde el mismo sitio.
        $this->como(3)->post("/turnos-extra/mun-{$id}/desapuntarse", ['volver' => 'mis'])->assertRedirect('/turnos-extra#te-abiertos');
        $this->assertSame(['Apuntados (1): Nº 103'], $this->apuntados(3));
    }
}
