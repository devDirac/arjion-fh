# Arjion · Factor Humano (API)

Backend del nuevo módulo de Factor Humano de Arjion V12.26. Laravel 12 + Sanctum + MySQL 8, con las mismas convenciones que `compras-arjion-back`.

## Instalación

```bash
composer install
cp .env.example .env          # configurar DB_*, DB_*_ARJION y KEY_SECRET
php artisan key:generate
php artisan migrate
php artisan db:seed           # permisos, roles, flujos y catálogos base (en local agrega datos demo)
php artisan test              # 54 pruebas de los flujos principales
```

Cron del servidor (aplica transferencias autorizadas en su fecha efectiva):

```
* * * * * cd /ruta/fh-arjion-back && php artisan schedule:run >> /dev/null 2>&1
```

## Probar en local sin front

```bash
php artisan serve                  # http://127.0.0.1:8000
php artisan fh:token 6             # token e id cifrado de un usuario demo (solo APP_ENV=local)
```

Importa `docs/FH-Arjion.postman_collection.json` en Postman, pega el token en la variable `token` de la colección
y prueba. Los ejemplos usan los ids de los datos demo (`php artisan migrate:fresh --seed` los regenera).

| legacy_id_usuario | Usuario demo | Rol | Qué ve |
| --- | --- | --- | --- |
| 1 | `laura` · Directora General | DIRECTOR_GENERAL | toda la empresa EMPA; autoriza requisiciones y transferencias |
| 2 | `mario` · Director de Sistemas | DIRECTOR | Sistemas; registra incidencias y autoriza las de su gente; solicita transferencias y requisiciones de su área |
| 3 | `sofia` · Directora de Finanzas | DIRECTOR | Finanzas; autoriza lo que llega a su dirección |
| 4 | `carlos` · Gerente de Desarrollo | JEFE | él y su equipo; registra vacaciones y Home Office propios y de su equipo |
| 5 | `diana` · Desarrolladora | COLABORADOR | solo su expediente |
| 6 | `fernanda` · Factor Humano | ADMIN_FH | todo |

Todos tienen además el rol COLABORADOR (se asigna al activar). Contraseña demo: `Demo2026`.

## Cómo entra el usuario

Dos formas, las dos terminan en un token de Sanctum:

- **Usuario y contraseña** (`POST iniciarSesionUsuario {usuario, password}`; acepta también el correo). 5 intentos
  fallidos bloquean 15 minutos. Al activar a alguien que no tiene usuario de Arjion se le genera usuario
  (inicial + apellido) y una contraseña temporal que la respuesta trae una sola vez en `acceso_nuevo`;
  Factor Humano la puede restablecer con `generarAccesoColaborador` (opcionalmente la manda por correo).
  Con contraseña temporal la API solo permite `getSesion`, `cambiarMiPassword` y `cerrarSesion` (middleware `fh.password`).
- **Desde Arjion**, sin contraseña:

1. Arjion abre la app de React con `?id=<id_usuario cifrado>` (igual que Compras).
2. El front llama `POST /api/fh/iniciarSesion {id}`; la API descifra con `KEY_SECRET`, busca al colaborador por `legacy_id_usuario` y devuelve `token`, `usuario` y `permisos`.
3. El front (`fh-arjion-front`) guarda el token en `localStorage("fh_token")`, lo manda como `Bearer` y, si recibe 401, muestra la pantalla de sesión vencida.

Todas las rutas, salvo `iniciarSesion` e `iniciarSesionUsuario`, exigen el token.

## Estructura

```
app/
  Http/Controllers/API/FH/   controladores (FhController = base con transacción, errores y permisos)
  Http/Middleware/FhPermiso  middleware fh.permiso:<clave>
  Models/FH/                 modelos (tablas fh_* y fh_cat_*)
  Services/FH/               reglas de negocio
    ColaboradorService       alta en dos tiempos, edición, activación, baja, avance del expediente
    JerarquiaService         árbol de jefe inmediato (consultas recursivas), ciclos, organigrama
    AsignacionService        proyecto principal + adicionales (siempre suman 100%)
    TransferenciaService     solicitar, autorizar, aplicar en fecha efectiva
    AutorizacionService      motor de autorizaciones configurable: por persona o por rol (transferencias, incidencias, requisiciones)
    IncidenciaService        quién registra cada tipo, traslapes, días hábiles y autorización
    RequisicionService       requisición, candidatos, notificación de alta, alta y plaza cubierta
    PdfService               formatos impresos (dompdf)
    ExcelColaboradoresService exportación, plantilla e importación (PhpSpreadsheet)
    CorreoMasivoService      envío masivo con variables, adjuntos y estatus por destinatario
    AccesoService            usuario y contraseña: generar temporal, validar con límite de intentos, cambiar
    PermisoService           roles con alcance PROPIO / EQUIPO / AREA / DIRECCION / EMPRESA / TODO
    BitacoraService          registro de cada movimiento (quién, cuándo, antes y después)
database/migrations/         14 migraciones fh_* (3 del 25/11: autorización por rol e incidencias, requisiciones, correos; 1 del 01/12: porcentaje de transferencia, lugar de trabajo, permiso incidencias.equipo; 1 del 02/12: contraseña y último acceso)
database/seeders/            FhCatalogosBaseSeeder (producción) y FhDemoSeeder (solo local/pruebas)
tests/Feature/FH/            pruebas de sesión, permisos, colaboradores, movimientos, expediente,
                             revisión de roles (RevisionRolesTest), requisición/Excel/foto/correos (PendientesModuloTest)
                             y acceso con contraseña y borradores (AccesoTest)
resources/views/fh/pdf/      formatos PDF: requisición (SC-FO-DAF-02), notificación de alta (SC-FO-DAF-03), solicitud de empleo
```

## Reglas principales

| Regla | Dónde |
| --- | --- |
| Direcciones compartidas entre empresas; áreas y director por vínculo empresa–dirección | `fh_empresa_direccion` |
| Un solo jefe inmediato, sin ciclos, con histórico | `JerarquiaService` |
| Un colaborador activo cambia de área solo por transferencia | `ColaboradorService::actualizar` |
| La baja exige reasignar subordinados, cierra asignaciones y sesiones; no borra nada | `ColaboradorService::darDeBaja` |
| Proyecto principal + adicionales = 100%; el principal absorbe la diferencia | `AsignacionService` |
| Transferencia: la solicita el director; autorizan el director de la dirección que recibe (si es el mismo, se autoriza solo) y la Dirección General; no se aplica hasta la última firma. Con `porcentaje` < 100 reparte el tiempo: agrega una asignación adicional y el proyecto principal conserva el resto | flujo `TRANSFERENCIA` (configurable) |
| Autorizaciones con suplente por delegación temporal | `fh_delegaciones` |
| Sueldo, NSS, CURP, RFC y datos médicos solo con `colaboradores.ver_sensibles` | `ColaboradorController` |
| Autoservicio: cada colaborador captura su CV y cursos (`cv.editar`, alcance PROPIO); queda de inmediato y en bitácora como "(autoservicio)". Vacunas, documentos y horario siguen siendo de Factor Humano | `ExpedienteController` |
| Documentos en disco privado; ver el expediente no implica descargar: la descarga pide `documentos.descargar` (el rol Consulta no la tiene) | `DocumentoController` |
| Al activar a alguien se le asigna el rol Colaborador; si no entra por Arjion, también usuario y contraseña temporal | `ColaboradorService::activar`, `ColaboradorController::conAccesoNuevo` |
| Borrador: al editarlo se puede fijar o corregir el proyecto principal (`id_proyecto_principal`) y su fecha sigue a la de ingreso, sin dejar historial | `ColaboradorService::principalDeBorrador` |
| Director General (rol `DIRECTOR_GENERAL`): alcance EMPRESA sobre la empresa a la que pertenece | seeder |
| Incidencias: las registra el director del área (`incidencias.registrar`); vacaciones y Home Office también quien tiene equipo, para sí y su equipo (`incidencias.equipo`). Las autoriza el director del área (flujo `INCIDENCIA`); si él las registra, quedan autorizadas | `IncidenciaService` |
| Un paso de autorización puede ser de un rol (cualquiera con el rol responde) o del Director General de la empresa del trámite | `AutorizacionService` |
| Requisición: la solicita el director para su propia área (`id_area` lo pone la API; solo alcance TODO la elige), con lugar de trabajo libre; autorizan director de la dirección y Dirección General (puede ajustar el sueldo); FH registra candidatos, quien solicitó selecciona, FH ve los seleccionados con `por_alta=1` y los da de alta en un paso (notificación + expediente en borrador); al activar, la plaza queda cubierta | `RequisicionService` |
| Importación de Excel: revisa todo antes de guardar; solo importa renglones sin errores; activa a quien está completo | `ExcelColaboradoresService` |
| Envío masivo: destinatarios dentro del alcance de `correos.enviar`; HTML limpio; estatus por destinatario y reintento | `CorreoMasivoService` |

## API (`/api/fh/...`)

| Grupo | Rutas |
| --- | --- |
| Sesión | `POST iniciarSesion` (Arjion), `POST iniciarSesionUsuario`, `GET getSesion`, `PUT cambiarMiPassword`, `POST cerrarSesion` |
| Catálogos | `GET getCatalogo/{c}`, `POST createCatalogo/{c}`, `PUT editarCatalogo/{c}`, `PUT activarCatalogo/{c}`, `PUT desactivarCatalogo/{c}` — `{c}`: empresas, direcciones, empresa-direccion, areas, niveles-jerarquicos, puestos, proyectos, ubicaciones, transportes, escolaridades, certificaciones, tipos-documento, vacunas, tipos-incidencia, motivos-baja |
| Colaboradores | `GET getColaboradores`, `GET getColaboradorPorId`, `POST createColaborador`, `PUT editarColaborador`, `PUT activarColaborador` (trae `acceso_nuevo`), `POST generarAccesoColaborador`, `PUT bajaColaborador`, `GET getAvanceExpediente`, `GET getSubordinados`, `GET getCadenaMando`, `GET getOrganigrama`, `GET getBitacoraColaborador`, `GET buscarCodigoPostal`, `GET buscarColaboradores` (directorio para selectores) |
| Documentos | `GET getDocumentosColaborador`, `POST subirDocumento`, `PUT marcarDocumento`, `PUT validarDocumento`, `GET descargarDocumento`, `GET getDocumentosPorVencer` |
| Expediente | `GET getExpedienteSeccion/{s}`, `POST createExpedienteSeccion/{s}`, `POST editarExpedienteSeccion/{s}`, `DELETE eliminarExpedienteSeccion/{s}`, `GET descargarArchivoExpediente/{s}` — `{s}`: educacion, experiencia, certificaciones, idiomas, cursos, vacunas |
| Horarios | `GET getHorarios`, `POST createHorario`, `PUT editarHorario`, `PUT asignarHorarioColaborador` |
| Incidencias | `GET getIncidencias`, `GET getTiposIncidenciaPermitidos`, `POST registrarIncidencia`, `PUT cancelarIncidencia`, `GET descargarArchivoIncidencia` |
| Foto | `GET getFotoColaborador`, `POST subirFotoColaborador`, `DELETE eliminarFotoColaborador` |
| Excel | `GET exportarColaboradores`, `GET getPlantillaImportacion`, `POST importarColaboradores` (`confirmar=0` revisa, `confirmar=1` importa) |
| Requisiciones | `GET getRequisiciones` (`por_alta=1`: candidatos seleccionados por dar de alta), `GET getRequisicionPorId`, `POST createRequisicion`, `PUT cancelarRequisicion`, `POST createCandidato`, `PUT cambiarEstatusCandidato`, `PUT guardarNotificacionAlta`, `POST altaDesdeCandidato`, `GET descargarCvCandidato`, `GET pdfRequisicion`, `GET pdfNotificacionAlta`, `GET pdfSolicitudEmpleo` |
| Correos | `GET getDestinatariosCorreo`, `POST enviarCorreoMasivo`, `GET getCorreosMasivos`, `GET getCorreoMasivoPorId`, `PUT reintentarCorreoMasivo` |
| Asignaciones | `GET getAsignaciones`, `POST asignarProyectoAdicional`, `PUT finalizarAsignacion` |
| Transferencias | `POST solicitarTransferencia`, `GET getTransferencias`, `GET getTransferenciaPorId`, `PUT cancelarTransferencia`, `GET getMisAutorizacionesPendientes`, `PUT responderAutorizacion` |
| Seguridad | `GET getPermisos`, `GET getRoles`, `POST createRol`, `PUT editarRol`, `PUT asignarRolesColaborador`, `GET getFlujosAutorizacion`, `PUT guardarFlujoAutorizacion`, `GET getDelegaciones`, `POST createDelegacion`, `PUT cancelarDelegacion` |

Respuestas: éxito = el dato tal cual (HTTP 200); error = `{ success: false, message, data }` con 401, 403, 404, 422 (validación o regla de negocio) o 500.

## Equivalencias con Arjion actual (para la migración por partes)

| Arjion (`db_dirac`) | Nuevo |
| --- | --- |
| `usuarios_dirac` + `direcciones` (domicilio) | `fh_colaboradores` + `fh_colaborador_domicilios` |
| `cat_empresas` | `fh_cat_empresas` |
| `cat_areas` (son **direcciones**) | `fh_cat_direcciones` + `fh_empresa_direccion` |
| `cat_areas_direcciones` (son **áreas**) + `usuario_area_direccion` | `fh_cat_areas` + `fh_colaboradores.id_area` |
| `cat_perfil_dirac` + `usuario_perfil_dirac` | `fh_cat_puestos` + `fh_colaboradores.id_puesto` |
| `usuario_proyecto`, `usuario_trayectoria` | `fh_asignaciones_proyecto` |
| `dcmx_asignaciones_usuarios` | `fh_transferencias` + `fh_autorizaciones` |
| `dcmx_historico_sueldo` | `fh_historial_sueldos` |
| `usuarios_archivos` + `cat_archivos_usuarios` | `fh_colaborador_documentos` + `fh_cat_tipos_documento` |
| `gfh_home_office`, `gfh_vacations`, `gfh_incapacidad` | `fh_incidencias` |
| `fh_req_personal` | `fh_requisiciones` (`legacy_id`) |
| `fh_notificacionAlta`, candidatos de `hfmr` | `fh_requisicion_candidatos` |
| `fh_bitacora`, `fh_proceso` (requisición) | `fh_autorizaciones` + `fh_bitacora` del módulo |
| `gfh_vacunacion`, `gfh_registro_capacitaciones` | `fh_colaborador_vacunas`, `fh_colaborador_cursos` |
| `cat_horario_usuario` | `fh_horarios` + `fh_horario_dias` |
| campo `nivel` (A/B) | `fh_roles` + `fh_rol_permiso` (con alcance) |

Cada catálogo y el colaborador tienen `legacy_id` / `legacy_id_usuario` para cruzar registros durante la migración.

## Envío masivo y cola

Con `QUEUE_CONNECTION=sync` (local) el envío corre al terminar la respuesta, sin bloquear la pantalla.
En el servidor conviene `QUEUE_CONNECTION=database` (`php artisan make:queue-table && php artisan migrate`)
y un proceso `php artisan queue:work` supervisado; el historial muestra el avance por destinatario.

## Formatos impresos

Pie de página como en Arjion: `FH_FORMATO_REQUISICION_REV`, `FH_FORMATO_NOTIFICACION_REV` y sus `_FECHA` en `.env`
(la revisión y fecha que asigna Calidad). Ciudad: `FH_CIUDAD_DOCUMENTOS`.

## Pendiente (siguientes fases)

- Comandos de migración desde `db_dirac` (incluye `fh_req_personal` y candidatos).
- Integración y despliegue: enlace desde el menú de Arjion, cron de transferencias, worker de cola, `KEY_SECRET` real, CORS de producción.
