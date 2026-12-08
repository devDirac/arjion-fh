<?php

namespace Tests\Feature\FH;

use App\Models\FH\Area;
use App\Models\FH\HistorialSueldo;

/** Sueldo con historial, búsqueda por varias palabras y alcance por cadena de mando (08/12/2026). */
class SueldosYAlcanceTest extends FhTestCase
{
    public function test_fh_cambia_el_sueldo_y_queda_el_historial(): void
    {
        $this->como(6);
        $diana = $this->diana();
        $this->putJson('/api/fh/editarColaborador', ['id' => $diana->id, 'sueldo_contrato' => 30000])->assertOk();

        $this->postJson('/api/fh/cambiarSueldoColaborador', [
            'id' => $diana->id, 'sueldo' => 35000, 'compensaciones' => 1500, 'fecha_inicio' => '2026-12-16', 'motivo' => 'Aumento anual',
        ])->assertOk()->assertJsonPath('motivo', 'Aumento anual');

        // Fecha anterior al sueldo vigente: no
        $this->postJson('/api/fh/cambiarSueldoColaborador', [
            'id' => $diana->id, 'sueldo' => 1, 'fecha_inicio' => '2020-01-01', 'motivo' => 'x',
        ])->assertStatus(422);

        $r = $this->getJson("/api/fh/getSueldosColaborador?id={$diana->id}")->assertOk()
            ->assertJsonPath('puede_cambiar', true);
        $this->assertEquals(35000, $r->json('vigente'));
        $historial = $r->json('historial');
        $this->assertSame('Aumento anual', $historial[0]['motivo']);
        $this->assertNull($historial[0]['fecha_fin']);
        $this->assertSame('2026-12-16', $historial[1]['fecha_fin']);
        $this->assertSame('Edición de datos generales', $historial[1]['motivo']);
        $this->assertEquals(35000, $diana->fresh()->sueldo_contrato);

        // Cada quien ve el suyo, pero no lo cambia; los demás sin permiso no lo ven
        $this->como(5);
        $this->getJson("/api/fh/getSueldosColaborador?id={$diana->id}")->assertOk()->assertJsonPath('puede_cambiar', false);
        $this->postJson('/api/fh/cambiarSueldoColaborador', [
            'id' => $diana->id, 'sueldo' => 99999, 'fecha_inicio' => '2026-12-20', 'motivo' => 'yo',
        ])->assertStatus(403);
        $this->getJson("/api/fh/getSueldosColaborador?id={$this->carlos()->id}")->assertStatus(403);
        $this->assertSame(2, HistorialSueldo::where('id_colaborador', $diana->id)->count());
    }

    public function test_buscar_con_nombre_y_apellidos(): void
    {
        $this->como(6);
        $ids = fn (string $t) => collect($this->getJson('/api/fh/getColaboradores?' . http_build_query(['search' => $t, 'estatus' => 'ACTIVO']))
            ->assertOk()->json('data'))->pluck('nombre_completo')->all();
        $this->assertSame(['Diana Desarrolladora Demo'], $ids('Diana Demo'));
        $this->assertSame(['Diana Desarrolladora Demo'], $ids('  diana   desarrolladora  demo '));
        $this->assertSame([], $ids('Diana Finanzas'));
    }

    public function test_el_director_ve_a_su_gente_aunque_este_en_otra_direccion(): void
    {
        // Diana (equipo de Carlos, que reporta a Mario) queda registrada en un área de Finanzas
        $contabilidad = Area::where('clave', 'CONT')->firstOrFail();
        $this->diana()->forceFill(['id_area' => $contabilidad->id])->save();

        $this->como(2);
        $nombres = collect($this->getJson('/api/fh/getColaboradores?estatus=ACTIVO')->assertOk()->json('data'))->pluck('nombre');
        $this->assertTrue($nombres->contains('Diana'));
        $this->getJson("/api/fh/getColaboradorPorId?id={$this->diana()->id}")->assertOk();

        // Sofía dirige Finanzas: ve a Diana por su área, no por cadena de mando
        $this->como(3);
        $this->assertTrue(collect($this->getJson('/api/fh/getColaboradores?estatus=ACTIVO')->json('data'))->pluck('nombre')->contains('Diana'));

        // Carlos (jefe) sigue viendo a su equipo
        $this->como(4);
        $this->assertTrue(collect($this->getJson('/api/fh/getColaboradores?estatus=ACTIVO')->json('data'))->pluck('nombre')->contains('Diana'));
    }
}
