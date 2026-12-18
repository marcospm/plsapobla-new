<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/** Guías de uso para los agentes: páginas paso a paso (en catalán) con capturas en public/images/guias. */
class GuiaController extends Controller
{
    /**
     * Guías en el orden en que se enseñan (la clave es la vista guias.{clave}).
     *
     * @var array<string, array{titulo: string, descripcion: string}>
     */
    public const GUIAS = [
        'pasos-basicos' => ['titulo' => 'Pasos básicos',
            'descripcion' => 'Entrar en la app, poner el email y la antigüedad, tenerla como icono en el móvil y configurar Telegram (opcional).'],
        'cambio-de-turno' => ['titulo' => 'Cómo pedir un cambio de turno',
            'descripcion' => 'Pedir el cambio a un compañero, cómo lo acepta, cómo lo aprueba el responsable y en qué estado está.'],
        'ap' => ['titulo' => 'Cómo pedir un AP',
            'descripcion' => 'Pedir un día de asuntos propios y seguir su aprobación.'],
        'turnos-extra' => ['titulo' => 'Cómo apuntarse a un turno extra',
            'descripcion' => 'Apuntarse a un turno suelto, ordenar por preferencia los de un mes (por ejemplo, enero), cómo se reparten y por qué conviene apuntarse a varios.'],
        'sugerencias' => ['titulo' => 'Cómo usar el buzón de sugerencias',
            'descripcion' => 'Enviar una sugerencia de servicio con tu nombre o anónima, ver si la han leído y editarla o retirarla.'],
    ];

    public function index(): View
    {
        return view('guias.index', ['guias' => self::GUIAS]);
    }

    public function show(string $guia): View
    {
        abort_unless(isset(self::GUIAS[$guia]), 404);

        return view('guias.'.$guia, ['guia' => self::GUIAS[$guia]]);
    }
}
