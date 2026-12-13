<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\CuadranteAdminService;
use App\Services\TurnoExtraService;
use App\Support\AppState;
use App\Support\CuadranteMensual;
use App\Support\CuadranteRepository;
use Illuminate\Http\Request;

class CuadranteController extends Controller
{
    public function mensual(Request $request, CuadranteRepository $repo)
    {
        $hoy = now(config('cuadrante.timezone'))->toDateString();
        [$year, $month] = array_map('intval', explode('-', substr($hoy, 0, 7)));

        $mes = (string) $request->query('mes', '');
        if (preg_match('/^(\d{4})-(\d{2})$/', $mes, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            [$year, $month] = [(int) $m[1], (int) $m[2]];
        }

        $user = $request->user();
        $soloMio = $request->query('mine') === '1';
        $vista = $repo->vistaMensual($year, $month, $hoy);

        $datos = [
            'vista' => $vista,
            'user' => $user,
            'soloMio' => $soloMio,
            'opcionesMes' => $this->opcionesMes($year),
        ];

        if ($soloMio) {
            $fila = collect($vista['filas'])->firstWhere('policiaId', (int) $user->id);

            return view('cuadrante.mio', $datos + ['fila' => $fila, 'accionesDia' => $this->accionesDia($user)]);
        }

        return view('cuadrante.mensual', $datos + [
            'puedeCrearExtra' => app(TurnoExtraService::class)->puedeEnlaceDotacion($user),
            'puedeAjustar' => CuadranteAdminService::puedeAjustar($user),
        ]);
    }

    /** Consulta del plantel sin sesión, la misma que vista.html de la app anterior. */
    public function vista(Request $request, CuadranteRepository $repo)
    {
        $hoy = now(config('cuadrante.timezone'))->toDateString();
        [$year, $month] = array_map('intval', explode('-', substr($hoy, 0, 7)));
        $mes = (string) $request->query('mes', '');
        if (preg_match('/^(\d{4})-(\d{2})$/', $mes, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            [$year, $month] = [(int) $m[1], (int) $m[2]];
        }

        return response()
            ->view('vista', [
                'vista' => $repo->vistaMensual($year, $month, $hoy, true),
                'vacantes' => $repo->filasVacantes($year, $month),
                'opcionesMes' => $this->opcionesMes($year),
                'dia' => ctype_digit((string) $request->query('dia')) ? (int) $request->query('dia') : null,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /**
     * Accesos directos al tocar un día de «Mi cuadrante». «FECHA» se sustituye por el día tocado.
     *
     * @return list<array{label: string, url: string, futuro: bool}>
     */
    private function accionesDia(Policia $user): array
    {
        $state = app(AppState::class);
        $visible = fn (string $modulo) => $user->isAdmin() || $state->moduloVisible($modulo);
        $acciones = [
            ['cambios', 'Pedir cambio de turno', 'cambios.create', true],
            ['ap', 'Pedir AP', 'ap.create', true],
            ['vacaciones', 'Pedir vacaciones', 'vacaciones.create', true],
            ['compensacion', 'Pedir compensación', 'compensacion.create', true],
            ['turnosExtra', 'Turnos extra de ese día', 'turnos-extra.index', false],
            ['cuadrante', 'Quién trabaja ese día', 'cuadrante', false],
        ];
        $out = [];
        foreach ($acciones as [$modulo, $label, $ruta, $futuro]) {
            if (! $visible($modulo)) {
                continue;
            }
            $params = match ($ruta) {
                'turnos-extra.index' => ['desde' => 'FECHA', 'hasta' => 'FECHA'],
                'cuadrante' => ['mes' => 'MES', 'dia' => 'DIA'],
                default => ['fecha' => 'FECHA'],
            };
            $out[] = ['label' => $label, 'url' => route($ruta, $params), 'futuro' => $futuro];
        }

        return $out;
    }

    /** Desplegable de meses: del año anterior al siguiente al seleccionado. */
    private function opcionesMes(int $year): array
    {
        $out = [];
        $hoy = (int) now(config('cuadrante.timezone'))->format('Y');
        for ($y = min($year, $hoy) - 1; $y <= max($year, $hoy) + 1; $y++) {
            for ($mo = 1; $mo <= 12; $mo++) {
                $out[sprintf('%04d-%02d', $y, $mo)] = ucfirst(CuadranteMensual::MESES[$mo]).' '.$y;
            }
        }

        return $out;
    }
}
