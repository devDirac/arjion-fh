<?php

namespace App\Http\Controllers\API\FH;

use App\Models\FH;
use Illuminate\Validation\Rule;

/**
 * Registro de catálogos administrables con un solo controlador.
 * Agregar un catálogo nuevo = agregar una entrada aquí (modelo, reglas, búsqueda, filtros, relaciones).
 */
class CatalogoRegistry
{
    public static function definicion(string $catalogo): ?array
    {
        return self::catalogos()[$catalogo] ?? null;
    }

    public static function nombres(): array
    {
        return array_keys(self::catalogos());
    }

    /** Reglas comunes clave/nombre con unique que ignora el registro editado. */
    private static function claveNombre(string $tabla, ?int $id, int $maxNombre = 150): array
    {
        return [
            'clave' => ['required', 'string', 'max:20', Rule::unique($tabla, 'clave')->ignore($id)],
            'nombre' => "required|string|max:{$maxNombre}",
        ];
    }

    private static function catalogos(): array
    {
        return [
            'empresas' => [
                'modelo' => FH\Empresa::class,
                'reglas' => fn (?int $id) => self::claveNombre('fh_cat_empresas', $id) + [
                    'razon_social' => 'nullable|string|max:200',
                    'rfc' => 'nullable|string|max:13',
                ],
                'buscar' => ['clave', 'nombre', 'razon_social'],
            ],
            'direcciones' => [
                'modelo' => FH\Direccion::class,
                'reglas' => fn (?int $id) => self::claveNombre('fh_cat_direcciones', $id) + [
                    'descripcion' => 'nullable|string|max:255',
                ],
                'buscar' => ['clave', 'nombre'],
                'con' => ['empresas:id,clave,nombre'],
            ],
            // Vínculo empresa–dirección con su director
            'empresa-direccion' => [
                'modelo' => FH\EmpresaDireccion::class,
                'reglas' => fn (?int $id) => [
                    'id_empresa' => 'required|integer|exists:fh_cat_empresas,id',
                    'id_direccion' => ['required', 'integer', 'exists:fh_cat_direcciones,id',
                        Rule::unique('fh_empresa_direccion', 'id_direccion')
                            ->where(fn ($q) => $q->where('id_empresa', request('id_empresa')))->ignore($id)],
                    'id_director' => 'nullable|integer|exists:fh_colaboradores,id',
                ],
                'filtros' => ['id_empresa', 'id_direccion'],
                'con' => ['empresa:id,clave,nombre', 'direccion:id,clave,nombre',
                    'director:id,nombre,apellido_paterno,apellido_materno'],
            ],
            'areas' => [
                'modelo' => FH\Area::class,
                'reglas' => fn (?int $id) => [
                    'id_empresa_direccion' => 'required|integer|exists:fh_empresa_direccion,id',
                    'clave' => ['required', 'string', 'max:20', Rule::unique('fh_cat_areas', 'clave')
                        ->where(fn ($q) => $q->where('id_empresa_direccion', request('id_empresa_direccion')))->ignore($id)],
                    'nombre' => 'required|string|max:150',
                    'descripcion' => 'nullable|string|max:255',
                    'id_responsable' => 'nullable|integer|exists:fh_colaboradores,id',
                ],
                'buscar' => ['clave', 'nombre'],
                'filtros' => ['id_empresa_direccion'],
                'con' => ['empresaDireccion.empresa:id,clave,nombre', 'empresaDireccion.direccion:id,clave,nombre',
                    'empresaDireccion.director:id,nombre,apellido_paterno,apellido_materno',
                    'responsable:id,nombre,apellido_paterno,apellido_materno'],
            ],
            'niveles-jerarquicos' => [
                'modelo' => FH\NivelJerarquico::class,
                'reglas' => fn (?int $id) => [
                    'nombre' => 'required|string|max:60',
                    'orden' => ['required', 'integer', 'min:1', Rule::unique('fh_cat_niveles_jerarquicos', 'orden')->ignore($id)],
                ],
                'orden' => 'orden',
            ],
            'puestos' => [
                'modelo' => FH\Puesto::class,
                'reglas' => fn (?int $id) => self::claveNombre('fh_cat_puestos', $id) + [
                    'nombre_ingles' => 'nullable|string|max:150',
                    'descripcion' => 'nullable|string',
                    'id_nivel_jerarquico' => 'nullable|integer|exists:fh_cat_niveles_jerarquicos,id',
                    'requiere_titulo' => 'boolean',
                    'evaluacion' => 'boolean',
                ],
                'buscar' => ['clave', 'nombre', 'nombre_ingles'],
                'filtros' => ['id_nivel_jerarquico'],
                'con' => ['nivelJerarquico:id,nombre,orden'],
            ],
            'proyectos' => [
                'modelo' => FH\Proyecto::class,
                'reglas' => fn (?int $id) => [
                    'clave' => ['required', 'string', 'max:30', Rule::unique('fh_cat_proyectos', 'clave')->ignore($id)],
                    'nombre' => 'required|string|max:200',
                    'id_empresa' => 'nullable|integer|exists:fh_cat_empresas,id',
                    'id_direccion' => 'nullable|integer|exists:fh_cat_direcciones,id',
                    'fecha_inicio' => 'nullable|date',
                    'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio',
                ],
                'buscar' => ['clave', 'nombre'],
                'filtros' => ['id_empresa', 'id_direccion'],
                'con' => ['empresa:id,clave,nombre', 'direccion:id,clave,nombre'],
            ],
            'ubicaciones' => [
                'modelo' => FH\Ubicacion::class,
                'reglas' => fn (?int $id) => self::claveNombre('fh_cat_ubicaciones', $id) + [
                    'domicilio' => 'nullable|string|max:255',
                ],
                'buscar' => ['clave', 'nombre'],
            ],
            'transportes' => [
                'modelo' => FH\Transporte::class,
                'reglas' => fn (?int $id) => self::claveNombre('fh_cat_transportes', $id, 100),
                'buscar' => ['clave', 'nombre'],
            ],
            'escolaridades' => [
                'modelo' => FH\Escolaridad::class,
                'reglas' => fn (?int $id) => self::claveNombre('fh_cat_escolaridades', $id) + [
                    'valor' => 'nullable|integer|min:0',
                ],
                'buscar' => ['clave', 'nombre'],
                'orden' => 'valor',
            ],
            'certificaciones' => [
                'modelo' => FH\Certificacion::class,
                'reglas' => fn (?int $id) => self::claveNombre('fh_cat_certificaciones', $id) + [
                    'descripcion' => 'nullable|string|max:255',
                ],
                'buscar' => ['clave', 'nombre'],
            ],
            'tipos-documento' => [
                'modelo' => FH\TipoDocumento::class,
                'reglas' => fn (?int $id) => self::claveNombre('fh_cat_tipos_documento', $id) + [
                    'descripcion' => 'nullable|string|max:255',
                    'obligatorio' => 'boolean',
                    'maneja_vencimiento' => 'boolean',
                ],
                'buscar' => ['clave', 'nombre'],
            ],
            'vacunas' => [
                'modelo' => FH\Vacuna::class,
                'reglas' => fn (?int $id) => self::claveNombre('fh_cat_vacunas', $id) + [
                    'dosis' => 'required|integer|min:1|max:10',
                ],
                'buscar' => ['clave', 'nombre'],
            ],
            'tipos-incidencia' => [
                'modelo' => FH\TipoIncidencia::class,
                'reglas' => fn (?int $id) => self::claveNombre('fh_cat_tipos_incidencia', $id, 100) + [
                    'descuenta_vacaciones' => 'boolean',
                    'requiere_folio' => 'boolean',
                ],
            ],
            'motivos-baja' => [
                'modelo' => FH\MotivoBaja::class,
                'reglas' => fn (?int $id) => self::claveNombre('fh_cat_motivos_baja', $id, 100),
            ],
        ];
    }
}
