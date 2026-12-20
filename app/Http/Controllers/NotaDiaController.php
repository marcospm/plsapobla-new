<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Notas personales sobre un día de «Mi cuadrante»: cada agente escribe, ve y borra solo las suyas.
 * Varias por día; en el calendario el día lleva una marca y al tocarlo salen todas.
 */
class NotaDiaController extends Controller
{
    public const TABLA = 'app_notas_dia';

    /** Máximo de notas en un mismo día (para que no se convierta en un cajón sin fondo). */
    public const MAX_POR_DIA = 20;

    /** Como mucho, cuántos días antes se puede pedir el recordatorio. */
    public const MAX_DIAS_ANTES = 60;

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'texto' => ['required', 'string', 'max:500'],
        ], ['texto.required' => 'Escribe la nota.', 'texto.max' => 'La nota no puede pasar de 500 caracteres.']);
        $uid = (int) $request->user()->id;
        $texto = trim($d['texto']);
        if ($texto === '') {
            return $this->volver($d['fecha'])->withErrors(['texto' => 'Escribe la nota.']);
        }
        if (DB::table(self::TABLA)->where('policia_id', $uid)->where('fecha', $d['fecha'])->count() >= self::MAX_POR_DIA) {
            return $this->volver($d['fecha'])->withErrors(['texto' => 'Ese día ya tiene '.self::MAX_POR_DIA.' notas: borra alguna antes de añadir otra.']);
        }
        $recordar = $this->recordatorio($request, $d['fecha']);
        DB::table(self::TABLA)->insert(['policia_id' => $uid, 'fecha' => $d['fecha'], 'texto' => $texto, 'created_at' => now(), 'updated_at' => now()] + $recordar);

        return $this->volver($d['fecha'])->with('status', $recordar['recordar_en'] ? 'Nota guardada. Te la recordaremos el '.self::cuando($recordar['recordar_en']).'.' : 'Nota guardada.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $nota = $this->propia($request, $id);
        $d = $request->validate(['texto' => ['required', 'string', 'max:500']],
            ['texto.required' => 'Escribe la nota.', 'texto.max' => 'La nota no puede pasar de 500 caracteres.']);
        DB::table(self::TABLA)->where('id', $id)->update(['texto' => trim($d['texto']), 'updated_at' => now()] + $this->recordatorio($request, (string) $nota->fecha));

        return $this->volver((string) $nota->fecha)->with('status', 'Nota actualizada.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $nota = $this->propia($request, $id);
        DB::table(self::TABLA)->where('id', $id)->delete();

        return $this->volver((string) $nota->fecha)->with('status', 'Nota borrada.');
    }

    /** El agente da por visto el recordatorio: deja de salir el aviso en su cuadrante. */
    public function visto(Request $request, int $id): RedirectResponse
    {
        $this->propia($request, $id);
        DB::table(self::TABLA)->where('id', $id)->update(['recordatorio_visto_en' => now()]);

        return back();
    }

    /**
     * Campos del recordatorio que ha pedido el agente («Recordármelo»: cuántos días antes y a qué hora), o todo a null.
     * Al cambiarlo vuelve a salir aunque ya lo hubiera visto.
     *
     * @return array{recordar_dias: ?int, recordar_hora: ?string, recordar_en: ?string, recordatorio_visto_en: null}
     */
    private function recordatorio(Request $request, string $fecha): array
    {
        $nada = ['recordar_dias' => null, 'recordar_hora' => null, 'recordar_en' => null, 'recordatorio_visto_en' => null];
        if (! $request->boolean('recordar')) {
            return $nada;
        }
        $d = $request->validate([
            'recordar_dias' => ['required', 'integer', 'min:0', 'max:'.self::MAX_DIAS_ANTES],
            'recordar_hora' => ['required', 'date_format:H:i'],
        ], [
            'recordar_dias.required' => 'Pon cuántos días antes quieres que te lo recordemos.',
            'recordar_dias.*' => 'Los días antes tienen que ser un número de 0 a '.self::MAX_DIAS_ANTES.'.',
            'recordar_hora.*' => 'Pon la hora del recordatorio (por ejemplo, 09:00).',
        ]);
        $en = Carbon::parse(substr($fecha, 0, 10).' '.$d['recordar_hora'], config('cuadrante.timezone'))->subDays((int) $d['recordar_dias']);

        return ['recordar_dias' => (int) $d['recordar_dias'], 'recordar_hora' => $d['recordar_hora'], 'recordar_en' => $en->format('Y-m-d H:i:s'), 'recordatorio_visto_en' => null];
    }

    /** «lunes 4 de enero a las 09:00». */
    public static function cuando(string $en): string
    {
        $c = Carbon::parse($en)->locale('es');

        return $c->isoFormat('dddd D [de] MMMM [a las] HH:mm');
    }

    /**
     * Recordatorios que ya tocan y el agente aún no ha dado por vistos (aviso en «Mi cuadrante»).
     *
     * @return list<array{id: int, fecha: string, texto: string}>
     */
    public static function recordatoriosPendientes(int $policiaId): array
    {
        return DB::table(self::TABLA)->where('policia_id', $policiaId)->whereNotNull('recordar_en')->whereNull('recordatorio_visto_en')
            ->where('recordar_en', '<=', now(config('cuadrante.timezone'))->format('Y-m-d H:i:s'))
            ->orderBy('fecha')->orderBy('id')->get(['id', 'fecha', 'texto'])
            ->map(fn (object $n) => ['id' => (int) $n->id, 'fecha' => substr((string) $n->fecha, 0, 10), 'texto' => (string) $n->texto])->all();
    }

    /**
     * Notas del agente en un mes, por número de día.
     *
     * @return array<int, list<array{id: int, texto: string, recordar_dias: ?int, recordar_hora: ?string, recordar_en: ?string}>>
     */
    public static function delMes(int $policiaId, string $mes): array
    {
        $out = [];
        DB::table(self::TABLA)->where('policia_id', $policiaId)->where('fecha', 'like', $mes.'-%')
            ->orderBy('fecha')->orderBy('id')->get(['id', 'fecha', 'texto', 'recordar_dias', 'recordar_hora', 'recordar_en'])
            ->each(function (object $n) use (&$out) {
                $out[(int) substr((string) $n->fecha, 8, 2)][] = ['id' => (int) $n->id, 'texto' => (string) $n->texto,
                    'recordar_dias' => $n->recordar_dias === null ? null : (int) $n->recordar_dias, 'recordar_hora' => $n->recordar_hora,
                    'recordar_en' => $n->recordar_en ? self::cuando((string) $n->recordar_en) : null];
            });

        return $out;
    }

    /** La nota, si es de quien la pide; si no, 404 (no se dice si existe). */
    private function propia(Request $request, int $id): object
    {
        $nota = DB::table(self::TABLA)->where('id', $id)->where('policia_id', (int) $request->user()->id)->first();
        abort_unless($nota, 404);

        return $nota;
    }

    /** De vuelta a «Mi cuadrante» con ese día abierto. */
    private function volver(string $fecha): RedirectResponse
    {
        $fecha = substr($fecha, 0, 10);

        return redirect()->route('cuadrante', ['mine' => 1, 'mes' => substr($fecha, 0, 7), 'dia' => $fecha]);
    }
}
