<?php

namespace Tests\Feature\FH;

use App\Models\FH\Area;
use App\Models\FH\HistorialSueldo;

/** Sueldo con historial, búsqueda por varias palabras y alcance por cadena de mando (08/12/2026). */
class SueldosYAlcanceTest extends FhTestCase
{
    public function test_fh_solicita_el_cambio_de_sueldo_y_dg_lo_autoriza(): void
    {
        $this->como(6);
        $diana = $this->diana();

        // Factor Humano captura el sueldo en datos generales: queda en el historial
        $this->putJson('/api/fh/editarColaborador', ['id' => $diana->id, 'sueldo_contrato' => 30000])->assertOk();
        $this->assertSame('Captura de Factor Humano', HistorialSueldo::where('id_colaborador', $diana->id)->value('motivo'));

        $cs = $this->postJson('/api/fh/solicitarCambioSueldo', [
            'id' => $diana->id, 'sueldo' => 35000, 'compensaciones' => 1500, 'fecha_inicio' => now()->toDateString(), 'motivo' => 'Aumento anual',
        ])->assertOk()->assertJsonPath('estatus', 'PENDIENTE');
        $this->assertEquals(30000, $diana->fresh()->sueldo_contrato); // nada cambia hasta que autoricen

        // Un segundo trámite para la misma persona no
        $this->postJson('/api/fh/solicitarCambioSueldo', [
            'id' => $diana->id, 'sueldo' => 1, 'fecha_inicio' => now()->toDateString(), 'motivo' => 'x',
        ])->assertStatus(422);

        $r = $this->getJson("/api/fh/getSueldosColaborador?id={$diana->id}")->assertOk()->assertJsonPath('puede_cambiar', true);
        $this->assertSame('PENDIENTE', $r->json('solicitudes.0.estatus'));

        // Laura (Dirección General) lo ve en su bandeja y lo autoriza: se aplica al historial
        $this->como(1);
        $pendiente = collect($this->getJson('/api/fh/getMisAutorizacionesPendientes')->assertOk()->json())
            ->firstWhere('tipo_tramite', 'SUELDO');
        $this->assertSame('Aumento anual', $pendiente['tramite']['motivo']);
        $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $pendiente['id'], 'autoriza' => true])
            ->assertOk()->assertJsonPath('estatus', 'APLICADA');
        $this->assertEquals(35000, $diana->fresh()->sueldo_contrato);
        $this->assertSame(1, HistorialSueldo::where('id_colaborador', $diana->id)->whereNull('fecha_fin')->count());
        $this->assertSame(2, HistorialSueldo::where('id_colaborador', $diana->id)->count());

        // Con fecha futura: autorizado, se aplica hasta su fecha (comando diario)
        $this->como(6);
        $futuro = now()->addDays(10)->toDateString();
        $cs2 = $this->postJson('/api/fh/solicitarCambioSueldo', [
            'id' => $diana->id, 'sueldo' => 40000, 'fecha_inicio' => $futuro, 'motivo' => 'Promoción',
        ])->assertOk()->json();
        $this->como(1);
        $id = collect($this->getJson('/api/fh/getMisAutorizacionesPendientes')->json())->firstWhere('tipo_tramite', 'SUELDO')['id'];
        $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $id, 'autoriza' => true])->assertJsonPath('estatus', 'AUTORIZADA');
        $this->assertEquals(35000, $diana->fresh()->sueldo_contrato);
        $this->travelTo(now()->addDays(10));
        $this->artisan('fh:aplicar-transferencias')->assertSuccessful();
        $this->assertEquals(40000, $diana->fresh()->sueldo_contrato);
        $this->travelBack();

        // Rechazo: no cambia nada
        $this->como(6);
        $this->postJson('/api/fh/solicitarCambioSueldo', [
            'id' => $diana->id, 'sueldo' => 99999, 'fecha_inicio' => $futuro, 'motivo' => 'Error',
        ])->assertOk();
        $this->como(1);
        $id = collect($this->getJson('/api/fh/getMisAutorizacionesPendientes')->json())->firstWhere('tipo_tramite', 'SUELDO')['id'];
        $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $id, 'autoriza' => false, 'comentario' => 'No procede'])
            ->assertJsonPath('estatus', 'RECHAZADA');
        $this->assertEquals(40000, $diana->fresh()->sueldo_contrato);

        // Cada quien ve el suyo pero no lo solicita; otros sin permiso no lo ven
        $this->como(5);
        $this->getJson("/api/fh/getSueldosColaborador?id={$diana->id}")->assertOk()->assertJsonPath('puede_cambiar', false);
        $this->postJson('/api/fh/solicitarCambioSueldo', [
            'id' => $diana->id, 'sueldo' => 1, 'fecha_inicio' => $futuro, 'motivo' => 'yo',
        ])->assertStatus(403);
        $this->getJson("/api/fh/getSueldosColaborador?id={$this->carlos()->id}")->assertStatus(403);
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
