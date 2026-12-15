<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\CuadranteAdminService;
use App\Services\PoliciaTutorService;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Cuadrantes: generar, borrar y ajustar días a mano (solo admin; middleware rol:admin). */
class CuadranteAdminController extends Controller
{
    public function __construct(private CuadranteAdminService $svc) {}

    public function index()
    {
        // De octubre en adelante lo normal es preparar el año que viene.
        $hoy = Fechas::hoy();
        $anio = (int) substr($hoy, 0, 4) + ((int) substr($hoy, 5, 2) >= 10 ? 1 : 0);

        return view('cuadrantes.admin', [
            'grupos' => $this->svc->grupos(), 'resumen' => $this->svc->resumen(), 'fases' => CuadranteAdminService::fases(),
            'desde' => "{$anio}-01-01", 'hasta' => "{$anio}-12-31", 'referencia' => CuadranteAdminService::REFERENCIA,
            'agentes' => Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()
                ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT)),
        ]);
    }

    public function generar(Request $request)
    {
        $d = $request->validate(['grupo' => ['nullable', 'integer'], 'desde' => ['required', 'date_format:Y-m-d'], 'hasta' => ['required', 'date_format:Y-m-d'], 'fase' => ['nullable', 'integer', 'min:0', 'max:5']]);
        $r = $this->svc->generar($request->user(), isset($d['grupo']) ? (int) $d['grupo'] : null, $d['desde'], $d['hasta'], isset($d['fase']) ? (int) $d['fase'] : null, $request->boolean('forzar'));
        $empieza = collect($r['inicio'])->map(fn ($f, $g) => "grupo {$g}: ".CuadranteAdminService::nombreFase($f))->implode(' · ');

        return redirect()->route('cuadrantes.admin')
            ->with('status', "Cuadrante generado: {$r['agentes']} agente(s), {$r['dias']} días. El ".Fechas::corta($d['desde'])." empieza {$empieza}.");
    }

    public function eliminar(Request $request)
    {
        $d = $request->validate(['alcance' => ['required', 'in:todo,grupo,agente'], 'grupo' => ['nullable', 'integer'], 'policia_id' => ['nullable', 'integer'], 'confirmacion' => ['required', 'in:BORRAR']],
            ['confirmacion.in' => 'Escribe BORRAR para confirmar.', 'confirmacion.required' => 'Escribe BORRAR para confirmar.']);
        $r = $this->svc->eliminar($request->user(), $d['alcance'], isset($d['grupo']) ? (int) $d['grupo'] : null, isset($d['policia_id']) ? (int) $d['policia_id'] : null);

        return redirect()->route('cuadrantes.admin')->with('status', "Cuadrante eliminado ({$r['agentes']} agente(s), {$r['dias']} días). Las solicitudes no se han modificado.");
    }

    public function ajuste(Request $request)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $pid = (int) $request->query('policia');
        $f = (string) $request->query('fecha', Fechas::hoy());
        $p = $pid ? Policia::find($pid) : null;
        $valida = $p && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f);

        return view('cuadrantes.ajuste', [
            'p' => $p, 'fecha' => $f, 'dias' => $valida ? $this->svc->diasDe($pid, $f) : collect(), 'aj' => $valida ? $this->svc->ajuste($pid, $f) : null,
            'cupos' => $valida ? collect(['ap', 'vacaciones', 'compensacion'])->mapWithKeys(fn ($m) => [$m => $this->svc->cupo($p, $f, $m)])->all() : [],
            'esTutor' => PoliciaTutorService::esTutor($p),
            'tutor' => $valida ? DB::table('app_policia_tutor')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->first() : null,
            'agentes' => Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()
                ->sortBy(fn ($x) => str_pad((string) $x->numero_interno, 10, '0', STR_PAD_LEFT)),
        ]);
    }

    public function aplicarAjuste(Request $request, PoliciaTutorService $tutor)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $d = $request->validate(['policia_id' => ['required', 'integer'], 'fecha' => ['required', 'date_format:Y-m-d'], 'modo' => ['required', 'string'], 'motivo' => ['nullable', 'string', 'max:300']]);
        $volver = redirect()->route('cuadrantes.ajuste', ['policia' => $d['policia_id'], 'fecha' => $d['fecha']]);

        // Policía tutor no sustituye el día: crea un periodo de un día (en el cuadrante se ve «PT»).
        if ($d['modo'] === 'tutor') {
            $h = $request->validate(['hora_inicio' => ['required', 'date_format:H:i'], 'hora_fin' => ['required', 'date_format:H:i']]);
            try {
                $r = $tutor->crear($request->user(), (int) $d['policia_id'], $d['fecha'], $d['fecha'], $h['hora_inicio'], $h['hora_fin'], $request->boolean('publicar_extras'));
            } catch (ErrorNegocio $e) {
                return $volver->withErrors(['ajuste' => $e->getMessage()])->withInput();
            }
            $msg = 'Día marcado como policía tutor.';
            if ($r['solapes']) {
                $msg .= " Tapa {$r['solapes']} turno(s) de trabajo".($r['extras'] ? "; se han publicado {$r['extras']} turno(s) extra para cubrirlos." : ' (no se han publicado turnos extra).');
            }

            return $volver->with('status', $msg);
        }

        try {
            $this->svc->aplicarAjuste($request->user(), (int) $d['policia_id'], $d['fecha'], $d['modo'], $d['motivo'] ?? null, $request->boolean('sin_cupo'));
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['ajuste' => $e->getMessage()])->withInput();
        }

        return $volver->with('status', 'Día cambiado y registrado en auditoría.');
    }

    public function quitarAjuste(Request $request)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $d = $request->validate(['policia_id' => ['required', 'integer'], 'fecha' => ['required', 'date_format:Y-m-d']]);
        $this->svc->quitarAjuste($request->user(), (int) $d['policia_id'], $d['fecha']);

        return redirect()->route('cuadrantes.ajuste', ['policia' => $d['policia_id'], 'fecha' => $d['fecha']])->with('status', 'Ajuste quitado: el día vuelve a como estaba.');
    }

    /** Quita el policía tutor solo de ese día (si el periodo es más largo, el resto se conserva). */
    public function quitarTutor(Request $request, int $periodo, PoliciaTutorService $tutor)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $d = $request->validate(['fecha' => ['required', 'date_format:Y-m-d']]);
        $pid = (int) (DB::table('app_policia_tutor')->where('id', $periodo)->value('policia_id') ?? abort(404));
        $tutor->quitarDia($request->user(), $periodo, $d['fecha']);

        return redirect()->route('cuadrantes.ajuste', ['policia' => $pid, 'fecha' => $d['fecha']])->with('status', 'Policía tutor quitado de ese día: vuelve a contar su turno.');
    }
}
