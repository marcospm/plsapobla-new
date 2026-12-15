<?php

namespace App\Services;

use App\Mail\NuevaSugerencia;
use App\Models\Policia;
use App\Support\AppState;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\PlantillasTelegram;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Buzón de sugerencias (sugerenciasService.js). Anónimas por defecto: quien las recibe no ve al autor. */
class SugerenciaService
{
    public const TABLA = 'app_sugerencias';

    public function __construct(private AppState $state, private Ausencias $ausencias, private Avisos $avisos, private PlantillasTelegram $textos) {}

    public static function json(mixed $v): array
    {
        $a = is_string($v) ? json_decode($v, true) : (array) $v;

        return is_array($a) ? $a : [];
    }

    public static function anonima(object $s): bool
    {
        return (self::json($s->lecturas)['__anonima'] ?? false) === true;
    }

    public static function leidaPor(object $s, int $uid): bool
    {
        return ! empty(self::json($s->lecturas)[(string) $uid]);
    }

    private static function activo(?Policia $p): bool
    {
        return $p && ! $p->eliminado && (bool) $p->activo;
    }

    /** Destinatarios de Configuraciones o, si no hay, los administradores. */
    public function destinatarios(): Collection
    {
        $ids = array_map('intval', (array) ($this->state->rules()['sugerencias']['destinatariosIds'] ?? []));
        $todos = Policia::query()->get()->filter(fn ($p) => self::activo($p));

        return $ids ? $todos->filter(fn ($p) => in_array((int) $p->id, $ids, true))->values() : $todos->filter(fn ($p) => $p->isAdmin())->values();
    }

    public function esDestinatario(object $s, Policia $u): bool
    {
        return in_array((int) $u->id, array_map('intval', self::json($s->destinatario_ids)), true);
    }

    public function puedeVerBuzon(Policia $u): bool
    {
        return $u->isAdmin() || $this->destinatarios()->contains('id', $u->id)
            || DB::table(self::TABLA)->whereRaw('json_contains(destinatario_ids, ?)', [json_encode([(int) $u->id])])->exists();
    }

    public function puedeVer(object $s, Policia $u): bool
    {
        return $u->isAdmin() || (int) $s->autor_id === (int) $u->id || $this->esDestinatario($s, $u);
    }

    /** ¿Quien mira puede saber el autor? Solo el propio autor, o si no es anónima. */
    public function autorVisible(object $s, Policia $u): bool
    {
        return ! self::anonima($s) || (int) $s->autor_id === (int) $u->id;
    }

    private static function mensaje(string $m): string
    {
        $m = trim($m);
        if (mb_strlen($m) < 10) {
            throw new ErrorNegocio('Escribe al menos 10 caracteres.');
        }
        if (mb_strlen($m) > 2000) {
            throw new ErrorNegocio('El mensaje no puede superar 2000 caracteres.');
        }

        return $m;
    }

    public function crear(Policia $u, string $mensaje, bool $anonima): int
    {
        $mensaje = self::mensaje($mensaje);
        $dest = $this->destinatarios()->reject(fn ($p) => (int) $p->id === (int) $u->id)->values();
        if ($dest->isEmpty()) {
            throw new ErrorNegocio('No hay destinatarios configurados. El administrador debe indicar en Configuraciones quién recibe las sugerencias.');
        }
        $id = ComoUsuario::run($u, function () use ($u, $mensaje, $anonima, $dest) {
            $id = $this->ausencias->siguienteId(self::TABLA, 'sugerencias');
            DB::table(self::TABLA)->insert(['id' => $id, 'autor_id' => $u->id, 'mensaje' => $mensaje, 'destinatario_ids' => json_encode($dest->pluck('id')->map(fn ($i) => (int) $i)->all()),
                'lecturas' => json_encode($anonima ? ['__anonima' => true] : new \stdClass), 'creado_en' => now(), 'actualizado_en' => now()]);

            return $id;
        });
        $de = $anonima ? 'Anónimo' : 'Nº '.$u->etiqueta();
        $preview = mb_strlen($mensaje) > 600 ? mb_substr($mensaje, 0, 600).'…' : $mensaje;
        foreach ($dest as $p) {
            $this->avisos->campana((int) $p->id, 'info', $anonima ? 'Nueva sugerencia de servicio anónima.' : "Nueva sugerencia de servicio de {$de}.", "/sugerencias/{$id}", 'sugerencias');
            $this->avisos->telegram($p, $this->textos->render('sugerencia.nueva', ['de' => $de, 'mensaje' => $preview]), 'sugerencias');
            $this->enviarCorreo($p, $de, $mensaje, $id);
        }

        return $id;
    }

    /** Correo a quien recibe el buzón. Si no tiene email o falla el envío, la sugerencia sigue guardada y queda en el log. */
    private function enviarCorreo(Policia $p, string $de, string $mensaje, int $id): void
    {
        $email = trim((string) $p->email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Log::info('Sugerencia sin aviso por correo: el destinatario no tiene email', ['policia' => $p->id, 'sugerencia' => $id]);

            return;
        }
        try {
            Mail::to($email)->send(new NuevaSugerencia($p, $de, $mensaje, route('sugerencias.show', $id)));
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar el correo de la sugerencia', ['policia' => $p->id, 'sugerencia' => $id, 'error' => $e->getMessage()]);
        }
    }

    private function propia(int $id, Policia $u): object
    {
        $s = DB::table(self::TABLA)->where('id', $id)->first() ?? throw new ErrorNegocio('Sugerencia no encontrada.');
        if ((int) $s->autor_id !== (int) $u->id) {
            throw new ErrorNegocio('Solo puedes cambiar las sugerencias que has enviado.');
        }

        return $s;
    }

    public function editar(Policia $u, int $id, string $mensaje): void
    {
        $s = $this->propia($id, $u);
        $mensaje = self::mensaje($mensaje);
        if ($mensaje === $s->mensaje) {
            throw new ErrorNegocio('No hay cambios en el texto.');
        }
        // Al editar vuelve a «no leída» para los destinatarios.
        $lect = self::anonima($s) ? ['__anonima' => true] : new \stdClass;
        $cambios = ['mensaje' => $mensaje, 'lecturas' => json_encode($lect), 'actualizado_en' => now(), 'editado_en' => now()];
        ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA)->where('id', $id)->update($cambios));
        foreach (self::json($s->destinatario_ids) as $pid) {
            $this->avisos->campana((int) $pid, 'info', 'Se ha editado una sugerencia de servicio.', "/sugerencias/{$id}", 'sugerencias');
        }
    }

    public function eliminar(Policia $u, int $id): void
    {
        $this->propia($id, $u);
        ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA)->where('id', $id)->delete());
    }

    public function marcarLeida(Policia $u, object $s): void
    {
        if (! $this->esDestinatario($s, $u) || self::leidaPor($s, (int) $u->id)) {
            return;
        }
        ComoUsuario::autorizado($u, fn () => DB::update('update '.self::TABLA." set lecturas = json_set(coalesce(lecturas, json_object()), concat('$.\"', ?, '\"'), ?) where id = ?", [(string) $u->id, date(DATE_ATOM), $s->id]));
    }
}
