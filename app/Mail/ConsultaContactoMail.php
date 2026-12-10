<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ConsultaContactoMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $nombre,
        public ?string $empresa,
        public string $emailRemitente,
        public ?string $tipoConsulta,
        public string $mensaje,
    ) {}

    public function build(): self
    {
        return $this->subject('Nueva consulta desde gce.com.py')
            ->replyTo($this->emailRemitente, $this->nombre)
            ->view('emails.consulta-contacto');
    }
}
