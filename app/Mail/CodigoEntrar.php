<?php

namespace App\Mail;

use App\Models\Policia;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo con el código para entrar desde un dispositivo nuevo.
 */
class CodigoEntrar extends Mailable
{
    public function __construct(public Policia $policia, public string $codigo, public int $minutos) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Código para entrar · Policía Local de Sa Pobla');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.codigo-entrar', text: 'mail.codigo-entrar-texto');
    }
}
