<?php

namespace Tests\Feature\FH;

use App\Models\FH\Area;
use App\Models\FH\Colaborador;
use App\Models\FH\MotivoBaja;
use App\Models\FH\Proyecto;
use App\Models\FH\Puesto;

class ColaboradorTest extends FhTestCase
{
    public function test_alta_en_dos_tiempos_borrador_y_luego_activar(): void
    {
        $this->como(6);

        $r = $this->postJson('/api/fh/createColaborador', [
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Ingreso', 'correo' => 'nuevo@demo.test',
        ])->assertOk()->assertJsonPath('estatus', 'BORRADOR');
        $id = $r->json('id');

        $faltan = $this->putJson('/api/fh/activarColaborador', ['id' => $id])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->json('data');
        $this->assertEqualsCanonicalizing(['Área', 'Puesto', 'Fecha de ingreso', 'Proyecto principal', 'Jefe inmediato'], $faltan);

        $this->putJson('/api/fh/editarColaborador', [
            'id' => $id,
            'id_area' => Area::where('clave', 'DES')->first()->id,
            'id_puesto' => Puesto::where('clave', 'DEV')->value('id'),
            'id_jefe_inmediato' => $this->carlos()->id,
            'id_proyecto_principal' => Proyecto::where('clave', 'PRY-001')->value('id'),
            'fecha_ingreso' => '2026-11-24',
            'domicilio' => ['codigo_postal' => '03303', 'calle' => 'Calle Demo'],
        ])->assertOk();

        $this->putJson('/api/fh/activarColaborador', ['id' => $id])->assertOk()->assertJsonPath('estatus', 'ACTIVO');

        $c = Colaborador::find($id);
        $this->assertSame($this->carlos()->id, $c->id_jefe_inmediato);
        $this->assertNotNull($c->id_empresa, 'La empresa se deduce del área');
        $this->assertSame(100.0, $c->asignacionesVigentes()->first()->porcentaje);
        $this->assertDatabaseHas('fh_bitacora', ['id_colaborador' => $id, 'accion' => 'ALTA']);
    }

    public function test_valida_curp_y_duplicados(): void
    {
        $this->como(6);
        $this->postJson('/api/fh/createColaborador', [
            'nombre' => 'A', 'apellido_paterno' => 'B', 'curp' => 'NO-ES-CURP', 'correo' => 'dev@demo.test',
        ])->assertStatus(422)->assertJsonStructure(['data' => ['curp', 'correo']]);
    }

    public function test_no_permite_ciclos_en_la_jerarquia(): void
    {
        $this->como(6);
        $this->putJson('/api/fh/editarColaborador', ['id' => $this->laura()->id, 'id_jefe_inmediato' => $this->diana()->id])
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'ciclo'));

        $this->putJson('/api/fh/editarColaborador', ['id' => $this->carlos()->id, 'id_jefe_inmediato' => $this->carlos()->id])
            ->assertStatus(422);
    }

    public function test_cambio_de_jefe_deja_historial(): void
    {
        $this->como(6);
        $this->putJson('/api/fh/editarColaborador', ['id' => $this->diana()->id, 'id_jefe_inmediato' => $this->mario()->id])->assertOk();
        $this->assertSame(2, $this->diana()->historialJefes()->count());
        $this->assertSame(1, $this->diana()->historialJefes()->whereNull('fecha_fin')->count());
    }

    public function test_area_de_un_activo_cambia_solo_por_transferencia(): void
    {
        $this->como(6);
        $this->putJson('/api/fh/editarColaborador', ['id' => $this->diana()->id, 'id_area' => Area::where('clave', 'SOP')->value('id')])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'transferencia'));
    }

    public function test_baja_exige_reasignar_subordinados_y_cierra_todo(): void
    {
        $this->como(6);
        $motivo = MotivoBaja::where('clave', 'RENUNCIA')->value('id');
        $base = ['id' => $this->carlos()->id, 'fecha_baja' => '2026-11-30', 'id_motivo_baja' => $motivo];

        $this->putJson('/api/fh/bajaColaborador', $base)->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'subordinados'));

        $this->putJson('/api/fh/bajaColaborador', $base + ['id_jefe_reemplazo' => $this->mario()->id, 'recontratable' => true])
            ->assertOk()->assertJsonPath('estatus', 'BAJA');

        $this->assertSame($this->mario()->id, $this->diana()->id_jefe_inmediato);
        $this->assertSame(0, $this->carlos()->asignacionesVigentes()->count());
        $this->assertSame(0, Colaborador::activos()->where('id', $this->carlos()->id)->count());
    }

    public function test_organigrama_y_cadena_de_mando(): void
    {
        $this->como(5);
        $arbol = $this->getJson('/api/fh/getOrganigrama')->assertOk()->json();
        $this->assertCount(1, $arbol);
        $this->assertSame('Laura Directora General', $arbol[0]['nombre']);

        $this->como(6);
        $cadena = $this->getJson('/api/fh/getCadenaMando?id=' . $this->diana()->id)->assertOk()->json();
        $this->assertSame([$this->carlos()->id, $this->mario()->id, $this->laura()->id], array_column($cadena, 'id'));
    }

    public function test_catalogo_generico_clave_unica_por_empresa_direccion(): void
    {
        $this->como(6);
        $areaDes = Area::where('clave', 'DES')->first();

        $this->postJson('/api/fh/createCatalogo/areas', [
            'id_empresa_direccion' => $areaDes->id_empresa_direccion, 'clave' => 'DES', 'nombre' => 'Duplicada',
        ])->assertStatus(422);

        $this->postJson('/api/fh/createCatalogo/areas', [
            'id_empresa_direccion' => $areaDes->id_empresa_direccion, 'clave' => 'QA', 'nombre' => 'Calidad',
        ])->assertOk()->assertJsonPath('empresa_direccion.direccion.clave', 'DSDT');

        $this->getJson('/api/fh/getCatalogo/areas?search=Calid')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/fh/getCatalogo/no-existe')->assertStatus(404);
    }
}
