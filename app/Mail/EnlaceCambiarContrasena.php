<?php

namespace App\Mail;

use App\Models\Policia;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo con el enlace para poner una contraseña nueva (caduca a los 60 minutos).
 */
class EnlaceCambiarContrasena extends Mailable
{
    public function __construct(public Policia $policia, public string $url, public int $minutos) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Cambiar la contraseña · Policía Local de Sa Pobla');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.enlace-cambiar-contrasena', text: 'mail.enlace-cambiar-contrasena-texto');
    }
}
