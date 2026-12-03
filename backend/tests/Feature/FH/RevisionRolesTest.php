<?php

namespace Tests\Feature\FH;

use App\Models\FH\Autorizacion;
use App\Models\FH\ColaboradorDocumento;
use App\Models\FH\FlujoAutorizacion;
use App\Models\FH\Incidencia;
use App\Models\FH\Rol;
use App\Models\FH\TipoDocumento;
use App\Models\FH\TipoIncidencia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Respuestas de Sistemas a los huecos del manual de roles (25/11/2026). */
class RevisionRolesTest extends FhTestCase
{
    private function tipo(string $clave): int
    {
        return TipoIncidencia::where('clave', $clave)->value('id');
    }

    public function test_1_al_activar_se_asigna_el_rol_colaborador(): void
    {
        $this->como(6);
        $alta = $this->postJson('/api/fh/createColaborador', [
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Ingreso', 'id_area' => $this->diana()->id_area,
            'id_puesto' => $this->diana()->id_puesto, 'id_jefe_inmediato' => $this->carlos()->id,
            'fecha_ingreso' => '2026-12-01', 'id_proyecto_principal' => $this->diana()->asignacionesVigentes()->value('id_proyecto'),
            'activar' => true,
        ])->assertOk()->json();

        $this->assertTrue(\App\Models\FH\Colaborador::find($alta['id'])->roles()->where('clave', 'COLABORADOR')->exists());
        foreach ([1, 2, 3, 4, 5, 6] as $id) {
            $this->assertTrue($this->persona($id)->roles()->where('clave', 'COLABORADOR')->exists(), "legacy {$id} sin rol Colaborador");
        }
    }

    public function test_2_director_general_ve_toda_su_empresa(): void
    {
        $this->como(1);
        $ids = collect($this->getJson('/api/fh/getColaboradores')->assertOk()->json('data'))->pluck('id');
        // Las 6 personas demo son de EMPA
        $this->assertCount(6, $ids);
        $this->getJson('/api/fh/getColaboradorPorId?id=' . $this->diana()->id)->assertOk()
            ->assertJsonPath('nss', null); // visible (sin dato), no oculto
        $this->getJson('/api/fh/getBitacoraColaborador?id=' . $this->diana()->id)->assertOk();
    }

    public function test_3_consulta_ve_el_expediente_pero_no_descarga_archivos(): void
    {
        Storage::fake('local');
        $this->como(6);
        $this->post('/api/fh/subirDocumento', [
            'id_colaborador' => $this->diana()->id,
            'id_tipo_documento' => TipoDocumento::where('clave', 'CSF')->value('id'),
            'archivo' => UploadedFile::fake()->create('csf.pdf', 50, 'application/pdf'),
        ])->assertOk();
        $doc = ColaboradorDocumento::firstOrFail();

        $consulta = $this->carlos();
        $consulta->roles()->sync([Rol::where('clave', 'CONSULTA')->value('id')]);
        $this->como(4);
        $this->getJson('/api/fh/getDocumentosColaborador?id_colaborador=' . $this->diana()->id)->assertOk();
        $this->get('/api/fh/descargarDocumento?id=' . $doc->id)->assertStatus(403);

        // Su jefe directo (rol JEFE) sí descarga
        $consulta->roles()->sync([Rol::where('clave', 'JEFE')->value('id')]);
        $this->como(4);
        $this->get('/api/fh/descargarDocumento?id=' . $doc->id)->assertOk();
    }

    public function test_4_quien_tiene_equipo_registra_vacaciones_y_home_office_de_su_equipo(): void
    {
        $this->como(4); // Carlos, gerente de Diana
        $this->postJson('/api/fh/registrarIncidencia', ['id_colaborador' => $this->diana()->id, 'id_tipo_incidencia' => $this->tipo('VACACIONES'),
            'fecha_inicio' => '2026-12-07', 'fecha_fin' => '2026-12-09'])->assertOk()->assertJsonPath('estatus', 'POR_AUTORIZAR');
        $this->postJson('/api/fh/registrarIncidencia', ['id_colaborador' => $this->diana()->id, 'id_tipo_incidencia' => $this->tipo('HOME_OFFICE'),
            'fecha_inicio' => '2026-12-21', 'fecha_fin' => '2026-12-21'])->assertOk();
        $this->postJson('/api/fh/registrarIncidencia', ['id_colaborador' => $this->carlos()->id, 'id_tipo_incidencia' => $this->tipo('VACACIONES'),
            'fecha_inicio' => '2026-12-14', 'fecha_fin' => '2026-12-15'])->assertOk();
        // Incapacidad no: la registra el director del área
        $this->postJson('/api/fh/registrarIncidencia', ['id_colaborador' => $this->diana()->id, 'id_tipo_incidencia' => $this->tipo('INCAPACIDAD'),
            'fecha_inicio' => '2026-12-22', 'fecha_fin' => '2026-12-22', 'folio' => 'X1'])->assertStatus(403);
        // Fuera de su equipo, tampoco
        $this->postJson('/api/fh/registrarIncidencia', ['id_colaborador' => $this->fernanda()->id, 'id_tipo_incidencia' => $this->tipo('VACACIONES'),
            'fecha_inicio' => '2026-12-07', 'fecha_fin' => '2026-12-07'])->assertStatus(403);
        $this->getJson('/api/fh/getTiposIncidenciaPermitidos?id_colaborador=' . $this->diana()->id)->assertJsonCount(2);

        // En el selector solo aparece su gente: él y Diana
        $nombres = collect($this->getJson('/api/fh/buscarColaboradores?permisos=incidencias.registrar,incidencias.equipo')->json())->pluck('id')->sort()->values()->all();
        $this->assertSame(collect([$this->carlos()->id, $this->diana()->id])->sort()->values()->all(), $nombres);

        $this->como(5); // Diana no tiene a nadie a su cargo
        $this->postJson('/api/fh/registrarIncidencia', ['id_colaborador' => $this->diana()->id, 'id_tipo_incidencia' => $this->tipo('VACACIONES'),
            'fecha_inicio' => '2026-12-28', 'fecha_fin' => '2026-12-28'])->assertStatus(403);
        $this->getJson('/api/fh/getTiposIncidenciaPermitidos?id_colaborador=' . $this->diana()->id)->assertOk()->assertJsonCount(0);
        $this->assertSame([], $this->getJson('/api/fh/buscarColaboradores?permisos=incidencias.registrar,incidencias.equipo')->json());
    }

    public function test_5_las_autoriza_el_director_del_area_sin_direccion_general(): void
    {
        $this->como(4); // Carlos registra las vacaciones de Diana
        $i = $this->postJson('/api/fh/registrarIncidencia', ['id_colaborador' => $this->diana()->id, 'id_tipo_incidencia' => $this->tipo('VACACIONES'),
            'fecha_inicio' => '2026-12-07', 'fecha_fin' => '2026-12-08'])->assertOk()->assertJsonPath('estatus', 'POR_AUTORIZAR')->json();
        $pasos = Autorizacion::where('tipo_tramite', 'INCIDENCIA')->where('id_tramite', $i['id'])->get();
        $this->assertCount(1, $pasos);
        $this->assertSame($this->mario()->id, (int) $pasos[0]->id_autorizador);

        $this->como(1); // la Dirección General ya no interviene
        $this->assertSame([], $this->getJson('/api/fh/getMisAutorizacionesPendientes')->json());
        $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $pasos[0]->id, 'autoriza' => true])->assertStatus(422);

        $this->como(2); // Mario, director de Sistemas
        $bandeja = $this->getJson('/api/fh/getMisAutorizacionesPendientes')->json();
        $this->assertSame('Vacaciones', $bandeja[0]['tramite']['tipo']['nombre']);
        $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $pasos[0]->id, 'autoriza' => true])
            ->assertOk()->assertJsonPath('estatus', 'AUTORIZADA');

        // Lo que registra el propio director queda autorizado
        $this->postJson('/api/fh/registrarIncidencia', ['id_colaborador' => $this->diana()->id, 'id_tipo_incidencia' => $this->tipo('INCAPACIDAD'),
            'fecha_inicio' => '2026-12-14', 'fecha_fin' => '2026-12-15', 'folio' => 'IMSS-1'])->assertOk()->assertJsonPath('estatus', 'AUTORIZADA');
        // Fuera de su dirección no registra
        $this->postJson('/api/fh/registrarIncidencia', ['id_colaborador' => $this->fernanda()->id, 'id_tipo_incidencia' => $this->tipo('HOME_OFFICE'),
            'fecha_inicio' => '2026-12-07', 'fecha_fin' => '2026-12-07'])->assertStatus(403);
    }

    public function test_5b_rechazo_libera_las_fechas(): void
    {
        $this->como(4);
        $base = ['id_colaborador' => $this->diana()->id, 'id_tipo_incidencia' => $this->tipo('HOME_OFFICE'), 'fecha_inicio' => '2026-12-07', 'fecha_fin' => '2026-12-07'];
        $i = $this->postJson('/api/fh/registrarIncidencia', $base)->assertOk()->json();
        $this->como(2);
        $paso = Autorizacion::where('tipo_tramite', 'INCIDENCIA')->where('id_tramite', $i['id'])->value('id');
        $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $paso, 'autoriza' => false, 'comentario' => 'Hay entrega'])
            ->assertOk()->assertJsonPath('estatus', 'RECHAZADA');
        $this->como(4);
        $this->postJson('/api/fh/registrarIncidencia', $base)->assertOk();
    }

    public function test_8_paso_por_rol_lo_responde_cualquiera_con_el_rol(): void
    {
        $rolDir = Rol::where('clave', 'DIRECTOR')->value('id');
        FlujoAutorizacion::where('tipo_tramite', 'INCIDENCIA')->delete();
        FlujoAutorizacion::create(['tipo_tramite' => 'INCIDENCIA', 'orden' => 1, 'tipo_autorizador' => 'ROL', 'id_rol' => $rolDir]);

        $this->como(6); // FH registra; el paso queda para cualquier DIRECTOR
        $i = $this->postJson('/api/fh/registrarIncidencia', ['id_colaborador' => $this->diana()->id, 'id_tipo_incidencia' => $this->tipo('VACACIONES'),
            'fecha_inicio' => '2026-12-07', 'fecha_fin' => '2026-12-07'])->assertOk()->json();

        $this->como(2);
        $this->assertCount(1, $this->getJson('/api/fh/getMisAutorizacionesPendientes')->json());
        $this->como(3); // Sofía también lo ve y lo responde
        $paso = $this->getJson('/api/fh/getMisAutorizacionesPendientes')->json('0.id');
        $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $paso, 'autoriza' => true])->assertOk();
        $this->assertSame(Incidencia::AUTORIZADA, Incidencia::find($i['id'])->estatus);
        $this->assertSame($this->sofia()->id, Autorizacion::find($paso)->id_respondio);
    }

    public function test_9_directores_ven_la_bitacora_de_su_direccion(): void
    {
        $this->como(2);
        $this->getJson('/api/fh/getBitacoraColaborador?id=' . $this->diana()->id)->assertOk();
        $this->getJson('/api/fh/getBitacoraColaborador?id=' . $this->fernanda()->id)->assertStatus(403);
        $this->como(4); // Gerente: no
        $this->getJson('/api/fh/getBitacoraColaborador?id=' . $this->diana()->id)->assertStatus(403);
    }

    public function test_el_seeder_aplica_la_revision_a_una_base_existente_una_sola_vez(): void
    {
        // Simula una base de la versión anterior: DIRECTOR sin bitácora, CONSULTA con descarga
        $dir = Rol::where('clave', 'DIRECTOR')->first();
        $bitacora = \App\Models\FH\Permiso::where('clave', 'bitacora.ver')->value('id');
        $dir->permisos()->detach($bitacora);
        \Illuminate\Support\Facades\DB::table('fh_bitacora')->where('accion', 'AJUSTE_DATOS_BASE')->delete();

        $this->seed(\Database\Seeders\FhCatalogosBaseSeeder::class);
        $this->assertTrue($dir->permisos()->where('clave', 'bitacora.ver')->exists());

        // Si después Sistemas se lo quita desde el panel, volver a correr el seeder no lo regresa
        $dir->permisos()->detach($bitacora);
        $this->seed(\Database\Seeders\FhCatalogosBaseSeeder::class);
        $this->assertFalse($dir->permisos()->where('clave', 'bitacora.ver')->exists());
    }
}
