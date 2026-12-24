<?php

namespace App\Support;

use RuntimeException;

/**
 * Cifrado y firma de las notificaciones al móvil (Web Push): el contenido va cifrado para que solo lo lea ese móvil
 * (RFC 8291, aes128gcm) y cada envío va firmado con la clave de la app (VAPID, RFC 8292). Las claves son P-256 y van
 * en base64url: la pública sin comprimir (65 bytes) y la privada (32 bytes).
 */
class CifradoPush
{
    /** @return array{publica: string, privada: string} */
    public static function claves(): array
    {
        // private_key_bits no cuenta en estas claves, pero PHP lo comprueba igual.
        $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'private_key_bits' => 2048, 'curve_name' => 'prime256v1', 'config' => resource_path('openssl.cnf')]);
        $ec = $k ? (openssl_pkey_get_details($k)['ec'] ?? null) : null;
        if (! $ec) {
            throw new RuntimeException('OpenSSL no ha podido crear la clave: '.(openssl_error_string() ?: 'sin detalle'));
        }
        $a32 = fn (string $n) => str_pad($n, 32, "\0", STR_PAD_LEFT);

        return ['publica' => self::b64("\x04".$a32($ec['x']).$a32($ec['y'])), 'privada' => self::b64($a32($ec['d']))];
    }

    /**
     * Cuerpo cifrado para el móvil con esas claves. $local y $sal se crean en cada envío; solo se dan en las pruebas.
     *
     * @param  array{publica: string, privada: string}|null  $local
     */
    public static function cifrar(string $texto, string $p256dh, string $auth, ?array $local = null, ?string $sal = null): string
    {
        $local ??= self::claves();
        $sal ??= random_bytes(16);
        $suya = self::deB64($p256dh);
        $nuestra = self::deB64($local['publica']);
        $comun = openssl_pkey_derive(self::pemPublica($suya), self::pemPrivada($local), 32);
        if ($comun === false) {
            throw new RuntimeException('La clave del móvil no es válida.');
        }
        $base = hash_hkdf('sha256', $comun, 32, "WebPush: info\0".$suya.$nuestra, self::deB64($auth));
        $clave = hash_hkdf('sha256', $base, 16, "Content-Encoding: aes128gcm\0", $sal);
        $nonce = hash_hkdf('sha256', $base, 12, "Content-Encoding: nonce\0", $sal);
        $cifrado = openssl_encrypt($texto."\x02", 'aes-128-gcm', $clave, OPENSSL_RAW_DATA, $nonce, $sello);
        if ($cifrado === false) {
            throw new RuntimeException('OpenSSL no ha podido cifrar el aviso.');
        }

        return $sal.pack('N', 4096).chr(strlen($nuestra)).$nuestra.$cifrado.$sello;
    }

    /**
     * Cabecera Authorization para el servidor de avisos $origen («https://fcm.googleapis.com»).
     *
     * @param  array{publica: string, privada: string}  $claves
     */
    public static function autorizacion(string $origen, array $claves, string $contacto): string
    {
        $json = fn (array $d) => self::b64(json_encode($d, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $datos = $json(['typ' => 'JWT', 'alg' => 'ES256']).'.'.$json(['aud' => $origen, 'exp' => time() + 12 * 3600, 'sub' => $contacto]);
        if (! openssl_sign($datos, $firma, self::pemPrivada($claves), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('OpenSSL no ha podido firmar el aviso.');
        }

        return "vapid t={$datos}.".self::b64(self::firmaEnBruto($firma)).', k='.$claves['publica'];
    }

    public static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** Vacío si no es base64url. */
    public static function deB64(string $texto): string
    {
        return (string) base64_decode(strtr($texto, '-_', '+/'), true);
    }

    public static function pemPublica(string $punto): string
    {
        return self::pem('PUBLIC KEY', hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$punto);
    }

    /** @param  array{publica: string, privada: string}  $claves */
    private static function pemPrivada(array $claves): string
    {
        return self::pem('EC PRIVATE KEY', hex2bin('30770201010420').self::deB64($claves['privada']).hex2bin('a00a06082a8648ce3d030107a144034200').self::deB64($claves['publica']));
    }

    private static function pem(string $tipo, string $der): string
    {
        return "-----BEGIN {$tipo}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$tipo}-----\n";
    }

    /** OpenSSL da la firma como dos números en ASN.1; el estándar pide los dos seguidos, de 32 bytes cada uno. */
    private static function firmaEnBruto(string $der): string
    {
        $salida = '';
        $i = 2;
        foreach ([0, 1] as $_) {
            $largo = ord($der[$i + 1]);
            $salida .= str_pad(ltrim(substr($der, $i + 2, $largo), "\0"), 32, "\0", STR_PAD_LEFT);
            $i += 2 + $largo;
        }

        return $salida;
    }
}
