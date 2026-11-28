<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class MensajeContactoMail extends Mailable
{
    use Queueable, SerializesModels;

    public $datos;

    public function __construct($datos)
    {
        $this->datos = $datos;
    }

    public function build()
    {
        $asunto = $this->datos['asunto'] ?? 'Consulta general';

        return $this->subject('Nuevo Mensaje del Buzón: ' . $asunto)
                    ->view('emails.contacto');
    }
}