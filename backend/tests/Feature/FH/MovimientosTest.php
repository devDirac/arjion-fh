<?php

namespace Tests\Feature\FH;

use App\Models\FH\Area;
use App\Models\FH\Proyecto;
use App\Models\FH\Transferencia;
use Illuminate\Support\Carbon;

class MovimientosTest extends FhTestCase
{
    private function proyecto(string $clave): int
    {
        return Proyecto::where('clave', $clave)->value('id');
    }

    public function test_adicionales_y_principal_siempre_suman_100(): void
    {
        $this->como(6);
        $diana = $this->diana();

        $r = $this->postJson('/api/fh/asignarProyectoAdicional', [
            'id_colaborador' => $diana->id, 'id_proyecto' => $this->proyecto('PRY-001'), 'porcentaje' => 30,
        ])->assertOk()->json();
        $this->assertEquals([70, 30], array_column($r, 'porcentaje'));

        $this->postJson('/api/fh/asignarProyectoAdicional', [
            'id_colaborador' => $diana->id, 'id_proyecto' => $this->proyecto('PRY-002'), 'porcentaje' => 70,
        ])->assertStatus(422);

        $adicional = collect($r)->firstWhere('es_principal', false);
        $r = $this->putJson('/api/fh/finalizarAsignacion', ['id' => $adicional['id']])->assertOk()->json();
        $this->assertCount(1, $r);
        $this->assertEquals(100, $r[0]['porcentaje']);

        // Histórico: principal 100 -> 70 -> 100, más el adicional cerrado
        $this->assertCount(4, $this->getJson("/api/fh/getAsignaciones?id_colaborador={$diana->id}&historico=1")->json());
    }

    public function test_el_principal_no_se_finaliza_directo(): void
    {
        $this->como(6);
        $principal = $this->diana()->asignacionesVigentes()->first();
        $this->putJson('/api/fh/finalizarAsignacion', ['id' => $principal->id])->assertStatus(422);
    }

    /** Autoriza como Dirección General (Laura) el paso pendiente de la transferencia. */
    private function autorizaDireccionGeneral(int $idTransferencia): array
    {
        $this->como(1);
        $paso = collect($this->getJson('/api/fh/getMisAutorizacionesPendientes')->json())
            ->first(fn ($a) => $a['tipo_tramite'] === 'TRANSFERENCIA' && $a['id_tramite'] === $idTransferencia);
        $this->assertNotNull($paso, 'La Dirección General no tiene el paso pendiente');
        return $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $paso['id'], 'autoriza' => true])->assertOk()->json();
    }

    public function test_transferencia_en_su_propia_direccion_solo_espera_a_direccion_general(): void
    {
        // Mario dirige Sistemas: su firma de director que recibe es automática, pero falta la Dirección General
        $this->como(2);
        $t = $this->postJson('/api/fh/solicitarTransferencia', [
            'id_colaborador' => $this->diana()->id,
            'id_proyecto_destino' => $this->proyecto('PRY-002'),
            'fecha_efectiva' => Carbon::today()->toDateString(),
            'motivo' => 'Apoyo al proyecto sur',
        ])->assertOk()->assertJsonPath('estatus', 'PENDIENTE')->assertJsonPath('tipo', 'PROYECTO')
            ->assertJsonPath('autorizaciones.0.estatus', 'AUTORIZADA')->assertJsonPath('autorizaciones.1.estatus', 'PENDIENTE')->json();

        // Nada cambia hasta que autoriza la Dirección General
        $this->assertSame($this->proyecto('OC'), $this->diana()->asignacionesVigentes()->where('es_principal', true)->value('id_proyecto'));
        $this->assertSame('APLICADA', $this->autorizaDireccionGeneral($t['id'])['estatus']);
        $this->assertSame($this->proyecto('PRY-002'), $this->diana()->asignacionesVigentes()->where('es_principal', true)->value('id_proyecto'));
    }

    public function test_transferencia_parcial_reparte_el_tiempo_entre_proyectos(): void
    {
        $this->como(2);
        $base = ['id_colaborador' => $this->diana()->id, 'id_proyecto_destino' => $this->proyecto('PRY-002'),
            'fecha_efectiva' => Carbon::today()->toDateString(), 'motivo' => 'Medio tiempo al proyecto sur'];
        // No puede dejar al principal en 0, ni cambiar de área con una parte del tiempo
        $this->postJson('/api/fh/solicitarTransferencia', $base + ['porcentaje' => 100, 'id_area_destino' => Area::where('clave', 'CONT')->value('id')])
            ->assertOk(); // al 100 sí cambia de área
        Transferencia::query()->update(['estatus' => 'CANCELADA']);
        $this->postJson('/api/fh/solicitarTransferencia', $base + ['porcentaje' => 50, 'id_area_destino' => Area::where('clave', 'CONT')->value('id')])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'área'));

        $t = $this->postJson('/api/fh/solicitarTransferencia', $base + ['porcentaje' => 50])->assertOk()->json();
        $this->assertSame('APLICADA', $this->autorizaDireccionGeneral($t['id'])['estatus']);

        $vigentes = $this->diana()->asignacionesVigentes()->with('proyecto')->get()
            ->mapWithKeys(fn ($a) => [$a->proyecto->clave => [(float) $a->porcentaje, (bool) $a->es_principal]])->all();
        $this->assertEquals(['OC' => [50.0, true], 'PRY-002' => [50.0, false]], $vigentes);
    }

    public function test_transferencia_a_otra_direccion_la_autoriza_el_director_destino(): void
    {
        $contabilidad = Area::where('clave', 'CONT')->value('id');
        $fecha = Carbon::today()->addDays(10)->toDateString();

        $this->como(2);
        $t = $this->postJson('/api/fh/solicitarTransferencia', [
            'id_colaborador' => $this->diana()->id,
            'id_area_destino' => $contabilidad,
            'id_jefe_destino' => $this->sofia()->id,
            'sueldo_destino' => 28000,
            'fecha_efectiva' => $fecha,
            'motivo' => 'Reestructura',
        ])->assertOk()->assertJsonPath('estatus', 'PENDIENTE')->assertJsonPath('tipo', 'DIRECCION')->json();

        $this->assertSame($this->sofia()->id, $t['autorizaciones'][0]['id_autorizador']);

        // Una segunda solicitud para la misma persona no procede mientras haya una abierta
        $this->postJson('/api/fh/solicitarTransferencia', [
            'id_colaborador' => $this->diana()->id, 'id_area_destino' => Area::where('clave', 'SOP')->value('id'),
            'fecha_efectiva' => $fecha, 'motivo' => 'x',
        ])->assertStatus(422);

        // Carlos no es el autorizador
        $this->como(4);
        $this->putJson('/api/fh/responderAutorizacion', [
            'id_autorizacion' => $t['autorizaciones'][0]['id'], 'autoriza' => true,
        ])->assertStatus(422);

        $this->como(3);
        $bandeja = $this->getJson('/api/fh/getMisAutorizacionesPendientes')->assertOk()->json();
        $this->assertCount(1, $bandeja);
        $this->assertSame($t['id'], $bandeja[0]['tramite']['id']);

        $this->putJson('/api/fh/responderAutorizacion', [
            'id_autorizacion' => $bandeja[0]['id'], 'autoriza' => true, 'comentario' => 'De acuerdo',
        ])->assertOk()->assertJsonPath('estatus', 'PENDIENTE'); // falta la Dirección General
        $this->assertSame('AUTORIZADA', $this->autorizaDireccionGeneral($t['id'])['estatus']);

        // Fecha futura: se aplica con el comando diario
        $this->assertSame('Desarrollo', $this->diana()->area->nombre);
        Carbon::setTestNow(Carbon::today()->addDays(10));
        $this->artisan('fh:aplicar-transferencias')->assertSuccessful();
        Carbon::setTestNow();

        $diana = $this->diana();
        $this->assertSame('Contabilidad', $diana->area->nombre);
        $this->assertSame($this->sofia()->id, $diana->id_jefe_inmediato);
        $this->assertEquals(28000, $diana->sueldo_contrato);
        $this->assertSame('APLICADA', Transferencia::find($t['id'])->estatus);
    }

    public function test_rechazo_requiere_motivo(): void
    {
        $this->como(2);
        $t = $this->postJson('/api/fh/solicitarTransferencia', [
            'id_colaborador' => $this->diana()->id, 'id_area_destino' => Area::where('clave', 'CONT')->value('id'),
            'fecha_efectiva' => Carbon::today()->toDateString(), 'motivo' => 'x',
        ])->json();

        $this->como(3);
        $idAut = $t['autorizaciones'][0]['id'];
        $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $idAut, 'autoriza' => false])->assertStatus(422);
        $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $idAut, 'autoriza' => false, 'comentario' => 'Sin plaza'])
            ->assertOk()->assertJsonPath('estatus', 'RECHAZADA');
        $this->assertSame('Desarrollo', $this->diana()->area->nombre);
    }

    public function test_suplente_delegado_puede_autorizar(): void
    {
        $this->como(3);
        $this->postJson('/api/fh/createDelegacion', [
            'id_suplente' => $this->fernanda()->id,
            'fecha_inicio' => Carbon::today()->toDateString(),
            'fecha_fin' => Carbon::today()->addDays(5)->toDateString(),
        ])->assertOk();

        $this->como(2);
        $t = $this->postJson('/api/fh/solicitarTransferencia', [
            'id_colaborador' => $this->diana()->id, 'id_area_destino' => Area::where('clave', 'CONT')->value('id'),
            'fecha_efectiva' => Carbon::today()->toDateString(), 'motivo' => 'x',
        ])->json();

        $this->como(6);
        $bandeja = $this->getJson('/api/fh/getMisAutorizacionesPendientes')->json();
        $this->assertTrue($bandeja[0]['delegada']);
        $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $bandeja[0]['id'], 'autoriza' => true])
            ->assertOk()->assertJsonPath('estatus', 'PENDIENTE')
            ->assertJsonPath('autorizaciones.0.id_respondio', $this->fernanda()->id);
        $this->assertSame('APLICADA', $this->autorizaDireccionGeneral($t['id'])['estatus']);
    }

    public function test_quien_tiene_equipo_y_cambia_de_direccion_debe_dejar_reemplazo(): void
    {
        $this->como(6);
        $this->postJson('/api/fh/solicitarTransferencia', [
            'id_colaborador' => $this->carlos()->id, 'id_area_destino' => Area::where('clave', 'CONT')->value('id'),
            'fecha_efectiva' => Carbon::today()->toDateString(), 'motivo' => 'x',
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'subordinados'));
    }

    public function test_sin_permiso_no_solicita_transferencias(): void
    {
        $this->como(4);
        $this->postJson('/api/fh/solicitarTransferencia', [
            'id_colaborador' => $this->diana()->id, 'id_proyecto_destino' => $this->proyecto('PRY-002'),
            'fecha_efectiva' => Carbon::today()->toDateString(), 'motivo' => 'x',
        ])->assertStatus(403);
    }
}
