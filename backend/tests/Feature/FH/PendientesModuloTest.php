<?php

namespace Tests\Feature\FH;

use App\Models\FH\Colaborador;
use App\Models\FH\CorreoDestinatario;
use App\Models\FH\Requisicion;
use App\Models\FH\RequisicionCandidato;
use App\Services\FH\CorreoMasivoService;
use App\Services\FH\ExcelColaboradoresService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Requisición de personal, Excel, foto y envío masivo. */
class PendientesModuloTest extends FhTestCase
{
    /* ---------------- Requisición ---------------- */

    private function requisicion(array $extra = []): array
    {
        return $this->postJson('/api/fh/createRequisicion', $extra + [
            'id_area' => $this->diana()->id_area,
            'id_puesto' => $this->diana()->id_puesto,
            'id_proyecto' => $this->diana()->asignacionesVigentes()->value('id_proyecto'),
            'plazas' => 1, 'tipo_vacante' => 'NUEVA', 'temporalidad' => 'INDETERMINADO', 'lugar_trabajo' => 'Oficinas Reforma, piso 3',
            'sueldo_pretendido' => 25000, 'justificacion' => 'Nuevo proyecto de integración',
            'funciones' => 'Desarrollo de APIs en Laravel', 'id_jefe' => $this->carlos()->id, 'requiere_computo' => true,
        ])->assertOk()->json();
    }

    public function test_requisicion_completa_hasta_plaza_cubierta(): void
    {
        Storage::fake('local');
        $this->como(2); // Mario la solicita: su firma de director de área va en automático
        $r = $this->requisicion();
        $this->assertSame('REQ-' . now()->year . '-0001', $r['folio']);
        $this->assertSame('POR_AUTORIZAR', $r['estatus']);
        $this->assertSame('AUTORIZADA', $r['autorizaciones'][0]['estatus']);
        $this->assertSame('PENDIENTE', $r['autorizaciones'][1]['estatus']);

        // El área siempre es la del director, aunque mande otra
        $this->assertSame($this->mario()->id_area, $r['id_area']);
        $otra = $this->postJson('/api/fh/createRequisicion', ['id_area' => $this->fernanda()->id_area] + collect($r)->only([
            'id_puesto', 'plazas', 'tipo_vacante', 'temporalidad', 'sueldo_pretendido', 'justificacion', 'funciones'])->all())->assertOk()->json();
        $this->assertSame($this->mario()->id_area, $otra['id_area']);
        $this->putJson('/api/fh/cancelarRequisicion', ['id' => $otra['id'], 'motivo' => 'Prueba'])->assertOk();

        // Dirección General autoriza y ajusta el sueldo
        $this->como(1);
        $paso = $this->getJson('/api/fh/getMisAutorizacionesPendientes')->assertJsonPath('0.tipo_tramite', 'REQUISICION')->json('0.id');
        $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $paso, 'autoriza' => true, 'sueldo_autorizado' => 23000])
            ->assertOk()->assertJsonPath('estatus', 'AUTORIZADA')->assertJsonPath('sueldo_autorizado', '23000.00');

        // FH registra candidatos
        $this->como(6);
        $c1 = $this->post('/api/fh/createCandidato', ['id_requisicion' => $r['id'], 'nombre' => 'Ana', 'apellido_paterno' => 'Candidata',
            'correo' => 'ana@correo.test', 'cv' => UploadedFile::fake()->create('cv.pdf', 30, 'application/pdf')])->assertOk()->json();
        $c2 = $this->postJson('/api/fh/createCandidato', ['id_requisicion' => $r['id'], 'nombre' => 'Beto', 'apellido_paterno' => 'Candidato'])->assertOk()->json();
        $this->putJson('/api/fh/cambiarEstatusCandidato', ['id' => $c1['id'], 'estatus' => 'EN_ENTREVISTA'])->assertOk();

        // Quien solicitó selecciona; no puede seleccionar más que las plazas
        $this->como(2);
        $this->get('/api/fh/descargarCvCandidato?id=' . $c1['id'])->assertOk();
        $this->putJson('/api/fh/cambiarEstatusCandidato', ['id' => $c1['id'], 'estatus' => 'SELECCIONADO', 'comentario' => 'Buena entrevista'])->assertOk();
        $this->putJson('/api/fh/cambiarEstatusCandidato', ['id' => $c2['id'], 'estatus' => 'SELECCIONADO'])->assertStatus(422);
        $this->putJson('/api/fh/guardarNotificacionAlta', ['id' => $c1['id'], 'fecha_inicio_labores' => '2026-12-07', 'sueldo_base' => 23000])->assertStatus(403);

        // FH lo encuentra en "por dar de alta"
        $this->como(6);
        $this->getJson('/api/fh/getRequisiciones?por_alta=1')->assertJsonPath('total', 1)->assertJsonPath('data.0.por_alta_count', 1);
        // FH captura la notificación de alta, genera los PDF y da de alta
        $this->postJson('/api/fh/altaDesdeCandidato', ['id' => $c1['id']])->assertStatus(422); // falta la notificación
        $this->putJson('/api/fh/guardarNotificacionAlta', ['id' => $c1['id'], 'fecha_inicio_labores' => '2026-12-07',
            'sueldo_base' => 23000, 'compensacion' => 1500])->assertOk();
        $pdf = $this->get('/api/fh/pdfNotificacionAlta?id=' . $c1['id'])->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringStartsWith('%PDF', $this->get('/api/fh/pdfRequisicion?id=' . $r['id'])->assertOk()->getContent());

        $alta = $this->postJson('/api/fh/altaDesdeCandidato', ['id' => $c1['id'], 'fecha_inicio_labores' => '2026-12-07', 'sueldo_base' => 23000])
            ->assertOk()->assertJsonPath('estatus', 'BORRADOR')->json();
        $nuevo = Colaborador::find($alta['id']);
        $this->assertSame($this->carlos()->id, $nuevo->id_jefe_inmediato);
        $this->assertSame('2026-12-07', $nuevo->fecha_ingreso->toDateString());
        $this->assertSame('ana@correo.test', $nuevo->correo_personal);

        // Al activarlo, la plaza queda cubierta
        $this->putJson('/api/fh/activarColaborador', ['id' => $nuevo->id])->assertOk();
        $this->assertSame(RequisicionCandidato::CONTRATADO, RequisicionCandidato::find($c1['id'])->estatus);
        $this->assertSame(Requisicion::CUBIERTA, Requisicion::find($r['id'])->estatus);
        $this->assertStringStartsWith('%PDF', $this->get('/api/fh/pdfSolicitudEmpleo?id_colaborador=' . $nuevo->id)->assertOk()->getContent());
    }

    public function test_requisicion_visible_segun_alcance(): void
    {
        $this->como(2);
        $r = $this->requisicion();
        $this->como(6); // Factor Humano: todas
        $this->getJson('/api/fh/getRequisiciones')->assertJsonPath('total', 1);
        $this->como(1); // DG: toda la empresa
        $this->getJson('/api/fh/getRequisiciones')->assertJsonPath('total', 1);
        $this->como(3); // Sofía, otra dirección
        $this->getJson('/api/fh/getRequisiciones')->assertJsonPath('total', 0);
        $this->getJson('/api/fh/getRequisicionPorId?id=' . $r['id'])->assertStatus(403);
        $this->como(5); // Diana
        $this->getJson('/api/fh/getRequisiciones')->assertJsonPath('total', 0);
        $this->postJson('/api/fh/createRequisicion', [])->assertStatus(403);
    }

    public function test_requisicion_rechazada_por_direccion_general(): void
    {
        $this->como(2);
        $r = $this->requisicion();
        $this->como(1);
        $paso = $this->getJson('/api/fh/getMisAutorizacionesPendientes')->json('0.id');
        $this->putJson('/api/fh/responderAutorizacion', ['id_autorizacion' => $paso, 'autoriza' => false, 'comentario' => 'Sin presupuesto'])
            ->assertOk()->assertJsonPath('estatus', 'RECHAZADA');
        $this->como(6);
        $this->postJson('/api/fh/createCandidato', ['id_requisicion' => $r['id'], 'nombre' => 'X', 'apellido_paterno' => 'Y'])->assertStatus(422);
    }

    /* ---------------- Excel ---------------- */

    public function test_exportar_padron_respeta_alcance_y_datos_sensibles(): void
    {
        $this->como(6);
        $this->diana()->update(['curp' => 'DEDD900101MDFSMN09']);
        $resp = $this->get('/api/fh/exportarColaboradores')->assertOk();
        $libro = $this->leerXlsx($resp->streamedContent());
        $hoja = $libro->getActiveSheet()->toArray();
        $this->assertSame('No. de control', $hoja[0][0]);
        $this->assertContains('CURP', $hoja[0]);
        $this->assertCount(7, $hoja); // encabezado + 6

        $this->como(1); // DG: exporta su empresa
        $hoja = $this->leerXlsx($this->get('/api/fh/exportarColaboradores')->assertOk()->streamedContent())->getActiveSheet()->toArray();
        $this->assertCount(7, $hoja);
        $this->como(2); // Director sin permiso de exportar
        $this->get('/api/fh/exportarColaboradores')->assertStatus(403);
    }

    public function test_plantilla_e_importacion_con_revision_y_confirmacion(): void
    {
        $this->como(6);
        $plantilla = $this->leerXlsx($this->get('/api/fh/getPlantillaImportacion')->assertOk()->streamedContent());
        $this->assertSame(['Colaboradores', 'Catálogos', 'Instrucciones'], $plantilla->getSheetNames());
        $catalogo = $plantilla->getSheetByName('Catálogos')->toArray();
        $this->assertContains('EMPA/DSDT/DES', array_column($catalogo, 0));

        $encabezados = array_map(fn ($c) => $c[0], ExcelColaboradoresService::COLUMNAS);
        $fila = fn (array $v) => array_map(fn ($k) => $v[$k] ?? null, array_keys(ExcelColaboradoresService::COLUMNAS));
        $archivo = $this->xlsx([$encabezados,
            $fila(['nombre' => 'Elena', 'apellido_paterno' => 'Importada', 'correo' => 'elena@demo.test', 'area' => 'EMPA/DSDT/DES',
                'puesto' => 'DEV', 'proyecto_principal' => 'OC', 'jefe_inmediato' => 'gerente@demo.test', 'fecha_ingreso' => '01/12/2026',
                'genero' => 'f', 'nss' => '1234567890', 'codigo_postal' => '3100', 'colonia' => 'Centro']),
            $fila(['nombre' => 'Raúl', 'apellido_paterno' => 'Borrador', 'area' => 'EMPA/DSDT/DES']),
            $fila(['nombre' => 'Sin', 'apellido_paterno' => 'Datos', 'area' => 'NO/EXISTE', 'correo' => 'elena@demo.test', 'fecha_ingreso' => '31/02/2026']),
            $fila([]),
        ]);

        $rev = $this->post('/api/fh/importarColaboradores', ['archivo' => $archivo])->assertOk()->json();
        $this->assertSame([3, 2, 1, 0], [$rev['total'], $rev['validas'], $rev['con_errores'], $rev['creados']]);
        $this->assertSame(4, $rev['filas'][2]['fila']);
        $this->assertGreaterThanOrEqual(3, count($rev['filas'][2]['errores'])); // área, correo repetido, fecha
        $this->assertSame(0, Colaborador::where('apellido_paterno', 'Importada')->count());

        $ok = $this->post('/api/fh/importarColaboradores', ['archivo' => $archivo, 'confirmar' => 1, 'activar' => 1])->assertOk()->json();
        $this->assertSame([2, 1], [$ok['creados'], $ok['activados']]);
        $elena = Colaborador::where('correo', 'elena@demo.test')->firstOrFail();
        $this->assertSame(['ACTIVO', 'F', '01234567890', '03100'], [$elena->estatus, $elena->genero, $elena->nss, $elena->domicilio->codigo_postal]);
        $this->assertSame($this->carlos()->id, $elena->id_jefe_inmediato);
        $this->assertStringContainsString('borrador', $ok['filas'][1]['advertencias'][0]);
        $this->assertSame('BORRADOR', Colaborador::where('apellido_paterno', 'Borrador')->value('estatus'));
    }

    /* ---------------- Foto ---------------- */

    public function test_foto_la_sube_fh_o_el_propio_colaborador(): void
    {
        Storage::fake('local');
        $this->como(5); // Diana, autoservicio
        $this->post('/api/fh/subirFotoColaborador', ['id_colaborador' => $this->diana()->id,
            'foto' => UploadedFile::fake()->image('yo.png', 900, 600)])->assertOk()->assertJsonPath('tiene_foto', true);
        $ruta = $this->diana()->foto_path;
        Storage::disk('local')->assertExists($ruta);
        [$ancho, $alto] = getimagesizefromstring(Storage::disk('local')->get($ruta));
        $this->assertSame([512, 512], [$ancho, $alto]);

        $this->post('/api/fh/subirFotoColaborador', ['id_colaborador' => $this->carlos()->id,
            'foto' => UploadedFile::fake()->image('otro.png')])->assertStatus(403);

        $this->como(3); // cualquiera la ve (directorio)
        $this->get('/api/fh/getFotoColaborador?id=' . $this->diana()->id)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->getJson('/api/fh/getFotoColaborador?id=' . $this->carlos()->id)->assertStatus(404);

        $this->como(6);
        $this->deleteJson('/api/fh/eliminarFotoColaborador', ['id_colaborador' => $this->diana()->id])->assertOk();
        Storage::disk('local')->assertMissing($ruta);
    }

    /* ---------------- Correos ---------------- */

    public function test_envio_masivo_con_variables_y_estatus_por_destinatario(): void
    {
        Mail::fake();
        Storage::fake('local');
        $this->diana()->update(['correo' => null]);
        $this->como(6);
        $prev = $this->getJson('/api/fh/getDestinatariosCorreo?' . http_build_query(['filtros' => ['id_area' => $this->diana()->id_area]]))
            ->assertOk()->json();
        $this->assertSame([3, 1], [$prev['total'], $prev['sin_correo']]); // Mario, Carlos, Diana

        $this->post('/api/fh/enviarCorreoMasivo', [
            'asunto' => 'Hola {nombre}',
            'cuerpo' => '<p onclick="x()">Estimado(a) {nombre_completo}, área {area}</p><script>alert(1)</script>',
            'filtros' => json_encode(['id_area' => $this->diana()->id_area]),
            'adjuntos' => [UploadedFile::fake()->create('aviso.pdf', 20, 'application/pdf')],
        ])->assertOk()->assertJsonPath('total', 3);

        $correo = \App\Models\FH\CorreoMasivo::firstOrFail();
        $this->assertStringNotContainsString('script', $correo->cuerpo_html);
        $this->assertStringNotContainsString('onclick', $correo->cuerpo_html);
        $this->assertSame('TERMINADO', $correo->estatus);
        $this->assertSame([2, 1], [$correo->enviados, $correo->errores]);
        $this->assertSame(1, CorreoDestinatario::where('estatus', 'SIN_CORREO')->count());
        $this->assertSame('Estimado(a) Mario Director Sistemas, área Desarrollo',
            strip_tags(CorreoMasivoService::personalizar('<p>Estimado(a) {nombre_completo}, área {area}</p>', $this->mario(), true)));

        $this->getJson('/api/fh/getCorreoMasivoPorId?id=' . $correo->id)->assertOk()->assertJsonPath('destinatarios.0.estatus', 'SIN_CORREO');
        $this->como(2);
        $this->getJson('/api/fh/getCorreosMasivos')->assertStatus(403);
    }

    private function leerXlsx(string $contenido): Spreadsheet
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $contenido);
        return IOFactory::load($tmp);
    }

    private function xlsx(array $filas): UploadedFile
    {
        $libro = new Spreadsheet();
        $libro->getActiveSheet()->setTitle('Colaboradores')->fromArray($filas, null, 'A1', true);
        $tmp = tempnam(sys_get_temp_dir(), 'imp') . '.xlsx';
        (new Xlsx($libro))->save($tmp);
        return new UploadedFile($tmp, 'importacion.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
