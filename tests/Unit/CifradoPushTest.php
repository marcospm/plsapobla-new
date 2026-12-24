<?php

namespace Tests\Unit;

use App\Support\CifradoPush;
use Tests\TestCase;

class CifradoPushTest extends TestCase
{
    /** Ejemplo del estándar (RFC 8291, apéndice A): con las mismas claves y sal tiene que salir el mismo cuerpo. */
    public function test_cifra_igual_que_el_ejemplo_del_estandar(): void
    {
        $cuerpo = CifradoPush::cifrar('When I grow up, I want to be a watermelon',
            'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4', 'BTBZMqHH6r4Tts7J_aSIgg',
            ['publica' => 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8', 'privada' => 'yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'],
            CifradoPush::deB64('DGv6ra1nlYgDCS1FRnbzlw'));

        $this->assertSame('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN', CifradoPush::b64($cuerpo));
    }

    public function test_la_firma_se_comprueba_con_la_clave_publica(): void
    {
        // Varias veces: los números de la firma y de las claves pueden salir más cortos de 32 bytes.
        for ($n = 0; $n < 40; $n++) {
            $claves = CifradoPush::claves();
            $this->assertSame([65, 32], [strlen(CifradoPush::deB64($claves['publica'])), strlen(CifradoPush::deB64($claves['privada']))]);
            $this->assertSame(1, preg_match('/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)$/', CifradoPush::autorizacion('https://fcm.googleapis.com', $claves, 'mailto:a@b.es'), $m));
            $this->assertSame($claves['publica'], $m[4]);
            $datos = json_decode(CifradoPush::deB64($m[2]), true);
            $this->assertSame(['https://fcm.googleapis.com', 'mailto:a@b.es'], [$datos['aud'], $datos['sub']]);
            $firma = CifradoPush::deB64($m[3]);
            $this->assertSame(64, strlen($firma));
            $numero = function (string $x): string {
                $x = ltrim($x, "\0");
                $x = ord($x[0]) > 127 ? "\0".$x : $x;

                return "\x02".chr(strlen($x)).$x;
            };
            $der = $numero(substr($firma, 0, 32)).$numero(substr($firma, 32));
            $this->assertSame(1, openssl_verify("{$m[1]}.{$m[2]}", "\x30".chr(strlen($der)).$der, CifradoPush::pemPublica(CifradoPush::deB64($claves['publica'])), OPENSSL_ALGO_SHA256));
        }
    }
}
