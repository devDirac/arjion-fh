<?php

namespace App\Services\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Area;
use App\Models\FH\Colaborador;
use App\Models\FH\ColaboradorDocumento;
use App\Models\FH\HistorialJefeInmediato;
use App\Models\FH\HistorialSueldo;
use App\Models\FH\Rol;
use App\Models\FH\TipoDocumento;
use App\Models\FH\Transferencia;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Alta en dos tiempos: se puede guardar como BORRADOR con lo mínimo y activar
 * cuando ya tiene adscripción, puesto, jefe (si no es raíz), proyecto principal y fecha de ingreso.
 */
class ColaboradorService
{
    /** Campos de fh_colaboradores que se aceptan desde el formulario. */
    public const CAMPOS = [
        'no_control', 'usuario', 'nombre', 'apellido_paterno', 'apellido_materno', 'genero', 'fecha_nacimiento',
        'curp', 'rfc', 'nss', 'tipo_sangre', 'alergias', 'no_dependientes', 'correo', 'correo_personal',
        'telefono', 'telefono_empresa', 'extension', 'celular', 'id_escolaridad', 'estatus_titulo',
        'titulo_profesional', 'titulo_abrev', 'id_area', 'id_puesto', 'id_ubicacion', 'id_transporte',
        'id_horario', 'rfid', 'fecha_ingreso', 'sueldo_contrato', 'odoo_id', 'legacy_id_usuario',
    ];

    public const CAMPOS_DOMICILIO = [
        'calle', 'numero_ext', 'numero_int', 'colonia', 'municipio', 'estado', 'codigo_postal', 'pais',
        'latitud', 'longitud', 'contacto_emergencia_nombre', 'contacto_emergencia_telefono', 'contacto_emergencia_parentesco',
    ];

    public function __construct(
        private JerarquiaService $jerarquia,
        private AsignacionService $asignaciones,
        private AutorizacionService $autorizaciones,
    ) {
    }

    /** Reglas de validación del alta/edición (las usa también la importación de Excel). */
    public static function reglas(?int $id, bool $edicion = false): array
    {
        $req = $edicion ? 'sometimes|required' : 'required';
        return [
            'nombre' => "{$req}|string|max:100",
            'apellido_paterno' => "{$req}|string|max:100",
            'apellido_materno' => 'nullable|string|max:100',
            'no_control' => ['nullable', 'string', 'max:20', Rule::unique('fh_colaboradores', 'no_control')->ignore($id)],
            'usuario' => ['nullable', 'string', 'max:60', Rule::unique('fh_colaboradores', 'usuario')->ignore($id)],
            'correo' => ['nullable', 'email', 'max:150', Rule::unique('fh_colaboradores', 'correo')->ignore($id)],
            'curp' => ['nullable', 'string', 'size:18', 'regex:/^[A-Z]{4}\d{6}[HMX][A-Z]{5}[A-Z0-9]\d$/', Rule::unique('fh_colaboradores', 'curp')->ignore($id)],
            'rfc' => ['nullable', 'string', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/'],
            'nss' => 'nullable|digits:11',
            'genero' => 'nullable|in:M,F,X',
            'fecha_nacimiento' => 'nullable|date|before:today',
            'tipo_sangre' => 'nullable|string|max:5',
            'alergias' => 'nullable|string|max:1000',
            'no_dependientes' => 'nullable|integer|min:0|max:30',
            'correo_personal' => 'nullable|email|max:150',
            'telefono' => 'nullable|string|max:20',
            'telefono_empresa' => 'nullable|string|max:20',
            'extension' => 'nullable|string|max:10',
            'celular' => 'nullable|string|max:20',
            'id_escolaridad' => 'nullable|integer|exists:fh_cat_escolaridades,id',
            'estatus_titulo' => 'nullable|in:TITULADO,PASANTE,TRUNCO',
            'titulo_profesional' => 'nullable|string|max:150',
            'titulo_abrev' => 'nullable|string|max:20',
            'id_area' => 'nullable|integer|exists:fh_cat_areas,id',
            'id_puesto' => 'nullable|integer|exists:fh_cat_puestos,id',
            'id_jefe_inmediato' => 'nullable|integer|exists:fh_colaboradores,id',
            'id_ubicacion' => 'nullable|integer|exists:fh_cat_ubicaciones,id',
            'id_transporte' => 'nullable|integer|exists:fh_cat_transportes,id',
            'id_horario' => 'nullable|integer|exists:fh_horarios,id',
            'id_proyecto_principal' => 'nullable|integer|exists:fh_cat_proyectos,id',
            'rfid' => 'nullable|string|max:50',
            'fecha_ingreso' => 'nullable|date',
            'sueldo_contrato' => 'nullable|numeric|min:0',
            'odoo_id' => 'nullable|integer',
            'legacy_id_usuario' => ['nullable', 'integer', Rule::unique('fh_colaboradores', 'legacy_id_usuario')->ignore($id)],
            'domicilio' => 'nullable|array',
            'domicilio.codigo_postal' => 'nullable|digits:5',
            'domicilio.latitud' => 'nullable|numeric|between:-90,90',
            'domicilio.longitud' => 'nullable|numeric|between:-180,180',
            'domicilio.*' => 'nullable',
        ];
    }

    public function crear(array $datos, bool $activar): Colaborador
    {
        return DB::transaction(function () use ($datos, $activar) {
            $c = new Colaborador(Arr::only($datos, self::CAMPOS));
            $c->estatus = Colaborador::BORRADOR;
            $c->id_empresa = $this->empresaDeArea($datos['id_area'] ?? null);
            $c->created_by = auth()->id();
            $c->save();

            if (array_key_exists('id_jefe_inmediato', $datos) && $datos['id_jefe_inmediato']) {
                $this->jerarquia->validarJefe($c, (int) $datos['id_jefe_inmediato']);
                $c->update(['id_jefe_inmediato' => $datos['id_jefe_inmediato']]);
                HistorialJefeInmediato::create([
                    'id_colaborador' => $c->id,
                    'id_jefe' => $c->id_jefe_inmediato,
                    'fecha_inicio' => $datos['fecha_ingreso'] ?? Carbon::today()->toDateString(),
                    'registrado_por' => auth()->id(),
                ]);
            }

            $this->guardarDomicilio($c, $datos['domicilio'] ?? null);

            if (!empty($datos['id_proyecto_principal'])) {
                $this->asignaciones->asignarPrincipal($c, (int) $datos['id_proyecto_principal'], $datos['fecha_ingreso'] ?? null);
            }
            if (!empty($datos['sueldo_contrato'])) {
                HistorialSueldo::create([
                    'id_colaborador' => $c->id,
                    'sueldo' => $datos['sueldo_contrato'],
                    'fecha_inicio' => $datos['fecha_ingreso'] ?? Carbon::today()->toDateString(),
                    'motivo' => 'Alta',
                    'registrado_por' => auth()->id(),
                ]);
            }

            BitacoraService::registrar('ALTA', $c, 'Alta de colaborador', null, $c->toArray(), $c->id);

            if ($activar) {
                $this->activar($c);
            }
            return $c->fresh();
        });
    }

    public function actualizar(Colaborador $c, array $datos): Colaborador
    {
        return DB::transaction(function () use ($c, $datos) {
            $campos = Arr::only($datos, self::CAMPOS);

            // La adscripción de un colaborador activo cambia por transferencia, no por edición
            if ($c->estatus === Colaborador::ACTIVO && array_key_exists('id_area', $campos)
                && (int) $campos['id_area'] !== (int) $c->id_area) {
                throw new ReglaNegocioException('Para cambiar de área a un colaborador activo, solicite una transferencia.');
            }
            if (array_key_exists('id_area', $campos)) {
                $campos['id_empresa'] = $this->empresaDeArea($campos['id_area']);
            }

            // El sueldo de un activo cambia con historial (SueldoService); en un borrador se corrige directo
            $sueldoNuevo = null;
            if (array_key_exists('sueldo_contrato', $campos)) {
                $sueldo = $campos['sueldo_contrato'];
                $cambia = (string) ($sueldo === null ? '' : (float) $sueldo) !== (string) ($c->sueldo_contrato === null ? '' : (float) $c->sueldo_contrato);
                if ($cambia) {
                    $sueldoNuevo = ['valor' => $sueldo];
                }
                unset($campos['sueldo_contrato']);
            }

            $c->fill($campos);
            $c->updated_by = auth()->id();
            $c->save();
            BitacoraService::cambios($c, 'Edición de datos del colaborador', $c->id);

            if ($sueldoNuevo) {
                $sueldos = app(SueldoService::class);
                if ($c->estatus === Colaborador::ACTIVO && $sueldoNuevo['valor'] !== null && $sueldoNuevo['valor'] !== '') {
                    // Captura directa de Factor Humano: queda en el historial (un aumento con autorización de
                    // Dirección General se solicita desde la pestaña Sueldo)
                    $sueldos->cambiar($c, ['sueldo' => $sueldoNuevo['valor'], 'motivo' => 'Captura de Factor Humano']);
                } elseif ($c->estatus === Colaborador::BORRADOR) {
                    $c->forceFill(['sueldo_contrato' => $sueldoNuevo['valor'] === '' ? null : $sueldoNuevo['valor']])->save();
                    $sueldos->ajustarBorrador($c, $sueldoNuevo['valor']);
                }
            }

            if (array_key_exists('id_jefe_inmediato', $datos)) {
                $this->jerarquia->cambiarJefe($c, $datos['id_jefe_inmediato'] ? (int) $datos['id_jefe_inmediato'] : null);
            }
            if (array_key_exists('domicilio', $datos)) {
                $this->guardarDomicilio($c, $datos['domicilio']);
            }
            if ($c->estatus === Colaborador::BORRADOR) {
                $this->principalDeBorrador($c, !empty($datos['id_proyecto_principal']) ? (int) $datos['id_proyecto_principal'] : null);
            }
            return $c->fresh();
        });
    }

    /**
     * En un borrador el proyecto principal todavía no tiene historia: se corrige en el mismo registro
     * (proyecto y fecha de inicio = fecha de ingreso) en vez de cerrar uno y abrir otro.
     */
    private function principalDeBorrador(Colaborador $c, ?int $idProyecto): void
    {
        $principal = $c->asignacionesVigentes()->where('es_principal', true)->first();
        $fecha = $c->fecha_ingreso?->toDateString();
        if (!$principal) {
            if ($idProyecto) {
                $this->asignaciones->asignarPrincipal($c, $idProyecto, $fecha);
            }
            return;
        }
        $cambios = array_filter([
            'id_proyecto' => $idProyecto && $idProyecto !== (int) $principal->id_proyecto ? $idProyecto : null,
            'fecha_inicio' => $fecha && $fecha !== $principal->fecha_inicio?->toDateString() ? $fecha : null,
        ]);
        if ($cambios) {
            if (isset($cambios['id_proyecto'])) {
                $this->asignaciones->validarProyecto($cambios['id_proyecto']);
            }
            $antes = $principal->only(array_keys($cambios));
            $principal->update($cambios);
            BitacoraService::registrar('ASIGNAR_PRINCIPAL', $principal, 'Proyecto principal del borrador corregido', $antes, $cambios, $c->id);
        }
    }

    /** Lista lo que le falta a un borrador para poder activarse (vacía = listo). */
    public function faltantesParaActivar(Colaborador $c): array
    {
        $faltan = [];
        foreach (['nombre' => 'Nombre', 'apellido_paterno' => 'Apellido paterno', 'id_area' => 'Área',
                     'id_puesto' => 'Puesto', 'fecha_ingreso' => 'Fecha de ingreso'] as $campo => $etiqueta) {
            if (empty($c->{$campo})) {
                $faltan[] = $etiqueta;
            }
        }
        if (!$c->asignacionesVigentes()->where('es_principal', true)->exists()) {
            $faltan[] = 'Proyecto principal';
        }
        if (!$c->id_jefe_inmediato && Colaborador::activos()->exists()) {
            // Solo el primer colaborador (la raíz, p. ej. Dirección General) puede no tener jefe
            $hayOtraRaiz = Colaborador::activos()->whereNull('id_jefe_inmediato')->where('id', '!=', $c->id)->exists();
            if ($hayOtraRaiz) {
                $faltan[] = 'Jefe inmediato';
            }
        }
        return $faltan;
    }

    public function activar(Colaborador $c): Colaborador
    {
        if ($c->estatus === Colaborador::ACTIVO) {
            return $c;
        }
        $faltan = $this->faltantesParaActivar($c);
        if ($faltan) {
            throw new ReglaNegocioException('Faltan datos para activar al colaborador: ' . implode(', ', $faltan) . '.', $faltan);
        }
        $anterior = $c->estatus;
        $c->update(['estatus' => Colaborador::ACTIVO, 'fecha_baja' => null, 'id_motivo_baja' => null]);
        BitacoraService::registrar('ACTIVAR', $c, 'Colaborador activado', ['estatus' => $anterior], ['estatus' => Colaborador::ACTIVO], $c->id);

        // Todo colaborador activo tiene al menos el rol Colaborador (su expediente, su CV, sus incidencias)
        $idRol = Rol::where('clave', 'COLABORADOR')->where('estatus', 1)->value('id');
        if ($idRol && !$c->roles()->where('fh_roles.id', $idRol)->exists()) {
            $c->roles()->attach($idRol);
            BitacoraService::registrar('ASIGNAR_ROLES', $c, 'Rol Colaborador asignado al activar', null, ['roles' => ['COLABORADOR']], $c->id);
        }

        // Si viene de una requisición, la plaza queda cubierta
        app(RequisicionService::class)->colaboradorActivado($c);
        return $c;
    }

    /** Baja: no borra nada; cierra asignaciones y exige reasignar subordinados. */
    public function darDeBaja(Colaborador $c, array $datos): Colaborador
    {
        if ($c->estatus === Colaborador::BAJA) {
            throw new ReglaNegocioException('El colaborador ya está dado de baja.');
        }
        return DB::transaction(function () use ($c, $datos) {
            $fecha = $datos['fecha_baja'];
            $tieneEquipo = Colaborador::where('id_jefe_inmediato', $c->id)->activos()->exists();
            if ($tieneEquipo) {
                if (empty($datos['id_jefe_reemplazo']) || (int) $datos['id_jefe_reemplazo'] === $c->id) {
                    throw new ReglaNegocioException('El colaborador tiene subordinados activos: indique a quién reportarán (id_jefe_reemplazo).');
                }
                $this->jerarquia->reasignarSubordinados($c, (int) $datos['id_jefe_reemplazo'], $fecha);
            }

            $abiertas = Transferencia::where('id_colaborador', $c->id)
                ->whereIn('estatus', [Transferencia::PENDIENTE, Transferencia::AUTORIZADA])->get();
            foreach ($abiertas as $t) {
                $this->autorizaciones->cancelar(Transferencia::TRAMITE, $t->id);
                $t->update(['estatus' => Transferencia::CANCELADA]);
            }

            $this->asignaciones->cerrarTodas($c, $fecha);
            HistorialJefeInmediato::where('id_colaborador', $c->id)->whereNull('fecha_fin')->update(['fecha_fin' => $fecha]);
            HistorialSueldo::where('id_colaborador', $c->id)->whereNull('fecha_fin')->update(['fecha_fin' => $fecha]);

            $c->update([
                'estatus' => Colaborador::BAJA,
                'fecha_baja' => $fecha,
                'id_motivo_baja' => $datos['id_motivo_baja'],
                'comentario_baja' => $datos['comentario_baja'] ?? null,
                'fecha_fin_relacion' => $datos['fecha_fin_relacion'] ?? $fecha,
                'rotacion' => $datos['rotacion'] ?? null,
                'recontratable' => $datos['recontratable'] ?? null,
                'updated_by' => auth()->id(),
            ]);
            $c->tokens()->delete(); // cierra sus sesiones en el módulo

            BitacoraService::registrar('BAJA', $c, 'Baja de colaborador', null, Arr::only($datos, ['fecha_baja', 'id_motivo_baja', 'comentario_baja']), $c->id);
            return $c->fresh();
        });
    }

    /** % de avance del expediente: documentos obligatorios resueltos + datos clave capturados. */
    public function avanceExpediente(Colaborador $c): array
    {
        $obligatorios = TipoDocumento::where('estatus', 1)->where('obligatorio', true)->pluck('nombre', 'id');
        $resueltos = ColaboradorDocumento::where('id_colaborador', $c->id)->where('vigente', true)
            ->whereIn('id_tipo_documento', $obligatorios->keys())->pluck('id_tipo_documento')->unique();
        $documentosFaltantes = $obligatorios->except($resueltos->all())->values()->all();

        $datosClave = [
            'curp' => 'CURP', 'rfc' => 'RFC', 'nss' => 'NSS', 'fecha_nacimiento' => 'Fecha de nacimiento',
            'correo' => 'Correo', 'celular' => 'Celular', 'id_escolaridad' => 'Escolaridad', 'id_horario' => 'Horario',
        ];
        $datosFaltantes = [];
        foreach ($datosClave as $campo => $etiqueta) {
            if (empty($c->{$campo})) {
                $datosFaltantes[] = $etiqueta;
            }
        }
        if (!$c->domicilio()->whereNotNull('codigo_postal')->exists()) {
            $datosFaltantes[] = 'Domicilio';
        }

        $total = $obligatorios->count() + count($datosClave) + 1;
        $completos = $total - count($documentosFaltantes) - count($datosFaltantes);

        return [
            'porcentaje' => $total ? (int) round($completos * 100 / $total) : 100,
            'documentos_faltantes' => $documentosFaltantes,
            'datos_faltantes' => $datosFaltantes,
            'faltantes_para_activar' => $c->estatus === Colaborador::BORRADOR ? $this->faltantesParaActivar($c) : [],
        ];
    }

    private function guardarDomicilio(Colaborador $c, ?array $domicilio): void
    {
        if ($domicilio === null) {
            return;
        }
        $c->domicilio()->updateOrCreate(['id_colaborador' => $c->id], Arr::only($domicilio, self::CAMPOS_DOMICILIO));
    }

    private function empresaDeArea($idArea): ?int
    {
        if (!$idArea) {
            return null;
        }
        $area = Area::with('empresaDireccion')->find($idArea);
        if (!$area || (int) $area->estatus !== 1) {
            throw new ReglaNegocioException('El área no existe o está inactiva.');
        }
        return $area->empresaDireccion->id_empresa;
    }
}
