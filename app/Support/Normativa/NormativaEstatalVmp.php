<?php

namespace App\Support\Normativa;

/**
 * Normativa estatal y autonómica que complementa la ordenanza de VMP de sa Pobla, resumida con palabras propias
 * (no es el texto literal) para buscarla junto a la ordenanza. Cada entrada dice con qué apartados de la ordenanza
 * se relaciona. Lo marcado «a confirmar» conviene comprobarlo en el BOE antes de usarlo en una denuncia.
 */
class NormativaEstatalVmp
{
    /**
     * @return list<array{id: string, ambito: string, norma: string, titulo: string, texto: string, claves: list<string>, relacion: list<string>}>
     */
    public static function entradas(): array
    {
        $e = fn (string $id, string $ambito, string $norma, string $titulo, string $texto, array $claves, array $relacion) => compact('id', 'ambito', 'norma', 'titulo', 'texto', 'claves', 'relacion');

        return [
            $e('e-definicion', 'estatal', 'RD 970/2020 (Reglamento General de Vehículos)', 'Qué es un VMP',
                "Vehículo de una o más ruedas, de una sola plaza, movido solo por motor eléctrico y con una velocidad máxima por diseño de entre 6 y 25 km/h. Solo puede llevar asiento si tiene autoequilibrado.\nNo son VMP: los vehículos para personas con movilidad reducida, los de competición, los de más de 100 VCC o 240 VAC ni los del Reglamento (UE) 168/2013 (ciclomotores y similares). Si supera los 25 km/h, deja de ser VMP.",
                ['definición', 'patinete', 'velocidad', '25 km/h', 'ciclomotor', 'sillín', 'asiento'], ['4', '5']),
            $e('e-certificado', 'estatal', 'Manual de características de los VMP (Resolución DGT de 12/01/2022)', 'Certificado de circulación',
                "Los VMP que se venden desde el 22/01/2024 tienen que tener certificado de circulación y su número de identificación.\nDesde el 22/01/2027 solo podrán circular los VMP con certificado. El manual también fija el equipamiento: frenos, timbre, luces delante y detrás y elementos reflectantes.",
                ['certificado', 'homologado', 'homologación', 'luces', 'frenos', 'timbre', 'reflectantes', '2027'], ['4', '7.11']),
            $e('e-vias-prohibidas', 'estatal', 'Art. 38.4 del Reglamento General de Circulación', 'Por dónde no pueden ir',
                'Prohibido circular con VMP por travesías, vías interurbanas, autopistas y autovías que pasen por poblado, y por túneles urbanos.',
                ['travesía', 'interurbana', 'autovía', 'autopista', 'túnel', 'carretera', 'calzada'], ['6.2', '14']),
            $e('e-aceras', 'estatal', 'Art. 121.5 del Reglamento General de Circulación', 'Aceras y zonas peatonales',
                'Los VMP no pueden circular por aceras ni por zonas peatonales. Tienen que ir por la calzada, cumpliendo las normas de circulación como un vehículo más.',
                ['acera', 'zona peatonal', 'peatones', 'calzada'], ['7.1', '14']),
            $e('e-alcohol', 'estatal', 'Arts. 14 y 80 de la Ley de Tráfico (RDL 6/2015) y 20 del Reglamento General de Circulación', 'Alcohol y drogas',
                "Quien conduce un VMP tiene que someterse a las pruebas de alcohol y drogas como cualquier conductor. Las tasas son las generales: 0,5 g/l en sangre o 0,25 mg/l en aire.\nMultas: 500 €, o 1.000 € si se dobla la tasa o se reincide. Con drogas, 1.000 €. Sin permiso de conducir no hay retirada de puntos.",
                ['alcohol', 'alcoholemia', 'drogas', 'prueba', 'tasa', 'multa', '500', '1000'], ['7.8', '15', '16']),
            $e('e-auriculares', 'estatal', 'Art. 18 del Reglamento General de Circulación', 'Auriculares y móvil',
                'Prohibido conducir con auriculares conectados a aparatos de sonido y usar el móvil con la mano mientras se circula. Se aplica también a los VMP. Multa: 200 €.',
                ['auriculares', 'cascos de música', 'móvil', 'teléfono', 'multa', '200'], ['7.9', '14']),
            $e('e-casco', 'estatal', 'Reforma del Reglamento General de Circulación (a confirmar)', 'Casco',
                'La obligación general de llevar casco en VMP está prevista en la reforma estatal, con entrada en vigor el 1/10/2026 (a confirmar en el BOE). Hasta entonces dependía de cada ordenanza, y la de sa Pobla ya lo exigía.',
                ['casco', 'homologado', 'protección', 'multa', '200'], ['7.13', '14']),
            $e('e-edad', 'estatal', 'Reforma del Reglamento General de Circulación (a confirmar)', 'Edad mínima',
                'La reforma estatal fija una edad mínima de 15 años para conducir un VMP (a confirmar en el BOE). La edad para conducir es competencia estatal: si no coincide con la ordenanza, manda la estatal.',
                ['edad', 'menores', 'niños', '15 años', '16 años'], ['7.3', '14']),
            $e('e-seguro', 'estatal', 'Ley 5/2025 (reforma de la Ley de responsabilidad civil y seguro de vehículos a motor)', 'Seguro obligatorio',
                'Los VMP pasan a tener seguro obligatorio de responsabilidad civil, en cualquier vía y no solo en zona urbana. La multa por no tenerlo la fija la ley estatal de seguros, no la ordenanza (fechas y cuantía a confirmar).',
                ['seguro', 'responsabilidad civil', 'póliza', 'multa', 'accidente'], ['7.14', '14']),
            $e('e-registro', 'estatal', 'Desarrollo reglamentario de la DGT (a confirmar)', 'Registro e identificación del VMP',
                'Está prevista la inscripción de los VMP en un registro de la DGT y su identificación, ligada al seguro obligatorio (norma y fechas a confirmar). La ordenanza no dice nada de esto.',
                ['registro', 'matrícula', 'identificación', 'DGT', 'etiqueta'], ['7.14']),
            $e('e-velocidad', 'estatal', 'Art. 80 y anexo IV de la Ley de Tráfico (RDL 6/2015)', 'Multas por velocidad',
                "La multa por exceso de velocidad depende de cuánto se supera el límite, según la tabla del anexo IV: de 100 € a 600 €. Por eso una multa fija (200 € o 500 €) puede no cuadrar.\nUn VMP trucado que pasa de 25 km/h deja de ser VMP: se puede tratar como ciclomotor, con permiso, matrícula y seguro.",
                ['velocidad', 'exceso', 'radar', 'km/h', 'multa', 'trucado', 'manipulado', 'ciclomotor'], ['6.1', '6.2', '14', '15', '16']),
            $e('e-sanciones', 'estatal', 'Arts. 75 y 80 de la Ley de Tráfico (RDL 6/2015)', 'Leves, graves y muy graves',
                'Las infracciones son leves (hasta 100 €), graves (200 €) o muy graves (500 €), salvo las que tienen cuantía propia, como el alcohol, las drogas o la velocidad.',
                ['infracción', 'sanción', 'multa', 'leve', 'grave', 'muy grave', '80', '100', '200', '500'], ['10', '13', '14', '15', '16']),
            $e('e-menores', 'estatal', 'Art. 82 de la Ley de Tráfico (RDL 6/2015)', 'Responsabilidad de los menores',
                'Cuando quien comete la infracción es menor de 18 años, responden con él, solidariamente, los padres, tutores o guardadores.',
                ['menores', 'padres', 'tutores', 'responsable', 'solidaria'], ['11']),
            $e('e-competencia', 'estatal', 'Art. 7 de la Ley de Tráfico (RDL 6/2015)', 'Qué puede regular el Ayuntamiento',
                'El municipio regula por ordenanza el uso de las vías urbanas: dónde y cómo circulan y aparcan los VMP, la inmovilización y la retirada, y las denuncias por infracciones en sus calles.',
                ['competencia', 'ayuntamiento', 'ordenanza', 'aparcar', 'estacionar'], ['1', '8.1', '8.2']),
            $e('e-inmovilizacion', 'estatal', 'Arts. 104 y 105 de la Ley de Tráfico (RDL 6/2015)', 'Inmovilización y retirada',
                'Los agentes pueden inmovilizar el vehículo, por ejemplo por alcohol, drogas, falta de seguro o si es un peligro, y retirarlo al depósito cuando está mal estacionado o abandonado.',
                ['inmovilizar', 'inmovilización', 'retirada', 'grúa', 'depósito'], ['9']),
            $e('e-denuncia', 'estatal', 'Arts. 86 y 87 de la Ley de Tráfico (RDL 6/2015)', 'Denuncia y procedimiento',
                'La denuncia del agente notificada en el acto inicia el procedimiento sancionador. Pagando en 20 días naturales se aplica una reducción del 50 %.',
                ['denuncia', 'boletín', 'notificación', 'pago', 'descuento', '50 %', 'procedimiento'], ['12', '17']),
            $e('a-baleares', 'autonomica', 'Illes Balears', 'Normativa autonómica',
                "Las Illes Balears no tienen competencias en tráfico, que son del Estado (art. 149.1.21 de la Constitución). No hay ley autonómica con normas propias de circulación de VMP.\nLa Ley 4/2014 de transportes terrestres y movilidad sostenible de las Illes Balears trata la movilidad en general, no cómo deben circular los VMP (a confirmar si ha habido novedades).",
                ['autonómica', 'Baleares', 'Govern', 'movilidad', 'competencia'], ['DA']),
        ];
    }
}
