<?php

namespace Tests\Feature\FH;

use App\Services\FH\CorreoService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProbarCorreoTest extends TestCase
{
    public function test_envia_correo_de_prueba(): void
    {
        Mail::fake();
        $this->assertSame(0, Artisan::call('fh:probar-correo', ['para' => 'ivan@dirac.mx']));
        $this->assertStringContainsString('Enviado a ivan@dirac.mx', Artisan::output());
        $this->assertSame(1, Artisan::call('fh:probar-correo', ['para' => 'no-es-correo']));
    }

    /** Plantilla: logo incrustado, contenido, botón y pie. */
    public function test_los_correos_salen_con_la_plantilla(): void
    {
        config(['mail.default' => 'array', 'fh.url_sistema' => 'https://10.0.8.45']);
        CorreoService::enviar('ivan@dirac.mx', 'Iván', 'Asunto', '<p>Hola Iván</p>', ['boton' => CorreoService::botonSistema()],
            fn ($m) => $m->attachData('x', 'a.txt'));

        $mensajes = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $mensajes);
        $correo = $mensajes[0]->getOriginalMessage();
        $html = $correo->getHtmlBody();
        $this->assertSame('Asunto', $correo->getSubject());
        $this->assertStringContainsString('<p>Hola Iván</p>', $html);
        $this->assertStringContainsString('src="cid:', $html);                 // logo incrustado
        $this->assertStringContainsString('href="https://10.0.8.45/fh"', $html); // botón: Factor Humano en la suite
        $this->assertStringContainsString(config('fh.correo_pie'), $html);
        $nombres = array_map(fn ($p) => $p->getFilename(), $correo->getAttachments());
        $this->assertContains('a.txt', $nombres);

        $previa = CorreoService::html('Asunto', '<p>Hola</p>');
        $this->assertStringContainsString('src="data:image/png;base64,', $previa);
    }
}
