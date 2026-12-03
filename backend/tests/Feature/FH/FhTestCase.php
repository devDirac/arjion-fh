<?php

namespace Tests\Feature\FH;

use App\Models\FH\Colaborador;
use Database\Seeders\FhCatalogosBaseSeeder;
use Database\Seeders\FhDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Datos demo (FhDemoSeeder), por legacy_id_usuario. Todos tienen además el rol COLABORADOR (se asigna al activar).
 *  1 Laura  – Directora General (DIRECTOR_GENERAL, empresa EMPA)   raíz
 *  2 Mario  – Director de Sistemas (DIRECTOR)     jefe: Laura   (director de Sistemas en EMPA y EMPB)
 *  3 Sofía  – Directora de Finanzas (DIRECTOR)    jefe: Laura   (directora de DAF)
 *  4 Carlos – Gerente de Desarrollo (JEFE)        jefe: Mario
 *  5 Diana  – Desarrolladora (COLABORADOR)        jefe: Carlos
 *  6 Fernanda – Factor Humano (ADMIN_FH)          jefe: Sofía
 */
abstract class FhTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fh.notificar_correo' => false]);
        $this->seed([FhCatalogosBaseSeeder::class, FhDemoSeeder::class]);
    }

    protected function persona(int $legacyId): Colaborador
    {
        return Colaborador::where('legacy_id_usuario', $legacyId)->firstOrFail();
    }

    protected function como(int $legacyId): Colaborador
    {
        $c = $this->persona($legacyId);
        Sanctum::actingAs($c);
        app()->forgetScopedInstances();
        return $c;
    }

    protected function laura(): Colaborador { return $this->persona(1); }
    protected function mario(): Colaborador { return $this->persona(2); }
    protected function sofia(): Colaborador { return $this->persona(3); }
    protected function carlos(): Colaborador { return $this->persona(4); }
    protected function diana(): Colaborador { return $this->persona(5); }
    protected function fernanda(): Colaborador { return $this->persona(6); }
}
