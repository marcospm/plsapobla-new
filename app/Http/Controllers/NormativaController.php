<?php

namespace App\Http\Controllers;

use App\Support\Normativa\OrdenanzaBonGovern;
use App\Support\Normativa\OrdenanzaCirculacio;
use App\Support\Normativa\OrdenanzaPublicitat;
use App\Support\Normativa\OrdenanzaVmp;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Normativa: buscador de las ordenanzas de sa Pobla. El agente escribe lo que busca y ve si la ordenanza lo recoge
 * y en qué artículo. La de VMP va junto con la normativa estatal y autonómica (con lo que puede contradecirla
 * remarcado); las demás son el texto vigente unificado con todas sus modificaciones.
 */
class NormativaController extends Controller
{
    /**
     * Normas disponibles: clave => clase (META, AVISOS, articulos, complemento, publicaciones, sinonimos, atajos).
     *
     * @var array<string, class-string>
     */
    public const NORMAS = [
        OrdenanzaCirculacio::CLAVE => OrdenanzaCirculacio::class,
        OrdenanzaBonGovern::CLAVE => OrdenanzaBonGovern::class,
        OrdenanzaVmp::CLAVE => OrdenanzaVmp::class,
        OrdenanzaPublicitat::CLAVE => OrdenanzaPublicitat::class,
    ];

    public function index(): View
    {
        $normas = collect(self::NORMAS)->map(fn (string $clase, string $clave) => ['clave' => $clave] + $clase::META + [
            'articulos' => count($clase::articulos()),
            'contradicciones' => collect($clase::articulos())->whereIn('estado', array_keys($clase::AVISOS))->count(),
            'complemento' => count($clase::complemento()) > 0,
            'avisoTexto' => count($clase::complemento()) > 0 ? 'posibles contradicciones' : mb_strtolower(implode(' / ', array_map(fn ($a) => $a[0].'s', $clase::AVISOS))),
        ])->values()->all();

        return view('normativa.index', ['normas' => $normas]);
    }

    public function show(string $norma): View
    {
        $clase = self::NORMAS[$norma] ?? abort(404);
        $complemento = $clase::complemento();

        $relacionadas = [];
        foreach ($complemento as $e) {
            foreach ($e['relacion'] as $id) {
                $relacionadas[$id][] = ['id' => $e['id'], 'titulo' => $e['titulo']];
            }
        }
        $articulos = array_map(fn (array $a) => $this->normalizar($a, $clase::AVISOS, $relacionadas[$a['id']] ?? []), $clase::articulos());

        return view('normativa.show', [
            'meta' => $clase::META,
            'articulos' => $articulos,
            'complemento' => $complemento,
            'etiquetas' => collect($articulos)->pluck('etiqueta', 'id')->all(),
            'publicaciones' => $clase::publicaciones(),
            'sinonimos' => $clase::sinonimos(),
            'atajos' => $clase::atajos(),
            'contradicciones' => collect($articulos)->whereNotNull('aviso')->count(),
            // Texto del filtro de avisos: con normativa estatal son contradicciones; si no, lo que marque la ordenanza (p. ej. derogados).
            'filtroAvisos' => count($complemento) > 0 ? 'Solo contradicciones' : implode(' / ', array_map(fn ($a) => $a[0].'s', $clase::AVISOS)),
            'modificados' => collect($articulos)->filter(fn ($a) => $a['cambios'])->count(),
        ]);
    }

    /**
     * Un artículo de cualquier ordenanza, con la misma forma para la vista.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, array{0: string, 1: string}>  $avisos
     * @param  list<array{id: string, titulo: string}>  $relacionadas
     * @return array{id: string, bloque: string, subbloque: string, titulo: string, etiqueta: string, texto: string, claves: list<string>, aviso: ?array{0: string, 1: string}, nota: ?string, referencia: string, cambios: list<string>, relacionadas: list<array{id: string, titulo: string}>}
     */
    private function normalizar(array $a, array $avisos, array $relacionadas): array
    {
        $aviso = $avisos[$a['estado'] ?? ''] ?? null;
        $nota = $a['contraste'] ?? null;

        return [
            'id' => $a['id'],
            'bloque' => $a['capitulo'] ?? $a['seccion'],
            'subbloque' => isset($a['capitulo']) ? $a['seccion'] : '',
            'titulo' => $a['titulo'],
            'etiqueta' => self::etiqueta($a['id'], $a['titulo']),
            'texto' => $a['texto'],
            'claves' => $a['claves'] ?? [],
            'aviso' => $aviso,
            'nota' => $nota === 'Sin observaciones.' ? null : $nota,
            'referencia' => $a['referencia'] ?? '',
            'cambios' => $a['cambios'] ?? [],
            'relacionadas' => $relacionadas,
        ];
    }

    /** «Art. 7.13», «Art. 117 bis», «Disposició addicional primera»… para enlazar un apartado en pocas palabras. */
    public static function etiqueta(string $id, string $titulo): string
    {
        return match (true) {
            $id === 'DA' => 'Disposición adicional',
            $id === '192-b' => 'Art. 192 (segon)',
            (bool) preg_match('/^\d+(\.\d+)?(-bis)?$/', $id) => 'Art. '.str_replace('-', ' ', $id),
            default => Str::before($titulo, ':'),
        };
    }
}
