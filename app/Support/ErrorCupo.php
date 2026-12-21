<?php

namespace App\Support;

/**
 * El agente no tiene días de AP, vacaciones o compensación suficientes. A quien lo pone en nombre del agente
 * (administración o responsable del cuadrante) se le dice además que primero le aumente el cupo.
 */
class ErrorCupo extends ErrorNegocio
{
    /**
     * @param  string  $que  'AP' | 'vacaciones' | 'compensación'
     */
    public function __construct(string $mensaje, public string $que, public int $anio)
    {
        parent::__construct($mensaje);
    }

    /** Lo que se añade al mensaje para quien edita: dónde aumentar el cupo antes de poner esos días. */
    public function pista(): string
    {
        return $this->que === 'compensación'
            ? 'Para ponérselo, primero auméntale los días de compensación por año en su ficha (Policías).'
            : "Para ponérselos, primero auméntale el cupo de {$this->que} de {$this->anio} en su ficha (Policías).";
    }
}
