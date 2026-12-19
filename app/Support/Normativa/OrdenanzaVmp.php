<?php

namespace App\Support\Normativa;

/**
 * Ordenança reguladora de l'ús dels vehicles de mobilitat personal (VMP) de sa Pobla (BOIB núm. 176, 25/12/2021).
 * Texto original en catalán, artículo por artículo (los artículos largos, por apartados, para que el buscador
 * lleve directo a lo que se busca). Cada entrada lleva palabras clave en castellano y catalán, y una nota de
 * contraste con la normativa estatal vigente (orientativa: no es un informe jurídico).
 *
 * Estados del contraste: coincide, estricta (más exigente que la estatal, en principio válida), propia (regulación
 * municipal sin equivalente estatal), desfasada, contradiccion (choca con la estatal) e interna (incoherencia
 * dentro de la propia ordenanza).
 */
class OrdenanzaVmp
{
    public const CLAVE = 'vmp';

    /** @var array{titulo: string, corto: string, boletin: string, url: string, revisado: string} */
    public const META = [
        'titulo' => 'Ordenança reguladora de l\'ús dels vehicles de mobilitat personal (VMP) al municipi de sa Pobla',
        'corto' => 'Ordenanza de VMP (patinetes)',
        'boletin' => 'BOIB núm. 176, de 25 de desembre de 2021',
        'url' => 'https://www.caib.es/eboibfront/pdf/ca/2021/176/1102895',
        'revisado' => '2026-12-19',
    ];

    /**
     * Estados que se remarcan (los demás no llevan aviso): estado => [etiqueta, explicación].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const AVISOS = [
        'contradiccion' => ['Contradice la normativa estatal', 'Choca con la normativa estatal vigente: manda la estatal.'],
        'interna' => ['Contradicción interna', 'Dos artículos de la propia ordenanza no cuadran entre sí.'],
        'desfasada' => ['Desfasada', 'Cita normas o requisitos que ya han cambiado.'],
    ];

    /**
     * Apartados de la ordenanza, en orden.
     *
     * @return list<array{id: string, seccion: string, titulo: string, texto: string, claves: list<string>, estado: string, contraste: string, referencia: string}>
     */
    /** @return list<array{boletin: string, que: string, url: string}> */
    public static function publicaciones(): array
    {
        return [['boletin' => self::META['boletin'], 'que' => 'Text original.', 'url' => self::META['url']]];
    }

    /** @return list<array{id: string, ambito: string, norma: string, titulo: string, texto: string, claves: list<string>, relacion: list<string>}> */
    public static function complemento(): array
    {
        return NormativaEstatalVmp::entradas();
    }

    /** @return list<string> */
    public static function atajos(): array
    {
        return ['casco', 'acera', 'edad', 'alcohol', 'auriculares', 'seguro', 'aparcar', 'velocidad', 'multa', 'paso de peatones'];
    }

    /**
     * Palabras equivalentes para el buscador (castellano, catalán y cómo se dice en la calle).
     *
     * @return list<list<string>>
     */
    public static function sinonimos(): array
    {
        return [
            ['casco', 'casc'], ['acera', 'vorera', 'voreres', 'aceras'], ['peatón', 'peatones', 'vianant', 'vianants', 'peatonal'],
            ['aparcar', 'aparcado', 'estacionar', 'estacionament', 'estacionamiento', 'aparcamiento'],
            ['multa', 'multas', 'sanción', 'sanciones', 'sanció', 'sancions', 'euros', 'importe'],
            ['patinete', 'patinet', 'vmp', 'vehículo de movilidad personal', 'vehicle de mobilitat personal'],
            ['edad', 'edat', 'menor', 'menores', 'menors', 'menor de edad', 'niño', 'niños'],
            ['móvil', 'mòbil', 'teléfono', 'dispositius mòbils'], ['auriculares', 'auriculars', 'cascos de música'],
            ['alcohol', 'alcoholemia', 'alcoholímetro', 'begut', 'borracho'], ['drogas', 'droga', 'drogues', 'estupefacientes'],
            ['seguro', 'assegurança', 'póliza', 'responsabilidad civil', 'responsabilitat civil'],
            ['velocidad', 'velocitat', 'km/h', 'radar', 'exceso'], ['luces', 'luz', 'llums', 'enllumenat', 'alumbrado'],
            ['chaleco', 'armilla', 'reflectante', 'reflectora'], ['frenos', 'freno', 'frens', 'frenada'], ['timbre', 'avís acústic'],
            ['perro', 'perros', 'animal', 'animales', 'animals', 'mascota'], ['calzada', 'calçada', 'carretera'],
            ['paso de peatones', 'passos de vianants', 'pas de vianants', 'cebra'], ['grúa', 'retirada', 'depósito', 'inmovilizar', 'inmovilización', 'immobilització'],
            ['dos personas', 'unipersonal', 'pasajero', 'acompañante'], ['trucado', 'manipulado', 'manipulats', 'prestaciones superiores'],
            ['empedrado', 'empedrats', 'adoquín'], ['fachada', 'fachadas', 'façanes'], ['denuncia', 'boletín', 'denunciat'],
            ['parque', 'parc', 'parcs', 'jardín', 'jardins', 'plaza', 'places'], ['padres', 'pares', 'tutores', 'tutors'],
        ];
    }

    public static function articulos(): array
    {
        $a = fn (string $id, string $seccion, string $titulo, string $texto, array $claves, string $estado, string $contraste, string $referencia = '') => compact('id', 'seccion', 'titulo', 'texto', 'claves', 'estado', 'contraste', 'referencia');
        $sA = 'A. Competència, objecte i àmbit d\'aplicació';
        $sB = 'B. Definició de VMP i vehicles exclosos';
        $sC = 'C. Circulació, ús i estacionament';
        $sD = 'D. Règim sancionador i responsabilitats';
        $sE = 'E. Disposició addicional';

        return [
            $a('1', $sA, 'Article 1. Competència',
                "L'Ajuntament de sa Pobla, en exercici de les competències municipals en matèria de trànsit, circulació de vehicles de motor i seguretat viària, que li atribueix la Llei reguladora de les bases de règim local, i en desenvolupament de la potestat reglamentària que aquesta li concedeix:\n1. Estableix les condicions de circulació i aparcament dels VMP en calçades, vies i espais urbans, voreres, parcs.\n2. Estableix les mesures de seguretat obligatòries per al seu ús, i les sancions corresponents quan s'incorri en infraccions d'aquesta ordenança.",
                ['competencia', 'ayuntamiento', 'ajuntament'], 'coincide',
                'Los municipios pueden regular por ordenanza el uso de las vías urbanas, incluidos los VMP.', 'Art. 7 del texto refundido de la Ley de Tráfico (RDL 6/2015)'),
            $a('2', $sA, 'Article 2. Objecte',
                "Aquesta ordenança té per objecte donar cabuda als diferents modes de mobilitat existents i regular les condicions de circulació i estacionament dels VMP a les vies i espais urbans del terme municipal de sa Pobla, així com la regulació d'altres usos i activitats en les vies i espais públics, fent compatible l'equitativa distribució dels diferents modes de mobilitat, amb la necessària fluïdesa del trànsit rodat i amb l'ús dels carrers per part dels vianants.\nPer aquest motiu l'Ordenança regula les normes de circulació i aparcament (si n'hi ha) dels VMP a les vies i espais urbans del terme municipal de sa Pobla.",
                ['objeto', 'objecte'], 'coincide', 'Sin observaciones.'),
            $a('3', $sA, 'Article 3. Àmbit d\'aplicació',
                "1. Les normes d'aquesta ordenança obliguen els titulars i les persones usuàries de les vies i dels espais lliures públics de titularitat municipal, i als de les vies privades de servitud o concurrència pública en el terme municipal de sa Pobla.\n2. Com a norma general, s'ha de donar prioritat als vianants, i també als que facin servir VMP, quan comparteixin espai amb vehicles de major grandària, perillositat o impacte.",
                ['ámbito', 'prioridad', 'peatones', 'vianants', 'preferencia'], 'coincide', 'Sin observaciones.'),
            $a('4', $sB, 'Article 4. Definició de vehicle de mobilitat personal',
                "Tal com avança la Instrucció de la DGT 2019-S-149 TV-108, els VMP són vehicles d'una o més rodes, dotats d'una sola plaça i propulsats exclusivament per motors elèctrics que poden proporcionar al vehicle una velocitat màxima per disseny compresa entre 6 i 25 km/h. Únicament poden estar equipats amb un seient o selló si estan dotats de sistema d'autoequilibratge.\nEls vehicles que no se cenyeixin a la definició de VMP queden exclosos d'aquesta ordenança i, per tant, es regeixen per les normes d'aplicació corresponents.",
                ['definición', 'patinete', 'patinet', 'velocidad', '25 km/h', 'DGT'], 'desfasada',
                'Cita la Instrucción DGT de 2019. Hoy la definición está en el Reglamento General de Vehículos (RD 970/2020) y los requisitos técnicos en el Manual de características de los VMP (DGT, 2022). Los VMP vendidos desde el 22/01/2024 deben tener certificado de circulación, y está previsto que desde el 22/01/2027 solo circulen VMP certificados (fecha a confirmar).',
                'RD 970/2020; Manual de características de los VMP (DGT)'),
            $a('5', $sB, 'Article 5. Vehicles que queden exclosos de ser considerats VMP',
                "• Vehicles sense sistema d'autoequilibratge i amb selló. Vehicles concebuts per a competició.\n• Vehicles per a persones amb mobilitat reduïda.\n• Vehicles amb una tensió de treball superior a 100VCC o 240VAC.\n• Vehicles inclosos en l'àmbit del Reglament (UE) N2 168/2013.\n• Bicicletes de pedaleig assistit.\n• Els vehicles que no superin la velocitat de 6 km/h tenen la consideració de juguetes. Les juguetes han de complir el Reial Decret 1205/2011, de 26 d'agost, pel que fa a la seva seguretat.",
                ['excluidos', 'exclosos', 'bicicleta', 'silla de ruedas', 'movilidad reducida', 'juguete', 'sillín'], 'coincide',
                'Las exclusiones coinciden con las del Reglamento General de Vehículos.', 'RD 970/2020'),
            $a('6.1', $sC, 'Article 6.1. Carrers empedrats',
                'Carrers empedrats: es permet la circulació de VMP a un màxim de 10 km/h, respectant la preferència dels vianants i deixant una distància mínima de dos metres respecte a aquests.',
                ['empedrado', 'empedrats', 'velocidad', '10 km/h', 'calles', 'distancia', 'peatones'], 'propia',
                'Límite propio del municipio para estas calles; los ayuntamientos pueden fijarlo.'),
            $a('6.2', $sC, 'Article 6.2. Calçades fins als 30 km/h',
                "Calçades fins als 30 km/h: es permet la circulació de VMP a una velocitat màxima de 25 km/h en el sentit senyalitzat de circulació i circulant com més a prop possible a la dreta de la calçada (podran fer-ho per l'esquerra quan les circumstàncies de la via no permeti anar pel costat dret o hagin de girar a l'esquerra).",
                ['calzada', 'calçada', 'velocidad', '25 km/h', '30 km/h', 'derecha', 'sentido'], 'coincide',
                'En la línea estatal: los VMP no pueden circular por travesías, vías interurbanas, autopistas, autovías ni túneles urbanos. La ordenanza no dice nada de carriles bici ni de calles de plataforma única.',
                'Art. 38 del Reglamento General de Circulación'),
            $a('7.1', $sC, 'Article 7.1. Voreres i zones de vianants',
                'Es prohibeix la circulació dels VMP per les voreres, places, parcs, jardins i altres espais públics dedicats exclusivament als vianants.',
                ['acera', 'voreres', 'aceras', 'plaza', 'parque', 'jardín', 'zona peatonal', 'prohibido'], 'coincide',
                'La norma estatal también prohíbe a los VMP circular por aceras y zonas peatonales.', 'Art. 121 del Reglamento General de Circulación'),
            $a('7.2', $sC, 'Article 7.2. Senyals',
                "Totes les persones usuàries dels VMP han d'obeir els senyals de circulació que estableixin una obligació o una prohibició, i han d'adaptar el seu comportament al missatge de la resta de senyals existents en les vies per les quals transiten o circulen.",
                ['señales', 'senyals', 'semáforo'], 'coincide', 'Sin observaciones.'),
            $a('7.3', $sC, 'Article 7.3. Edat mínima',
                "L'edat mínima permesa per circular amb un vehicle de mobilitat personal és de 16 anys.\nTambé podran circular amb VMP les persones menors de 16 anys que tinguin el carnet de ciclomotor (permís de conduir AM). No obstant això, les persones menors de 16 anys podran utilitzar els vehicles descrits fora de les zones de circulació en espais tancats al trànsit sota la responsabilitat de pares, mares i tutors, sempre que el vehicle sigui adequat a la seva edat, alçada i pes.",
                ['edad', 'edat', 'menores', 'menors', '16 años', 'AM', 'ciclomotor', 'niños'], 'contradiccion',
                'La normativa estatal fija una edad mínima de 15 años desde el 1/10/2026 (a confirmar en el BOE). La edad para conducir es competencia estatal: en caso de duda, manda la estatal y no los 16 años de la ordenanza.',
                'Reforma del Reglamento General de Circulación de 2026 (a confirmar)'),
            $a('7.4', $sC, 'Article 7.4. Diligència i passos de vianants',
                "S'ha de conduir amb la diligència i precaució necessàries per evitar danys propis o als altres, evitant posar en perill a la resta de persones usuàries de la via. En els passos de vianants, els conductors i les conductores han de baixar del VMP, i passar quan puguin ser vistos pels vehicles de la calçada.",
                ['paso de peatones', 'passos de vianants', 'bajar', 'baixar', 'cebra', 'precaución', 'diligencia'], 'estricta',
                'Obligar a bajarse en los pasos de peatones es más exigente que la norma estatal; en principio, válido.'),
            $a('7.5', $sC, 'Article 7.5. Preferència dels vianants',
                'Hauran de circular respectant la preferència dels vianants i, en les zones de trànsit rodat, la prioritat establerta mitjançant senyalització.',
                ['preferencia', 'peatones', 'vianants', 'prioridad'], 'coincide', 'Sin observaciones.'),
            $a('7.6', $sC, 'Article 7.6. Maniobres brusques',
                'No es pot fer cap maniobra brusca que afecti negativament la seva seguretat i la de les altres persones usuàries de la via.',
                ['maniobra', 'brusca', 'zigzag'], 'coincide', 'Sin observaciones.'),
            $a('7.7', $sC, 'Article 7.7. Distància a les façanes',
                "S'ha de circular mantenint dos metres de distància mínima respecte a la línia de façanes i accés als immobles.",
                ['fachadas', 'façanes', 'distancia', 'dos metros', 'portales'], 'interna',
                'Pide 2 m de distancia a las fachadas, pero el art. 7.1 ya prohíbe circular por la acera. Por la calzada casi nunca se va pegado a la fachada, así que la regla tiene poco sentido.'),
            $a('7.8', $sC, 'Article 7.8. Alcohol i drogues',
                "Els conductors no poden circular amb taxes d'alcohol superiors a les establertes reglamentàriament, ni sota els efectes de drogues.",
                ['alcohol', 'alcoholemia', 'drogas', 'drogues', 'prueba', 'tasa'], 'coincide',
                'Los conductores de VMP están sujetos a las mismas tasas y pruebas de alcohol y drogas que el resto.', 'Arts. 14 RDL 6/2015 y 20 del Reglamento General de Circulación'),
            $a('7.9', $sC, 'Article 7.9. Auriculars i mòbil',
                'No es pot circular amb auriculars, ni utilitzant dispositius mòbils.',
                ['auriculares', 'auriculars', 'móvil', 'mòbil', 'teléfono', 'cascos de música'], 'coincide',
                'La norma estatal también lo prohíbe a los conductores de VMP.', 'Art. 18 del Reglamento General de Circulación'),
            $a('7.10', $sC, 'Article 7.10. Ús unipersonal',
                "Només es permet l'ús unipersonal dels VMP.",
                ['dos personas', 'pasajero', 'acompañante', 'unipersonal'], 'coincide', 'Los VMP son de una sola plaza.'),
            $a('7.11', $sC, 'Article 7.11. Timbre, llums i frens',
                "Els VMP han de disposar d'un timbre o dispositiu d'avís acústic i d'enllumenat, a més de, almanco, elements reflectors i sistema de frenada, tot això degudament homologat.",
                ['timbre', 'luces', 'llums', 'frenos', 'frens', 'reflectantes', 'catadióptrico'], 'coincide',
                'Equipamiento en la línea del Manual de características de los VMP (DGT).'),
            $a('7.12', $sC, 'Article 7.12. Armilla reflectora',
                "És obligatori l'ús d'armilla o peça reflectora a una alçada suficient per a poder ser visibles (per sobre de la cintura).",
                ['chaleco', 'armilla', 'reflectante', 'prenda'], 'estricta',
                'La ordenanza lo exige siempre; la norma estatal lo pide sobre todo de noche o con poca visibilidad (a confirmar). Más exigente, en principio válido.'),
            $a('7.13', $sC, 'Article 7.13. Casc',
                "És obligatori l'ús de casc homologat.",
                ['casco', 'casc', 'homologado'], 'coincide',
                'El casco es obligatorio en toda España desde el 1/10/2026 (a confirmar en el BOE). La ordenanza ya lo pedía antes.'),
            $a('7.14', $sC, 'Article 7.14. Assegurança',
                "És obligatori als VMP que circulin per vies de la zona urbana que disposin d'una assegurança de responsabilitat civil general, en cas d'accident, per danys personals i materials a terceres persones.",
                ['seguro', 'assegurança', 'responsabilidad civil', 'accidente'], 'contradiccion',
                'Desde 2026 el seguro es obligatorio para todos los VMP (Ley 5/2025), no solo en zona urbana, y además hay que inscribirlos en el registro de la DGT (RD 52/2026, a confirmar). La ordenanza no habla del registro, y la multa por ir sin seguro la fija la ley estatal, no la ordenanza.',
                'Ley 5/2025 (seguro obligatorio de VMP)'),
            $a('7.15', $sC, 'Article 7.15. Animals',
                'Està prohibit circular portant animals, amb corretja o sense.',
                ['perro', 'animales', 'animals', 'correa', 'mascota'], 'estricta', 'Más exigente que la norma estatal; en principio, válido.'),
            $a('7.16', $sC, 'Article 7.16. Una sola mà',
                'Està prohibit conduir amb una sola mà.',
                ['una mano', 'mà', 'manillar'], 'estricta', 'Más exigente que la norma estatal; en principio, válido.'),
            $a('7.17', $sC, 'Article 7.17. Arrossegats',
                'En cap cas es permetrà que els VMP siguin arrossegats per altres vehicles.',
                ['arrastrado', 'arrossegats', 'remolcado', 'agarrado'], 'coincide', 'Sin observaciones.'),
            $a('8.1', $sC, 'Article 8.1. Estacionament a la calçada',
                'Els VMP només podran estacionar en els espais habilitats a aquest efecte a la calçada.',
                ['aparcar', 'estacionar', 'aparcamiento', 'calzada'], 'interna',
                'Dice que solo se puede aparcar en la calzada, pero el apartado 8.2 permite otros sitios, incluida la acera si no impide el paso.'),
            $a('8.2', $sC, 'Article 8.2. On estacionar i prohibicions',
                "Els VMP han d'estacionar, de preferència, en els llocs específicament destinats a aquesta finalitat o, si no n'hi ha, en estacionaments de bicicletes.\nEn cas de no haver-hi llocs en els voltants o si aquests llocs estan ocupats, poden estacionar en altres llocs de la via no prohibits per aquesta Ordenança, complint les regles específiques:\n1. Es prohibeix fermar-los als arbres, semàfors, bancs, contenidors, papereres, marquesines de transport i elements de mobiliari urbà quan es dificulti la destinació o funcionalitat d'aquests elements.\n2. Es prohibeix aparcar davant zones on hi hagi reserves d'aparcament per a persones amb mobilitat reduïda, de càrrega i descàrrega en la calçada o de servei públic, durant les hores de reserva, i en guals permanents.\n3. Es prohibeix l'estacionament en llocs reservats a altres persones usuàries o serveis.\n4. Es prohibeix l'estacionament a les voreres quan s'impedeixi el pas dels vianants.",
                ['aparcar', 'estacionar', 'bicicletas', 'árbol', 'farola', 'banco', 'vado', 'carga y descarga', 'minusválidos', 'acera'], 'interna',
                'Choca con el 8.1 (solo calzada). Conviene aplicar las prohibiciones concretas de este apartado.'),
            $a('9', $sC, 'Article 9. Immobilitzacions i retirada',
                "La immobilització i retirada dels VMP s'ha de fer d'acord amb algun dels següents punts:\n• Les condicions establertes per als vehicles en l'Ordenança municipal de circulació en el títol VIII.\n• RDL 6/2015, de 30 d'octubre, pel qual s'aprova el text refós de la Llei sobre trànsit, circulació de vehicles de motor i seguretat viària.\n• L'incompliment d'algun o alguns dels punts exposats en els articles 6, 7 i 8 de la present Ordenança Municipal.",
                ['inmovilizar', 'inmovilización', 'retirada', 'grúa', 'depósito'], 'propia',
                'Remite al título VIII de la Ordenanza municipal de circulación: comprobar que ese título existe y está vigente.', 'Arts. 104 y 105 RDL 6/2015'),
            $a('10', $sD, 'Article 10. Disposicions generals',
                "• Les accions i omissions contràries al que disposa aquesta Ordenança constitueixen infracció administrativa, i han de ser sancionades en els termes que preveu la legislació sobre trànsit, circulació de vehicles de motor i seguretat viària.\n• Les infraccions als preceptes regulats en aquesta Ordenança es classifiquen en lleus, greus i molt greus.",
                ['infracción', 'sanción', 'leve', 'grave', 'muy grave'], 'coincide', 'Misma clasificación que la ley estatal.', 'Art. 75 RDL 6/2015'),
            $a('11', $sD, 'Article 11. Determinació de la responsabilitat',
                "La responsabilitat per les infraccions que disposa aquesta Ordenança recau directament en la persona autora del fet susceptible d'infracció. En els casos d'infraccions comeses per persones menors de 18 anys, els pares, mares, tutors, acollidors i guardadors legals o de fet hauran de respondre solidàriament de la infracció comesa per la persona menor d'edat.",
                ['responsable', 'menores', 'padres', 'tutores', 'solidaria'], 'coincide',
                'La ley estatal también hace responder solidariamente a padres y tutores de los menores de 18 años.', 'Art. 82 RDL 6/2015'),
            $a('12', $sD, 'Article 12. Procediment sancionador',
                "La imposició de sancions per la comissió d'infraccions tipificades en aquesta Ordenança només pot acordar-se en virtut de procediment instruït d'acord amb el que disposa la legislació sobre trànsit, circulació de vehicles de motor i seguretat viària i les seves ordenances de desenvolupament, i, supletòriament, a la normativa de procediment administratiu comú.",
                ['procedimiento', 'expediente', 'sanción'], 'coincide', 'Sin observaciones.'),
            $a('13', $sD, 'Article 13. Infraccions lleus',
                "1. Circular sense mantenir la separació mínima de dos metres respecte als vianants, de manera que es perjudiqui o entorpeixi el trànsit normal.\n2. No respectar els llocs d'estacionament autoritzats per als VMP.\n3. Creuar un pas de vianants sense baixar de l'VMP.",
                ['leve', 'lleus', 'distancia', 'aparcar', 'paso de peatones'], 'coincide',
                'Multas leves de 80 €, dentro del máximo estatal de 100 €.', 'Art. 80 RDL 6/2015'),
            $a('14', $sD, 'Article 14. Infraccions greus',
                "1. Incomplir les normes establertes pel que fa a limitacions de velocitat, sempre que no es consideri infracció molt greu.\n2. Circular amb VMP sense tenir l'edat mínima permesa.\n3. Circular amb VMP usant auriculars o mòbil.\n4. Circular sense les mesures de seguretat establertes en aquesta Ordenança (timbre, sistema de frenada, casc homologat, llums, armilla i elements reflectants).\n5. Circular sense assegurança de responsabilitat civil.\n6. Circular per vies o zones prohibides, o per vies no autoritzades, en el cas de VMP destinats a oci o de repartiment de mercaderies.\n7. Circular de manera negligent, o amb una sola mà.\n8. Circular amb més d'una persona o portant animals.\n9. Circular sent estirat per un altre vehicle.",
                ['grave', 'greus', 'velocidad', 'edad', 'auriculares', 'móvil', 'casco', 'luces', 'chaleco', 'seguro', 'acera', 'negligente', 'animales'], 'contradiccion',
                'El exceso de velocidad (14.1) y la falta de seguro (14.5) los multa la ley estatal con sus propias cuantías: por velocidad, según cuánto se exceda el límite. Una multa fija de 200 € puede no coincidir. El resto, en la línea estatal (graves, 200 €).',
                'Art. 80 y anexo IV RDL 6/2015; Ley 5/2025'),
            $a('15', $sD, 'Article 15. Infraccions molt greus',
                "1. Circular excedint la velocitat màxima permesa en més d'un 50 per cent, en el cas de carrers empedrats aquest límit serà del 40 per cent.\n2. Circular amb taxes d'alcohol superiors a les permeses, o sota els efectes de drogues.\n3. Circular amb temeritat de manera que es posi en risc la mateixa seguretat o la de tercers.\n4. Circular amb VMP que ofereixen prestacions superiors a les establertes per als VMP, o que hagin estat manipulats per alterar-ne la velocitat o les característiques tècniques.",
                ['muy grave', 'molt greus', 'velocidad', 'alcohol', 'drogas', 'temeraria', 'manipulado', 'trucado'], 'contradiccion',
                'El 40 % de las calles empedradas es un umbral propio; la ley estatal gradúa la velocidad con su tabla. Un VMP trucado que supera los 25 km/h deja de ser VMP y puede tratarse como ciclomotor (permiso, matrícula y seguro).',
                'Anexo IV RDL 6/2015; RD 970/2020'),
            $a('16', $sD, 'Article 16. Sancions',
                "1. Les infraccions lleus se sancionaran amb multes de 80 euros.\n2. Les infraccions greus se sancionaran amb multes de 200 euros.\n3. Les infraccions molt greus se sancionaran amb multes de 500 euros, tret de les infraccions per circulació sota els efectes de l'alcohol (que seran de 500 o 1.000 € en funció de la taxa d'alcoholèmia) o de drogues (1.000 €), com passa amb la resta de vehicles, segons el Reial decret legislatiu 6/2015, de 30 d'octubre, pel qual s'aprova el text refós de la Llei sobre trànsit, circulació de vehicles de motor i seguretat viària, o normativa posterior que la substitueixi.",
                ['multa', 'sanción', 'euros', 'importe', '80', '200', '500', '1000'], 'contradiccion',
                'Leves, graves, alcohol y drogas, en la línea estatal. Lo que no cuadra son las multas fijas por velocidad y por ir sin seguro (ver arts. 14 y 15).',
                'Art. 80 RDL 6/2015'),
            $a('17', $sD, 'Article 17. Incoació de procediment sancionador',
                "El procediment sancionador s'ha d'incoar d'ofici per l'alcalde o la persona en qui delegui, d'acord amb la legislació aplicable, que tingui notícia dels fets que puguin constituir infraccions tipificades en aquesta Ordenança, per iniciativa pròpia o mitjançant denúncia dels agents encarregats del servei de vigilància de trànsit i control de la seguretat viària, o de qualsevol persona que tingui coneixement dels fets.\nNo obstant això, la denúncia formulada pels agents de l'autoritat encarregats del servei de vigilància del trànsit i notificada en l'acta al denunciat constitueix l'acte d'iniciació del procediment sancionador, amb caràcter general.",
                ['denuncia', 'boletín', 'alcalde', 'notificación', 'agentes'], 'coincide',
                'La denuncia notificada en el acto inicia el procedimiento, como en la ley estatal.', 'Art. 86 RDL 6/2015'),
            $a('DA', $sE, 'Disposició addicional',
                'Aquesta normativa municipal està supeditada, en tot cas, al que estableix per als VMP a la normativa europea, nacional i autonòmica vigent.',
                ['supletoria', 'normativa estatal', 'prevalece'], 'coincide',
                'Importante: allí donde la ordenanza choca con la normativa estatal, manda la estatal.'),
        ];
    }
}
