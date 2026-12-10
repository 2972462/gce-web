<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Mail\ConsultaContactoMail;
use App\Rules\Recaptcha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ContactoController extends Controller
{
    public function enviar(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'empresa' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'tipo_consulta' => ['nullable', 'string', 'max:255'],
            'mensaje' => ['required', 'string', 'max:5000'],
            'sitio_web' => ['nullable', 'string'],
            'recaptcha_token' => [new Recaptcha],
        ], [
            'nombre.required' => 'Ingresa tu nombre.',
            'email.required' => 'Ingresa tu correo electronico.',
            'email.email' => 'Ingresa un correo electronico valido.',
            'mensaje.required' => 'Describe tu consulta.',
        ]);

        // Honeypot: un campo oculto que un humano nunca completa. Si viene
        // lleno, simulamos exito sin enviar nada, para no delatarle al bot
        // que fue detectado.
        if (filled($datos['sitio_web'] ?? null)) {
            return back()->with('contacto_enviado', true);
        }

        try {
            Mail::to(config('services.contacto.to'))->send(new ConsultaContactoMail(
                nombre: $datos['nombre'],
                empresa: $datos['empresa'] ?? null,
                emailRemitente: $datos['email'],
                tipoConsulta: $datos['tipo_consulta'] ?? null,
                mensaje: $datos['mensaje'],
            ));
        } catch (Throwable $e) {
            Log::error('Error enviando el correo de contacto: '.$e->getMessage());

            return back()->withInput()->withErrors([
                'mensaje' => 'No pudimos enviar tu consulta en este momento. Intenta nuevamente mas tarde.',
            ]);
        }

        return back()->with('contacto_enviado', true);
    }
}
