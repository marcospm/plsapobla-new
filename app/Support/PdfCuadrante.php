<?php

namespace App\Support;

use App\Services\PanelInicioService;

/**
 * El cuadrante de toda la plantilla en PDF, hecho en el servidor: una hoja A4 apaisada por mes, con los colores de siempre
 * y su leyenda. Es para la copia diaria en Google Drive; el botón «Descargar PDF» lo hace el navegador (cuadrante._pdf).
 * Escribe el PDF a mano, sin librerías: solo lleva rectángulos y textos en Helvetica, que todos los lectores traen.
 */
class PdfCuadrante
{
    private const ANCHO = 841.89;

    private const ALTO = 595.28;

    private const MARGEN = 18.0;

    private const COL_AGENTE = 62.0;

    private const ALTO_FILA_MAX = 17.0;

    private const ALTO_LEYENDA = 30.0;

    /** Ancho de cada letra de Helvetica-Bold (milésimas del cuerpo), del espacio a la «~». */
    private const LETRAS = [
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584,
    ];

    /** Parte de la clase de la casilla => elemento de ColoresCuadrante. El orden importa: «celda-dia» va detrás de las ausencias. */
    private const COLOR_DE_CLASE = [
        'compensacion' => 'compensacion', 'vacaciones' => 'vacaciones', 'permiso' => 'permiso', 'baja' => 'baja', 'tutor' => 'tutor',
        'libre' => 'libre', 'extra' => 'extra', 'noche' => 'tarde', 'dia' => 'dia', 'celda-ap' => 'ap',
    ];

    /** Mismos colores que la fila de totales de la pantalla (.total-ok, .total-justo y .total-bajo): fondo y texto. */
    private const TOTALES = ['ok' => ['#dcfce7', '#14532d'], 'justo' => ['#fef3c7', '#78350f'], 'bajo' => ['#fee2e2', '#991b1b']];

    private string $pagina = '';

    /**
     * @param  list<array<string, mixed>>  $vistas  un mes cada una (CuadranteRepository::vistasMensuales)
     * @param  string  $pie  lo que se lee arriba a la derecha de cada hoja
     */
    public static function generar(array $vistas, string $pie): string
    {
        $pdf = new self;

        return $pdf->documento(array_map(fn (array $vista) => $pdf->mes($vista, $pie), $vistas));
    }

    /** @param  array<string, mixed>  $vista */
    private function mes(array $vista, string $pie): string
    {
        $this->pagina = "0.5 w\n";
        $this->texto($vista['monthLabel'], self::MARGEN, self::MARGEN + 12, 14, '#111111');
        $this->texto($pie, self::ANCHO - self::MARGEN - $this->mide($pie, 7), self::MARGEN + 12, 7, '#6b7280');

        $filas = $this->filas($vista);
        $arriba = self::MARGEN + 20;
        // La cabecera de días ocupa fila y media. Con mucha plantilla las filas se encogen para que el mes quepa en una hoja.
        $alto = min(self::ALTO_FILA_MAX, (self::ALTO - self::MARGEN - self::ALTO_LEYENDA - $arriba) / (count($filas) + 1.5));
        $ancho = (self::ANCHO - 2 * self::MARGEN - self::COL_AGENTE) / count($vista['columnas']);

        $this->casilla('Agente', self::MARGEN, $arriba, self::COL_AGENTE, $alto * 1.5, '#f9fafb', '#111111');
        foreach ($vista['columnas'] as $i => $col) {
            $x = self::MARGEN + self::COL_AGENTE + $i * $ancho;
            $color = $col['isDomingo'] ? '#b91c1c' : ($col['isSabado'] ? '#1d4ed8' : '#111111');
            $this->casilla('', $x, $arriba, $ancho, $alto * 1.5, '#f9fafb', $color);
            $this->centrado((string) $col['day'], $x, $arriba, $ancho, $alto * 0.85, $color);
            $this->centrado($col['inicial'], $x, $arriba + $alto * 0.7, $ancho, $alto * 0.75, $color);
        }

        $y = $arriba + $alto * 1.5;
        foreach ($filas as $fila) {
            $this->casilla($fila['nombre'], self::MARGEN, $y, self::COL_AGENTE, $alto, $fila['fondo'], '#111111');
            foreach ($fila['celdas'] as $i => $celda) {
                $this->celda($celda, self::MARGEN + self::COL_AGENTE + $i * $ancho, $y, $ancho, $alto);
            }
            $y += $alto;
        }
        $this->leyenda($y + 8);

        return $this->pagina;
    }

    /**
     * Las filas de la hoja, de arriba abajo, como en la pantalla: grupos con sus agentes, Cap de Policia y totales.
     *
     * @param  array<string, mixed>  $vista
     * @return list<array{nombre: string, fondo: string, celdas: list<array<string, mixed>>}>
     */
    private function filas(array $vista): array
    {
        $dias = array_column($vista['columnas'], 'day');
        $titulo = fn (string $nombre) => ['nombre' => $nombre, 'fondo' => '#e5e7eb', 'celdas' => array_fill(0, count($dias), ['codigo' => '', 'fondo' => '#e5e7eb'])];
        $hayGrupo = array_filter(array_column($vista['filas'], 'grupoId'), fn ($g) => $g !== null) !== [];
        $grupo = false;
        $filas = [];
        foreach ($vista['filas'] as $f) {
            if ($hayGrupo && $f['grupoId'] !== $grupo) {
                $grupo = $f['grupoId'];
                $filas[] = $titulo($grupo === null ? 'Sin grupo' : 'Grupo '.$grupo);
            }
            $filas[] = ['nombre' => $f['numeroInterno'] !== '' ? $f['numeroInterno'] : (string) $f['policiaId'], 'fondo' => '#ffffff',
                'celdas' => array_map(fn (int $d) => $f['celdas'][$d] ?? ['codigo' => '—', 'clase' => 'celda-vacia'], $dias)];
        }
        if ($vista['caps']) {
            $filas[] = $titulo('Cap de Policia');
            foreach ($vista['caps'] as $cap) {
                $filas[] = ['nombre' => (string) ($cap['numero_interno'] ?: ($cap['nombre'] ?: 'CP')), 'fondo' => '#ffffff',
                    'celdas' => array_fill(0, count($dias), ['codigo' => 'CP', 'fondo' => '#e2e8f0'])];
            }
        }
        foreach ($vista['filas'] ? ['dia', 'noche'] : [] as $turno) {
            $filas[] = ['nombre' => CuadranteMensual::codigo($turno).' de servicio', 'fondo' => '#ffffff', 'celdas' => array_map(function (array $col) use ($turno): array {
                $t = $col['dotacion']['totales'][$turno] ?? null;
                if (! $t) {
                    return ['codigo' => '—', 'fondo' => '#ffffff', 'texto' => '#9ca3af'];
                }
                [$fondo, $texto] = self::TOTALES[PanelInicioService::estado($t['disponibles'], $t['minimo'])];

                return ['codigo' => $t['disponibles'].'/'.$t['minimo'], 'fondo' => $fondo, 'texto' => $texto];
            }, $vista['columnas'])];
        }

        return $filas;
    }

    /** @param  array<string, mixed>  $celda  la del cuadrante (con su clase) o una con «fondo» y «texto» ya puestos */
    private function celda(array $celda, float $x, float $y, float $ancho, float $alto): void
    {
        $clase = (string) ($celda['clase'] ?? '');
        $fondo = $celda['fondo'] ?? $this->color($clase);
        $partes = $celda['partes'] ?? [];
        if (count($partes) < 2) {
            $this->casilla((string) $celda['codigo'], $x, $y, $ancho, $alto, $fondo, $celda['texto'] ?? ($clase === 'celda-vacia' ? '#6b7280' : ColoresCuadrante::texto($fondo)));
        } else {
            // Dos turnos el mismo día: cada mitad con su color, separadas por la diagonal.
            $this->casilla('', $x, $y, $ancho, $alto, $this->color($partes[1]['clase']), '#111111');
            $this->triangulo($x, $y, $x + $ancho, $y, $x, $y + $alto, $this->color($partes[0]['clase']));
            $this->pagina .= sprintf("%s RG %.2F %.2F m %.2F %.2F l S\n", $this->rgb('#475569'), $x + $ancho, self::ALTO - $y, $x, self::ALTO - $y - $alto);
            $this->centrado((string) $celda['codigo'], $x, $y, $ancho, $alto, '#111111');
        }
        if (str_contains($clase, 'celda-horario-medida')) {
            $this->triangulo($x + $ancho - 5, $y, $x + $ancho, $y, $x + $ancho, $y + 5, '#111111');
        }
        if (! empty($celda['manual'])) {
            $this->marco($x, $y, $ancho, $alto);
        }
    }

    private function leyenda(float $y): void
    {
        $x = self::MARGEN;
        foreach ([
            ['D Día 06–18', 'celda-dia'], ['T Tarde 18–06', 'celda-noche'], ['E Extra (horas)', 'celda-extra'], ['L Libre', 'celda-libre'],
            ['V Vacaciones', 'celda-vacaciones'], ['AP Asuntos propios', 'celda-ap'], ['DC Compensación', 'celda-compensacion'], ['B Baja', 'celda-baja'],
            ['P Permiso', 'celda-permiso'], ['PT Policía tutor', 'celda-tutor'], ['D* T* Turno extra', null], ['Otro horario', 'esquina'],
            ['Ajuste a mano', 'marco'], ['— Sin cuadrante', null],
        ] as [$texto, $clase]) {
            $ancho = $this->mide($texto, 6.5) + 10;
            if ($x + $ancho > self::ANCHO - self::MARGEN) {
                $x = self::MARGEN;
                $y += 14;
            }
            $fondo = str_starts_with((string) $clase, 'celda-') ? $this->color($clase) : '#ffffff';
            $this->casilla('', $x, $y, $ancho, 11, $fondo, '#111111');
            $this->texto($texto, $x + 5, $y + 7.8, 6.5, ColoresCuadrante::texto($fondo));
            if ($clase === 'esquina') {
                $this->triangulo($x + $ancho - 5, $y, $x + $ancho, $y, $x + $ancho, $y + 5, '#111111');
            } elseif ($clase === 'marco') {
                $this->marco($x, $y, $ancho, 11);
            }
            $x += $ancho + 4;
        }
    }

    private function color(string $clase): string
    {
        foreach (self::COLOR_DE_CLASE as $trozo => $elemento) {
            if (str_contains($clase, $trozo)) {
                return ColoresCuadrante::ELEMENTOS[$elemento][2];
            }
        }

        return '#f3f4f6';
    }

    // ------------------------------------------------------------------ dibujo (x e y en puntos, desde la esquina de arriba)

    private function casilla(string $texto, float $x, float $y, float $ancho, float $alto, string $fondo, string $color): void
    {
        $this->pagina .= sprintf("%s rg %s RG %.2F %.2F %.2F %.2F re B\n", $this->rgb($fondo), $this->rgb('#b0b8c4'), $x, self::ALTO - $y - $alto, $ancho, $alto);
        $this->centrado($texto, $x, $y, $ancho, $alto, $color);
    }

    private function marco(float $x, float $y, float $ancho, float $alto): void
    {
        $this->pagina .= sprintf("q 1.2 w %s RG %.2F %.2F %.2F %.2F re S Q\n", $this->rgb('#6d28d9'), $x + 0.8, self::ALTO - $y - $alto + 0.8, $ancho - 1.6, $alto - 1.6);
    }

    private function triangulo(float $x1, float $y1, float $x2, float $y2, float $x3, float $y3, string $color): void
    {
        $this->pagina .= sprintf("%s rg %.2F %.2F m %.2F %.2F l %.2F %.2F l f\n", $this->rgb($color), $x1, self::ALTO - $y1, $x2, self::ALTO - $y2, $x3, self::ALTO - $y3);
    }

    /** Texto en el centro del rectángulo, más pequeño si no cabe a lo ancho. */
    private function centrado(string $texto, float $x, float $y, float $ancho, float $alto, string $color): void
    {
        if ($texto === '') {
            return;
        }
        $cuerpo = min(8.5, $alto * 0.68);
        $cuerpo = min($cuerpo, $cuerpo * ($ancho - 3) / $this->mide($texto, $cuerpo));
        $this->texto($texto, $x + ($ancho - $this->mide($texto, $cuerpo)) / 2, $y + $alto / 2 + $cuerpo * 0.36, $cuerpo, $color);
    }

    private function texto(string $texto, float $x, float $y, float $cuerpo, string $color): void
    {
        $this->pagina .= sprintf("BT /F1 %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $cuerpo, $this->rgb($color), $x, self::ALTO - $y,
            strtr($this->latin($texto), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']));
    }

    private function mide(string $texto, float $cuerpo): float
    {
        $milesimas = 0;
        foreach (str_split($this->latin($texto)) as $letra) {
            $milesimas += match ($letra) {
                "\x97" => 1000, // raya
                default => self::LETRAS[ord($letra) - 32] ?? 600,
            };
        }

        return $milesimas * $cuerpo / 1000;
    }

    private function latin(string $texto): string
    {
        return mb_convert_encoding($texto, 'Windows-1252', 'UTF-8');
    }

    private function rgb(string $hex): string
    {
        return vsprintf('%.3F %.3F %.3F', array_map(fn (string $c) => hexdec($c) / 255, str_split(substr($hex, 1), 2)));
    }

    // ------------------------------------------------------------------ archivo

    /** @param  list<string>  $paginas  lo que se dibuja en cada hoja */
    private function documento(array $paginas): string
    {
        // 1 catálogo, 2 lista de hojas, 3 letra; después, dos objetos por hoja: la hoja y su dibujo.
        $objetos = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Count '.count($paginas).' /Kids ['.implode(' ', array_map(fn (int $i) => (4 + 2 * $i).' 0 R', array_keys($paginas))).'] >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        foreach ($paginas as $i => $dibujo) {
            $dibujo = (string) gzcompress($dibujo);
            $objetos[] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R >> >> /Contents %d 0 R >>', self::ANCHO, self::ALTO, 5 + 2 * $i);
            $objetos[] = '<< /Length '.strlen($dibujo)." /Filter /FlateDecode >>\nstream\n{$dibujo}\nendstream";
        }
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $indice = "0000000000 65535 f \n";
        foreach ($objetos as $i => $objeto) {
            $indice .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($i + 1)." 0 obj\n{$objeto}\nendobj\n";
        }
        $total = count($objetos) + 1;

        return $pdf."xref\n0 {$total}\n{$indice}trailer\n<< /Size {$total} /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
