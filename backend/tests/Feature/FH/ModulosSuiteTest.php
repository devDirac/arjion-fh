<?php

namespace Tests\Feature\FH;

use App\Models\FH\Modulo;

/** Portal de la suite: qué módulos ve cada quien, enlaces con ?id= y accesos que asigna Factor Humano. */
class ModulosSuiteTest extends FhTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key_arjion' => 'clave-compartida-de-prueba']);
    }

    private function claves($respuesta): array
    {
        return collect($respuesta->json())->pluck('clave')->all();
    }

    private function modulo(string $clave): Modulo
    {
        return Modulo::where('clave', $clave)->firstOrFail();
    }

    public function test_por_omision_todos_ven_factor_humano_y_lo_que_viene_proximamente(): void
    {
        $this->como(5); // Diana, colaboradora
        $r = $this->getJson('/api/fh/getMisModulos')->assertOk();

        $this->assertSame(['fh', 'sgi', 'tareas', 'compras'], $this->claves($r));
        $tarjetas = collect($r->json())->keyBy('clave');
        $this->assertTrue($tarjetas['fh']['disponible']);
        $this->assertSame('/fh', $tarjetas['fh']['ruta']);
        $this->assertFalse($tarjetas['sgi']['disponible']);
        $this->assertSame('/sgi', $tarjetas['sgi']['ruta']);
        $this->assertSame('Próximamente', $tarjetas['compras']['motivo']);

        $sesion = $this->getJson('/api/fh/getSesion')->assertOk();
        $this->assertSame(['fh'], $sesion->json('usuario.modulos'));
    }

    public function test_factor_humano_asigna_sandbox_y_apm_y_el_enlace_lleva_el_id_cifrado(): void
    {
        $diana = $this->diana();
        $this->como(6); // Fernanda, Administradora de FH
        $this->postJson('/api/fh/asignarModulo', ['id_modulo' => $this->modulo('sandbox')->id, 'colaboradores' => [$diana->id]])
            ->assertOk()->assertJsonPath('agregados', 1);
        $this->postJson('/api/fh/asignarModulo', ['id_modulo' => $this->modulo('sandbox')->id, 'colaboradores' => [$diana->id]])
            ->assertOk()->assertJsonPath('agregados', 0); // repetir no duplica
        $this->putJson('/api/fh/guardarModulosColaborador', [
            'id_colaborador' => $diana->id,
            'modulos' => [$this->modulo('sandbox')->id, $this->modulo('apm')->id],
        ])->assertOk();

        $this->getJson('/api/fh/getColaboradoresModulo?id_modulo=' . $this->modulo('sandbox')->id)
            ->assertOk()->assertJsonPath('0.id', $diana->id)->assertJsonPath('0.asignado_por', 'Fernanda ' . $this->fernanda()->apellido_paterno);

        $this->como(5);
        $r = $this->getJson('/api/fh/getMisModulos')->assertOk();
        $tarjetas = collect($r->json())->keyBy('clave');
        $this->assertSame(['fh', 'sgi', 'sandbox', 'tareas', 'apm', 'compras'], $this->claves($r));
        $this->assertSame('https://apmdirac.com/', $tarjetas['apm']['url']);
        $this->assertTrue($tarjetas['apm']['externo']);

        $url = $tarjetas['sandbox']['url'];
        $this->assertStringStartsWith('/sandbox/app/sandbox?id=', $url); // mismo sitio: /sandbox
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame((string) $diana->legacy_id_usuario, descifrarTexto($q['id'], 'clave-compartida-de-prueba'));

        // Quitar el acceso
        $this->como(6);
        $this->postJson('/api/fh/quitarModulo', ['id_modulo' => $this->modulo('apm')->id, 'colaboradores' => [$diana->id]])
            ->assertOk()->assertJsonPath('quitados', 1);
        $this->como(5);
        $this->assertNotContains('apm', $this->claves($this->getJson('/api/fh/getMisModulos')));
    }

    public function test_sin_acceso_a_factor_humano_no_usa_su_api_pero_si_el_portal(): void
    {
        $fh = $this->modulo('fh');
        $this->como(6);
        $this->putJson('/api/fh/editarModulo', [...$fh->toArray(), 'acceso_general' => false])->assertOk();

        $this->como(5);
        $this->getJson('/api/fh/getIncidencias')->assertStatus(403);
        $this->getJson('/api/fh/getMisModulos')->assertOk();
        $this->assertSame([], $this->getJson('/api/fh/getSesion')->json('usuario.modulos'));

        // Asignado en lo particular, vuelve a entrar
        $this->como(6);
        $this->putJson('/api/fh/guardarModulosColaborador', ['id_colaborador' => $this->diana()->id, 'modulos' => [$fh->id]])->assertOk();
        $this->getJson('/api/fh/getColaboradores')->assertOk(); // quien administra los accesos nunca se queda fuera
        $this->como(5);
        $this->getJson('/api/fh/getIncidencias')->assertOk();
    }

    public function test_reglas_al_editar_modulos(): void
    {
        $this->como(6);
        $fh = $this->modulo('fh');
        $this->putJson('/api/fh/editarModulo', [...$fh->toArray(), 'estado' => 'INACTIVO'])->assertStatus(422);

        $compras = $this->modulo('compras');
        $this->putJson('/api/fh/editarModulo', [...$compras->toArray(), 'estado' => 'ACTIVO', 'url' => null])->assertStatus(422);
        $this->putJson('/api/fh/editarModulo', [...$compras->toArray(), 'estado' => 'ACTIVO', 'url' => 'no es url'])->assertStatus(422);
        $this->putJson('/api/fh/editarModulo', [...$compras->toArray(), 'estado' => 'ACTIVO', 'url' => 'ftp://x.com/a'])->assertStatus(422);
        $this->putJson('/api/fh/editarModulo', [...$compras->toArray(), 'estado' => 'ACTIVO', 'acceso_general' => true,
            'url' => 'https://10.0.8.45:7443/compras'])->assertOk();

        $this->como(5);
        $compras = collect($this->getJson('/api/fh/getMisModulos')->json())->firstWhere('clave', 'compras');
        $this->assertTrue($compras['disponible']);
        $this->assertStringStartsWith('https://10.0.8.45:7443/compras?id=', $compras['url']);

        // Inactivo: nadie lo ve
        $this->como(6);
        $sgi = $this->modulo('sgi');
        $this->putJson('/api/fh/editarModulo', [...$sgi->toArray(), 'estado' => 'INACTIVO'])->assertOk();
        $this->como(5);
        $this->assertNotContains('sgi', $this->claves($this->getJson('/api/fh/getMisModulos')));
    }

    public function test_solo_quien_tiene_el_permiso_administra_los_accesos(): void
    {
        $this->como(2); // Mario, director
        $this->getJson('/api/fh/getModulos')->assertStatus(403);
        $this->postJson('/api/fh/asignarModulo', ['id_modulo' => $this->modulo('apm')->id, 'colaboradores' => [$this->mario()->id]])
            ->assertStatus(403);

        $this->como(6);
        $this->getJson('/api/fh/getModulos')->assertOk()->assertJsonCount(6);
        $this->getJson('/api/fh/getModulosColaborador?id_colaborador=' . $this->mario()->id)
            ->assertOk()->assertJsonPath('0.clave', 'fh')->assertJsonPath('0.tiene_acceso', true);
    }
}
