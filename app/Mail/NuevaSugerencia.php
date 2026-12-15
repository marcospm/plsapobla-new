<?php

namespace App\Mail;

use App\Models\Policia;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Aviso por correo a quien recibe el buzón de sugerencias. Si es anónima, $de dice «Anónimo».
 */
class NuevaSugerencia extends Mailable
{
    public function __construct(public Policia $destinatario, public string $de, public string $mensaje, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Nueva sugerencia de servicio · Policía Local de Sa Pobla');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.nueva-sugerencia', text: 'mail.nueva-sugerencia-texto');
    }
}
