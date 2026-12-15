# Arjion · Factor Humano (API)

Backend del nuevo módulo de Factor Humano de Arjion V12.26. Laravel 13 (PHP 8.5) + Sanctum + MySQL 8, con las mismas convenciones que `compras-arjion-back`.

## Instalación

```bash
composer install
cp .env.example .env          # configurar DB_*, DB_*_ARJION y KEY_SECRET
php artisan key:generate
php artisan migrate
php artisan db:seed           # permisos, roles, flujos y catálogos base (en local agrega datos demo)
php artisan test              # 63 pruebas de los flujos principales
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
    MigracionArjionService   migración de catálogos, usuarios y sueldo inicial desde db_dirac (fh:migrar-arjion)
    MigracionDocumentosArjionService  documentos y fotos de Arjion (fh:migrar-documentos-arjion)
    FotoService              recorte cuadrado de fotos (subida y migración)
    SueldoService            sueldo vigente e historial: cada cambio cierra el registro vigente y abre otro
    CambioSueldoService      cambio de sueldo como trámite: lo solicita FH, lo autoriza Dirección General, se aplica en su fecha
    PermisoService           roles con alcance PROPIO / EQUIPO / AREA / DIRECCION / EMPRESA / TODO
    BitacoraService          registro de cada movimiento (quién, cuándo, antes y después)
database/migrations/         18 migraciones fh_* (3 del 25/11: autorización por rol e incidencias, requisiciones, correos; 1 del 01/12: porcentaje de transferencia, lugar de trabajo, permiso incidencias.equipo; 1 del 02/12: contraseña y último acceso; 1 del 07/12: contraseña de Arjion; 2 del 08/12: conceptos del historial de sueldos y trámite de cambio de sueldo; 1 del 10/12: id de Arjion en documentos)
database/seeders/            FhCatalogosBaseSeeder (producción) y FhDemoSeeder (solo local/pruebas)
tests/Feature/FH/            pruebas de sesión, permisos, colaboradores, movimientos, expediente,
                             revisión de roles (RevisionRolesTest), requisición/Excel/foto/correos (PendientesModuloTest)
                             acceso con contraseña y borradores (AccesoTest), migración desde Arjion (MigracionArjionTest)
                             y sueldos, búsqueda y cadena de mando (SueldosYAlcanceTest)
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
| Alcance: además de su empresa, dirección o área, cada quien alcanza a toda su cadena de mando (gente a su cargo directa e indirecta) aunque esté registrada en otra área; un director también alcanza las direcciones que dirige | `PermisoService` |
| Sueldo: un cambio se solicita en la pestaña Sueldo (quien tiene `colaboradores.editar` y `colaboradores.ver_sensibles` sobre la persona, es decir Factor Humano) y lo autoriza la Dirección General (flujo `SUELDO`, configurable); nada cambia hasta que se autoriza y se aplica en su fecha de inicio (al momento o con `fh:aplicar-transferencias`). También cambia con una transferencia autorizada. Factor Humano también puede corregir el sueldo directamente en datos generales: queda en el historial con motivo «Captura de Factor Humano». Cada cambio cierra el registro vigente del historial y abre otro | `CambioSueldoService`, `SueldoService` |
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
| Colaboradores | `GET getColaboradores`, `GET getColaboradorPorId`, `POST createColaborador`, `PUT editarColaborador`, `PUT activarColaborador` (trae `acceso_nuevo`), `POST generarAccesoColaborador`, `PUT bajaColaborador`, `GET getAvanceExpediente`, `GET getSubordinados`, `GET getCadenaMando`, `GET getOrganigrama`, `GET getSueldosColaborador`, `POST solicitarCambioSueldo`, `PUT cancelarCambioSueldo`, `GET getBitacoraColaborador`, `GET buscarCodigoPostal`, `GET buscarColaboradores` (directorio para selectores) |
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
| `dcmx_historico_sueldo` (nómina) | solo los 2 últimos recibos, para el sueldo inicial |
| `usuarios_archivos` + `cat_archivos_usuarios` | `fh_colaborador_documentos` + `fh_cat_tipos_documento` |
| `gfh_home_office`, `gfh_vacations`, `gfh_incapacidad` | `fh_incidencias` |
| `fh_req_personal` | `fh_requisiciones` (`legacy_id`) |
| `fh_notificacionAlta`, candidatos de `hfmr` | `fh_requisicion_candidatos` |
| `fh_bitacora`, `fh_proceso` (requisición) | `fh_autorizaciones` + `fh_bitacora` del módulo |
| `gfh_vacunacion`, `gfh_registro_capacitaciones` | `fh_colaborador_vacunas`, `fh_colaborador_cursos` |
| `cat_horario_usuario` | `fh_horarios` + `fh_horario_dias` |
| campo `nivel` (A/B) | `fh_roles` + `fh_rol_permiso` (con alcance) |

Cada catálogo y el colaborador tienen `legacy_id` / `legacy_id_usuario` para cruzar registros durante la migración.

## Correo (SMTP2GO)

Los correos (avisos de autorizaciones, accesos y envío masivo) salen por el relay SMTP2GO, igual que en Arjion:

```env
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=mail.smtp2go.com
MAIL_PORT=587
MAIL_USERNAME=arjion
MAIL_PASSWORD="<clave de SMTP2GO>"
MAIL_FROM_ADDRESS="arjion@dirac.mx"
MAIL_FROM_NAME="DIRAC | Administrador IT"
```

La clave va entre comillas porque lleva `#` (sin comillas, el `.env` la corta). Con el puerto 587 la conexión se cifra con
STARTTLS. Después de cambiar el `.env`: `php artisan config:clear` y probar con
`php artisan fh:probar-correo tu@dirac.mx` (muestra la configuración que está usando y el error si falla). En el
servidor la llenan `desplegar-app.sh` con `SMTP_HOST`, `SMTP_PUERTO`, `SMTP_USUARIO`, `CORREO_REMITENTE` y
`CORREO_REMITENTE_NOMBRE` de `00-variables.env`; la clave se pide una vez y queda en `/etc/arjion/secretos.env`.

### Plantilla de los correos

Todos los correos del módulo (envío masivo, avisos de autorizaciones, accesos y la prueba) salen con la misma plantilla:
`resources/views/emails/fh.blade.php`, por medio de `CorreoService::enviar()`. Lleva encabezado oscuro con el logo
de Arjion (incrustado en el correo: se ve aunque el servidor no sea público), franja índigo/cielo, el contenido, un
botón opcional al sistema (`FH_URL_SISTEMA`) y pie con `FH_CORREO_FIRMA` y `FH_CORREO_PIE`. En Envío de correos, el
botón **Vista previa** muestra el mensaje con la plantilla y las variables llenas con los datos de quien envía.

Variables del envío masivo (en asunto y cuerpo): `{nombre}` nombre de pila, `{nombre_completo}`, `{puesto}` y
`{area}` de cada destinatario.

## Envío masivo y cola

Con `QUEUE_CONNECTION=sync` (local) el envío corre al terminar la respuesta, sin bloquear la pantalla.
En el servidor conviene `QUEUE_CONNECTION=database` (`php artisan make:queue-table && php artisan migrate`)
y un proceso `php artisan queue:work` supervisado; el historial muestra el avance por destinatario.

## Formatos impresos

Pie de página como en Arjion: `FH_FORMATO_REQUISICION_REV`, `FH_FORMATO_NOTIFICACION_REV` y sus `_FECHA` en `.env`
(la revisión y fecha que asigna Calidad). Ciudad: `FH_CIUDAD_DOCUMENTOS`.

## Migración desde Arjion (catálogos y usuarios)

`php artisan fh:migrar-arjion` lee `db_dirac` con la conexión `mysql_arjion` (`DB_*_ARJION` en `.env`; basta un
usuario de **solo lectura**) y llena las tablas `fh_*`. Nunca escribe en Arjion.

```bash
php artisan migrate:fresh                              # base limpia (sin datos demo)
php artisan db:seed --class=FhCatalogosBaseSeeder      # permisos, roles, flujos y catálogos base
php artisan fh:migrar-arjion --simular                 # ensayo: reporta y deshace todo
php artisan fh:migrar-arjion                           # migración real
```

| Opción | Para qué |
| --- | --- |
| `--simular` | Corre todo dentro de una transacción y al final la deshace: solo reporta |
| `--solo-catalogos` | Migra solo los catálogos |
| `--solo-nuevos` | No toca lo que ya se migró antes; solo agrega lo nuevo de Arjion |
| `--forzar` | Corre aunque la base tenga los datos demo (no recomendado: sus ids chocan con los de Arjion) |
| `--conexion=` | Otra conexión de Arjion (por omisión `mysql_arjion`) |

Se puede repetir las veces que haga falta (por ejemplo, justo antes de arrancar): cada registro se reconoce por su id de
Arjion (`legacy_id`, `legacy_id_usuario`) y se actualiza en lugar de duplicarse. Todo va en una transacción: si algo
falla, no se guarda nada. Al final muestra un resumen y deja el detalle de avisos en
`storage/app/private/migracion-arjion/*.csv` (se abre en Excel).

Qué se migra y cómo:

| Arjion | Nuevo | Notas |
| --- | --- | --- |
| `cat_empresas`, `cat_areas` (direcciones), `cat_perfil_dirac`, `proyectos_sgi`, `cat_escolaridad`, `cat_certificaciones`, `cat_archivos_usuarios`, `cat_gfh_vacunas` | catálogos `fh_cat_*` | Si el catálogo base ya tiene un registro con el mismo nombre, se vincula en vez de duplicarse. Clave vacía o repetida → se genera una |
| ubicación física (1 OC, 2 HO, 3 IT, 0 Otra) y transporte (1–8) | `fh_cat_ubicaciones`, `fh_cat_transportes` | Valores fijos del formulario de Arjion |
| `cat_areas_direcciones` (áreas) | `fh_empresa_direccion` + `fh_cat_areas` | En Arjion el área no depende de la empresa; aquí sí: se crea el área en cada empresa que la usa (sin personal: en la empresa principal de su dirección) |
| `usuarios_dirac` + `direcciones` + `usuario_area_direccion` + `usuario_perfil_dirac` | `fh_colaboradores` + `fh_colaborador_domicilios` | Activo = `status 1` y `eliminado 1`; lo demás es baja (con su fecha y motivo). Apellidos se separan en paterno y materno (respeta "de la", "del", "de los"...). Colonia, municipio, estado y CP salen del catálogo de direcciones de Arjion |
| `jefe_inmediato` | `id_jefe_inmediato` + historial | Jefes inexistentes o ciclos (A jefe de B y B de A) se dejan vacíos con aviso |
| `id_director_area` | director de cada empresa–dirección | El más frecuente entre su personal activo |
| — | roles | Colaborador a todo activo; Director a cada director; Director General a quien dirige la "Dirección General"; Jefe a quien tiene gente a su cargo o era nivel A. **Factor Humano (ADMIN_FH) se asigna a mano**: el primero con `php artisan fh:asignar-rol <usuario o correo> ADMIN_FH`; los demás, desde Roles, permisos y flujos |
| `usuario_proyecto` | proyecto principal (100%) | Desde la fecha de ingreso |
| `dcmx_historico_sueldo` (2 últimos recibos) | sueldo vigente + primer registro de `fh_historial_sueldos` | Sueldo inicial de cada activo = suma del campo `sueldo` de sus **2 últimos recibos** (sin pagos especiales: aguinaldo, utilidades, con inicio = fin; sin compensaciones, prima vacacional ni otros). Empieza en la fecha del penúltimo recibo. Avisos si los dos recibos son distintos, si alguno no es quincenal o si el último tiene más de 45 días. Sin 2 recibos se toma `direcciones.sueldo_contrato`. El resto de la nómina no se migra (este módulo no la lleva). Si alguien ya tiene cambios de sueldo hechos en el sistema nuevo, no se toca |
| `contrasenia` (MD5) | `password_legacy` | Cada quien entra con su usuario (o correo) y su contraseña de Arjion; al primer ingreso se guarda con bcrypt y se borra la anterior |

Correo, usuario, CURP y número de control deben ser únicos: si en Arjion se repiten, se queda con el dato el registro
activo más antiguo (o, entre bajas, la más reciente) y a los demás se les deja vacío, con aviso.

## Migración de documentos y fotos desde Arjion

Va **después** de `fh:migrar-arjion`. Los registros salen de `usuarios_archivos` (por la conexión de solo lectura) y los
archivos de una **copia** de `/var/www/html/sgi-dirac/archivos` del servidor de Arjion (10.0.8.33, ~8.4 GB). Nunca se
toca el servidor de Arjion: solo se lee.

```bash
# 1) En el servidor nuevo (10.0.8.45): copiar los archivos (se puede repetir; solo trae lo nuevo o cambiado)
df -h /srv                                                         # que haya al menos 10 GB libres
mkdir -p /srv/arjion/migracion
rsync -a --info=progress2 mgomezt@10.0.8.33:/var/www/html/sgi-dirac/archivos/ /srv/arjion/migracion/archivos/
rsync -a --info=progress2 mgomezt@10.0.8.33:/var/www/html/sgi-dirac/uploads/fotos/ /srv/arjion/migracion/fotos/

# 2) Migrar (en backend/)
php artisan migrate
php artisan fh:migrar-documentos-arjion --origen=/srv/arjion/migracion/archivos --simular   # ensayo
php artisan fh:migrar-documentos-arjion --origen=/srv/arjion/migracion/archivos --origen-fotos=/srv/arjion/migracion/fotos   # real
```

| Opción | Para qué |
| --- | --- |
| `--origen=` | Carpeta con la copia de `sgi-dirac/archivos` (o `FH_ARCHIVOS_ARJION` en `.env`) |
| `--simular` | Revisa registros y archivos sin copiar ni guardar nada |
| `--solo-nuevos` | No toca lo que ya se migró antes |
| `--usuarios=10,25` | Solo esos usuarios de Arjion (para probar en local con unos cuantos archivos) |
| `--sin-fotos` | No migra las fotos |
| `--origen-fotos=` | Carpeta con la copia de `sgi-dirac/uploads/fotos` (o `FH_FOTOS_ARJION`). Sin ella las fotos se buscan en `--origen` |
| `--solo-fotos` | Solo las fotos; los documentos ya migrados no se tocan |
| `--conexion=` | Otra conexión de Arjion (por omisión `mysql_arjion`) |

| Arjion | Nuevo | Notas |
| --- | --- | --- |
| `usuarios_archivos` estatus 1 Cargado | documento `CARGADO`, validado | El archivo se copia a `fh/expedientes/{id}/arjion-{id en Arjion}-{nombre}` del disco de documentos. Se busca por la ruta guardada en `path` + `nombre` (y variantes: ruta relativa, últimas dos carpetas, solo el nombre). Si no está en la copia → no se migra, con aviso |
| estatus 3 No aplica / 4 No cuenta | `NO_APLICA` / `NO_CUENTA` | Sin archivo |
| estatus 2 Pendiente | — | No se migra: el expediente nuevo ya lo muestra como faltante |
| varios del mismo tipo | historial del documento | Queda vigente el más reciente de Arjion, salvo que ya se haya subido uno en el sistema nuevo |
| `direcciones.foto` (o `usuarios_dirac.imagen`) | foto del expediente | Recortada cuadrada en JPG (`fh/expedientes/{id}/foto/arjion.jpg`). Se omiten las imágenes genéricas (default, avatar…) y a quien ya subió foto en el sistema nuevo |

Se puede repetir: cada documento se reconoce por su id de Arjion (`legacy_id`). Los registros van en una transacción;
el detalle de avisos queda en `storage/app/private/migracion-arjion/documentos-*.csv`.

## Sincronización diaria con Arjion

Mientras Arjion (10.0.8.33) y Factor Humano conviven, **Arjion manda**: todos los días a la 01:30 el servidor
copia del .33 los documentos y las fotos (rsync, solo lo nuevo) y corre `php artisan fh:sincronizar-arjion`:

| Qué | Cómo se sincroniza |
| --- | --- |
| Catálogos y colaboradores | Completo, como `fh:migrar-arjion`: altas, bajas, puesto, área, jefe, domicilio... Lo editado aquí en esos campos se pisa. Se respetan las contraseñas ya cambiadas aquí, los roles dados aquí (solo se agregan) y los sueldos con movimientos aquí |
| Documentos | Solo los nuevos de `usuarios_archivos` |
| Fotos | Las que cambiaron en Arjion, salvo que el colaborador ya haya subido una aquí |

Si falla la copia del .33 se sincroniza con la copia anterior; si algo falla y hay correo configurado, llega el reporte.
Los CSV de avisos (`storage/app/private/migracion-arjion/sincronizacion-*.csv`) se guardan 30 días.

Instalación en el servidor (una vez): `servidor/sincronizar-arjion/instalar.sh` (script, temporizador systemd,
llave SSH y espejo en `/srv/arjion/espejo-arjion`). Comandos: `sudo arjion-sincronizar [--simular|--sin-copia]`,
registro en `/var/log/arjion/sincronizar-arjion.log`, configuración en `/etc/arjion/sincronizar-arjion.env`.

## Pendiente (siguientes fases)

- Migración del resto de Arjion: incidencias (`gfh_*`), vacunas, cursos, CV, horarios, trayectoria de proyectos y requisiciones
  (`fh_req_personal`, candidatos).
- Integración y despliegue: enlace desde el menú de Arjion, cron de transferencias, worker de cola, `KEY_SECRET` real, CORS de producción.
