<?php

namespace Tests\Feature\Public;

use App\Mail\ConsultaContactoMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactoTest extends TestCase
{
    use RefreshDatabase;

    private function datosValidos(array $overrides = []): array
    {
        return array_merge([
            'nombre' => 'Antonio Rodriguez',
            'empresa' => 'GCE',
            'email' => 'antonio@example.com',
            'tipo_consulta' => 'Otro',
            'mensaje' => 'Necesito una cotizacion.',
            'sitio_web' => '',
            'recaptcha_token' => 'token-de-prueba',
        ], $overrides);
    }

    public function test_requiere_nombre_email_y_mensaje(): void
    {
        config(['services.recaptcha.secret_key' => null]);

        Mail::fake();

        $this->post(route('publico.contacto.enviar'), $this->datosValidos([
            'nombre' => '',
            'email' => '',
            'mensaje' => '',
        ]))->assertSessionHasErrors(['nombre', 'email', 'mensaje']);

        Mail::assertNothingSent();
    }

    public function test_sin_secret_key_configurada_el_recaptcha_se_omite_y_se_envia_el_correo(): void
    {
        config(['services.recaptcha.secret_key' => null, 'services.contacto.to' => 'destino@example.com']);

        Mail::fake();

        $this->post(route('publico.contacto.enviar'), $this->datosValidos())
            ->assertSessionDoesntHaveErrors()
            ->assertSessionHas('contacto_enviado', true);

        Mail::assertSent(ConsultaContactoMail::class, function (ConsultaContactoMail $mail) {
            return $mail->hasTo('destino@example.com')
                && $mail->nombre === 'Antonio Rodriguez'
                && $mail->emailRemitente === 'antonio@example.com';
        });
    }

    public function test_recaptcha_rechazado_no_envia_el_correo(): void
    {
        config(['services.recaptcha.secret_key' => 'secret-de-prueba']);

        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => false]),
        ]);

        Mail::fake();

        $this->post(route('publico.contacto.enviar'), $this->datosValidos())
            ->assertSessionHasErrors('recaptcha_token');

        Mail::assertNothingSent();
    }

    public function test_el_honeypot_completo_simula_exito_sin_enviar_correo(): void
    {
        config(['services.recaptcha.secret_key' => null]);

        Mail::fake();

        $this->post(route('publico.contacto.enviar'), $this->datosValidos([
            'sitio_web' => 'http://spam.example.com',
        ]))
            ->assertSessionDoesntHaveErrors()
            ->assertSessionHas('contacto_enviado', true);

        Mail::assertNothingSent();
    }

    public function test_un_error_al_enviar_muestra_un_mensaje_amigable(): void
    {
        config(['services.recaptcha.secret_key' => null]);

        Mail::shouldReceive('to')
            ->once()
            ->andThrow(new \RuntimeException('smtp caido'));

        $this->post(route('publico.contacto.enviar'), $this->datosValidos())
            ->assertSessionHasErrors('mensaje');
    }
}
