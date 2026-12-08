<?php

namespace App\Http\Controllers\API\FH;

use App\Services\FH\AccesoService;
use App\Services\FH\SueldoService;
use App\Services\FH\CambioSueldoService;
use App\Models\FH\CambioSueldo;
use App\Models\FH\Bitacora;
use App\Services\FH\BitacoraService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\FH\Colaborador;
use App\Services\FH\ColaboradorService;
use App\Services\FH\ExcelColaboradoresService;
use App\Services\FH\JerarquiaService;
use App\Services\FH\PermisoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ColaboradorController extends FhController
{
    public function __construct(
        private ColaboradorService $servicio,
        private JerarquiaService $jerarquia,
        private PermisoService $permisos,
    ) {
    }

    private const FILTROS_PADRON = [
        'search' => 'nullable|string|max:100',
        'estatus' => 'nullable|in:BORRADOR,ACTIVO,BAJA',
        'id_empresa' => 'nullable|integer',
        'id_direccion' => 'nullable|integer',
        'id_area' => 'nullable|integer',
        'id_puesto' => 'nullable|integer',
        'id_proyecto' => 'nullable|integer',
        'id_jefe_inmediato' => 'nullable|integer',
    ];

    /** Padrón con filtros, paginado. Solo devuelve lo que el alcance del usuario permite ver. */
    public function getColaboradores(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $f = $this->validar($request, self::FILTROS_PADRON + ['per_page' => 'nullable|integer|min:1|max:500']);
            $pagina = $this->consultaPadron($f, 'colaboradores.ver')
                ->orderBy('apellido_paterno')->orderBy('nombre')->paginate($f['per_page'] ?? 50);
            $this->ocultarSensibles($pagina->getCollection());
            return $pagina;
        }, 'Error al obtener los colaboradores.', false);
    }

    /** Padrón a Excel con los mismos filtros de la pantalla; el alcance es el del permiso colaboradores.exportar. */
    public function exportarColaboradores(Request $request, ExcelColaboradoresService $excel)
    {
        return $this->ejecutar(function () use ($request, $excel) {
            $f = $this->validar($request, self::FILTROS_PADRON);
            $colaboradores = $this->consultaPadron($f, 'colaboradores.exportar')
                ->with(['area.empresaDireccion.direccion:id,clave,nombre', 'ubicacion:id,nombre', 'escolaridad:id,nombre'])
                ->orderBy('apellido_paterno')->orderBy('nombre')->get();
            $u = $this->usuario();
            $sensibles = fn (Colaborador $c) => $c->id === $u->id || $this->permisos->puedeSobre($u, 'colaboradores.ver_sensibles', $c);
            BitacoraService::registrar('EXPORTAR_PADRON', new Colaborador(), "Exportó {$colaboradores->count()} colaboradores", null, $f);
            return $excel->exportar($colaboradores, $sensibles, $this->permisos->puede($u, 'colaboradores.ver_sensibles'));
        }, 'Error al exportar el padrón.', false);
    }

    private function consultaPadron(array $f, string $permiso)
    {
        $q = Colaborador::query()
            ->with(['puesto:id,clave,nombre', 'area:id,nombre,id_empresa_direccion', 'area.empresaDireccion.direccion:id,clave,nombre',
                'empresa:id,clave,nombre', 'jefeInmediato:id,nombre,apellido_paterno,apellido_materno',
                'asignacionesVigentes.proyecto:id,clave,nombre'])
            ->buscar($f['search'] ?? null)
            ->where('estatus', $f['estatus'] ?? Colaborador::ACTIVO);

        foreach (['id_empresa', 'id_area', 'id_puesto', 'id_jefe_inmediato'] as $campo) {
            if (!empty($f[$campo])) {
                $q->where($campo, $f[$campo]);
            }
        }
        if (!empty($f['id_direccion'])) {
            $q->whereHas('area.empresaDireccion', fn ($w) => $w->where('id_direccion', $f['id_direccion']));
        }
        if (!empty($f['id_proyecto'])) {
            $q->whereHas('asignacionesVigentes', fn ($w) => $w->where('id_proyecto', $f['id_proyecto']));
        }
        return $this->permisos->filtrarColaboradores($q, $this->usuario(), $permiso);
    }

    /** Expediente completo de un colaborador. */
    public function getColaboradorPorId(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            $c = $this->colaborador($id, 'colaboradores.ver');
            $c->load([
                'empresa:id,clave,nombre', 'area.empresaDireccion.direccion:id,clave,nombre', 'area.empresaDireccion.director:id,nombre,apellido_paterno,apellido_materno',
                'puesto', 'jefeInmediato:id,nombre,apellido_paterno,apellido_materno,id_puesto', 'jefeInmediato.puesto:id,nombre',
                'ubicacion', 'transporte', 'escolaridad', 'horario.dias', 'motivoBaja', 'domicilio', 'roles:id,clave,nombre',
                'asignacionesVigentes.proyecto:id,clave,nombre',
            ]);
            $c->setAttribute('avance_expediente', $this->servicio->avanceExpediente($c));
            $c->setAttribute('subordinados_directos', $c->subordinados()->activos()->count());
            if (app(PermisoService::class)->puedeSobre($this->usuario(), 'colaboradores.editar', $c)) {
                $c->setAttribute('acceso', app(AccesoService::class)->resumen($c));
            }
            $this->ocultarSensibles(collect([$c]));
            return $c;
        }, 'Error al obtener el colaborador.', false);
    }

    /** Alta. Con activar=false se guarda como borrador (alta en dos tiempos). */
    public function createColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $datos = $this->validar($request, $this->reglas(null) + ['activar' => 'boolean']);
            $c = $this->servicio->crear($datos, (bool) ($datos['activar'] ?? false));
            return $this->conAccesoNuevo($c);
        }, 'Error al registrar el colaborador.');
    }

    public function editarColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = (int) $this->validar($request, ['id' => 'required|integer'])['id'];
            $c = $this->colaborador($id, 'colaboradores.editar');
            $datos = $this->validar($request, $this->reglas($id, true));
            return $this->servicio->actualizar($c, $datos);
        }, 'Error al editar el colaborador.');
    }

    public function activarColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            $c = $this->servicio->activar($this->colaborador($id, 'colaboradores.editar'));
            return $this->conAccesoNuevo($c);
        }, 'Error al activar el colaborador.');
    }

    /** Genera (o restablece) la contraseña temporal del colaborador; se muestra una sola vez. */
    public function generarAccesoColaborador(Request $request, AccesoService $acceso)
    {
        return $this->ejecutar(function () use ($request, $acceso) {
            $datos = $this->validar($request, ['id' => 'required|integer', 'enviar_correo' => 'boolean']);
            $c = $this->colaborador($datos['id'], 'colaboradores.editar');
            return $acceso->generarAcceso($c, (bool) ($datos['enviar_correo'] ?? false));
        }, 'Error al generar el acceso.');
    }

    /**
     * Al activar a alguien que no entra desde Arjion y aún no tiene contraseña, se le genera su acceso
     * y se devuelve en "acceso_nuevo" para que Factor Humano lo entregue (solo se muestra esta vez).
     */
    private function conAccesoNuevo(Colaborador $c)
    {
        if ($c->estatus === Colaborador::ACTIVO && !$c->password && $c->legacy_id_usuario === null) {
            $c->setAttribute('acceso_nuevo', app(AccesoService::class)->generarAcceso($c));
        }
        return $c;
    }

    public function bajaColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $datos = $this->validar($request, [
                'id' => 'required|integer',
                'fecha_baja' => 'required|date',
                'id_motivo_baja' => 'required|integer|exists:fh_cat_motivos_baja,id',
                'comentario_baja' => 'nullable|string|max:1000',
                'fecha_fin_relacion' => 'nullable|date',
                'rotacion' => 'nullable|boolean',
                'recontratable' => 'nullable|boolean',
                'id_jefe_reemplazo' => 'nullable|integer|exists:fh_colaboradores,id',
            ]);
            return $this->servicio->darDeBaja($this->colaborador($datos['id'], 'colaboradores.baja'), $datos);
        }, 'Error al dar de baja al colaborador.');
    }

    public function getAvanceExpediente(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            return $this->servicio->avanceExpediente($this->colaborador($id, 'colaboradores.ver'));
        }, 'Error al calcular el avance del expediente.', false);
    }

    public function getSubordinados(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $f = $this->validar($request, ['id' => 'required|integer', 'recursivo' => 'nullable|boolean']);
            $c = $this->colaborador($f['id'], 'colaboradores.ver');
            $ids = !empty($f['recursivo'])
                ? $this->jerarquia->subordinadosIds($c->id, true)
                : $c->subordinados()->activos()->pluck('id')->all();
            $q = Colaborador::with('puesto:id,nombre', 'area:id,nombre')->whereIn('id', $ids)
                ->select(['id', 'nombre', 'apellido_paterno', 'apellido_materno', 'id_puesto', 'id_area', 'id_jefe_inmediato']);
            return $this->permisos->filtrarColaboradores($q, $this->usuario(), 'colaboradores.ver')->get();
        }, 'Error al obtener los subordinados.', false);
    }

    public function getCadenaMando(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            return $this->jerarquia->cadenaMando($this->colaborador($id, 'colaboradores.ver')->id);
        }, 'Error al obtener la cadena de mando.', false);
    }

    public function getOrganigrama(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $f = $this->validar($request, ['id_raiz' => 'nullable|integer|exists:fh_colaboradores,id']);
            return $this->jerarquia->organigrama($f['id_raiz'] ?? null);
        }, 'Error al generar el organigrama.', false);
    }

    public function getBitacoraColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            $c = $this->colaborador($id, 'bitacora.ver');
            return Bitacora::with('usuario:id,nombre,apellido_paterno')
                ->where('id_colaborador', $c->id)->orderByDesc('id')->paginate(50);
        }, 'Error al obtener la bitácora.', false);
    }

    /** Sueldo vigente e historial: quien ve los datos sensibles de la persona (y cada quien el suyo). */
    public function getSueldosColaborador(Request $request, SueldoService $sueldos)
    {
        return $this->ejecutar(function () use ($request, $sueldos) {
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            $c = Colaborador::findOrFail($id);
            $u = $this->usuario();
            if ($c->id !== $u->id && !$this->permisos->puedeSobre($u, 'colaboradores.ver_sensibles', $c)) {
                throw new AuthorizationException('No tienes permiso para ver el sueldo de este colaborador.');
            }
            return [
                'vigente' => $c->sueldo_contrato,
                // Trámites de cambio de sueldo (en curso primero)
                'solicitudes' => CambioSueldo::where('id_colaborador', $c->id)
                    ->with(['solicitante:id,nombre,apellido_paterno', 'autorizaciones.respondio:id,nombre,apellido_paterno', 'autorizaciones.rol:id,clave,nombre'])
                    ->orderByRaw("CASE WHEN estatus IN ('PENDIENTE','AUTORIZADA') THEN 0 ELSE 1 END")->orderByDesc('id')->limit(10)->get(),
                'puede_cambiar' => $this->permisos->puedeSobre($u, 'colaboradores.editar', $c)
                    && $this->permisos->puedeSobre($u, 'colaboradores.ver_sensibles', $c),
                'historial' => $sueldos->historial($c),
            ];
        }, 'Error al obtener el sueldo.', false);
    }

    /** Solicita un cambio de sueldo; se aplica cuando lo autoriza la Dirección General. */
    public function solicitarCambioSueldo(Request $request, CambioSueldoService $cambios)
    {
        return $this->ejecutar(function () use ($request, $cambios) {
            $datos = $this->validar($request, [
                'id' => 'required|integer',
                'sueldo' => 'required|numeric|min:0|max:9999999999',
                'compensaciones' => 'nullable|numeric|min:0',
                'viaticos' => 'nullable|numeric|min:0',
                'compensacion_especial' => 'nullable|numeric|min:0',
                'prima_vacacional' => 'nullable|numeric|min:0',
                'otros' => 'nullable|numeric|min:0',
                'fecha_inicio' => 'required|date',
                'motivo' => 'required|string|max:255',
            ]);
            $c = $this->colaborador($datos['id'], 'colaboradores.editar');
            if (!$this->permisos->puedeSobre($this->usuario(), 'colaboradores.ver_sensibles', $c)) {
                throw new AuthorizationException('No tienes permiso para cambiar el sueldo de este colaborador.');
            }
            return $cambios->solicitar($c, $datos, $this->usuario());
        }, 'Error al solicitar el cambio de sueldo.');
    }

    public function cancelarCambioSueldo(Request $request, CambioSueldoService $cambios)
    {
        return $this->ejecutar(function () use ($request, $cambios) {
            $datos = $this->validar($request, ['id' => 'required|integer', 'motivo' => 'nullable|string|max:255']);
            $cs = CambioSueldo::findOrFail($datos['id']);
            $this->colaborador($cs->id_colaborador, 'colaboradores.editar');
            $cambios->cancelar($cs, $datos['motivo'] ?? null);
            return $cs->fresh();
        }, 'Error al cancelar el cambio de sueldo.');
    }

    /**
     * Directorio para selectores (jefe inmediato, director, suplente...): solo nombre, puesto y área
     * de colaboradores activos, lo mismo que ya muestra el organigrama. No aplica el alcance del padrón
     * porque, por ejemplo, un director debe poder elegir como jefe a alguien de otra dirección.
     */
    public function buscarColaboradores(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $f = $this->validar($request, [
                'search' => 'nullable|string|max:100',
                'limit' => 'nullable|integer|min:1|max:50',
                // Opcional: solo personas sobre las que el usuario tiene alguno de estos permisos (p. ej. para registrar incidencias)
                'permisos' => 'nullable|string|max:200',
            ]);
            $u = $this->usuario();
            $permisos = array_filter(array_map('trim', explode(',', $f['permisos'] ?? '')));
            return Colaborador::activos()
                ->with(['puesto:id,nombre', 'area:id,nombre'])
                ->when($permisos, fn ($q) => $q->where(function ($w) use ($permisos, $u) {
                    $w->whereRaw('1 = 0');
                    foreach ($permisos as $permiso) {
                        // El permiso de equipo solo cuenta si la persona tiene gente a su cargo
                        if ($permiso === 'incidencias.equipo' && !$this->permisos->tieneEquipo($u)) {
                            continue;
                        }
                        $w->orWhereIn('id', $this->permisos->filtrarColaboradores(Colaborador::query(), $u, $permiso)->select('id'));
                    }
                }))
                ->when($f['search'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w
                    ->where('nombre', 'like', "%{$t}%")
                    ->orWhere('apellido_paterno', 'like', "%{$t}%")
                    ->orWhere('apellido_materno', 'like', "%{$t}%")
                    ->orWhere('no_control', 'like', "%{$t}%")))
                ->orderBy('apellido_paterno')->orderBy('nombre')
                ->limit($f['limit'] ?? 20)
                ->get(['id', 'nombre', 'apellido_paterno', 'apellido_materno', 'id_puesto', 'id_area'])
                ->map(fn (Colaborador $c) => [
                    'id' => $c->id,
                    'nombre_completo' => $c->nombre_completo,
                    'puesto' => $c->puesto ? ['id' => $c->puesto->id, 'nombre' => $c->puesto->nombre] : null,
                    'area' => $c->area?->nombre,
                ]);
        }, 'Error al buscar colaboradores.', false);
    }

    /* ---------------- Foto ---------------- */

    /** Sube o reemplaza la foto. FH (expediente.editar) o el propio colaborador (autoservicio con cv.editar). */
    public function subirFotoColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_colaborador' => 'required|integer',
                'foto' => 'required|image|mimes:jpg,jpeg,png,webp|max:' . config('fh.max_foto_kb'),
            ]);
            $c = $this->colaboradorParaFoto($d['id_colaborador']);
            $anterior = $c->foto_path;
            $c->foto_path = $this->guardarFoto($request->file('foto'), $c->id);
            $c->save();
            if ($anterior) {
                Storage::disk(config('fh.disco_documentos'))->delete($anterior);
            }
            BitacoraService::registrar('FOTO', $c, 'Foto actualizada' . ($c->id === $this->usuario()->id ? ' (autoservicio)' : ''), null, null, $c->id);
            return ['id' => $c->id, 'tiene_foto' => true, 'foto_version' => $c->updated_at?->timestamp];
        }, 'Error al guardar la foto.');
    }

    public function eliminarFotoColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $c = $this->colaboradorParaFoto($this->validar($request, ['id_colaborador' => 'required|integer'])['id_colaborador']);
            if ($c->foto_path) {
                Storage::disk(config('fh.disco_documentos'))->delete($c->foto_path);
                $c->update(['foto_path' => null]);
                BitacoraService::registrar('FOTO', $c, 'Foto eliminada', null, null, $c->id);
            }
            return ['id' => $c->id, 'tiene_foto' => false];
        }, 'Error al eliminar la foto.');
    }

    /**
     * La foto es parte del directorio (como nombre, puesto y área en el organigrama): la ve cualquier usuario del módulo
     * si el colaborador está activo; la de borradores y bajas solo quien puede consultar a esa persona.
     */
    public function getFotoColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            $c = Colaborador::findOrFail($id);
            if ($c->estatus !== Colaborador::ACTIVO) {
                $this->autorizarSobre('colaboradores.ver', $c);
            }
            $disco = Storage::disk(config('fh.disco_documentos'));
            if (!$c->foto_path || !$disco->exists($c->foto_path)) {
                abort(404, 'El colaborador no tiene foto.');
            }
            return response($disco->get($c->foto_path), 200, [
                'Content-Type' => $disco->mimeType($c->foto_path) ?: 'image/jpeg',
                'Cache-Control' => 'private, max-age=86400',
            ]);
        }, 'Error al obtener la foto.', false);
    }

    private function colaboradorParaFoto(int $id): Colaborador
    {
        $c = Colaborador::findOrFail($id);
        $u = $this->usuario();
        $puede = $this->permisos->puedeSobre($u, 'expediente.editar', $c)
            || ($c->id === $u->id && $this->permisos->puedeSobre($u, 'cv.editar', $c));
        if (!$puede) {
            throw new AuthorizationException('No tienes permiso para cambiar la foto de este colaborador.');
        }
        return $c;
    }

    /** Recorta al centro en cuadrado y reduce a 512 px (si el servidor tiene GD); si no, guarda el original. */
    private function guardarFoto(UploadedFile $archivo, int $idColaborador): string
    {
        $carpeta = config('fh.carpeta_documentos') . "/{$idColaborador}/foto";
        $disco = config('fh.disco_documentos');
        $lado = (int) config('fh.foto_lado_px');
        $origen = function_exists('imagecreatefromstring') ? @imagecreatefromstring($archivo->get()) : false;
        if (!$origen) {
            return $archivo->store($carpeta, $disco);
        }
        $ancho = imagesx($origen);
        $alto = imagesy($origen);
        $corte = min($ancho, $alto);
        $destino = imagecreatetruecolor(min($lado, $corte), min($lado, $corte));
        imagecopyresampled($destino, $origen, 0, 0, (int) (($ancho - $corte) / 2), (int) (($alto - $corte) / 2),
            imagesx($destino), imagesy($destino), $corte, $corte);
        ob_start();
        imagejpeg($destino, null, 85);
        $jpg = ob_get_clean();
        imagedestroy($origen);
        imagedestroy($destino);
        $ruta = $carpeta . '/' . Str::uuid() . '.jpg';
        Storage::disk($disco)->put($ruta, $jpg);
        return $ruta;
    }

    /** Autocompleta domicilio a partir del C.P. usando el catálogo SEPOMEX que ya tiene Arjion. */
    public function buscarCodigoPostal(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $cp = $this->validar($request, ['cp' => 'required|digits:5'])['cp'];
            return DB::connection('mysql_arjion')->table('v_direcciones')
                ->where('valor', $cp)
                ->orderBy('nombre_colonia')
                ->get(['nombre_colonia as colonia', 'nombre_ciudad as municipio', 'nombre_estado as estado', 'valor as codigo_postal']);
        }, 'Error al consultar el código postal.', false);
    }

    private function reglas(?int $id, bool $edicion = false): array
    {
        return ColaboradorService::reglas($id, $edicion);
    }

    /** Sueldo, NSS, CURP, etc. solo para quien tiene colaboradores.ver_sensibles sobre esa persona. */
    private function ocultarSensibles($colaboradores): void
    {
        $usuario = $this->usuario();
        foreach ($colaboradores as $c) {
            if ($c->id !== $usuario->id && !$this->permisos->puedeSobre($usuario, 'colaboradores.ver_sensibles', $c)) {
                $c->makeHidden(Colaborador::CAMPOS_SENSIBLES);
            }
        }
    }
}
