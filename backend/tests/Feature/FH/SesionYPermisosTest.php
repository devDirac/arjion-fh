<?php

namespace Tests\Feature\FH;

class SesionYPermisosTest extends FhTestCase
{
    public function test_inicia_sesion_con_id_cifrado_de_arjion_y_usa_el_token(): void
    {
        config(['app.key_arjion' => 'clave_de_prueba']);
        $cifrado = cifrarTexto('5', 'clave_de_prueba');

        $r = $this->postJson('/api/fh/iniciarSesion', ['id' => $cifrado])->assertOk();
        $this->assertSame('Diana Desarrolladora Demo', $r->json('usuario.nombre_completo'));
        $this->assertSame('PROPIO', $r->json('permisos')['colaboradores.ver']);

        $this->withToken($r->json('token'))->getJson('/api/fh/getSesion')
            ->assertOk()->assertJsonPath('usuario.id', $this->diana()->id);
    }

    public function test_id_cifrado_invalido_o_sin_token_responde_401(): void
    {
        config(['app.key_arjion' => 'clave_de_prueba']);
        $this->postJson('/api/fh/iniciarSesion', ['id' => cifrarTexto('5', 'otra_clave')])->assertStatus(401);
        $this->postJson('/api/fh/iniciarSesion', ['id' => 'cadena-mal-formada'])->assertStatus(401);
        $this->getJson('/api/fh/getColaboradores')->assertStatus(401)->assertJsonPath('success', false);
    }

    public function test_el_alcance_limita_el_padron_que_ve_cada_rol(): void
    {
        $ids = fn () => collect($this->getJson('/api/fh/getColaboradores')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        $this->como(5); // Diana: PROPIO
        $this->assertSame([$this->diana()->id], $ids());

        $this->como(4); // Carlos: EQUIPO = él + Diana
        $this->assertSame(collect([$this->carlos()->id, $this->diana()->id])->sort()->values()->all(), $ids());

        $this->como(2); // Mario: DIRECCION (Sistemas en EMPA) = Mario, Carlos, Diana
        $this->assertCount(3, $ids());

        $this->como(6); // Fernanda: TODO
        $this->assertCount(6, $ids());
    }

    public function test_no_puede_ver_el_expediente_de_alguien_fuera_de_su_alcance(): void
    {
        $this->como(5);
        $this->getJson('/api/fh/getColaboradorPorId?id=' . $this->laura()->id)->assertStatus(403);
    }

    public function test_datos_sensibles_solo_con_permiso(): void
    {
        $this->diana()->update(['sueldo_contrato' => 25000, 'nss' => '12345678901']);

        $this->como(4); // Carlos (JEFE) no tiene ver_sensibles
        $r = $this->getJson('/api/fh/getColaboradorPorId?id=' . $this->diana()->id)->assertOk();
        $this->assertArrayNotHasKey('sueldo_contrato', $r->json());
        $this->assertArrayNotHasKey('nss', $r->json());

        $this->como(5); // Diana ve los suyos
        $this->getJson('/api/fh/getColaboradorPorId?id=' . $this->diana()->id)->assertOk()->assertJsonPath('nss', '12345678901');
    }

    public function test_ruta_sin_permiso_responde_403(): void
    {
        $this->como(5);
        $this->postJson('/api/fh/createColaborador', ['nombre' => 'X', 'apellido_paterno' => 'Y'])->assertStatus(403);
        $this->postJson('/api/fh/createCatalogo/puestos', ['clave' => 'X', 'nombre' => 'Y'])->assertStatus(403);
    }

    public function test_directorio_para_selectores_sin_datos_sensibles(): void
    {
        $this->como(2); // Mario solo ve Sistemas en el padrón, pero en el directorio encuentra a Sofía
        $r = $this->getJson('/api/fh/buscarColaboradores?search=Sof')->assertOk()->json();
        $this->assertSame('Sofía Directora Finanzas', $r[0]['nombre_completo']);
        $this->assertSame(['id', 'nombre_completo', 'puesto', 'area'], array_keys($r[0]));
    }
}
