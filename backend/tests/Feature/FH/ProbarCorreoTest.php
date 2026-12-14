<?php

namespace Tests\Feature\FH;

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
}
