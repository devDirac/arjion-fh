<?php

namespace App\Services\FH;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Migra catálogos y usuarios de Arjion (db_dirac) a las tablas fh_*.
 *
 * - Solo lee de Arjion (conexión mysql_arjion); nunca escribe ahí.
 * - Se puede correr varias veces: cada registro se reconoce por su legacy_id / legacy_id_usuario.
 *   Un catálogo que ya existe en el sistema nuevo con el mismo nombre se vincula (no se duplica).
 * - Lo que no se puede migrar tal cual (correo o CURP repetidos, jefe inexistente, ciclos de jefes...)
 *   se deja vacío y queda en el reporte de avisos.
 *
 * Equivalencias principales:
 *   cat_empresas → fh_cat_empresas · cat_areas (son direcciones) → fh_cat_direcciones
 *   cat_areas_direcciones (son áreas) → fh_empresa_direccion + fh_cat_areas · cat_perfil_dirac → fh_cat_puestos
 *   proyectos_sgi → fh_cat_proyectos · cat_escolaridad, cat_certificaciones, cat_archivos_usuarios, cat_gfh_vacunas
 *   usuarios_dirac + direcciones + usuario_area_direccion + usuario_perfil_dirac + usuario_proyecto
 *     → fh_colaboradores, fh_colaborador_domicilios, fh_asignaciones_proyecto, fh_historial_jefe_inmediato, roles
 */
class MigracionArjionService
{
    /** Valores fijos de Arjion (formulario de registro de usuarios). */
    public const UBICACIONES = [
        1 => ['OC', 'Oficinas Centrales'],
        2 => ['HO', 'Home Office'],
        3 => ['IT', 'Itinerante'],
        0 => ['OTRA', 'Otra'],
    ];
    public const TRANSPORTES = [
        1 => ['TP', 'Transporte público'],
        2 => ['AP', 'A pie'],
        3 => ['BC', 'Bicicleta'],
        4 => ['AT', 'Automóvil'],
        5 => ['MT', 'Motocicleta'],
        6 => ['UB', 'Uber'],
        7 => ['T', 'Taxi'],
        8 => ['AC', 'Automóvil compartido'],
    ];
    private const TITULO = [1 => 'TITULADO', 2 => 'PASANTE', 3 => 'TRUNCO'];

    private ConnectionInterface $arjion;
    private bool $soloNuevos = false;

    /** legacy_id => id nuevo, por entidad */
    private array $mapa = [];
    /** [entidad => [creados, actualizados, vinculados, omitidos]] */
    private array $conteo = [];
    /** [[entidad, legacy_id, aviso]] */
    private array $avisos = [];

    public function conexion(string $nombre): static
    {
        $this->arjion = DB::connection($nombre);
        return $this;
    }

    public function soloNuevos(bool $valor = true): static
    {
        $this->soloNuevos = $valor;
        return $this;
    }

    public function conteo(): array
    {
        return $this->conteo;
    }

    public function avisos(): array
    {
        return $this->avisos;
    }

    /** Corre todo: primero catálogos y después colaboradores. */
    public function migrar(bool $conColaboradores = true): void
    {
        $this->catalogos();
        if ($conColaboradores) {
            $this->colaboradores();
        }
    }

    // ---------------------------------------------------------------- catálogos

    public function catalogos(): void
    {
        $this->catalogo('fh_cat_empresas', 'empresas', $this->leer('cat_empresas'), fn ($r) => [
            'clave' => $r->clave,
            'nombre' => $r->nombre,
            'razon_social' => $this->texto($r->descripcion, 200),
            'estatus' => $this->estatus($r->estatus),
        ]);
        $this->catalogo('fh_cat_direcciones', 'direcciones', $this->leer('cat_areas'), fn ($r) => [
            'clave' => $r->clave,
            'nombre' => $r->nombre,
            'descripcion' => $this->texto($r->descripcion, 255),
            'estatus' => $this->estatus($r->estatus),
        ]);
        $this->catalogo('fh_cat_puestos', 'puestos', $this->leer('cat_perfil_dirac'), fn ($r) => [
            'clave' => $r->clave,
            'nombre' => $r->nombre,
            'nombre_ingles' => $this->texto($r->nombre_ingles ?? null, 150),
            'descripcion' => $this->texto($r->descripcion),
            'requiere_titulo' => (int) ($r->titulo ?? 0) === 1,
            'evaluacion' => (int) ($r->evaluacion ?? 0) === 1,
            'estatus' => $this->estatus($r->estatus),
        ]);
        $this->catalogo('fh_cat_proyectos', 'proyectos', $this->leer('proyectos_sgi'), fn ($r) => [
            'clave' => $r->clave,
            'nombre' => $r->nombre,
            'estatus' => $this->estatus($r->estatus),
        ], 30);
        $this->catalogo('fh_cat_escolaridades', 'escolaridades', $this->leer('cat_escolaridad'), fn ($r) => [
            'clave' => $r->clave,
            'nombre' => $r->nombre,
            'valor' => (int) ($r->valor ?? 0),
            'estatus' => $this->estatus($r->estatus),
        ]);
        $this->catalogo('fh_cat_certificaciones', 'certificaciones', $this->leer('cat_certificaciones'), fn ($r) => [
            'clave' => $r->clave,
            'nombre' => $r->nombre,
            'descripcion' => $this->texto($r->descripcion, 255),
            'estatus' => $this->estatus($r->estatus),
        ]);
        $this->catalogo('fh_cat_tipos_documento', 'tipos de documento', $this->leer('cat_archivos_usuarios'), fn ($r) => [
            'clave' => $r->clave,
            'nombre' => $r->nombre,
            'descripcion' => $this->texto($r->descripcion, 255),
            'obligatorio' => (int) ($r->obligatorio ?? 2) === 1,
            'estatus' => $this->estatus($r->estatus),
        ]);
        $this->catalogo('fh_cat_vacunas', 'vacunas', $this->leer('cat_gfh_vacunas'), fn ($r) => [
            'clave' => $r->clave,
            'nombre' => $r->nombre,
            'dosis' => max(1, min(20, (int) ($r->dosis ?? 1))),
            'estatus' => $this->estatus($r->estatus),
        ]);

        $fijos = fn (array $valores) => collect($valores)->map(fn ($v, $id) => (object) [
            'id' => $id, 'clave' => $v[0], 'nombre' => $v[1], 'estatus' => 1,
        ])->values();
        $this->catalogo('fh_cat_ubicaciones', 'ubicaciones', $fijos(self::UBICACIONES), fn ($r) => [
            'clave' => $r->clave, 'nombre' => $r->nombre, 'estatus' => 1,
        ]);
        $this->catalogo('fh_cat_transportes', 'transportes', $fijos(self::TRANSPORTES), fn ($r) => [
            'clave' => $r->clave, 'nombre' => $r->nombre, 'estatus' => 1,
        ]);
        // Motivos de baja: el catálogo base ya trae los de Arjion (1 renuncia, 2 demanda); aquí solo se leen
        $this->mapa['motivos'] = DB::table('fh_cat_motivos_baja')->whereNotNull('legacy_id')->pluck('id', 'legacy_id')->all();
    }

    /**
     * Inserta o actualiza un catálogo. Reconoce cada renglón por legacy_id; si no lo tiene, por nombre
     * (para no duplicar lo que ya trae el catálogo base). Devuelve el mapa legacy_id => id.
     */
    private function catalogo(string $tabla, string $entidad, iterable $filas, callable $mapear, int $largoClave = 20): void
    {
        $this->conteo[$entidad] ??= [0, 0, 0, 0];
        $existentes = DB::table($tabla)->get(['id', 'clave', 'nombre', 'legacy_id']);
        $porLegacy = $existentes->whereNotNull('legacy_id')->keyBy('legacy_id');
        $porNombre = $existentes->whereNull('legacy_id')->keyBy(fn ($e) => $this->normal($e->nombre));
        $claves = $existentes->pluck('id', 'clave')->mapWithKeys(fn ($id, $c) => [$this->llave($c) => $id])->all();

        foreach ($filas as $r) {
            $datos = $mapear($r);
            $datos['nombre'] = $this->texto($datos['nombre'] ?? null, 150);
            if (!$datos['nombre']) {
                $this->aviso($entidad, $r->id, 'Sin nombre: no se migró.');
                $this->conteo[$entidad][3]++;
                continue;
            }
            $claveLegada = $datos['clave'];
            unset($datos['clave']);

            if ($actual = $porLegacy->get($r->id)) {
                if (!$this->soloNuevos) {
                    DB::table($tabla)->where('id', $actual->id)->update($datos + ['updated_at' => now()]);
                    $this->conteo[$entidad][1]++;
                }
                $this->mapa[$entidad][$r->id] = $actual->id;
                continue;
            }
            if ($actual = $porNombre->get($this->normal($datos['nombre']))) {
                // Ya existe (catálogo base): solo se vincula, se conserva su clave y su nombre
                DB::table($tabla)->where('id', $actual->id)->update(['legacy_id' => $r->id, 'updated_at' => now()]);
                $porNombre->forget($this->normal($datos['nombre']));
                $this->mapa[$entidad][$r->id] = $actual->id;
                $this->conteo[$entidad][2]++;
                continue;
            }
            $clave = $this->claveUnica($claveLegada, $datos['nombre'], $r->id, $largoClave, $claves);
            $id = DB::table($tabla)->insertGetId($datos + [
                'clave' => $clave, 'legacy_id' => $r->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $claves[$this->llave($clave)] = $id;
            $this->mapa[$entidad][$r->id] = $id;
            $this->conteo[$entidad][0]++;
        }
    }

    // ------------------------------------------------------------ colaboradores

    public function colaboradores(): void
    {
        foreach (['empresas', 'direcciones', 'puestos', 'proyectos', 'escolaridades', 'ubicaciones', 'transportes'] as $e) {
            $this->mapa[$e] ??= DB::table($this->tablaDe($e))->whereNotNull('legacy_id')->pluck('id', 'legacy_id')->all();
        }
        $this->mapa['motivos'] ??= DB::table('fh_cat_motivos_baja')->whereNotNull('legacy_id')->pluck('id', 'legacy_id')->all();

        $usuarios = $this->leer('usuarios_dirac', 'id_usuario')
            ->each(function ($u) {
                // En Arjion: activo = status 1 y eliminado 1 (la baja pone eliminado 0)
                $u->activo = (int) $u->status === 1 && (int) $u->eliminado === 1;
            })
            // Orden para repartir correo, usuario y CURP repetidos: primero los activos (el registro más antiguo
            // se queda con el dato) y después las bajas (la más reciente primero)
            ->sortBy([
                fn ($a, $b) => $b->activo <=> $a->activo,
                fn ($a, $b) => $a->activo ? $a->id_usuario <=> $b->id_usuario : $b->id_usuario <=> $a->id_usuario,
            ])
            ->values();
        $datos = $this->leer('direcciones', 'id_direccion')->keyBy('id_usuario');
        $areaDe = $this->leer('usuario_area_direccion')->keyBy('id_usuario');
        $puestoDe = $this->leer('usuario_perfil_dirac')->keyBy('id_usuario');
        $proyectoDe = $this->leer('usuario_proyecto')->keyBy('id_usuario');
        $areasLegadas = $this->leer('cat_areas_direcciones')->keyBy('id');
        $domicilios = $this->colonias($datos->pluck('id_colonia')->filter()->unique()->values());

        $this->estructura($usuarios, $areaDe, $areasLegadas);
        $this->conteo['colaboradores'] ??= [0, 0, 0, 0];
        $this->conteo['domicilios'] ??= [0, 0, 0, 0];

        foreach ($usuarios as $u) {
            $d = $datos->get($u->id_usuario);
            $fila = $this->datosColaborador($u, $d, $areaDe->get($u->id_usuario), $areasLegadas, $puestoDe->get($u->id_usuario));
            if (!$fila) {
                continue;
            }
            $existente = DB::table('fh_colaboradores')->where('legacy_id_usuario', $u->id_usuario)->first(['id', 'password']);
            if ($existente) {
                $id = $existente->id;
                if ($this->soloNuevos) {
                    $this->mapa['colaboradores'][$u->id_usuario] = $id;
                    continue;
                }
                if ($existente->password) {
                    unset($fila['password_legacy']);
                }
                DB::table('fh_colaboradores')->where('id', $id)->update($fila + ['updated_at' => now()]);
                $this->conteo['colaboradores'][1]++;
            } else {
                $id = DB::table('fh_colaboradores')->insertGetId($fila + [
                    'legacy_id_usuario' => $u->id_usuario, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->conteo['colaboradores'][0]++;
            }
            $this->mapa['colaboradores'][$u->id_usuario] = $id;
            if ($d) {
                $this->domicilio($id, $d, $domicilios);
            }
        }

        $this->jefes($usuarios);
        $this->directores($usuarios, $areaDe, $areasLegadas);
        $this->roles($usuarios);
        $this->asignaciones($usuarios, $proyectoDe);
        $this->sueldos($usuarios);
    }

    /**
     * Sueldo inicial de cada activo: la suma del campo sueldo de sus dos últimos recibos quincenales de
     * dcmx_historico_sueldo (no se migra el resto de la nómina: este módulo no la lleva). Los pagos especiales
     * (aguinaldo, utilidades: inicio = fin) no cuentan. Sin dos recibos, se toma el sueldo de contrato de Arjion.
     * De ahí en adelante el historial lo forman las transferencias, los cambios autorizados y las capturas de
     * Factor Humano. legacy_id guarda el id_usuario de Arjion para poder repetir la migración.
     */
    private function sueldos(Collection $usuarios): void
    {
        $this->conteo['sueldo vigente'] ??= [0, 0, 0, 0];
        // Bajas: sin sueldo migrado (limpia lo que dejaron versiones anteriores de la migración)
        $bajas = $usuarios->where('activo', false)->map(fn ($u) => $this->mapa['colaboradores'][$u->id_usuario] ?? null)->filter()->values();
        foreach ($bajas->chunk(500) as $lote) {
            // Sin subconsulta sobre la misma tabla: MySQL no permite borrar de una tabla que se lee en el WHERE (error 1093)
            $conCambiosNuevos = DB::table('fh_historial_sueldos')->whereIn('id_colaborador', $lote->all())
                ->whereNull('legacy_id')->distinct()->pluck('id_colaborador')->all();
            $limpiar = array_values(array_diff($lote->all(), $conCambiosNuevos));
            if ($limpiar) {
                DB::table('fh_historial_sueldos')->whereIn('id_colaborador', $limpiar)->whereNotNull('legacy_id')->delete();
            }
        }
        foreach ($usuarios->where('activo', true) as $u) {
            $id = $this->mapa['colaboradores'][$u->id_usuario] ?? null;
            if (!$id) {
                continue;
            }
            $historial = DB::table('fh_historial_sueldos')->where('id_colaborador', $id);
            if ((clone $historial)->whereNull('legacy_id')->exists()) {
                // Ya tiene movimientos de sueldo hechos en el sistema nuevo: se respeta su sueldo vigente
                $vigente = (clone $historial)->whereNull('fecha_fin')->orderByDesc('fecha_inicio')->value('sueldo');
                if ($vigente !== null) {
                    DB::table('fh_colaboradores')->where('id', $id)->update(['sueldo_contrato' => $vigente]);
                }
                continue;
            }
            if ($this->soloNuevos && (clone $historial)->exists()) {
                continue;
            }

            $recibos = $this->arjion->table('dcmx_historico_sueldo')
                ->where('id_usuario', $u->id_usuario)->where('sueldo', '>', 0)->whereNotNull('fecha_fin')
                ->where(fn ($q) => $q->whereNull('fecha_inicio')->orWhereColumn('fecha_inicio', '<>', 'fecha_fin'))
                ->orderByDesc('fecha_fin')->orderByDesc('id')->limit(2)->get();
            $contrato = (float) DB::table('fh_colaboradores')->where('id', $id)->value('sueldo_contrato');

            if ($recibos->count() === 2) {
                [$ultimo, $penultimo] = [$recibos[0], $recibos[1]];
                $sueldo = round((float) $ultimo->sueldo + (float) $penultimo->sueldo, 2);
                $inicio = $this->fecha($penultimo->fecha_inicio) ?? $this->fecha($penultimo->fecha_captura) ?? now()->toDateString();
                $periodo = fn ($r) => ($this->fecha($r->fecha_inicio) ? date('d/m/Y', strtotime($r->fecha_inicio)) . '–' : '') . date('d/m/Y', strtotime($r->fecha_fin));
                $motivo = 'Sueldo inicial: suma de los 2 últimos recibos de nómina de Arjion (' . $periodo($penultimo) . ' y ' . $periodo($ultimo) . ')';
                if (round((float) $ultimo->sueldo, 2) !== round((float) $penultimo->sueldo, 2)) {
                    $this->aviso('sueldos', $u->id_usuario, 'Los 2 últimos recibos son distintos (' . number_format((float) $penultimo->sueldo, 2) . ' y ' . number_format((float) $ultimo->sueldo, 2) . '): revisar el sueldo inicial de ' . number_format($sueldo, 2), 'ACTIVO');
                }
                foreach ($recibos as $r) {
                    $ini = $this->fecha($r->fecha_inicio);
                    if ($ini && (strtotime($r->fecha_fin) - strtotime($ini)) / 86400 > 16) {
                        $this->aviso('sueldos', $u->id_usuario, 'Uno de los 2 últimos recibos no es quincenal (' . $periodo($r) . '): revisar el sueldo inicial de ' . number_format($sueldo, 2), 'ACTIVO');
                        break;
                    }
                }
                if (strtotime($ultimo->fecha_fin) < strtotime('-45 days')) {
                    $this->aviso('sueldos', $u->id_usuario, 'Su último recibo de nómina es del ' . date('d/m/Y', strtotime($ultimo->fecha_fin)) . ': revisar el sueldo inicial', 'ACTIVO');
                }
            } elseif ($contrato > 0) {
                $sueldo = $contrato;
                $inicio = now()->toDateString();
                $motivo = 'Sueldo de contrato al migrar de Arjion (sin 2 recibos de nómina)';
                $this->aviso('sueldos', $u->id_usuario, 'No tiene 2 recibos de nómina: se tomó el sueldo de contrato (' . number_format($contrato, 2) . ')', 'ACTIVO');
            } else {
                (clone $historial)->delete();
                $this->aviso('sueldos', $u->id_usuario, 'Sin recibos de nómina ni sueldo de contrato: queda sin sueldo', 'ACTIVO');
                continue;
            }

            $previo = (clone $historial)->exists();
            (clone $historial)->delete();
            DB::table('fh_historial_sueldos')->insert([
                'id_colaborador' => $id, 'sueldo' => $sueldo, 'fecha_inicio' => $inicio, 'motivo' => $motivo,
                'legacy_id' => $u->id_usuario, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('fh_colaboradores')->where('id', $id)->update(['sueldo_contrato' => $sueldo]);
            $this->conteo['sueldo vigente'][$previo ? 1 : 0]++;
        }
    }

    private function datosColaborador(object $u, ?object $d, ?object $ua, Collection $areas, ?object $up): ?array
    {
        $nombre = $this->texto($u->nombre, 100);
        [$paterno, $materno] = $this->separarApellidos((string) $u->apellidos);
        if (!$nombre || !$paterno) {
            $this->aviso('colaboradores', $u->id_usuario, 'Sin nombre o sin apellidos: no se migró.');
            $this->conteo['colaboradores'][3] = ($this->conteo['colaboradores'][3] ?? 0) + 1;
            return null;
        }
        $id = $this->mapa['colaboradores'][$u->id_usuario] ?? DB::table('fh_colaboradores')->where('legacy_id_usuario', $u->id_usuario)->value('id');

        $idEmpresa = $this->mapear('empresas', $u->id_empresa, $u->id_usuario, 'Empresa');
        $idArea = null;
        if ($ua && $ua->id_area_direccion) {
            $legada = $areas->get($ua->id_area_direccion);
            $idArea = $legada ? $this->areaPara($ua->id_area_direccion, $u->id_empresa) : null;
            if (!$idArea) {
                $this->aviso('colaboradores', $u->id_usuario, "Área {$ua->id_area_direccion} de Arjion no encontrada: queda sin área.");
            } elseif ($legada->id_area && $u->id_area && (int) $legada->id_area !== (int) $u->id_area) {
                $this->aviso('colaboradores', $u->id_usuario, "Su área pertenece a otra dirección que la de su registro (dirección {$u->id_area}); se tomó la del área.");
            }
        } elseif ($u->status == 1 && $u->eliminado == 1) {
            $this->aviso('colaboradores', $u->id_usuario, 'Activo sin área en Arjion: queda sin área.');
        }

        $activo = $u->activo;
        $motivo = (int) ($u->motivo_baja ?? 0);
        $fila = [
            'no_control' => $this->unico('no_control', $u->no_control ? (string) $u->no_control : null, $id, $u, 'No. de control'),
            'usuario' => $this->unico('usuario', $this->texto($u->usuario, 60), $id, $u, 'Usuario'),
            'nombre' => $nombre,
            'apellido_paterno' => $paterno,
            'apellido_materno' => $materno,
            'genero' => $this->genero($u->genero),
            'fecha_nacimiento' => $this->fecha($u->fecha_nacimiento),
            'curp' => $this->unico('curp', $this->curp($u->curp), $id, $u, 'CURP'),
            'rfc' => $this->texto(Str::upper(str_replace([' ', '-'], '', (string) $u->rfc)), 13),
            'correo' => $this->unico('correo', $this->correo($u->correo), $id, $u, 'Correo'),
            'telefono' => $this->texto($u->telefono, 20),
            'extension' => $u->extension ? $this->texto((string) $u->extension, 10) : null,
            'id_empresa' => $idEmpresa,
            'id_area' => $idArea,
            'id_puesto' => $up ? $this->mapear('puestos', $up->id_perfil_dirac, $u->id_usuario, 'Puesto') : null,
            'id_ubicacion' => $this->mapa['ubicaciones'][(int) ($u->ubicacion ?? 0)] ?? null,
            'id_transporte' => $u->transporte ? ($this->mapa['transportes'][(int) $u->transporte] ?? null) : null,
            'rfid' => $this->texto($u->rfid, 50),
            'fecha_ingreso' => $this->fecha($u->fecha_ingreso),
            'estatus' => $activo ? 'ACTIVO' : 'BAJA',
            'fecha_baja' => $activo ? null : ($this->fecha($u->fecha_baja) ?? $this->fecha($u->fecha_fin_relacion)),
            'id_motivo_baja' => !$activo && $motivo > 0 ? ($this->mapa['motivos'][$motivo] ?? $this->motivoOtro()) : null,
            'fecha_fin_relacion' => $this->fecha($u->fecha_fin_relacion),
            'rotacion' => $u->rotacion === null ? null : (int) $u->rotacion === 1,
            'recontratable' => $u->recontratable === null ? null : (int) $u->recontratable === 1,
            'odoo_id' => $u->odoo_id ?: null,
            'password_legacy' => preg_match('/^[a-f0-9]{32}$/i', (string) $u->contrasenia) ? Str::lower($u->contrasenia) : null,
        ];
        if ($d) {
            $fila += [
                'nss' => $this->texto(preg_replace('/\D/', '', (string) $d->nss), 11),
                'tipo_sangre' => $this->texto(Str::upper(str_replace(' ', '', (string) $d->tipo_sangre)), 5),
                'alergias' => $this->texto($d->alergias),
                'no_dependientes' => is_numeric($d->no_dependientes) ? max(0, min(99, (int) $d->no_dependientes)) : null,
                'correo_personal' => $this->correo($d->correo_personal),
                'telefono_empresa' => $this->texto($d->tel_empresa, 20),
                'celular' => $this->texto($d->tel_celular, 20),
                'id_escolaridad' => $d->id_escolaridad ? ($this->mapa['escolaridades'][$d->id_escolaridad] ?? null) : null,
                'estatus_titulo' => self::TITULO[(int) $d->titulado] ?? null,
                'titulo_profesional' => $this->texto($d->titulo_profesional, 150),
                'titulo_abrev' => $this->texto($d->titulo_abrev, 20),
                'sueldo_contrato' => is_numeric($d->sueldo_contrato) && $d->sueldo_contrato > 0 ? $d->sueldo_contrato : null,
            ];
        }
        return $fila;
    }

    /** Empresa–dirección y áreas. En Arjion el área no depende de la empresa; aquí sí. */
    private function estructura(Collection $usuarios, Collection $areaDe, Collection $areas): void
    {
        $this->conteo['empresa-dirección'] ??= [0, 0, 0, 0];
        $this->conteo['áreas'] ??= [0, 0, 0, 0];
        // Empresa más común por dirección (para áreas sin personal)
        $empresaPorDireccion = $usuarios->filter(fn ($u) => $u->id_empresa && $u->id_area)
            ->groupBy('id_area')->map(fn ($g) => $g->countBy('id_empresa')->sortDesc()->keys()->first());
        $empresaGeneral = $usuarios->filter(fn ($u) => $u->id_empresa)->countBy('id_empresa')->sortDesc()->keys()->first();

        // Combinaciones (área, empresa) que usa el personal
        $combinaciones = [];
        foreach ($usuarios as $u) {
            $ua = $areaDe->get($u->id_usuario);
            if ($ua && $areas->has($ua->id_area_direccion) && $u->id_empresa && isset($this->mapa['empresas'][$u->id_empresa])) {
                $combinaciones[$ua->id_area_direccion][$u->id_empresa] = true;
            }
        }
        foreach ($areas as $a) {
            if (empty($combinaciones[$a->id])) {
                $empresa = $empresaPorDireccion[$a->id_area] ?? $empresaGeneral;
                if ($empresa) {
                    $combinaciones[$a->id][$empresa] = true;
                }
            }
        }
        // Direcciones del personal sin área (para que exista el vínculo empresa–dirección)
        foreach ($usuarios as $u) {
            if ($u->id_area && $u->id_empresa) {
                $this->empresaDireccion($u->id_empresa, $u->id_area);
            }
        }

        $existentes = DB::table('fh_cat_areas')->whereNotNull('legacy_id')->get(['id', 'legacy_id', 'id_empresa_direccion']);
        foreach ($combinaciones as $idAreaLegada => $empresas) {
            $a = $areas->get($idAreaLegada);
            $nombre = $this->texto($a->nombre, 150);
            if (!$nombre || !isset($this->mapa['direcciones'][$a->id_area])) {
                $this->aviso('áreas', $a->id, $nombre ? "Su dirección ({$a->id_area}) no existe: no se migró." : 'Sin nombre: no se migró.');
                $this->conteo['áreas'][3]++;
                continue;
            }
            foreach (array_keys($empresas) as $idEmpresaLegada) {
                $ed = $this->empresaDireccion($idEmpresaLegada, $a->id_area);
                if (!$ed) {
                    continue;
                }
                $datos = ['nombre' => $nombre, 'descripcion' => $this->texto($a->descripcion, 255), 'estatus' => $this->estatus($a->estatus)];
                $actual = $existentes->first(fn ($e) => (int) $e->legacy_id === (int) $a->id && (int) $e->id_empresa_direccion === $ed);
                if ($actual) {
                    if (!$this->soloNuevos) {
                        DB::table('fh_cat_areas')->where('id', $actual->id)->update($datos + ['updated_at' => now()]);
                        $this->conteo['áreas'][1]++;
                    }
                    $id = $actual->id;
                } else {
                    $claves = DB::table('fh_cat_areas')->where('id_empresa_direccion', $ed)->pluck('id', 'clave')
                        ->mapWithKeys(fn ($i, $c) => [$this->llave($c) => $i])->all();
                    $id = DB::table('fh_cat_areas')->insertGetId($datos + [
                        'id_empresa_direccion' => $ed,
                        'clave' => $this->claveUnica($a->clave, $nombre, $a->id, 20, $claves),
                        'legacy_id' => $a->id, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $this->conteo['áreas'][0]++;
                }
                $this->mapa['areas'][$a->id . '|' . $idEmpresaLegada] = $id;
            }
        }
    }

    /** El área en la empresa del colaborador; si ahí no existe, la de la empresa principal de su dirección. */
    private function areaPara($idAreaLegada, $idEmpresaLegada): ?int
    {
        $areas = $this->mapa['areas'] ?? [];
        if (isset($areas["{$idAreaLegada}|{$idEmpresaLegada}"])) {
            return $areas["{$idAreaLegada}|{$idEmpresaLegada}"];
        }
        foreach ($areas as $llave => $id) {
            if (str_starts_with($llave, "{$idAreaLegada}|")) {
                return $id;
            }
        }
        return null;
    }

    private function empresaDireccion(int $idEmpresaLegada, int $idDireccionLegada): ?int
    {
        $llave = "{$idEmpresaLegada}|{$idDireccionLegada}";
        if (array_key_exists($llave, $this->mapa['empresa-dirección'] ?? [])) {
            return $this->mapa['empresa-dirección'][$llave];
        }
        $empresa = $this->mapa['empresas'][$idEmpresaLegada] ?? null;
        $direccion = $this->mapa['direcciones'][$idDireccionLegada] ?? null;
        $id = null;
        if ($empresa && $direccion) {
            $id = DB::table('fh_empresa_direccion')->where(['id_empresa' => $empresa, 'id_direccion' => $direccion])->value('id');
            if (!$id) {
                $id = DB::table('fh_empresa_direccion')->insertGetId([
                    'id_empresa' => $empresa, 'id_direccion' => $direccion, 'estatus' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->conteo['empresa-dirección'][0]++;
            }
        }
        return $this->mapa['empresa-dirección'][$llave] = $id;
    }

    private function domicilio(int $idColaborador, object $d, array $colonias): void
    {
        $col = $colonias[$d->id_colonia] ?? null;
        $fila = [
            'calle' => $this->texto($d->calle, 150),
            'numero_ext' => $this->texto($d->numero, 20),
            'numero_int' => $d->numero_int ? $this->texto((string) $d->numero_int, 20) : null,
            'colonia' => $this->texto($col['colonia'] ?? null, 150),
            'municipio' => $this->texto($col['municipio'] ?? null, 150),
            'estado' => $this->texto($col['estado'] ?? null, 100),
            'codigo_postal' => isset($col['cp']) ? str_pad(substr(preg_replace('/\D/', '', $col['cp']), 0, 5), 5, '0', STR_PAD_LEFT) : null,
            'latitud' => is_numeric($d->lat) && abs((float) $d->lat) <= 90 ? round((float) $d->lat, 7) : null,
            'longitud' => is_numeric($d->lon) && abs((float) $d->lon) <= 180 ? round((float) $d->lon, 7) : null,
            'contacto_emergencia_nombre' => $this->texto($d->nombre_contacto, 150),
            'contacto_emergencia_telefono' => $this->texto($d->tel_contacto, 20),
        ];
        if (!array_filter($fila, fn ($v) => $v !== null)) {
            return;
        }
        $existe = DB::table('fh_colaborador_domicilios')->where('id_colaborador', $idColaborador)->exists();
        if ($existe) {
            DB::table('fh_colaborador_domicilios')->where('id_colaborador', $idColaborador)->update($fila + ['updated_at' => now()]);
            $this->conteo['domicilios'][1]++;
        } else {
            DB::table('fh_colaborador_domicilios')->insert($fila + ['id_colaborador' => $idColaborador, 'created_at' => now(), 'updated_at' => now()]);
            $this->conteo['domicilios'][0]++;
        }
    }

    /** Jefe inmediato (segunda pasada, cuando ya existen todos) sin ciclos, con su historial. */
    private function jefes(Collection $usuarios): void
    {
        $this->conteo['jefes inmediatos'] ??= [0, 0, 0, 0];
        $jefe = [];
        foreach ($usuarios as $u) {
            $id = $this->mapa['colaboradores'][$u->id_usuario] ?? null;
            if (!$id || !$u->jefe_inmediato || (int) $u->jefe_inmediato === (int) $u->id_usuario) {
                continue;
            }
            $idJefe = $this->mapa['colaboradores'][$u->jefe_inmediato] ?? null;
            if (!$idJefe) {
                $this->aviso('colaboradores', $u->id_usuario, "Su jefe inmediato ({$u->jefe_inmediato}) no existe en Arjion: queda sin jefe.");
                continue;
            }
            $jefe[$id] = $idJefe;
        }
        // Rompe ciclos (A jefe de B y B jefe de A): se quita el jefe a quien cierra el ciclo
        foreach (array_keys($jefe) as $inicio) {
            $visto = [$inicio => true];
            $actual = $jefe[$inicio] ?? null;
            while ($actual !== null) {
                if (isset($visto[$actual])) {
                    $legado = array_search($actual, $this->mapa['colaboradores'], true);
                    $this->aviso('colaboradores', $legado, 'Ciclo de jefes inmediatos en Arjion: se le quitó el jefe.');
                    unset($jefe[$actual]);
                    break;
                }
                $visto[$actual] = true;
                $actual = $jefe[$actual] ?? null;
            }
        }
        foreach ($this->mapa['colaboradores'] ?? [] as $id) {
            $nuevo = $jefe[$id] ?? null;
            $c = DB::table('fh_colaboradores')->where('id', $id)->first(['id_jefe_inmediato', 'fecha_ingreso']);
            if ((int) $c->id_jefe_inmediato === (int) $nuevo || ($this->soloNuevos && $c->id_jefe_inmediato)) {
                continue;
            }
            DB::table('fh_colaboradores')->where('id', $id)->update(['id_jefe_inmediato' => $nuevo]);
            DB::table('fh_historial_jefe_inmediato')->where('id_colaborador', $id)->whereNull('fecha_fin')
                ->update(['fecha_fin' => now()->toDateString(), 'updated_at' => now()]);
            if ($nuevo) {
                DB::table('fh_historial_jefe_inmediato')->insert([
                    'id_colaborador' => $id, 'id_jefe' => $nuevo,
                    'fecha_inicio' => $c->id_jefe_inmediato ? now()->toDateString() : ($c->fecha_ingreso ?? now()->toDateString()),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->conteo['jefes inmediatos'][$c->id_jefe_inmediato ? 1 : 0]++;
            }
        }
    }

    /** Director de cada empresa–dirección: el "director de área" más frecuente de su personal activo. */
    private function directores(Collection $usuarios, Collection $areaDe, Collection $areas): void
    {
        $this->conteo['directores'] ??= [0, 0, 0, 0];
        $votos = [];
        foreach ($usuarios->where('activo', true) as $u) {
            $ua = $areaDe->get($u->id_usuario);
            $dir = ($ua && $areas->has($ua->id_area_direccion)) ? $areas->get($ua->id_area_direccion)->id_area : $u->id_area;
            $ed = $dir && $u->id_empresa ? ($this->mapa['empresa-dirección']["{$u->id_empresa}|{$dir}"] ?? null) : null;
            $director = $this->mapa['colaboradores'][$u->id_director_area ?? 0] ?? null;
            if ($ed && $director) {
                $votos[$ed][$director] = ($votos[$ed][$director] ?? 0) + 1;
            }
        }
        $this->mapa['directores'] = [];
        $generales = DB::table('fh_empresa_direccion as ed')->join('fh_cat_direcciones as d', 'd.id', '=', 'ed.id_direccion')
            ->get(['ed.id', 'd.nombre'])->filter(fn ($r) => str_contains($this->normal($r->nombre), 'direccion general'))->pluck('id')->flip();
        foreach ($votos as $ed => $candidatos) {
            arsort($candidatos);
            $director = array_key_first($candidatos);
            $actual = DB::table('fh_empresa_direccion')->where('id', $ed)->value('id_director');
            if (($this->mapa['directores'][$director] ?? null) !== 'GENERAL') {
                $this->mapa['directores'][$director] = $generales->has($ed) ? 'GENERAL' : 'AREA';
            }
            if ((int) $actual === (int) $director || ($actual && $this->soloNuevos)) {
                continue;
            }
            DB::table('fh_empresa_direccion')->where('id', $ed)->update(['id_director' => $director, 'updated_at' => now()]);
            $this->conteo['directores'][$actual ? 1 : 0]++;
        }
    }

    /** Colaborador a todo activo; Director a los directores; Jefe a quien tiene gente a su cargo o era nivel A. */
    private function roles(Collection $usuarios): void
    {
        $this->conteo['roles asignados'] ??= [0, 0, 0, 0];
        $rol = DB::table('fh_roles')->pluck('id', 'clave');
        $conEquipo = DB::table('fh_colaboradores')->where('estatus', 'ACTIVO')->whereNotNull('id_jefe_inmediato')
            ->distinct()->pluck('id_jefe_inmediato')->flip();
        $filas = [];
        foreach ($usuarios->where('activo', true) as $u) {
            $id = $this->mapa['colaboradores'][$u->id_usuario] ?? null;
            if (!$id) {
                continue;
            }
            $claves = ['COLABORADOR'];
            if (isset($this->mapa['directores'][$id])) {
                // Quien dirige la "Dirección General" recibe el rol de Director General (alcance: su empresa)
                $claves[] = $this->mapa['directores'][$id] === 'GENERAL' ? 'DIRECTOR_GENERAL' : 'DIRECTOR';
            } elseif ($conEquipo->has($id) || Str::upper(trim((string) $u->nivel)) === 'A') {
                $claves[] = 'JEFE';
            }
            foreach ($claves as $clave) {
                if (isset($rol[$clave])) {
                    $filas[] = ['id_colaborador' => $id, 'id_rol' => $rol[$clave], 'created_at' => now(), 'updated_at' => now()];
                }
            }
        }
        foreach (array_chunk($filas, 500) as $lote) {
            $this->conteo['roles asignados'][0] += DB::table('fh_colaborador_rol')->insertOrIgnore($lote);
        }
    }

    /** Proyecto principal (100%) de cada activo, desde usuario_proyecto. */
    private function asignaciones(Collection $usuarios, Collection $proyectoDe): void
    {
        $this->conteo['proyecto principal'] ??= [0, 0, 0, 0];
        foreach ($usuarios->where('activo', true) as $u) {
            $id = $this->mapa['colaboradores'][$u->id_usuario] ?? null;
            $up = $proyectoDe->get($u->id_usuario);
            if (!$id || !$up) {
                continue;
            }
            $proyecto = $this->mapear('proyectos', $up->id_proyecto, $u->id_usuario, 'Proyecto');
            $vigente = DB::table('fh_asignaciones_proyecto')->where('id_colaborador', $id)->whereNull('fecha_fin')->exists();
            if (!$proyecto || $vigente) {
                continue;
            }
            DB::table('fh_asignaciones_proyecto')->insert([
                'id_colaborador' => $id, 'id_proyecto' => $proyecto, 'porcentaje' => 100, 'es_principal' => true,
                'fecha_inicio' => $this->fecha($u->fecha_ingreso) ?? now()->toDateString(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->conteo['proyecto principal'][0]++;
        }
    }

    // ------------------------------------------------------------------ apoyo

    private function leer(string $tabla, string $orden = 'id'): Collection
    {
        return $this->arjion->table($tabla)->orderBy($orden)->get();
    }

    /** Colonia, municipio, estado y CP (catálogo de direcciones de Arjion), por id de colonia. */
    private function colonias(Collection $ids): array
    {
        $resultado = [];
        foreach ($ids->chunk(1000) as $lote) {
            $colonias = $this->arjion->table('direccion_colonias')->whereIn('id_paqueteria_colonia', $lote->all())->get();
            $ciudades = $this->arjion->table('direccion_ciudades')->whereIn('id_paqueteria_ciudad', $colonias->pluck('ciudad')->unique()->all())->get()->keyBy('id_paqueteria_ciudad');
            $estados = $this->arjion->table('direccion_estados')->whereIn('id_paqueteria_estado', $ciudades->pluck('estado')->unique()->all())->get()->keyBy('id_paqueteria_estado');
            $cps = $this->arjion->table('direccion_cp')->whereIn('id_paqueteria_cp', $colonias->pluck('cp')->unique()->all())->pluck('valor', 'id_paqueteria_cp');
            foreach ($colonias as $c) {
                $ciudad = $ciudades->get($c->ciudad);
                $resultado[$c->id_paqueteria_colonia] = [
                    'colonia' => $c->nombre,
                    'municipio' => $ciudad?->nombre,
                    'estado' => $ciudad ? $estados->get($ciudad->estado)?->nombre : null,
                    'cp' => $cps[$c->cp] ?? null,
                ];
            }
        }
        return $resultado;
    }

    private function mapear(string $entidad, $legacyId, $idUsuario, string $que): ?int
    {
        if (!$legacyId) {
            return null;
        }
        $id = $this->mapa[$entidad][$legacyId] ?? null;
        if (!$id) {
            $this->aviso('colaboradores', $idUsuario, "{$que} {$legacyId} de Arjion no encontrado: queda vacío.");
        }
        return $id;
    }

    /**
     * Correo, usuario, CURP y no. de control no se pueden repetir. Se pregunta a la base (y no a un arreglo)
     * para que decida su intercalación: en MySQL "García" y "garcia" son el mismo valor.
     */
    private function unico(string $campo, ?string $valor, ?int $id, object $u, string $etiqueta): ?string
    {
        if ($valor === null) {
            return null;
        }
        $duenio = DB::table('fh_colaboradores')->where($campo, $valor)
            ->when($id, fn ($q) => $q->where('id', '!=', $id))
            ->first(['id', 'legacy_id_usuario', 'estatus']);
        if ($duenio) {
            // Los activos se procesan primero, así que el dato lo conserva el activo y se quita a la baja
            // (por ejemplo, el registro anterior de alguien recontratado). Entre dos activos conviene revisarlo.
            $este = $u->activo ? 'activo' : 'baja';
            $otro = $duenio->estatus === 'ACTIVO' ? 'activo' : 'baja';
            $texto = $u->activo && $duenio->estatus === 'ACTIVO'
                ? "{$etiqueta} «{$valor}» repetido entre DOS ACTIVOS (lo conserva el usuario {$duenio->legacy_id_usuario}): revisar."
                : "{$etiqueta} «{$valor}» repetido: lo conserva el usuario {$duenio->legacy_id_usuario} ({$otro}) y se deja vacío en este registro ({$este}).";
            $this->aviso('colaboradores', $u->id_usuario, $texto, $u->activo ? 'ACTIVO' : 'BAJA');
            return null;
        }
        return $valor;
    }

    private function claveUnica(?string $clave, string $nombre, $legacyId, int $largo, array &$claves): string
    {
        $base = Str::upper(trim((string) $clave));
        if ($base === '') {
            $base = Str::upper(Str::substr(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($nombre)), 0, 8)) ?: 'C';
        }
        $base = Str::substr($base, 0, $largo);
        $candidata = $base;
        if (isset($claves[$this->llave($candidata)])) {
            $sufijo = '-' . $legacyId;
            $candidata = Str::substr($base, 0, $largo - strlen($sufijo)) . $sufijo;
        }
        for ($n = 2; isset($claves[$this->llave($candidata)]); $n++) {
            $sufijo = "-{$legacyId}-{$n}";
            $candidata = Str::substr($base, 0, $largo - strlen($sufijo)) . $sufijo;
        }
        $claves[$this->llave($candidata)] = true;
        return $candidata;
    }

    /** Como compara MySQL (utf8mb4_unicode_ci): sin distinguir mayúsculas, acentos ni espacios al final. */
    private function llave(?string $v): string
    {
        return Str::upper(rtrim(Str::ascii((string) $v)));
    }

    /**
     * "García López" → [García, López]; "De la Cruz Pérez" → [De la Cruz, Pérez].
     * Las partículas (de, del, la, las, los, y, van, von) se quedan con el apellido que sigue.
     */
    public function separarApellidos(string $apellidos): array
    {
        $partes = preg_split('/\s+/u', trim($apellidos), -1, PREG_SPLIT_NO_EMPTY);
        if (!$partes) {
            return [null, null];
        }
        $particulas = ['de', 'del', 'la', 'las', 'los', 'y', 'van', 'von', 'da', 'di', 'mc'];
        $paterno = [];
        while ($partes) {
            $p = array_shift($partes);
            $paterno[] = $p;
            if (!in_array(Str::lower($p), $particulas, true)) {
                break;
            }
        }
        $materno = $partes ? implode(' ', $partes) : null;
        return [$this->texto(implode(' ', $paterno), 100), $this->texto($materno, 100)];
    }

    private function genero($v): ?string
    {
        $v = Str::lower(trim((string) $v));
        return match (true) {
            in_array($v, ['1', 'm', 'h', 'masculino', 'hombre'], true) => 'M',
            in_array($v, ['0', '2', 'f', 'femenino', 'mujer'], true) => 'F',
            default => null,
        };
    }

    private function curp($v): ?string
    {
        $v = Str::upper(preg_replace('/\s+/', '', (string) $v));
        return strlen($v) === 18 ? $v : null;
    }

    private function correo($v): ?string
    {
        $v = Str::lower(trim((string) $v));
        return $v !== '' && filter_var($v, FILTER_VALIDATE_EMAIL) && strlen($v) <= 150 ? $v : null;
    }

    private function fecha($v): ?string
    {
        $v = trim((string) $v);
        if ($v === '' || str_starts_with($v, '0000')) {
            return null;
        }
        $t = strtotime($v);
        return $t && (int) date('Y', $t) > 1900 ? date('Y-m-d', $t) : null;
    }

    private function texto($v, ?int $largo = null): ?string
    {
        if ($v === null) {
            return null;
        }
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v));
        if ($v === '') {
            return null;
        }
        return $largo ? Str::substr($v, 0, $largo) : $v;
    }

    private function estatus($v): int
    {
        return (int) $v === 1 ? 1 : 0;
    }

    private function normal(?string $v): string
    {
        return Str::lower(trim(preg_replace('/\s+/', ' ', Str::ascii((string) $v))));
    }

    private function motivoOtro(): ?int
    {
        return $this->mapa['motivo-otro'] ??= DB::table('fh_cat_motivos_baja')->where('clave', 'OTRO')->value('id');
    }

    private function tablaDe(string $entidad): string
    {
        return [
            'empresas' => 'fh_cat_empresas', 'direcciones' => 'fh_cat_direcciones', 'puestos' => 'fh_cat_puestos',
            'proyectos' => 'fh_cat_proyectos', 'escolaridades' => 'fh_cat_escolaridades', 'ubicaciones' => 'fh_cat_ubicaciones',
            'transportes' => 'fh_cat_transportes',
        ][$entidad];
    }

    private function aviso(string $entidad, $legacyId, string $texto, ?string $estatus = null): void
    {
        $this->avisos[] = [$entidad, $legacyId, $estatus ?? '', $texto];
    }
}
