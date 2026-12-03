<?php

namespace Tests\Feature\FH;

use App\Models\FH\TipoDocumento;
use App\Models\FH\TipoIncidencia;
use App\Models\FH\Vacuna;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ExpedienteTest extends FhTestCase
{
    public function test_vacaciones_cuentan_dias_laborables_y_no_se_traslapan(): void
    {
        $this->como(6);
        $vac = TipoIncidencia::where('clave', 'VACACIONES')->value('id');
        $base = ['id_colaborador' => $this->diana()->id, 'id_tipo_incidencia' => $vac];

        // Lunes 2026-12-07 a domingo 2026-12-13 = 5 días laborables (sin horario: lunes a viernes)
        $r = $this->postJson('/api/fh/registrarIncidencia', $base + ['fecha_inicio' => '2026-12-07', 'fecha_fin' => '2026-12-13'])
            ->assertOk()->assertJsonPath('dias', 5)->json();

        $this->postJson('/api/fh/registrarIncidencia', $base + ['fecha_inicio' => '2026-12-11', 'fecha_fin' => '2026-12-15'])
            ->assertStatus(422);

        $this->putJson('/api/fh/cancelarIncidencia', ['id' => $r['id'], 'motivo_cancelacion' => 'Cambio de fechas'])
            ->assertOk()->assertJsonPath('estatus', 'CANCELADA');

        $this->postJson('/api/fh/registrarIncidencia', $base + ['fecha_inicio' => '2026-12-11', 'fecha_fin' => '2026-12-15'])->assertOk();
    }

    public function test_incapacidad_exige_folio(): void
    {
        $this->como(6);
        $this->postJson('/api/fh/registrarIncidencia', [
            'id_colaborador' => $this->diana()->id,
            'id_tipo_incidencia' => TipoIncidencia::where('clave', 'INCAPACIDAD')->value('id'),
            'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-03',
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'folio'));
    }

    public function test_horario_personalizado_cambia_el_conteo_de_dias(): void
    {
        $this->como(6);
        $dias = collect(range(1, 7))->map(fn ($d) => [
            'dia_semana' => $d, 'laborable' => $d <= 6, 'hora_entrada' => $d <= 6 ? '09:00' : null, 'hora_salida' => $d <= 6 ? '14:00' : null,
        ])->all();
        $this->putJson('/api/fh/asignarHorarioColaborador', ['id_colaborador' => $this->diana()->id, 'dias' => $dias])->assertOk();

        $this->postJson('/api/fh/registrarIncidencia', [
            'id_colaborador' => $this->diana()->id,
            'id_tipo_incidencia' => TipoIncidencia::where('clave', 'HOME_OFFICE')->value('id'),
            'fecha_inicio' => '2026-12-07', 'fecha_fin' => '2026-12-13',
        ])->assertOk()->assertJsonPath('dias', 6);
    }

    public function test_documentos_se_versionan_y_se_descargan_con_permiso(): void
    {
        Storage::fake('local');
        $this->como(6);
        $diana = $this->diana();
        $tipo = TipoDocumento::where('clave', 'CSF')->value('id');

        $this->post('/api/fh/subirDocumento', [
            'id_colaborador' => $diana->id, 'id_tipo_documento' => $tipo,
            'archivo' => UploadedFile::fake()->create('csf.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk();
        $nuevo = $this->post('/api/fh/subirDocumento', [
            'id_colaborador' => $diana->id, 'id_tipo_documento' => $tipo,
            'archivo' => UploadedFile::fake()->create('csf2.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk()->json();

        $this->assertSame(1, $diana->documentos()->where('vigente', true)->count());
        $this->assertSame(2, $diana->documentos()->count());

        $lista = collect($this->getJson("/api/fh/getDocumentosColaborador?id_colaborador={$diana->id}")->assertOk()->json());
        $this->assertFalse($lista->firstWhere('tipo.clave', 'CSF')['falta']);
        $this->assertTrue($lista->firstWhere('tipo.clave', 'ACTA_NAC')['falta']);

        $this->get("/api/fh/descargarDocumento?id={$nuevo['id']}")->assertOk()->assertDownload('csf2.pdf');

        $this->como(3); // Sofía (DIRECCION de DAF) no ve a Diana (Sistemas)
        $this->getJson("/api/fh/descargarDocumento?id={$nuevo['id']}")->assertStatus(403);

        $this->como(6);
        $this->post('/api/fh/subirDocumento', [
            'id_colaborador' => $diana->id, 'id_tipo_documento' => $tipo,
            'archivo' => UploadedFile::fake()->create('virus.exe', 10),
        ], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_avance_del_expediente(): void
    {
        $this->como(6);
        $antes = $this->getJson('/api/fh/getAvanceExpediente?id=' . $this->diana()->id)->assertOk()->json();
        $this->assertContains('Contrato', $antes['documentos_faltantes']);

        $this->putJson('/api/fh/marcarDocumento', [
            'id_colaborador' => $this->diana()->id,
            'id_tipo_documento' => TipoDocumento::where('clave', 'CONTRATO')->value('id'),
            'estatus' => 'NO_CUENTA',
        ])->assertOk();

        $despues = $this->getJson('/api/fh/getAvanceExpediente?id=' . $this->diana()->id)->json();
        $this->assertNotContains('Contrato', $despues['documentos_faltantes']);
        $this->assertGreaterThan($antes['porcentaje'], $despues['porcentaje']);
    }

    public function test_secciones_de_expediente_cursos_y_vacunas(): void
    {
        $this->como(6);
        $id = $this->diana()->id;
        $this->postJson('/api/fh/createExpedienteSeccion/cursos', [
            'id_colaborador' => $id, 'nombre' => 'Laravel avanzado', 'total_horas' => 20, 'fecha_inicio' => '2026-01-10',
        ])->assertOk();
        $this->getJson("/api/fh/getExpedienteSeccion/cursos?id_colaborador={$id}")->assertOk()->assertJsonCount(1);

        $vacuna = Vacuna::create(['clave' => 'INFL', 'nombre' => 'Influenza', 'dosis' => 1]);
        $this->postJson('/api/fh/createExpedienteSeccion/vacunas', [
            'id_colaborador' => $id, 'id_vacuna' => $vacuna->id, 'no_dosis' => 2, 'fecha_aplicacion' => '2026-10-01',
        ])->assertStatus(422);

        $this->getJson("/api/fh/getExpedienteSeccion/inexistente?id_colaborador={$id}")->assertStatus(404);
    }

    public function test_colaborador_captura_su_propio_cv_y_queda_en_bitacora(): void
    {
        $diana = $this->como(5);
        $r = $this->postJson('/api/fh/createExpedienteSeccion/educacion', [
            'id_colaborador' => $diana->id, 'institucion' => 'UNAM', 'carrera' => 'Ingeniería en Computación', 'estatus_titulo' => 'TITULADO',
        ])->assertOk()->json();

        $this->postJson('/api/fh/editarExpedienteSeccion/educacion', ['id' => $r['id'], 'cedula_profesional' => '1234567'])->assertOk();
        $curso = $this->postJson('/api/fh/createExpedienteSeccion/cursos', ['id_colaborador' => $diana->id, 'nombre' => 'React avanzado'])->assertOk()->json();
        $this->getJson("/api/fh/getExpedienteSeccion/educacion?id_colaborador={$diana->id}")->assertOk()->assertJsonPath('0.cedula_profesional', '1234567');

        $this->assertDatabaseHas('fh_bitacora', [
            'id_colaborador' => $diana->id, 'accion' => 'AGREGAR_EDUCACION', 'descripcion' => '(autoservicio)', 'id_usuario' => $diana->id,
        ]);
        $this->deleteJson('/api/fh/eliminarExpedienteSeccion/cursos', ['id' => $curso['id']])->assertOk();
    }

    public function test_autoservicio_no_alcanza_a_otros_ni_a_vacunas(): void
    {
        $vacuna = Vacuna::create(['clave' => 'INFL', 'nombre' => 'Influenza', 'dosis' => 1]);

        $this->como(5); // Diana
        $this->postJson('/api/fh/createExpedienteSeccion/educacion', ['id_colaborador' => $this->carlos()->id, 'institucion' => 'X'])
            ->assertStatus(403);
        $this->postJson('/api/fh/createExpedienteSeccion/vacunas', ['id_colaborador' => $this->diana()->id, 'id_vacuna' => $vacuna->id, 'no_dosis' => 1])
            ->assertStatus(403);
        $this->post('/api/fh/subirDocumento', ['id_colaborador' => $this->diana()->id], ['Accept' => 'application/json'])->assertStatus(403);

        $this->como(4); // Carlos (jefe de Diana) tampoco edita el CV de ella
        $this->postJson('/api/fh/createExpedienteSeccion/cursos', ['id_colaborador' => $this->diana()->id, 'nombre' => 'X'])->assertStatus(403);
    }

    public function test_seeder_agrega_permisos_nuevos_sin_tocar_lo_configurado(): void
    {
        $rol = \App\Models\FH\Rol::where('clave', 'COLABORADOR')->first();
        $incidencias = \App\Models\FH\Permiso::where('clave', 'incidencias.ver')->value('id');
        $rol->permisos()->updateExistingPivot($incidencias, ['alcance' => 'EQUIPO']); // cambio hecho desde el panel
        \App\Models\FH\Permiso::where('clave', 'cv.editar')->delete();              // como una instalación anterior

        $this->seed(\Database\Seeders\FhCatalogosBaseSeeder::class);

        $permisos = $rol->fresh()->permisos->pluck('pivot.alcance', 'clave');
        $this->assertSame('PROPIO', $permisos['cv.editar']);
        $this->assertSame('EQUIPO', $permisos['incidencias.ver']);
    }
}
