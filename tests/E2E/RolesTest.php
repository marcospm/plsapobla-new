<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\MaterialService;
use App\Services\SugerenciaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Lo que puede y no puede hacer cada perfil. Ver E2ETestCase para cómo lanzarlas.
 *
 * Perfiles (id · usuario):
 *  1 admin · administrador
 *  2 · 101 supervisor (solo ese rol)
 *  3 · 102 agente que depende del jefe de equipo 8
 *  4 · 103 agente que depende del supervisor
 *  5 · 104 responsable de vestuario (rol)
 *  6 · 105 responsable de armamento (rol)
 *  7 · 106 agente sin nada especial
 *  8 · 107 jefe de equipo: sin rol, pero 3 depende de él
 *  9 · 108 autorizado a crear turnos extra (Configuraciones)
 * 10 · 109 autorizado a asignar turnos extra (Configuraciones)
 * 11 · 110 autorizado a asignar turnos específicos a cualquiera (Configuraciones)
 * 12 · 111 gestor de órdenes de servicio (Configuraciones)
 * 13 · 112 destinatario del buzón de sugerencias (Configuraciones)
 */
class RolesTest extends E2ETestCase
{
    private const ADMIN = 1;

    private const SUPERVISOR = 2;

    private const AGENTE_DE_JEFE = 3;

    private const AGENTE_DE_SUPERVISOR = 4;

    private const VESTUARIO = 5;

    private const ARMAMENTO = 6;

    private const RASO = 7;

    private const JEFE_EQUIPO = 8;

    private const CREADOR_EXTRAS = 9;

    private const ASIGNADOR_EXTRAS = 10;

    private const ASIGNADOR_ESPECIFICOS = 11;

    private const GESTOR_ORDENES = 12;

    private const BUZON = 13;

    /** Páginas solo del administrador. */
    private const PAGINAS_ADMIN = ['/cuadrantes', '/cuadrantes/ajuste', '/policias', '/policias/3', '/auditoria', '/configuraciones', '/configuracion-web'];

    protected function preparar(): void
    {
        $base = (array) DB::table('policias')->find(7);
        foreach ([8 => 1, 9 => 2, 10 => 1, 11 => 2, 12 => 1, 13 => 2] as $id => $grupo) {
            $u = (string) (99 + $id);
            DB::table('policias')->insert(['id' => $id, 'username' => $u, 'numero_interno' => $u, 'nombre' => "Agente {$u}", 'grupo' => $grupo, 'depende_de_id' => 2] + $base);
        }
        DB::table('policias')->where('id', 3)->update(['depende_de_id' => 8]);
        DB::table('policias')->whereIn('id', [4, 5, 6, 7])->update(['depende_de_id' => 2]);
        $this->ponerRoles(self::VESTUARIO, ['ROLE_RESPONSABLE_VESTUARIO']);
        $this->ponerRoles(self::ARMAMENTO, ['ROLE_RESPONSABLE_ARMAMENTO']);
        $this->guardarReglas([
            'turnosExtra' => ['creadoresIds' => [self::CREADOR_EXTRAS], 'asignadoresIds' => [self::ASIGNADOR_EXTRAS]],
            'turnoEspecifico' => ['asignadoresIds' => [self::ASIGNADOR_ESPECIFICOS]],
            'ordenesServicio' => ['gestoresIds' => [self::GESTOR_ORDENES]],
            'sugerencias' => ['destinatariosIds' => [self::BUZON]],
            'armamento' => ['articulos' => [['value' => 'funda', 'label' => 'Funda de pistola']]],
        ]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 0]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 3]);
    }

    public function test_01_solo_el_administrador_entra_en_su_zona(): void
    {
        foreach (self::PAGINAS_ADMIN as $url) {
            $this->puedeVer(self::ADMIN, $url);
            foreach ([self::SUPERVISOR, self::RASO, self::VESTUARIO, self::JEFE_EQUIPO, self::CREADOR_EXTRAS, self::ASIGNADOR_EXTRAS] as $otro) {
                $this->noPuedeVer($otro, $url);
            }
        }
        $this->rechazado(self::SUPERVISOR, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(30), 'hasta' => $this->dia(60), 'fase' => 0]);
        $this->rechazado(self::SUPERVISOR, '/policias', ['nombre' => 'Intruso', 'username' => '999', 'numero_interno' => '999', 'categoria' => 'Policía', 'roles' => ['ROLE_ADMIN']]);
        $this->assertFalse(Policia::where('username', '999')->exists());
        $this->rechazado(self::RASO, '/policias/4/impersonar');
        $this->rechazado(self::SUPERVISOR, '/configuraciones', ['n' => []]);
    }

    public function test_02_administrador_actua_como_otro_y_vuelve(): void
    {
        $this->como(self::ADMIN)->post('/policias/'.self::RASO.'/impersonar')->assertRedirect();
        $this->assertAuthenticatedAs(Policia::find(self::RASO));
        $r = $this->get('/policias');
        $this->assertTrue($r->isRedirect() || $r->getStatusCode() === 403, 'Actuando como un agente no debía abrirse la gestión de policías');
        $this->post('/impersonacion/salir')->assertRedirect();
        $this->assertAuthenticatedAs(Policia::find(self::ADMIN));
        $this->get('/policias')->assertOk();
    }

    public function test_03_quien_aprueba_un_ap(): void
    {
        // Ni un compañero, ni su jefe de equipo («depende de»), ni el supervisor: solo quien gestiona el cuadrante.
        [$f, $t] = $this->diaTrabajo(self::AGENTE_DE_JEFE, $this->dia(8));
        $this->ok(self::AGENTE_DE_JEFE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Asunto personal']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->rechazado(self::AGENTE_DE_JEFE, "/ap/{$ap->id}/aprobar");
        foreach ([self::RASO, self::VESTUARIO, self::CREADOR_EXTRAS, self::ASIGNADOR_EXTRAS, self::JEFE_EQUIPO, self::SUPERVISOR] as $ajeno) {
            $this->rechazado($ajeno, "/ap/{$ap->id}/aprobar");
            // Su responsable («depende de») lo ve, solo para leer; los demás, ni eso.
            $ajeno === self::JEFE_EQUIPO ? $this->puedeVer($ajeno, "/ap/{$ap->id}")->assertSee('Es de un agente a tu cargo') : $this->noPuedeVer($ajeno, "/ap/{$ap->id}");
        }
        $this->assertSame('pendiente_aprobacion', DB::table('app_solicitudes_ap')->where('id', $ap->id)->value('estado'));
        $this->puedeVer(self::ADMIN, "/ap/{$ap->id}");
        $this->ok(self::ADMIN, "/ap/{$ap->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_ap')->where('id', $ap->id)->value('estado'));

        // Tampoco el supervisor el de quien depende de él. Un responsable del cuadrante, sí.
        [$f2, $t2] = $this->diaTrabajo(self::AGENTE_DE_SUPERVISOR, $this->dia(8));
        $this->ok(self::AGENTE_DE_SUPERVISOR, '/ap', ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Médico']);
        $ap2 = $this->ultimo('app_solicitudes_ap');
        $this->rechazado(self::JEFE_EQUIPO, "/ap/{$ap2->id}/aprobar");
        $this->rechazado(self::SUPERVISOR, "/ap/{$ap2->id}/aprobar");
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RASO]]]);
        $this->ok(self::RASO, "/ap/{$ap2->id}/aprobar");
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [0]]]);
        $this->assertSame('aprobada', DB::table('app_solicitudes_ap')->where('id', $ap2->id)->value('estado'));
    }

    public function test_04_responsables_de_vestuario_y_armamento(): void
    {
        $prenda = array_key_first(app(MaterialService::class)->catalogo('vestuario'));
        $arma = array_key_first(app(MaterialService::class)->catalogo('armamento'));
        $this->assertNotNull($prenda);
        $this->assertNotNull($arma);

        $this->ok(self::RASO, '/vestuario', ['fecha' => $this->dia(20), 'lineas' => [['articulo' => $prenda, 'cantidad' => 1, 'talla' => 'L', 'detalle' => 'Polo']], 'firma' => 1]);
        $v = $this->ultimo('app_solicitudes_vestuario');
        foreach ([self::ARMAMENTO, self::SUPERVISOR, self::AGENTE_DE_SUPERVISOR, self::RASO] as $otro) {
            $this->rechazado($otro, "/vestuario/{$v->id}/aprobar");
        }
        $this->assertSame('pendiente_aprobacion', DB::table('app_solicitudes_vestuario')->where('id', $v->id)->value('estado'));
        $this->noPuedeVer(self::AGENTE_DE_SUPERVISOR, "/vestuario/{$v->id}");
        $this->puedeVer(self::VESTUARIO, "/vestuario/{$v->id}");
        $this->ok(self::VESTUARIO, "/vestuario/{$v->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_vestuario')->where('id', $v->id)->value('estado'));

        $this->ok(self::RASO, '/armamento', ['fecha' => $this->dia(20), 'lineas' => [['articulo' => $arma, 'cantidad' => 1, 'detalle' => 'Funda']], 'firma' => 1]);
        $a = $this->ultimo('app_solicitudes_armamento');
        foreach ([self::VESTUARIO, self::SUPERVISOR, self::RASO] as $otro) {
            $this->rechazado($otro, "/armamento/{$a->id}/aprobar");
        }
        $this->ok(self::ARMAMENTO, "/armamento/{$a->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_armamento')->where('id', $a->id)->value('estado'));
    }

    public function test_04c_la_peticion_del_propio_responsable_queda_aprobada(): void
    {
        $prenda = array_key_first(app(MaterialService::class)->catalogo('vestuario'));
        $datos = ['fecha' => $this->dia(22), 'lineas' => [['articulo' => $prenda, 'cantidad' => 1, 'talla' => 'M', 'detalle' => 'Polo']]];
        $this->assertStringContainsString('firmar', $this->rechazado(self::VESTUARIO, '/vestuario', $datos));
        $this->ok(self::VESTUARIO, '/vestuario', $datos + ['firma' => 1]);
        $s = $this->ultimo('app_solicitudes_vestuario');
        $this->assertSame([self::VESTUARIO, 'aprobada', self::VESTUARIO, true], [(int) $s->solicitante_id, $s->estado, (int) $s->aprobada_por_id, (bool) $s->firmado_agente]);
        $this->puedeVer(self::VESTUARIO, "/vestuario/{$s->id}")->assertSee('aprobada por Nº')->assertDontSee('Confirmar rechazo');

        // Ser responsable de un material no vale para el otro.
        $this->ok(self::ARMAMENTO, '/vestuario', $datos + ['firma' => 1]);
        $this->assertSame('pendiente_aprobacion', $this->ultimo('app_solicitudes_vestuario')->estado);
    }

    public function test_04b_cada_responsable_cambia_su_lista_de_articulos(): void
    {
        $lista = fn (string $tipo) => array_column(json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true)['meta']['rules'][$tipo]['articulos'] ?? [], 'label', 'value');
        $filas = ['art' => ['armamento' => [['value' => 'funda', 'label' => 'Funda de arma', 'activo' => 1], ['value' => '', 'label' => 'Spray', 'activo' => 1], ['value' => '', 'label' => 'Retirado']]]];
        $antes = $lista('armamento');
        foreach ([self::VESTUARIO, self::SUPERVISOR, self::RASO] as $otro) {
            $this->noPuedeVer($otro, '/armamento/articulos');
            $this->puedeVer($otro, '/armamento')->assertDontSee('/armamento/articulos', false);
            $this->rechazado($otro, '/armamento/articulos', $filas);
        }
        $this->assertSame($antes, $lista('armamento'));

        $this->puedeVer(self::ARMAMENTO, '/armamento')->assertSee('/armamento/articulos', false);
        $this->puedeVer(self::ARMAMENTO, '/armamento/articulos')->assertSee('Funda de pistola')->assertSee('Guardar la lista');
        $vestuario = $lista('vestuario');
        // Lo que mande de otro material no cuenta.
        $this->ok(self::ARMAMENTO, '/armamento/articulos', ['art' => $filas['art'] + ['vestuario' => [['value' => '', 'label' => 'Colado']]]]);
        $this->assertSame(['funda' => 'Funda de arma', 'spray' => 'Spray', 'retirado' => 'Retirado'], $lista('armamento'));
        $this->assertSame($vestuario, $lista('vestuario'));
        $this->rechazado(self::ARMAMENTO, '/vestuario/articulos', $filas);
        $this->assertStringContainsString('sin nombre', $this->rechazado(self::ARMAMENTO, '/armamento/articulos', ['art' => ['armamento' => [['value' => 'funda', 'label' => '']]]]));

        // Solo sale en el formulario lo que está visible, y el administrador también puede cambiarla.
        $this->app->forgetScopedInstances();
        $this->assertSame(['funda', 'spray', '_otro'], array_keys(app(MaterialService::class)->catalogo('armamento')));
        $this->ok(1, '/armamento/articulos', ['art' => ['armamento' => [['value' => 'funda', 'label' => 'Funda de pistola', 'activo' => 1]]]]);
    }

    public function test_05_crear_turnos_extra(): void
    {
        $f = $this->diaLibreHolgado(self::AGENTE_DE_SUPERVISOR, $this->dia(30));
        $datos = ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Mercado'];
        $antes = DB::table('app_vacantes')->count();
        foreach ([self::RASO, self::ASIGNADOR_EXTRAS, self::VESTUARIO, self::ASIGNADOR_ESPECIFICOS, self::JEFE_EQUIPO, self::SUPERVISOR] as $sinPermiso) {
            $this->rechazado($sinPermiso, '/turnos-extra', $datos);
        }
        $this->assertSame($antes, DB::table('app_vacantes')->count(), 'Alguien sin permiso ha creado un turno extra');

        // Pueden crear: el autorizado en Configuraciones y el admin. Tener agentes a su cargo no basta.
        foreach ([self::CREADOR_EXTRAS, self::ADMIN] as $i => $quien) {
            $this->ok($quien, '/turnos-extra', ['motivo' => "Mercado ({$quien})", 'fecha' => $i === 0 ? $f : $this->dia(100 + 7 * $i)] + $datos);
        }
        $this->assertSame($antes + 2, DB::table('app_vacantes')->count());

        // Turnos en otro municipio: solo admin y responsables del cuadrante (el supervisor ya no).
        $fm = $this->diaLibreHolgado(self::RASO, $this->dia(40));
        $mun = ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $fm, 'fecha_fin' => $fm, 'hora_inicio' => '09:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Feria', 'inscripcion_hasta' => $this->plazo()];
        foreach ([self::CREADOR_EXTRAS, self::JEFE_EQUIPO, self::RASO, self::SUPERVISOR] as $sinPermiso) {
            $this->rechazado($sinPermiso, '/turnos-extra', $mun);
        }
        $this->ok(self::ADMIN, '/turnos-extra', $mun);
    }

    public function test_06_asignar_y_eliminar_turnos_extra(): void
    {
        $v = DB::table('app_vacantes')->where('motivo', 'Mercado ('.self::CREADOR_EXTRAS.')')->first();
        $this->assertNotNull($v);
        $ref = "local-{$v->id}";
        $this->ok(self::AGENTE_DE_SUPERVISOR, "/turnos-extra/{$ref}/apuntarse");
        $this->terminarPlazo($ref);

        // Ni quien lo creó, ni el jefe de equipo, ni un agente pueden asignar.
        foreach ([self::CREADOR_EXTRAS, self::JEFE_EQUIPO, self::RASO, self::AGENTE_DE_SUPERVISOR] as $sinPermiso) {
            $this->rechazado($sinPermiso, "/turnos-extra/{$ref}/asignar", ['policia_id' => self::AGENTE_DE_SUPERVISOR]);
        }
        $this->assertNull(DB::table('app_vacantes')->where('id', $v->id)->value('policia_asignado_id'));

        $this->ok(self::ASIGNADOR_EXTRAS, "/turnos-extra/{$ref}/asignar", ['policia_id' => self::AGENTE_DE_SUPERVISOR]);
        $this->assertSame(self::AGENTE_DE_SUPERVISOR, (int) DB::table('app_vacantes')->where('id', $v->id)->value('policia_asignado_id'));
        $this->ok(self::ASIGNADOR_EXTRAS, "/turnos-extra/{$ref}/desasignar", ['vacante_id' => $v->id]);
        $this->assertNull(DB::table('app_vacantes')->where('id', $v->id)->value('policia_asignado_id'));

        // En otro municipio, igual.
        $m = $this->ultimo('turnos_municipales');
        $this->ok(self::RASO, "/turnos-extra/mun-{$m->id}/apuntarse");
        $insc = DB::table('turnos_municipales_inscripciones')->where('turno_municipal_id', $m->id)->where('policia_id', self::RASO)->value('id');
        $this->terminarPlazo("mun-{$m->id}");
        $this->rechazado(self::CREADOR_EXTRAS, "/turnos-extra/mun-{$m->id}/asignar", ['policia_id' => self::RASO]);
        // Va en el mismo reparto que los de Sa Pobla, y a?n toca uno de esos: fuera de orden, con su motivo.
        $this->ok(self::ASIGNADOR_EXTRAS, "/turnos-extra/mun-{$m->id}/asignar", ['policia_id' => self::RASO, 'motivo' => 'Conoce la feria']);
        $this->assertSame('asignado', DB::table('turnos_municipales_inscripciones')->where('id', $insc)->value('estado'));

        // Eliminar: solo admin y responsables del cuadrante.
        foreach ([self::ASIGNADOR_EXTRAS, self::CREADOR_EXTRAS, self::JEFE_EQUIPO, self::SUPERVISOR] as $sinPermiso) {
            $this->rechazado($sinPermiso, "/turnos-extra/{$ref}/eliminar");
        }
        $this->assertTrue(DB::table('app_vacantes')->where('id', $v->id)->exists());
        $this->ok(self::ADMIN, "/turnos-extra/{$ref}/eliminar");
        $this->assertFalse(DB::table('app_vacantes')->where('id', $v->id)->exists());
    }

    public function test_07_turnos_especificos_y_prolongaciones_a_terceros(): void
    {
        $this->ok(self::ADMIN, '/especialidades', ['codigo' => 'MOTO', 'nombre' => 'Motorista']);
        $esp = $this->ultimo('app_especialidades')->id;
        foreach ([self::AGENTE_DE_JEFE, self::AGENTE_DE_SUPERVISOR, self::RASO] as $pid) {
            $this->ok(self::ADMIN, "/especialidades/{$esp}/asignar", ['policia_id' => $pid]);
        }
        $datos = fn (int $pid, int $saltar = 0) => ['policia_id' => $pid, 'fecha' => $this->diaTrabajo($pid, $this->dia(-20), $saltar)[0], 'especialidad_id' => $esp,
            ...$this->horasLibres($pid, $this->diaTrabajo($pid, $this->dia(-20), $saltar)[0], 120, 60), 'motivo' => 'Escolta', 'cuenta_para_prioridad' => 1];

        $this->rechazado(self::RASO, '/turnos-especificos/asignar', $datos(self::AGENTE_DE_SUPERVISOR));
        $this->noPuedeVer(self::RASO, '/turnos-especificos/asignar');
        // Ni el jefe de equipo ni el supervisor, tampoco a quien depende de ellos.
        $this->rechazado(self::JEFE_EQUIPO, '/turnos-especificos/asignar', $datos(self::AGENTE_DE_JEFE));
        $this->rechazado(self::SUPERVISOR, '/turnos-especificos/asignar', $datos(self::AGENTE_DE_SUPERVISOR));
        // El autorizado en Configuraciones y el admin, a cualquiera.
        $this->ok(self::ADMIN, '/turnos-especificos/asignar', $datos(self::AGENTE_DE_JEFE));
        $this->ok(self::ASIGNADOR_ESPECIFICOS, '/turnos-especificos/asignar', $datos(self::AGENTE_DE_SUPERVISOR));
        $this->ok(self::ASIGNADOR_ESPECIFICOS, '/turnos-especificos/asignar', $datos(self::RASO));

        $pro = fn (int $pid, int $saltar = 0) => ['policia_id' => $pid, 'fecha' => $this->diaTrabajo($pid, $this->dia(-20), $saltar)[0],
            'turno' => $this->diaTrabajo($pid, $this->dia(-20), $saltar)[1], ...$this->trasTurno($this->diaTrabajo($pid, $this->dia(-20), $saltar)[1], 60), 'motivo' => 'Diligencias', 'cuenta_para_prioridad' => 1];
        foreach ([self::RASO, self::ASIGNADOR_ESPECIFICOS, self::ASIGNADOR_EXTRAS] as $sinPermiso) {
            $this->rechazado($sinPermiso, '/prolongacion/asignar', $pro(self::AGENTE_DE_SUPERVISOR));
        }
        $this->rechazado(self::JEFE_EQUIPO, '/prolongacion/asignar', $pro(self::AGENTE_DE_JEFE));
        $this->rechazado(self::SUPERVISOR, '/prolongacion/asignar', $pro(self::RASO));
        foreach ([self::AGENTE_DE_JEFE, self::RASO] as $pid) {
            $this->ok(self::ADMIN, '/prolongacion/asignar', $pro($pid));
        }
    }

    public function test_08_ordenes_de_servicio(): void
    {
        $pdf = fn () => UploadedFile::fake()->createWithContent('orden.pdf', "%PDF-1.4\n%prueba\n");
        foreach ([self::RASO, self::JEFE_EQUIPO, self::CREADOR_EXTRAS] as $sinPermiso) {
            $this->rechazado($sinPermiso, '/ordenes-servicio', ['titulo' => 'No debería', 'fecha' => $this->dia(5), 'pdf' => $pdf()]);
        }
        $this->assertSame(0, DB::table('ordenes_servicio')->count());
        $this->ok(self::GESTOR_ORDENES, '/ordenes-servicio', ['titulo' => 'Orden del gestor', 'fecha' => $this->dia(5), 'pdf' => $pdf()]);
        $this->rechazado(self::SUPERVISOR, '/ordenes-servicio', ['titulo' => 'Orden del supervisor', 'fecha' => $this->dia(6), 'pdf' => $pdf()]);
        $this->ok(self::ADMIN, '/ordenes-servicio', ['titulo' => 'Orden del admin', 'fecha' => $this->dia(6), 'pdf' => $pdf()]);
        $o = $this->ultimo('ordenes_servicio');
        $this->puedeVer(self::RASO, '/ordenes-servicio');
        $this->como(self::RASO)->get("/ordenes-servicio/{$o->id}/pdf")->assertOk();
        $this->rechazado(self::RASO, "/ordenes-servicio/{$o->id}/eliminar");
        $this->ok(self::GESTOR_ORDENES, "/ordenes-servicio/{$o->id}/eliminar");
    }

    public function test_09_buzon_de_sugerencias(): void
    {
        $this->ok(self::RASO, '/sugerencias', ['mensaje' => 'Faltan linternas en el coche 2', 'firma' => 'anonima']);
        $s = $this->ultimo('app_sugerencias');
        $this->puedeVer(self::BUZON, '/sugerencias');
        $this->puedeVer(self::BUZON, "/sugerencias/{$s->id}")->assertSee('linternas');
        $this->puedeVer(self::RASO, "/sugerencias/{$s->id}");
        foreach ([self::ADMIN, self::SUPERVISOR, self::AGENTE_DE_SUPERVISOR, self::JEFE_EQUIPO] as $ajeno) {
            $this->noPuedeVer($ajeno, "/sugerencias/{$s->id}");
        }
        // Anónima: quien la recibe no ve el nombre del autor.
        $this->puedeVer(self::BUZON, "/sugerencias/{$s->id}")->assertDontSee('Agente 106');
    }

    /** Solo el subinspector las recibe: al administrador ni le llega aviso ni le sale el buzón. */
    public function test_09b_las_sugerencias_solo_le_llegan_al_subinspector(): void
    {
        DB::table('app_sugerencias')->delete();
        DB::table('app_notificaciones')->delete();
        DB::table('policias')->where('id', self::BUZON)->update(['categoria' => 'Subinspector']);
        $this->puedeVer(self::RASO, '/sugerencias?vista=nueva')->assertSee('Le llega <strong>al subinspector</strong>', false);
        $this->ok(self::RASO, '/sugerencias', ['mensaje' => 'Faltan linternas en el coche 2', 'firma' => 'nombre']);
        $s = $this->ultimo('app_sugerencias');
        $this->assertSame([self::BUZON], DB::table('app_notificaciones')->pluck('user_id')->map(fn ($i) => (int) $i)->all());

        $this->puedeVer(self::ADMIN, '/sugerencias?vista=recibidas')->assertSee('Mis sugerencias')->assertDontSee('Recibidas')->assertDontSee('linternas');
        $this->puedeVer(self::BUZON, '/sugerencias')->assertSee('Recibidas (1)')->assertSee("/sugerencias/{$s->id}", false);

        // Sin nadie elegido en Configuraciones, le llegan al subinspector.
        $this->guardarReglas(['sugerencias' => ['destinatariosIds' => []]]);
        $this->assertSame([self::BUZON], app(SugerenciaService::class)->destinatarios()->pluck('id')->map(fn ($i) => (int) $i)->all());
        $this->guardarReglas(['sugerencias' => ['destinatariosIds' => [self::BUZON]]]);
        DB::table('policias')->where('id', self::BUZON)->update(['categoria' => 'Policía']);
    }

    public function test_10_agente_sin_permisos_especiales(): void
    {
        [$f, $t] = $this->diaCompensable(self::AGENTE_DE_SUPERVISOR, $this->dia(9));
        $this->ok(self::AGENTE_DE_SUPERVISOR, '/compensacion', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Horas']);
        $c = $this->ultimo('app_solicitudes_compensacion');
        $this->rechazado(self::RASO, "/compensacion/{$c->id}/aprobar");
        $this->rechazado(self::RASO, "/compensacion/{$c->id}/cancelar", ['motivo' => 'x']);
        $this->assertSame('pendiente_aprobacion', DB::table('app_solicitudes_compensacion')->where('id', $c->id)->value('estado'));
        $this->rechazado(self::RASO, '/cuadrantes/ajuste', ['policia_id' => self::RASO, 'fecha' => $this->dia(10), 'modo' => 'libre', 'motivo' => 'x']);
        $this->rechazado(self::RASO, '/especialidades', ['codigo' => 'X', 'nombre' => 'X']);
        $this->rechazado(self::RASO, '/turnos-extra/cobertura', ['tipo' => 'ap', 'fecha' => $f, 'turno' => $t, 'policia_id' => self::AGENTE_DE_SUPERVISOR]);
        // Lo suyo sí lo puede usar.
        foreach (['/inicio', '/cuadrante', '/ap', '/vacaciones', '/turnos-extra', '/sugerencias', '/perfil'] as $url) {
            $this->puedeVer(self::RASO, $url);
        }
    }

    public function test_11_ningun_error_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
