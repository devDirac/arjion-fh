<?php

namespace Database\Seeders;

use App\Models\FH\FlujoAutorizacion;
use App\Models\FH\Permiso;
use App\Models\FH\Rol;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Datos base del módulo (seguros de correr en producción, idempotentes):
 * permisos, roles, flujos de autorización y catálogos que no dependen de Arjion.
 * Empresas, direcciones, áreas, puestos y proyectos se migran desde Arjion en la fase de migración.
 */
class FhCatalogosBaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->permisosYRoles();
        $this->flujos();
        $this->catalogos();
    }

    private function permisosYRoles(): void
    {
        $permisos = [
            // clave => [módulo, nombre]
            'colaboradores.ver' => ['Colaboradores', 'Consultar colaboradores'],
            'colaboradores.ver_sensibles' => ['Colaboradores', 'Ver sueldo, NSS, CURP, RFC y datos médicos'],
            'colaboradores.crear' => ['Colaboradores', 'Registrar colaboradores (también por importación de Excel)'],
            'colaboradores.editar' => ['Colaboradores', 'Editar colaboradores'],
            'colaboradores.baja' => ['Colaboradores', 'Dar de baja colaboradores'],
            'colaboradores.exportar' => ['Colaboradores', 'Exportar padrón a Excel'],
            'organigrama.ver' => ['Colaboradores', 'Consultar organigrama'],
            'bitacora.ver' => ['Colaboradores', 'Consultar bitácora de cambios'],
            'expediente.ver' => ['Expediente', 'Consultar expediente (documentos, CV, cursos, vacunas)'],
            'expediente.editar' => ['Expediente', 'Editar expediente'],
            'cv.editar' => ['Expediente', 'Capturar CV, cursos y foto (autoservicio: alcance PROPIO)'],
            'documentos.descargar' => ['Expediente', 'Descargar archivos del expediente (documentos, constancias, comprobantes)'],
            'documentos.validar' => ['Expediente', 'Validar o rechazar documentos'],
            'incidencias.ver' => ['Incidencias', 'Consultar Home Office, vacaciones e incapacidades'],
            'incidencias.registrar' => ['Incidencias', 'Registrar y cancelar cualquier incidencia, incluidas incapacidades (director del área)'],
            'incidencias.equipo' => ['Incidencias', 'Registrar vacaciones y Home Office propios y de su equipo (solo si tiene colaboradores a su cargo)'],
            'asignaciones.ver' => ['Movimientos', 'Consultar asignaciones a proyectos'],
            'asignaciones.editar' => ['Movimientos', 'Asignar proyectos adicionales'],
            'transferencias.ver' => ['Movimientos', 'Consultar transferencias'],
            'transferencias.solicitar' => ['Movimientos', 'Solicitar transferencias'],
            'requisiciones.ver' => ['Requisiciones', 'Consultar requisiciones de personal'],
            'requisiciones.solicitar' => ['Requisiciones', 'Solicitar requisiciones de personal'],
            'requisiciones.atender' => ['Requisiciones', 'Atender requisiciones: candidatos, notificación de alta y alta'],
            'correos.enviar' => ['Comunicación', 'Envío masivo de correos a colaboradores'],
            'catalogos.editar' => ['Configuración', 'Administrar catálogos y horarios'],
            'seguridad.administrar' => ['Configuración', 'Administrar roles, permisos y flujos de autorización'],
            'modulos.asignar' => ['Configuración', 'Asignar acceso a los módulos de la suite (Factor Humano, SGI, Sandbox, Tareas, APM, Compras)'],
        ];
        $nuevos = [];
        foreach ($permisos as $clave => [$modulo, $nombre]) {
            $permiso = Permiso::updateOrCreate(['clave' => $clave], ['modulo' => $modulo, 'nombre' => $nombre]);
            if ($permiso->wasRecentlyCreated) {
                $nuevos[] = $clave;
            }
        }

        // rol => [nombre, descripción, [permiso => alcance]]
        $roles = [
            'ADMIN_FH' => ['Administrador de Factor Humano', 'Acceso total al módulo',
                array_fill_keys(array_keys($permisos), Rol::TODO)],
            'DIRECTOR_GENERAL' => ['Director General', 'Ve toda la empresa que tiene asignada; autoriza incidencias y requisiciones', [
                'colaboradores.ver' => Rol::EMPRESA, 'colaboradores.ver_sensibles' => Rol::EMPRESA, 'colaboradores.exportar' => Rol::EMPRESA,
                'organigrama.ver' => Rol::TODO, 'bitacora.ver' => Rol::EMPRESA, 'expediente.ver' => Rol::EMPRESA,
                'documentos.descargar' => Rol::EMPRESA, 'cv.editar' => Rol::PROPIO, 'incidencias.ver' => Rol::EMPRESA,
                'incidencias.equipo' => Rol::EQUIPO, 'asignaciones.ver' => Rol::EMPRESA, 'transferencias.ver' => Rol::EMPRESA,
                'requisiciones.ver' => Rol::EMPRESA,
            ]],
            'DIRECTOR' => ['Director de Área', 'Su dirección: consulta, incidencias, transferencias y requisiciones', [
                'colaboradores.ver' => Rol::DIRECCION, 'organigrama.ver' => Rol::TODO, 'bitacora.ver' => Rol::DIRECCION,
                'expediente.ver' => Rol::DIRECCION, 'documentos.descargar' => Rol::DIRECCION, 'cv.editar' => Rol::PROPIO,
                'incidencias.ver' => Rol::DIRECCION, 'incidencias.registrar' => Rol::DIRECCION, 'incidencias.equipo' => Rol::EQUIPO,
                'asignaciones.ver' => Rol::DIRECCION, 'transferencias.ver' => Rol::DIRECCION, 'transferencias.solicitar' => Rol::DIRECCION,
                'requisiciones.ver' => Rol::DIRECCION, 'requisiciones.solicitar' => Rol::DIRECCION,
            ]],
            'JEFE' => ['Gerente / Jefe', 'Consulta a su equipo y registra sus vacaciones y Home Office', [
                'colaboradores.ver' => Rol::EQUIPO, 'organigrama.ver' => Rol::TODO,
                'expediente.ver' => Rol::EQUIPO, 'documentos.descargar' => Rol::EQUIPO, 'cv.editar' => Rol::PROPIO,
                'incidencias.ver' => Rol::EQUIPO, 'incidencias.equipo' => Rol::EQUIPO,
                'asignaciones.ver' => Rol::EQUIPO, 'transferencias.ver' => Rol::EQUIPO,
            ]],
            // Se asigna en automático al activar. incidencias.equipo solo aplica si la persona tiene colaboradores a su cargo.
            'COLABORADOR' => ['Colaborador', 'Consulta su propio expediente; se asigna en automático al activar', [
                'colaboradores.ver' => Rol::PROPIO, 'colaboradores.ver_sensibles' => Rol::PROPIO,
                'organigrama.ver' => Rol::TODO, 'expediente.ver' => Rol::PROPIO, 'documentos.descargar' => Rol::PROPIO,
                'incidencias.ver' => Rol::PROPIO, 'incidencias.equipo' => Rol::EQUIPO,
                'asignaciones.ver' => Rol::PROPIO, 'cv.editar' => Rol::PROPIO,
            ]],
            'CONSULTA' => ['Consulta', 'Solo lectura de todo el padrón, sin datos sensibles ni descarga de archivos', [
                'colaboradores.ver' => Rol::TODO, 'organigrama.ver' => Rol::TODO, 'expediente.ver' => Rol::TODO,
                'incidencias.ver' => Rol::TODO, 'asignaciones.ver' => Rol::TODO, 'cv.editar' => Rol::PROPIO,
            ]],
        ];
        $ids = Permiso::pluck('id', 'clave');
        $pivote = fn ($matriz) => collect($matriz)->mapWithKeys(fn ($alcance, $p) => [$ids[$p] => ['alcance' => $alcance]])->all();
        foreach ($roles as $clave => [$nombre, $descripcion, $matriz]) {
            $rol = Rol::firstOrNew(['clave' => $clave]);
            $nuevoRol = !$rol->exists;
            $rol->fill($nuevoRol ? ['nombre' => $nombre, 'descripcion' => $descripcion, 'estatus' => 1] : [])->save();
            if ($nuevoRol) {
                $rol->permisos()->sync($pivote($matriz));
            } else {
                // Rol ya existente: solo se le agregan los permisos nuevos de esta versión, sin tocar lo configurado en el panel
                $rol->permisos()->syncWithoutDetaching($pivote(collect($matriz)->only($nuevos)));
            }
        }

        $this->ajusteUnaVez('2026-11-25 revisión de roles', function () use ($roles, $pivote) {
            // Lo que cambió en permisos que ya existían (respuestas de Sistemas a los huecos del manual)
            $agregar = [
                'DIRECTOR' => ['bitacora.ver', 'incidencias.registrar'],
                'DIRECTOR_GENERAL' => array_keys($roles['DIRECTOR_GENERAL'][2]),
            ];
            foreach ($agregar as $clave => $lista) {
                $rol = Rol::where('clave', $clave)->first();
                $rol?->permisos()->syncWithoutDetaching($pivote(collect($roles[$clave][2])->only($lista)));
            }
            Rol::where('clave', 'DIRECTOR')->update(['nombre' => 'Director de Área']);
            Rol::where('clave', 'CONSULTA')->first()?->permisos()->detach(Permiso::where('clave', 'documentos.descargar')->pluck('id'));

            // Todo colaborador activo debe tener el rol Colaborador
            $idColaborador = Rol::where('clave', 'COLABORADOR')->value('id');
            $sinRol = DB::table('fh_colaboradores as c')->where('c.estatus', 'ACTIVO')
                ->whereNotExists(fn ($q) => $q->from('fh_colaborador_rol as cr')->whereColumn('cr.id_colaborador', 'c.id')->where('cr.id_rol', $idColaborador))
                ->pluck('c.id');
            foreach ($sinRol as $id) {
                DB::table('fh_colaborador_rol')->insert(['id_colaborador' => $id, 'id_rol' => $idColaborador, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    /** Ajustes a datos ya configurados que deben aplicarse una sola vez (quedan registrados en la bitácora). */
    private function ajusteUnaVez(string $clave, callable $ajuste): void
    {
        if (DB::table('fh_bitacora')->where('accion', 'AJUSTE_DATOS_BASE')->where('descripcion', $clave)->exists()) {
            return;
        }
        $ajuste();
        DB::table('fh_bitacora')->insert([
            'entidad' => 'fh_roles', 'id_entidad' => 0, 'accion' => 'AJUSTE_DATOS_BASE', 'descripcion' => $clave, 'created_at' => now(),
        ]);
    }

    /**
     * Definido por Sistemas:
     * - Transferencia: la solicita el director; autorizan el director de la dirección que recibe y la Dirección General.
     *   No se aplica hasta tener todas las autorizaciones.
     * - Requisición: la solicita el director; firman el director de la dirección y la Dirección General (como en Arjion).
     * - Incidencia: la registra el director del área (o el jefe, si son vacaciones o Home Office) y la autoriza el
     *   director del área del colaborador (si él la registró, queda autorizada).
     * - Cambio de sueldo: lo solicita Factor Humano y lo autoriza la Dirección General (08/12/2026).
     */
    private function flujos(): void
    {
        $flujos = [
            'TRANSFERENCIA' => [FlujoAutorizacion::DIRECTOR_DESTINO, FlujoAutorizacion::DIRECTOR_GENERAL],
            'REQUISICION' => [FlujoAutorizacion::DIRECTOR_ORIGEN, FlujoAutorizacion::DIRECTOR_GENERAL],
            'INCIDENCIA' => [FlujoAutorizacion::DIRECTOR_ORIGEN],
            'SUELDO' => [FlujoAutorizacion::DIRECTOR_GENERAL],
        ];
        $this->ajusteUnaVez('2026-12-01 flujos de incidencias y transferencias', function () {
            $pasos = fn ($tramite) => FlujoAutorizacion::where('tipo_tramite', $tramite)->orderBy('orden')->pluck('tipo_autorizador')->all();
            // Incidencias: las autoriza el director del área, ya no la Dirección General
            if ($pasos('INCIDENCIA') === [FlujoAutorizacion::DIRECTOR_GENERAL]) {
                FlujoAutorizacion::where('tipo_tramite', 'INCIDENCIA')->update(['tipo_autorizador' => FlujoAutorizacion::DIRECTOR_ORIGEN]);
            }
            // Transferencias: además del director que recibe, la Dirección General
            if ($pasos('TRANSFERENCIA') === [FlujoAutorizacion::DIRECTOR_DESTINO]) {
                FlujoAutorizacion::create(['tipo_tramite' => 'TRANSFERENCIA', 'orden' => 2, 'tipo_autorizador' => FlujoAutorizacion::DIRECTOR_GENERAL]);
            }
        });
        $this->ajusteUnaVez('2026-11-25 flujo de requisición con Dirección General', function () {
            // La versión anterior sembraba la requisición solo con el director de origen
            $pasos = FlujoAutorizacion::where('tipo_tramite', 'REQUISICION')->orderBy('orden')->pluck('tipo_autorizador')->all();
            if ($pasos === [FlujoAutorizacion::DIRECTOR_ORIGEN]) {
                FlujoAutorizacion::create(['tipo_tramite' => 'REQUISICION', 'orden' => 2, 'tipo_autorizador' => FlujoAutorizacion::DIRECTOR_GENERAL]);
            }
        });
        foreach ($flujos as $tramite => $pasos) {
            if (FlujoAutorizacion::where('tipo_tramite', $tramite)->exists()) {
                continue; // no pisar lo configurado desde el panel
            }
            foreach ($pasos as $i => $tipo) {
                FlujoAutorizacion::create(['tipo_tramite' => $tramite, 'orden' => $i + 1, 'tipo_autorizador' => $tipo]);
            }
        }
    }

    private function catalogos(): void
    {
        $this->upsert('fh_cat_niveles_jerarquicos', 'orden', [
            ['orden' => 1, 'nombre' => 'Dirección General'],
            ['orden' => 2, 'nombre' => 'Dirección'],
            ['orden' => 3, 'nombre' => 'Gerencia'],
            ['orden' => 4, 'nombre' => 'Jefatura'],
            ['orden' => 5, 'nombre' => 'Encargado / Coordinación'],
            ['orden' => 6, 'nombre' => 'Operativo'],
        ]);

        $this->upsert('fh_cat_tipos_incidencia', 'clave', [
            ['clave' => 'HOME_OFFICE', 'nombre' => 'Home Office', 'descuenta_vacaciones' => false, 'requiere_folio' => false],
            ['clave' => 'VACACIONES', 'nombre' => 'Vacaciones', 'descuenta_vacaciones' => true, 'requiere_folio' => false],
            ['clave' => 'INCAPACIDAD', 'nombre' => 'Incapacidad', 'descuenta_vacaciones' => false, 'requiere_folio' => true],
        ]);

        // Arjion: usuarios_dirac.motivo_baja (1 = Renuncia voluntaria, 2 = Demanda laboral)
        $this->upsert('fh_cat_motivos_baja', 'clave', [
            ['clave' => 'RENUNCIA', 'nombre' => 'Renuncia voluntaria', 'legacy_id' => 1],
            ['clave' => 'DEMANDA', 'nombre' => 'Demanda laboral', 'legacy_id' => 2],
            ['clave' => 'FIN_CONTRATO', 'nombre' => 'Término de contrato', 'legacy_id' => null],
            ['clave' => 'RESCISION', 'nombre' => 'Rescisión por parte de la empresa', 'legacy_id' => null],
            ['clave' => 'OTRO', 'nombre' => 'Otro', 'legacy_id' => null],
        ]);

        $this->upsert('fh_cat_escolaridades', 'clave', [
            ['clave' => 'PRIM', 'nombre' => 'Primaria', 'valor' => 1],
            ['clave' => 'SEC', 'nombre' => 'Secundaria', 'valor' => 2],
            ['clave' => 'BACH', 'nombre' => 'Bachillerato', 'valor' => 3],
            ['clave' => 'TEC', 'nombre' => 'Técnico', 'valor' => 4],
            ['clave' => 'LIC', 'nombre' => 'Licenciatura / Ingeniería', 'valor' => 5],
            ['clave' => 'ESP', 'nombre' => 'Especialidad', 'valor' => 6],
            ['clave' => 'MAE', 'nombre' => 'Maestría', 'valor' => 7],
            ['clave' => 'DOC', 'nombre' => 'Doctorado', 'valor' => 8],
        ]);

        // Los marcados como obligatorios son los que hoy muestran alerta en el expediente de Arjion
        $this->upsert('fh_cat_tipos_documento', 'clave', [
            ['clave' => 'ACTA_NAC', 'nombre' => 'Acta de nacimiento', 'obligatorio' => true, 'maneja_vencimiento' => false],
            ['clave' => 'CARTA_REC', 'nombre' => 'Carta de recomendación laboral', 'obligatorio' => true, 'maneja_vencimiento' => false],
            ['clave' => 'CARTILLA_SMN', 'nombre' => 'Cartilla del SMN', 'obligatorio' => false, 'maneja_vencimiento' => false],
            ['clave' => 'CEDULA', 'nombre' => 'Cédula profesional', 'obligatorio' => false, 'maneja_vencimiento' => false],
            ['clave' => 'CERT_VAC', 'nombre' => 'Certificado de vacunación', 'obligatorio' => false, 'maneja_vencimiento' => false],
            ['clave' => 'CTA_BANCO', 'nombre' => 'Comprobante de cuenta bancaria', 'obligatorio' => true, 'maneja_vencimiento' => false],
            ['clave' => 'COMP_DOM', 'nombre' => 'Comprobante de domicilio', 'obligatorio' => true, 'maneja_vencimiento' => false],
            ['clave' => 'COMP_EST', 'nombre' => 'Comprobante de último grado de estudios', 'obligatorio' => false, 'maneja_vencimiento' => false],
            ['clave' => 'CSF', 'nombre' => 'Constancia de situación fiscal', 'obligatorio' => true, 'maneja_vencimiento' => false],
            ['clave' => 'CONTRATO', 'nombre' => 'Contrato', 'obligatorio' => true, 'maneja_vencimiento' => false],
        ]);
    }

    private function upsert(string $tabla, string $llave, array $filas): void
    {
        foreach ($filas as $fila) {
            DB::table($tabla)->updateOrInsert(
                [$llave => $fila[$llave]],
                $fila + ['estatus' => 1, 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }
}
