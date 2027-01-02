<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\InformeFdsService as S;
use App\Support\AppState;
use App\Support\ErrorNegocio;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InformeFdsController extends Controller
{
    public function __construct(private S $svc) {}

    private function plantel()
    {
        return Policia::where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where('activo', true)
            ->sinCuentaAdmin()->orderByRaw("lpad(coalesce(numero_interno,''), 10, '0')")->get(['id', 'numero_interno', 'nombre', 'username']);
    }

    public function index(Request $request)
    {
        $q = DB::table(S::TABLA)->orderByDesc('fecha_viernes')->orderByDesc('id');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('desde'))) {
            $q->where('fecha_viernes', '>=', $request->query('desde'));
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('hasta'))) {
            $q->where('fecha_viernes', '<=', $request->query('hasta'));
        }
        if ($t = trim((string) $request->query('texto'))) {
            $q->where(fn ($w) => $w->where('nombre', 'like', '%'.addcslashes($t, '%_\\').'%')->orWhereRaw('cast(fecha_viernes as char) like ?', ['%'.addcslashes($t, '%_\\').'%']));
        }

        $lista = $q->paginate(10)->withQueryString();

        return view('informes-fds.index', ['lista' => $lista, 'editables' => $lista->getCollection()->filter(fn ($i) => $this->svc->puedeEditar($i->fecha_viernes, $request->user()))->pluck('id')->all(), 'f' => $request->only('desde', 'hasta', 'texto'), 'nums' => Policia::pluck('numero_interno', 'id')]);
    }

    /** El administrador o un responsable del cuadrante elige si se recuerda el informe, qué día y a qué hora. */
    public function recordatorio(Request $request, AppState $state)
    {
        $u = $request->user();
        if (! $u->gestionaCuadrante()) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede cambiar el recordatorio.');
        }
        $elegido = Reglas::validarRecordatorioInforme((array) $request->input('recordatorio', []));
        $state->actualizar($u, function (array &$pl) use ($elegido) {
            $pl['meta']['rules']['informeFinDeSemana']['recordatorio'] = $elegido;
        });
        DB::table('app_auditoria')->insert(['accion' => 'configuraciones', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
            'resumen' => 'Recordatorio del informe de fin de semana actualizado', 'detalle' => json_encode($elegido), 'canal' => 'app']);

        return redirect()->to(route('informes-fds.index').'#recordatorio-informe')->with('status', 'Recordatorio guardado.')->with('recordatorio_guardado', true);
    }

    public function create()
    {
        $ref = S::refPorDefecto();

        return view('informes-fds.create', ['ref' => $ref, 'rango' => S::rango($ref), 'plantel' => $this->plantel()]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['fecha_ref' => ['required', 'date_format:Y-m-d'], 'idioma' => ['required', 'in:ca,es'], 'redactor_id' => ['nullable', 'integer'], 'nombre' => ['nullable', 'string', 'max:200']],
            [], ['fecha_ref' => 'fin de semana', 'redactor_id' => 'redactor']);
        $id = $this->svc->crear($request->user(), $d['fecha_ref'], $d['idioma'], $d['redactor_id'] ?? null, (string) ($d['nombre'] ?? ''));

        return redirect()->route('informes-fds.edit', $id)->with('status', S::conHojas()
            ? 'Informe creado, con los agentes de turno según el cuadrante y los textos de las hojas de servicio que había. Revísalo y complétalo.'
            : 'Informe creado, con los agentes de turno según el cuadrante. Escribe los servicios destacados.');
    }

    /** El informe ya hecho, solo para verlo y descargarlo. */
    public function leer(int $id)
    {
        $i = $this->svc->find($id) ?? abort(404);

        return view('informes-fds.leer', ['i' => $i, 'doc' => S::documento($i)]);
    }

    public function edit(Request $request, int $id)
    {
        $i = $this->svc->find($id) ?? abort(404);
        if (! $this->svc->puedeEditar($i->fecha_viernes, $request->user())) {
            return $this->leer($id);
        }

        return view('informes-fds.edit', ['i' => $i, 'doc' => S::documento($i), 'turnos' => S::turnosDe($i), 'rango' => S::rango(substr($i->fecha_viernes, 0, 10)),
            'plantel' => $this->plantel(), 'cuadrante' => $this->svc->agentesDeTurno(substr($i->fecha_viernes, 0, 10)), 'L' => S::I18N[$i->idioma === 'es' ? 'es' : 'ca'], 'puedeEliminar' => $this->svc->puedeEliminar($i, $request->user()),
            'puedeNotificar' => $this->svc->puedeNotificar($i, $request->user()), 'destinatarios' => $this->svc->destinatarios(),
            'notificadoPor' => $i->notificado_por_id ? Policia::find($i->notificado_por_id) : null,
            'nums' => Policia::pluck('numero_interno', 'id')]);
    }

    public function update(Request $request, int $id)
    {
        $this->svc->actualizar($request->user(), $id, $request->only('nombre', 'idioma', 'fecha_elaboracion', 'hora_elaboracion', 'redactor_id', 'turnos'), $request->input('version'));

        return redirect()->route('informes-fds.edit', $id)->with('status', 'Informe guardado.');
    }

    public function importar(Request $request, int $id)
    {
        $r = $this->svc->importar($request->user(), $id, ! $request->boolean('todos'));

        return redirect()->route('informes-fds.edit', $id)->with('status', $r['importados']
            ? "Textos copiados de {$r['importados']} hoja(s) de servicio."
            : 'No había textos nuevos que copiar de las hojas de servicio'.($request->boolean('todos') ? '.' : ' (solo se rellenan los turnos vacíos).'));
    }

    /** Descarga en Word (.doc HTML, como el original). */
    public function word(int $id)
    {
        $i = $this->svc->find($id) ?? abort(404);
        $doc = S::documento($i);

        return response()->view('informes-fds.word', ['doc' => $doc, 'logo' => 'data:image/png;base64,'.base64_encode((string) @file_get_contents(public_path('images/logo-policia-sa-pobla.png')))])
            ->header('Content-Type', 'application/msword; charset=utf-8')->header('Content-Disposition', 'attachment; filename="'.$doc['archivo'].'.doc"');
    }

    /** Avisa a los destinatarios del informe de fin de semana. */
    public function notificar(Request $request, int $id)
    {
        $n = $this->svc->notificar($request->user(), $id);

        return redirect()->route('informes-fds.edit', $id)->with('status', "Informe notificado a {$n} persona(s).");
    }

    public function destroy(Request $request, int $id)
    {
        $this->svc->eliminar($request->user(), $id);

        return redirect()->route('informes-fds.index')->with('status', 'Informe eliminado.');
    }
}
