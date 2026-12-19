<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\BajaService;
use App\Services\CuadranteAdminService;
use App\Services\TurnoExtraService;
use App\Support\AppState;
use App\Support\CuadranteMensual;
use App\Support\CuadranteRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CuadranteController extends Controller
{
    /**
     * Mes que se abre sin «?mes=»: el actual si tiene cuadrante; si no, el primero que lo tenga a partir de él
     * (p. ej. en diciembre, con solo enero generado, se abre enero) y, si no hay ninguno después, el último que haya.
     * Con $pid, solo cuenta el cuadrante de ese agente («Mi cuadrante»).
     *
     * @return array{0: int, 1: int}
     */
    private function mesInicial(string $hoy, ?int $pid = null): array
    {
        $ini = substr($hoy, 0, 7).'-01';
        $q = fn () => DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->when($pid, fn ($q) => $q->where('c.policia_id', $pid));
        $fecha = $q()->where('d.fecha', '>=', $ini)->min('d.fecha') ?? $q()->max('d.fecha');
        $ym = $fecha ? substr((string) $fecha, 0, 7) : substr($hoy, 0, 7);

        return [(int) substr($ym, 0, 4), (int) substr($ym, 5, 2)];
    }

    public function mensual(Request $request, CuadranteRepository $repo)
    {
        $hoy = now(config('cuadrante.timezone'))->toDateString();
        $user = $request->user();
        $soloMio = $request->query('mine') === '1';
        [$year, $month] = $this->mesInicial($hoy, $soloMio ? (int) $user->id : null);

        $mes = (string) $request->query('mes', '');
        if (preg_match('/^(\d{4})-(\d{2})$/', $mes, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            [$year, $month] = [(int) $m[1], (int) $m[2]];
        }

        $vista = $repo->vistaMensual($year, $month, $hoy);

        $datos = [
            'vista' => $vista,
            'user' => $user,
            'soloMio' => $soloMio,
            'opcionesMes' => $this->opcionesMes($year),
        ];

        if ($soloMio) {
            $fila = collect($vista['filas'])->firstWhere('policiaId', (int) $user->id);

            return view('cuadrante.mio', $datos + [
                'fila' => $fila,
                'accionesDia' => $this->accionesDia($user),
                'trabajanPorDia' => $this->trabajanPorDia($vista, (int) $user->id),
                'notasPorDia' => NotaDiaController::delMes((int) $user->id, $vista['mes']),
                'diaAbierto' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('dia')) ? (string) $request->query('dia') : null,
            ]);
        }

        $state = app(AppState::class);

        return view('cuadrante.mensual', $datos + [
            'puedeCrearExtra' => app(TurnoExtraService::class)->puedeEnlaceDotacion($user),
            'puedeAjustar' => CuadranteAdminService::puedeAjustar($user),
            'puedeBaja' => BajaService::puedeRegistrarDeOtros($user) && ($user->isAdmin() || $state->moduloVisible('bajas')),
        ]);
    }

    /** Cookie que recuerda el PIN de /vista en el dispositivo (un año). */
    private const COOKIE_PIN_VISTA = 'vista_pin';

    /** Huella del PIN actual: si se cambia PIN_VISTA, los dispositivos lo vuelven a pedir. */
    private static function huellaPinVista(): string
    {
        return hash_hmac('sha256', (string) config('cuadrante.pin_vista'), (string) config('app.key'));
    }

    /** Sin PIN configurado o con sesión iniciada se entra; si no, el dispositivo tiene que haber puesto el PIN. */
    private static function vistaDesbloqueada(Request $request): bool
    {
        if ((string) config('cuadrante.pin_vista') === '' || $request->user()) {
            return true;
        }

        return hash_equals(self::huellaPinVista(), (string) $request->cookie(self::COOKIE_PIN_VISTA, ''));
    }

    /** Comprueba el PIN de /vista y lo recuerda en este dispositivo. */
    public function vistaPin(Request $request): RedirectResponse
    {
        $pin = trim((string) $request->input('pin', ''));
        $mes = (string) $request->input('mes', '');
        $destino = route('vista', preg_match('/^\d{4}-\d{2}$/', $mes) ? ['mes' => $mes] : []);
        $correcto = (string) config('cuadrante.pin_vista');
        if ($correcto === '') {
            return redirect($destino);
        }
        if ($pin === '' || ! hash_equals($correcto, $pin)) {
            return redirect($destino)->withErrors(['pin' => 'PIN incorrecto.']);
        }

        return redirect($destino)->withCookie(cookie(self::COOKIE_PIN_VISTA, self::huellaPinVista(), 60 * 24 * 365));
    }

    /** Consulta del plantel sin sesión, la misma que vista.html de la app anterior. Con PIN_VISTA, pide el PIN. */
    public function vista(Request $request, CuadranteRepository $repo)
    {
        if (! self::vistaDesbloqueada($request)) {
            return response()->view('vista-pin', ['mes' => (string) $request->query('mes', '')])
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
        }

        $hoy = now(config('cuadrante.timezone'))->toDateString();
        [$year, $month] = $this->mesInicial($hoy);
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

    /**
     * Compañeros con turno (día, noche o extra) cada día del mes, para el detalle del día de «Mi cuadrante».
     * No cuentan las ausencias (AP, vacaciones, baja, compensación), los libres ni el policía tutor.
     *
     * @param  array{filas: list<array{policiaId: int, numeroInterno: string, celdas: array<int, ?array>}>}  $vista
     * @return array<int, array{dia: list<string>, noche: list<string>, extra: list<string>}>
     */
    private function trabajanPorDia(array $vista, int $excluirId): array
    {
        $out = [];
        foreach ($vista['filas'] as $fila) {
            if ((int) $fila['policiaId'] === $excluirId) {
                continue;
            }
            $numero = $fila['numeroInterno'] !== '' ? $fila['numeroInterno'] : (string) $fila['policiaId'];
            foreach ($fila['celdas'] as $day => $celda) {
                if (! $celda) {
                    continue;
                }
                $partes = count($celda['partes'] ?? []) > 1 ? $celda['partes'] : [$celda];
                foreach ($partes as $parte) {
                    $turno = $this->turnoDeClase((string) ($parte['clase'] ?? ''));
                    if ($turno) {
                        $out[$day] ??= ['dia' => [], 'noche' => [], 'extra' => []];
                        $out[$day][$turno][$numero] = $numero;
                    }
                }
            }
        }

        return array_map(fn (array $turnos) => array_map(fn (array $numeros) => array_values($numeros), $turnos), $out);
    }

    /** Turno de trabajo que representa la clase CSS de una celda, o null si es libre, ausencia o tutor. */
    private function turnoDeClase(string $clase): ?string
    {
        foreach (['compensacion', 'vacaciones', 'baja', 'libre', 'celda-ap', 'tutor', 'vacia'] as $noTrabaja) {
            if (str_contains($clase, $noTrabaja)) {
                return null;
            }
        }
        foreach (['extra', 'noche', 'dia', 'manana'] as $turno) {
            if (str_contains($clase, $turno)) {
                return $turno === 'manana' ? 'dia' : $turno;
            }
        }

        return null;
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
