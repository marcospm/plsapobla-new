<?php

namespace App\Http\Controllers;

use App\Services\FarmaciasGuardiaService;
use App\Support\AppState;
use App\Support\Fechas;
use App\Support\PinVista;
use App\Support\Reglas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Farmacias de guardia: al entrar, las de hoy en el municipio de Configuraciones; se puede cambiar el día y el municipio. */
class FarmaciaGuardiaController extends Controller
{
    public function __construct(private FarmaciasGuardiaService $svc, private Reglas $reglas, private AppState $state) {}

    public function index(Request $request): View
    {
        return view('farmacias-guardia', $this->datos($request));
    }

    /** La misma página sin sesión, con el PIN de la vista del cuadrante. */
    public function vista(Request $request): Response
    {
        $this->exigirActivada($request);
        $pagina = PinVista::desbloqueado($request)
            ? response()->view('farmacias-guardia', $this->datos($request) + ['publica' => true])
            : response()->view('vista-pin', [
                'titulo' => 'Farmacias de guardia', 'boton' => 'Ver farmacias', 'accion' => route('farmacias.pin'), 'campos' => $this->pedido($request),
                'explicacion' => 'Escribe el PIN, el mismo de la vista del cuadrante. En este dispositivo no se volverá a pedir en '.PinVista::HORAS.' horas.',
            ]);

        return $pagina->header('Cache-Control', 'no-store, no-cache, must-revalidate')->header('X-Robots-Tag', 'noindex');
    }

    /** Comprueba el PIN y vuelve al día y al municipio que se pedían. */
    public function vistaPin(Request $request): RedirectResponse
    {
        $this->exigirActivada($request);

        return PinVista::comprobar($request, route('farmacias', $this->pedido($request)));
    }

    /** Con el botón «Otros» apagado en Configuraciones, el enlace tampoco abre (salvo al administrador, como el resto). */
    private function exigirActivada(Request $request): void
    {
        abort_unless($this->state->moduloVisible('otros') || $request->user()?->isAdmin(), 404);
    }

    /**
     * El día y el municipio de la dirección, solo si valen.
     *
     * @return array{fecha?: string, municipio?: string}
     */
    private function pedido(Request $request): array
    {
        $fecha = $request->input('fecha');
        $municipio = $request->input('municipio');

        return array_filter([
            'fecha' => is_string($fecha) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $fecha : null,
            'municipio' => is_string($municipio) && FarmaciasGuardiaService::municipioValido($municipio) ? $municipio : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function datos(Request $request): array
    {
        $hoy = Fechas::hoy();
        ['fecha' => $fecha, 'municipio' => $municipio] = $this->pedido($request) + ['fecha' => $hoy, 'municipio' => $this->reglas->municipioFarmacias()];

        return [
            'fecha' => $fecha, 'hoy' => $hoy, 'municipio' => $municipio,
            'servicios' => $this->svc->delDia($municipio, $fecha),
            'ahora' => $fecha === $hoy ? $this->svc->ahora($municipio) : [],
            'enlace' => FarmaciasGuardiaService::enlace($municipio, $fecha),
        ];
    }
}
