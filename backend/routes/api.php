<?php

use App\Http\Controllers\API\FH\CatalogoController;
use App\Http\Controllers\API\FH\ColaboradorController;
use App\Http\Controllers\API\FH\CorreoMasivoController;
use App\Http\Controllers\API\FH\DocumentoController;
use App\Http\Controllers\API\FH\ExpedienteController;
use App\Http\Controllers\API\FH\HorarioController;
use App\Http\Controllers\API\FH\ImportacionController;
use App\Http\Controllers\API\FH\IncidenciaController;
use App\Http\Controllers\API\FH\ModuloController;
use App\Http\Controllers\API\FH\MovimientoController;
use App\Http\Controllers\API\FH\RequisicionController;
use App\Http\Controllers\API\FH\SeguridadController;
use App\Http\Controllers\API\FH\SesionController;
use Illuminate\Support\Facades\Route;

/*
| Módulo de Factor Humano. Mismo estilo de rutas que Compras (verbo + entidad, en camelCase),
| pero todas protegidas con token de Sanctum, que se obtiene en iniciarSesion con el id cifrado de Arjion.
| Permisos: fh.permiso:<clave>; el alcance (propio, equipo, área, dirección, empresa, todo) se aplica en el controlador.
*/

Route::prefix('fh')->group(function () {
    /* SESIÓN */
    Route::post('iniciarSesion', [SesionController::class, 'iniciarSesion'])->middleware('throttle:20,1');
    Route::post('iniciarSesionUsuario', [SesionController::class, 'iniciarSesionUsuario'])->middleware('throttle:20,1');

    Route::middleware(['auth:sanctum', 'fh.password'])->group(function () {
        Route::get('getSesion', [SesionController::class, 'getSesion']);
        Route::post('cerrarSesion', [SesionController::class, 'cerrarSesion']);
        Route::put('cambiarMiPassword', [SesionController::class, 'cambiarMiPassword'])->middleware('throttle:10,1');

        /* SUITE: tarjetas del portal (cualquier usuario con sesión) */
        Route::get('getMisModulos', [ModuloController::class, 'getMisModulos']);

        /* FACTOR HUMANO: todo lo demás exige acceso al módulo (por defecto lo tienen todos; ver Accesos a módulos) */
        Route::middleware('fh.modulo:fh')->group(function () {

            /* CATÁLOGOS: empresas, direcciones, empresa-direccion, areas, niveles-jerarquicos, puestos, proyectos,
               ubicaciones, transportes, escolaridades, certificaciones, tipos-documento, vacunas, tipos-incidencia, motivos-baja */
            Route::get('getCatalogo/{catalogo}', [CatalogoController::class, 'getCatalogo']);
            Route::middleware('fh.permiso:catalogos.editar')->group(function () {
                Route::post('createCatalogo/{catalogo}', [CatalogoController::class, 'createCatalogo']);
                Route::put('editarCatalogo/{catalogo}', [CatalogoController::class, 'editarCatalogo']);
                Route::put('activarCatalogo/{catalogo}', [CatalogoController::class, 'activarCatalogo']);
                Route::put('desactivarCatalogo/{catalogo}', [CatalogoController::class, 'desactivarCatalogo']);
            });

            /* COLABORADORES */
            Route::get('getColaboradores', [ColaboradorController::class, 'getColaboradores'])->middleware('fh.permiso:colaboradores.ver');
            Route::get('getColaboradorPorId', [ColaboradorController::class, 'getColaboradorPorId'])->middleware('fh.permiso:colaboradores.ver');
            Route::get('getAvanceExpediente', [ColaboradorController::class, 'getAvanceExpediente'])->middleware('fh.permiso:colaboradores.ver');
            Route::get('getSubordinados', [ColaboradorController::class, 'getSubordinados'])->middleware('fh.permiso:colaboradores.ver');
            Route::get('getCadenaMando', [ColaboradorController::class, 'getCadenaMando'])->middleware('fh.permiso:colaboradores.ver');
            Route::get('getOrganigrama', [ColaboradorController::class, 'getOrganigrama'])->middleware('fh.permiso:organigrama.ver');
            Route::get('getSueldosColaborador', [ColaboradorController::class, 'getSueldosColaborador']);
            Route::post('solicitarCambioSueldo', [ColaboradorController::class, 'solicitarCambioSueldo'])->middleware('fh.permiso:colaboradores.editar');
            Route::put('cancelarCambioSueldo', [ColaboradorController::class, 'cancelarCambioSueldo'])->middleware('fh.permiso:colaboradores.editar');
            Route::get('getBitacoraColaborador', [ColaboradorController::class, 'getBitacoraColaborador'])->middleware('fh.permiso:bitacora.ver');
            Route::get('buscarCodigoPostal', [ColaboradorController::class, 'buscarCodigoPostal']);
            Route::get('buscarColaboradores', [ColaboradorController::class, 'buscarColaboradores']);
            Route::post('createColaborador', [ColaboradorController::class, 'createColaborador'])->middleware('fh.permiso:colaboradores.crear');
            Route::put('editarColaborador', [ColaboradorController::class, 'editarColaborador'])->middleware('fh.permiso:colaboradores.editar');
            Route::put('activarColaborador', [ColaboradorController::class, 'activarColaborador'])->middleware('fh.permiso:colaboradores.editar');
            Route::post('generarAccesoColaborador', [ColaboradorController::class, 'generarAccesoColaborador'])->middleware('fh.permiso:colaboradores.editar');
            Route::put('bajaColaborador', [ColaboradorController::class, 'bajaColaborador'])->middleware('fh.permiso:colaboradores.baja');

            /* FOTO (la ve cualquiera del módulo si el colaborador está activo; la cambia FH o el propio colaborador) */
            Route::get('getFotoColaborador', [ColaboradorController::class, 'getFotoColaborador']);
            Route::post('subirFotoColaborador', [ColaboradorController::class, 'subirFotoColaborador'])->middleware('fh.permiso:expediente.editar|cv.editar');
            Route::delete('eliminarFotoColaborador', [ColaboradorController::class, 'eliminarFotoColaborador'])->middleware('fh.permiso:expediente.editar|cv.editar');

            /* EXCEL: exportar padrón, plantilla e importación masiva */
            Route::get('exportarColaboradores', [ColaboradorController::class, 'exportarColaboradores'])->middleware('fh.permiso:colaboradores.exportar');
            Route::get('getPlantillaImportacion', [ImportacionController::class, 'getPlantillaImportacion'])->middleware('fh.permiso:colaboradores.crear');
            Route::post('importarColaboradores', [ImportacionController::class, 'importarColaboradores'])->middleware('fh.permiso:colaboradores.crear');

            /* DOCUMENTOS */
            Route::get('getDocumentosColaborador', [DocumentoController::class, 'getDocumentosColaborador'])->middleware('fh.permiso:expediente.ver');
            Route::get('descargarDocumento', [DocumentoController::class, 'descargarDocumento'])->middleware('fh.permiso:documentos.descargar');
            Route::get('getDocumentosPorVencer', [DocumentoController::class, 'getDocumentosPorVencer'])->middleware('fh.permiso:expediente.ver');
            Route::post('subirDocumento', [DocumentoController::class, 'subirDocumento'])->middleware('fh.permiso:expediente.editar');
            Route::put('marcarDocumento', [DocumentoController::class, 'marcarDocumento'])->middleware('fh.permiso:expediente.editar');
            Route::put('validarDocumento', [DocumentoController::class, 'validarDocumento'])->middleware('fh.permiso:documentos.validar');

            /* EXPEDIENTE: educacion, experiencia, certificaciones, idiomas, cursos, vacunas */
            Route::get('getExpedienteSeccion/{seccion}', [ExpedienteController::class, 'getExpedienteSeccion'])->middleware('fh.permiso:expediente.ver');
            // Constancias de cursos y certificaciones: las propias siempre; las de otros con documentos.descargar
            Route::get('descargarArchivoExpediente/{seccion}', [ExpedienteController::class, 'descargarArchivoExpediente']);
            // cv.editar = autoservicio del CV (el controlador limita a CV y cursos)
            Route::middleware('fh.permiso:expediente.editar|cv.editar')->group(function () {
                // POST también para editar porque puede llevar archivo (multipart)
                Route::post('createExpedienteSeccion/{seccion}', [ExpedienteController::class, 'createExpedienteSeccion']);
                Route::post('editarExpedienteSeccion/{seccion}', [ExpedienteController::class, 'editarExpedienteSeccion']);
                Route::delete('eliminarExpedienteSeccion/{seccion}', [ExpedienteController::class, 'eliminarExpedienteSeccion']);
            });

            /* HORARIOS */
            Route::get('getHorarios', [HorarioController::class, 'getHorarios']);
            Route::post('createHorario', [HorarioController::class, 'createHorario'])->middleware('fh.permiso:catalogos.editar');
            Route::put('editarHorario', [HorarioController::class, 'editarHorario'])->middleware('fh.permiso:catalogos.editar|expediente.editar');
            Route::put('asignarHorarioColaborador', [HorarioController::class, 'asignarHorarioColaborador'])->middleware('fh.permiso:expediente.editar');

            /* INCIDENCIAS: Home Office, vacaciones, incapacidades. Quedan por autorizar (flujo INCIDENCIA).
               Las registra el director del área (incidencias.registrar); las vacaciones, también el jefe (incidencias.equipo). */
            Route::get('getIncidencias', [IncidenciaController::class, 'getIncidencias']);
            Route::get('getTiposIncidenciaPermitidos', [IncidenciaController::class, 'getTiposIncidenciaPermitidos']);
            Route::get('descargarArchivoIncidencia', [IncidenciaController::class, 'descargarArchivoIncidencia']);
            Route::post('registrarIncidencia', [IncidenciaController::class, 'registrarIncidencia'])->middleware('fh.permiso:incidencias.registrar|incidencias.equipo');
            Route::put('cancelarIncidencia', [IncidenciaController::class, 'cancelarIncidencia']);

            /* ASIGNACIONES A PROYECTOS */
            Route::get('getAsignaciones', [MovimientoController::class, 'getAsignaciones'])->middleware('fh.permiso:asignaciones.ver');
            Route::post('asignarProyectoAdicional', [MovimientoController::class, 'asignarProyectoAdicional'])->middleware('fh.permiso:asignaciones.editar');
            Route::put('finalizarAsignacion', [MovimientoController::class, 'finalizarAsignacion'])->middleware('fh.permiso:asignaciones.editar');

            /* TRANSFERENCIAS Y AUTORIZACIONES */
            Route::post('solicitarTransferencia', [MovimientoController::class, 'solicitarTransferencia'])->middleware('fh.permiso:transferencias.solicitar');
            Route::get('getTransferencias', [MovimientoController::class, 'getTransferencias']);
            Route::get('getTransferenciaPorId', [MovimientoController::class, 'getTransferenciaPorId']);
            Route::put('cancelarTransferencia', [MovimientoController::class, 'cancelarTransferencia']);
            Route::get('getMisAutorizacionesPendientes', [MovimientoController::class, 'getMisAutorizacionesPendientes']);
            Route::put('responderAutorizacion', [MovimientoController::class, 'responderAutorizacion']);

            /* REQUISICIÓN DE PERSONAL: la ven quien la solicitó, quien autoriza, FH y requisiciones.ver según alcance */
            Route::get('getRequisiciones', [RequisicionController::class, 'getRequisiciones']);
            Route::get('getRequisicionPorId', [RequisicionController::class, 'getRequisicionPorId']);
            Route::post('createRequisicion', [RequisicionController::class, 'createRequisicion'])->middleware('fh.permiso:requisiciones.solicitar');
            Route::put('cancelarRequisicion', [RequisicionController::class, 'cancelarRequisicion']);
            Route::put('cambiarEstatusCandidato', [RequisicionController::class, 'cambiarEstatusCandidato']);
            Route::get('descargarCvCandidato', [RequisicionController::class, 'descargarCvCandidato']);
            Route::get('pdfRequisicion', [RequisicionController::class, 'pdfRequisicion']);
            Route::get('pdfNotificacionAlta', [RequisicionController::class, 'pdfNotificacionAlta']);
            Route::get('pdfSolicitudEmpleo', [RequisicionController::class, 'pdfSolicitudEmpleo']);
            Route::middleware('fh.permiso:requisiciones.atender')->group(function () {
                Route::post('createCandidato', [RequisicionController::class, 'createCandidato']);
                Route::put('guardarNotificacionAlta', [RequisicionController::class, 'guardarNotificacionAlta']);
                Route::post('altaDesdeCandidato', [RequisicionController::class, 'altaDesdeCandidato']);
            });

            /* ENVÍO MASIVO DE CORREOS */
            Route::middleware('fh.permiso:correos.enviar')->group(function () {
                Route::get('getDestinatariosCorreo', [CorreoMasivoController::class, 'getDestinatariosCorreo']);
                Route::post('enviarCorreoMasivo', [CorreoMasivoController::class, 'enviarCorreoMasivo']);
                Route::post('vistaPreviaCorreo', [CorreoMasivoController::class, 'vistaPreviaCorreo']);
                Route::get('getCorreosMasivos', [CorreoMasivoController::class, 'getCorreosMasivos']);
                Route::get('getCorreoMasivoPorId', [CorreoMasivoController::class, 'getCorreoMasivoPorId']);
                Route::put('reintentarCorreoMasivo', [CorreoMasivoController::class, 'reintentarCorreoMasivo']);
            });

            /* SEGURIDAD: roles, permisos, flujos, delegaciones */
            Route::get('getDelegaciones', [SeguridadController::class, 'getDelegaciones']);
            Route::post('createDelegacion', [SeguridadController::class, 'createDelegacion']);
            Route::put('cancelarDelegacion', [SeguridadController::class, 'cancelarDelegacion']);
            Route::middleware('fh.permiso:seguridad.administrar')->group(function () {
                Route::get('getPermisos', [SeguridadController::class, 'getPermisos']);
                Route::get('getRoles', [SeguridadController::class, 'getRoles']);
                Route::post('createRol', [SeguridadController::class, 'createRol']);
                Route::put('editarRol', [SeguridadController::class, 'editarRol']);
                Route::put('asignarRolesColaborador', [SeguridadController::class, 'asignarRolesColaborador']);
                Route::get('getFlujosAutorizacion', [SeguridadController::class, 'getFlujosAutorizacion']);
                Route::put('guardarFlujoAutorizacion', [SeguridadController::class, 'guardarFlujoAutorizacion']);
            });

            /* ACCESOS A MÓDULOS DE LA SUITE (Factor Humano, SGI, Sandbox, Tareas, APM, Compras) */
            Route::middleware('fh.permiso:modulos.asignar')->group(function () {
                Route::get('getModulos', [ModuloController::class, 'getModulos']);
                Route::put('editarModulo', [ModuloController::class, 'editarModulo']);
                Route::get('getColaboradoresModulo', [ModuloController::class, 'getColaboradoresModulo']);
                Route::post('asignarModulo', [ModuloController::class, 'asignarModulo']);
                Route::post('quitarModulo', [ModuloController::class, 'quitarModulo']);
                Route::get('getModulosColaborador', [ModuloController::class, 'getModulosColaborador']);
                Route::put('guardarModulosColaborador', [ModuloController::class, 'guardarModulosColaborador']);
            });
        });
    });
});
