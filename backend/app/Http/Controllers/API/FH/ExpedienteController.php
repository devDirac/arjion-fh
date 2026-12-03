<?php

namespace App\Http\Controllers\API\FH;

use App\Models\FH;
use App\Models\FH\Colaborador;
use App\Services\FH\PermisoService;
use Illuminate\Auth\Access\AuthorizationException;
use App\Services\FH\BitacoraService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Secciones del expediente con la misma mecánica (listar, agregar, editar, eliminar):
 * educacion, experiencia, certificaciones, idiomas, cursos, vacunas.
 *
 * Autoservicio: con el permiso cv.editar (alcance PROPIO para todos los roles) cada colaborador
 * captura su propio CV y cursos; queda en el expediente de inmediato y en la bitácora.
 * Vacunas y el resto del expediente siguen requiriendo expediente.editar.
 */
class ExpedienteController extends FhController
{
    /** Secciones que el colaborador puede editar con cv.editar. */
    private const SECCIONES_CV = ['educacion', 'experiencia', 'certificaciones', 'idiomas', 'cursos'];

    private function secciones(): array
    {
        return [
            'educacion' => [
                'modelo' => FH\ColaboradorEducacion::class,
                'con' => ['escolaridad:id,nombre'],
                'orden' => 'fecha_inicio',
                'reglas' => [
                    'id_escolaridad' => 'nullable|integer|exists:fh_cat_escolaridades,id',
                    'institucion' => 'required|string|max:200',
                    'carrera' => 'nullable|string|max:200',
                    'fecha_inicio' => 'nullable|date',
                    'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio',
                    'estatus_titulo' => 'nullable|in:TITULADO,PASANTE,TRUNCO,EN_CURSO',
                    'cedula_profesional' => 'nullable|string|max:20',
                ],
            ],
            'experiencia' => [
                'modelo' => FH\ColaboradorExperiencia::class,
                'orden' => 'fecha_inicio',
                'reglas' => [
                    'empresa' => 'required|string|max:200',
                    'puesto' => 'required|string|max:150',
                    'fecha_inicio' => 'nullable|date',
                    'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio',
                    'funciones' => 'nullable|string|max:3000',
                ],
            ],
            'certificaciones' => [
                'modelo' => FH\ColaboradorCertificacion::class,
                'con' => ['certificacion:id,clave,nombre'],
                'orden' => 'fecha_obtencion',
                'archivo' => true,
                'reglas' => [
                    'id_certificacion' => 'required|integer|exists:fh_cat_certificaciones,id',
                    'folio' => 'nullable|string|max:60',
                    'fecha_obtencion' => 'nullable|date',
                    'fecha_vencimiento' => 'nullable|date|after_or_equal:fecha_obtencion',
                ],
            ],
            'idiomas' => [
                'modelo' => FH\ColaboradorIdioma::class,
                'orden' => 'idioma',
                'reglas' => [
                    'idioma' => 'required|string|max:60',
                    'nivel' => 'required|in:BASICO,INTERMEDIO,AVANZADO,NATIVO',
                ],
            ],
            'cursos' => [
                'modelo' => FH\ColaboradorCurso::class,
                'orden' => 'fecha_inicio',
                'archivo' => true,
                'reglas' => [
                    'nombre' => 'required|string|max:200',
                    'institucion' => 'nullable|string|max:200',
                    'fecha_inicio' => 'nullable|date',
                    'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio',
                    'total_horas' => 'nullable|numeric|min:0|max:9999',
                    'estatus' => 'nullable|in:EN_CURSO,CONCLUIDO',
                ],
            ],
            'vacunas' => [
                'modelo' => FH\ColaboradorVacuna::class,
                'con' => ['vacuna:id,clave,nombre,dosis'],
                'orden' => 'fecha_aplicacion',
                'reglas' => [
                    'id_vacuna' => 'required|integer|exists:fh_cat_vacunas,id',
                    'no_dosis' => 'required|integer|min:1|max:10',
                    'fecha_aplicacion' => 'nullable|date|before_or_equal:today',
                ],
            ],
        ];
    }

    public function getExpedienteSeccion(Request $request, string $seccion)
    {
        return $this->ejecutar(function () use ($request, $seccion) {
            $def = $this->definicion($seccion);
            $id = $this->validar($request, ['id_colaborador' => 'required|integer'])['id_colaborador'];
            $c = $this->colaborador($id, 'expediente.ver');
            return $def['modelo']::with($def['con'] ?? [])->where('id_colaborador', $c->id)
                ->orderByDesc($def['orden'])->get();
        }, 'Error al obtener la sección del expediente.', false);
    }

    public function createExpedienteSeccion(Request $request, string $seccion)
    {
        return $this->ejecutar(function () use ($request, $seccion) {
            $def = $this->definicion($seccion);
            $datos = $this->validar($request, $def['reglas'] + ['id_colaborador' => 'required|integer'] + $this->reglaArchivo($def));
            $c = $this->colaboradorEditable((int) $datos['id_colaborador'], $seccion);

            if ($seccion === 'vacunas') {
                $this->validarDosis($datos);
            }
            unset($datos['archivo']);
            if (!empty($def['archivo']) && $request->hasFile('archivo')) {
                $datos['archivo_path'] = $request->file('archivo')
                    ->store(config('fh.carpeta_documentos') . "/{$c->id}/{$seccion}", config('fh.disco_documentos'));
            }
            if (in_array($seccion, ['cursos', 'vacunas'], true)) {
                $datos['created_by'] = $this->usuario()->id;
            }
            $registro = $def['modelo']::create($datos);
            BitacoraService::registrar('AGREGAR_' . strtoupper($seccion), $registro, $this->origen($c->id), null, $registro->toArray(), $c->id);
            return $registro->load($def['con'] ?? []);
        }, 'Error al guardar en el expediente.');
    }

    public function editarExpedienteSeccion(Request $request, string $seccion)
    {
        return $this->ejecutar(function () use ($request, $seccion) {
            $def = $this->definicion($seccion);
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            $registro = $def['modelo']::findOrFail($id);
            $this->colaboradorEditable($registro->id_colaborador, $seccion);

            $reglas = array_map(fn ($r) => is_string($r) ? "sometimes|{$r}" : $r, $def['reglas']);
            $datos = $this->validar($request, $reglas + $this->reglaArchivo($def));
            if ($seccion === 'vacunas') {
                $this->validarDosis($datos + $registro->only(['id_vacuna', 'no_dosis']));
            }
            unset($datos['archivo']);
            if (!empty($def['archivo']) && $request->hasFile('archivo')) {
                $datos['archivo_path'] = $request->file('archivo')
                    ->store(config('fh.carpeta_documentos') . "/{$registro->id_colaborador}/{$seccion}", config('fh.disco_documentos'));
            }
            $registro->update($datos);
            BitacoraService::cambios($registro, 'Edición de ' . $seccion . $this->origen($registro->id_colaborador, ' '), $registro->id_colaborador);
            return $registro->load($def['con'] ?? []);
        }, 'Error al editar el expediente.');
    }

    public function eliminarExpedienteSeccion(Request $request, string $seccion)
    {
        return $this->ejecutar(function () use ($request, $seccion) {
            $def = $this->definicion($seccion);
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            $registro = $def['modelo']::findOrFail($id);
            $this->colaboradorEditable($registro->id_colaborador, $seccion);
            BitacoraService::registrar('ELIMINAR_' . strtoupper($seccion), $registro, $this->origen($registro->id_colaborador), $registro->toArray(), null, $registro->id_colaborador);
            $registro->delete();
            return ['eliminado' => true];
        }, 'Error al eliminar del expediente.');
    }

    /**
     * Factor Humano edita con expediente.editar (según su alcance); el propio colaborador
     * edita su CV y cursos con cv.editar.
     */
    private function colaboradorEditable(int $idColaborador, string $seccion): Colaborador
    {
        $c = Colaborador::findOrFail($idColaborador);
        $permisos = app(PermisoService::class);
        $usuario = $this->usuario();
        $puede = $permisos->puedeSobre($usuario, 'expediente.editar', $c)
            || (in_array($seccion, self::SECCIONES_CV, true) && $permisos->puedeSobre($usuario, 'cv.editar', $c));
        if (!$puede) {
            throw new AuthorizationException('No tienes permiso para editar esta sección del expediente.');
        }
        return $c;
    }

    /** Constancia de un curso o certificación. Cada quien descarga las propias; el resto requiere documentos.descargar. */
    public function descargarArchivoExpediente(Request $request, string $seccion)
    {
        return $this->ejecutar(function () use ($request, $seccion) {
            $def = $this->definicion($seccion);
            abort_if(empty($def['archivo']), 404, 'La sección no maneja archivos.');
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            $registro = $def['modelo']::findOrFail($id);
            if ($registro->id_colaborador !== $this->usuario()->id) {
                $this->colaborador($registro->id_colaborador, 'documentos.descargar');
            }
            $disco = \Illuminate\Support\Facades\Storage::disk(config('fh.disco_documentos'));
            if (!$registro->archivo_path || !$disco->exists($registro->archivo_path)) {
                throw new \App\Exceptions\ReglaNegocioException('El registro no tiene archivo.');
            }
            return $disco->download($registro->archivo_path, "{$seccion}-{$registro->id}." . pathinfo($registro->archivo_path, PATHINFO_EXTENSION));
        }, 'Error al descargar el archivo.', false);
    }

    private function origen(int $idColaborador, string $prefijo = ''): ?string
    {
        return $idColaborador === $this->usuario()->id ? "{$prefijo}(autoservicio)" : null;
    }

    private function reglaArchivo(array $def): array
    {
        return !empty($def['archivo'])
            ? ['archivo' => 'nullable|file|max:' . config('fh.max_archivo_kb') . '|mimes:' . config('fh.mimes_permitidos')]
            : [];
    }

    private function validarDosis(array $datos): void
    {
        $vacuna = FH\Vacuna::findOrFail($datos['id_vacuna']);
        if ($datos['no_dosis'] > $vacuna->dosis) {
            throw new \App\Exceptions\ReglaNegocioException("{$vacuna->nombre} tiene {$vacuna->dosis} dosis.");
        }
    }

    private function definicion(string $seccion): array
    {
        $def = $this->secciones()[$seccion] ?? null;
        abort_if(!$def, 404, "La sección '{$seccion}' no existe.");
        return $def;
    }
}
