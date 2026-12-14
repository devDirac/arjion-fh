<?php

namespace Tests\Feature\FH;

use App\Jobs\EnviarCorreoMasivo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** En el servidor la cola es QUEUE_CONNECTION=database: las tablas deben existir. */
class ColaTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_cola_de_base_de_datos_acepta_trabajos(): void
    {
        config(['queue.default' => 'database']);
        EnviarCorreoMasivo::dispatch(1);
        $this->assertSame(1, DB::table('jobs')->count());
    }
}
