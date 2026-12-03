<?php

namespace App\Http\Controllers\API\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Colaborador;
use App\Models\FH\ColaboradorDocumento;
use App\Models\FH\TipoDocumento;
use App\Services\FH\BitacoraService;
use App\Services\FH\PermisoService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Documentos del expediente. Los archivos van a un disco privado y se descargan por la API
 * (con permiso), nunca por URL pública.
 */
class DocumentoController extends FhController
{
    /** Una fila por tipo de documento activo con el documento vigente (si hay), como la pantalla actual. */
    public function getDocumentosColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = $this->validar($request, ['id_colaborador' => 'required|integer'])['id_colaborador'];
            $c = $this->colaborador($id, 'expediente.ver');
            $vigentes = ColaboradorDocumento::where('id_colaborador', $c->id)->where('vigente', true)->get()->keyBy('id_tipo_documento');

            return TipoDocumento::where('estatus', 1)->orderByDesc('obligatorio')->orderBy('nombre')->get()
                ->map(fn (TipoDocumento $t) => [
                    'tipo' => $t,
                    'documento' => $vigentes->get($t->id),
                    'falta' => $t->obligatorio && !$vigentes->has($t->id),
                ]);
        }, 'Error al obtener los documentos.', false);
    }

    public function subirDocumento(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_colaborador' => 'required|integer',
                'id_tipo_documento' => 'required|integer|exists:fh_cat_tipos_documento,id',
                'archivo' => 'required|file|max:' . config('fh.max_archivo_kb') . '|mimes:' . config('fh.mimes_permitidos'),
                'fecha_vencimiento' => 'nullable|date',
                'comentario' => 'nullable|string|max:255',
            ]);
            $c = $this->colaborador($d['id_colaborador'], 'expediente.editar');
            $tipo = TipoDocumento::findOrFail($d['id_tipo_documento']);
            if ($tipo->maneja_vencimiento && empty($d['fecha_vencimiento'])) {
                throw new ReglaNegocioException("{$tipo->nombre} requiere fecha de vencimiento.");
            }

            $archivo = $request->file('archivo');
            $path = $archivo->store(config('fh.carpeta_documentos') . "/{$c->id}", config('fh.disco_documentos'));

            $this->reemplazarVigente($c, $tipo->id);
            $doc = ColaboradorDocumento::create([
                'id_colaborador' => $c->id,
                'id_tipo_documento' => $tipo->id,
                'estatus' => ColaboradorDocumento::CARGADO,
                'archivo_path' => $path,
                'nombre_original' => $archivo->getClientOriginalName(),
                'mime' => $archivo->getMimeType(),
                'tamanio' => $archivo->getSize(),
                'fecha_vencimiento' => $d['fecha_vencimiento'] ?? null,
                'comentario' => $d['comentario'] ?? null,
                'created_by' => $this->usuario()->id,
            ]);
            BitacoraService::registrar('SUBIR_DOCUMENTO', $doc, $tipo->nombre, null, null, $c->id);
            return $doc->load('tipoDocumento');
        }, 'Error al subir el documento.');
    }

    /** "No aplica" o "No cuenta con el documento". */
    public function marcarDocumento(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_colaborador' => 'required|integer',
                'id_tipo_documento' => 'required|integer|exists:fh_cat_tipos_documento,id',
                'estatus' => ['required', Rule::in([ColaboradorDocumento::NO_APLICA, ColaboradorDocumento::NO_CUENTA])],
                'comentario' => 'nullable|string|max:255',
            ]);
            $c = $this->colaborador($d['id_colaborador'], 'expediente.editar');
            $this->reemplazarVigente($c, $d['id_tipo_documento']);
            $doc = ColaboradorDocumento::create([
                'id_colaborador' => $c->id,
                'id_tipo_documento' => $d['id_tipo_documento'],
                'estatus' => $d['estatus'],
                'comentario' => $d['comentario'] ?? null,
                'created_by' => $this->usuario()->id,
            ]);
            BitacoraService::registrar('MARCAR_DOCUMENTO', $doc, $d['estatus'], null, null, $c->id);
            return $doc->load('tipoDocumento');
        }, 'Error al marcar el documento.');
    }

    public function validarDocumento(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id' => 'required|integer',
                'validacion' => ['required', Rule::in([ColaboradorDocumento::VALIDADO, ColaboradorDocumento::RECHAZADO])],
                'comentario' => 'nullable|string|max:255|required_if:validacion,RECHAZADO',
            ]);
            $doc = ColaboradorDocumento::findOrFail($d['id']);
            $this->colaborador($doc->id_colaborador, 'documentos.validar');
            $doc->update([
                'validacion' => $d['validacion'],
                'comentario' => $d['comentario'] ?? $doc->comentario,
                'validado_por' => $this->usuario()->id,
                'validado_at' => now(),
            ]);
            BitacoraService::registrar('VALIDAR_DOCUMENTO', $doc, $d['validacion'], null, null, $doc->id_colaborador);
            return $doc;
        }, 'Error al validar el documento.');
    }

    public function descargarDocumento(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            $doc = ColaboradorDocumento::findOrFail($id);
            // Ver el expediente no implica poder descargar los archivos (p. ej. el rol Consulta)
            $this->colaborador($doc->id_colaborador, 'documentos.descargar');
            $disco = Storage::disk(config('fh.disco_documentos'));
            if (!$doc->archivo_path || !$disco->exists($doc->archivo_path)) {
                throw new ReglaNegocioException('El documento no tiene archivo.');
            }
            return $disco->download($doc->archivo_path, $doc->nombre_original);
        }, 'Error al descargar el documento.', false);
    }

    /** Documentos que vencen en los próximos N días (para alertas). */
    public function getDocumentosPorVencer(Request $request, PermisoService $permisos)
    {
        return $this->ejecutar(function () use ($request, $permisos) {
            $dias = (int) ($this->validar($request, ['dias' => 'nullable|integer|min:1|max:365'])['dias'] ?? 30);
            $visibles = $permisos->filtrarColaboradores(Colaborador::activos(), $this->usuario(), 'expediente.ver')->select('id');
            return ColaboradorDocumento::with(['tipoDocumento:id,nombre', 'colaborador:id,nombre,apellido_paterno,apellido_materno'])
                ->where('vigente', true)->whereIn('id_colaborador', $visibles)
                ->whereNotNull('fecha_vencimiento')
                ->where('fecha_vencimiento', '<=', Carbon::today()->addDays($dias))
                ->orderBy('fecha_vencimiento')->get();
        }, 'Error al obtener documentos por vencer.', false);
    }

    private function reemplazarVigente(Colaborador $c, int $idTipo): void
    {
        ColaboradorDocumento::where('id_colaborador', $c->id)->where('id_tipo_documento', $idTipo)
            ->where('vigente', true)->update(['vigente' => false]);
    }
}
