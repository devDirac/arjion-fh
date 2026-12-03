<?php

namespace App\Http\Controllers\API\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Colaborador;
use App\Models\FH\Incidencia;
use App\Models\FH\TipoIncidencia;
use App\Services\FH\IncidenciaService;
use App\Services\FH\PermisoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Home Office, vacaciones e incapacidades: registrar (queda por autorizar), cancelar, consultar. */
class IncidenciaController extends FhController
{
    public function __construct(private IncidenciaService $servicio, private PermisoService $permisos)
    {
    }

    public function getIncidencias(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $f = $this->validar($request, [
                'id_colaborador' => 'nullable|integer',
                'id_tipo_incidencia' => 'nullable|integer',
                'estatus' => ['nullable', Rule::in([Incidencia::POR_AUTORIZAR, Incidencia::AUTORIZADA, Incidencia::RECHAZADA, Incidencia::CANCELADA])],
                'desde' => 'nullable|date',
                'hasta' => 'nullable|date',
                'incluir_canceladas' => 'nullable|boolean',
            ]);
            $usuario = $this->usuario();
            $visibles = $this->permisos->filtrarColaboradores(Colaborador::query(), $usuario, 'incidencias.ver')->select('id');
            return Incidencia::with(['tipo:id,clave,nombre', 'colaborador:id,nombre,apellido_paterno,apellido_materno',
                'registro:id,nombre,apellido_paterno', 'autorizaciones.autorizador:id,nombre,apellido_paterno',
                'autorizaciones.rol:id,clave,nombre', 'autorizaciones.respondio:id,nombre,apellido_paterno'])
                ->where(fn ($q) => $q->whereIn('id_colaborador', $visibles)->orWhere('registrado_por', $usuario->id))
                ->when($f['id_colaborador'] ?? null, fn ($q, $v) => $q->where('id_colaborador', $v))
                ->when($f['id_tipo_incidencia'] ?? null, fn ($q, $v) => $q->where('id_tipo_incidencia', $v))
                ->when($f['desde'] ?? null, fn ($q, $v) => $q->where('fecha_fin', '>=', $v))
                ->when($f['hasta'] ?? null, fn ($q, $v) => $q->where('fecha_inicio', '<=', $v))
                ->when($f['estatus'] ?? null, fn ($q, $v) => $q->where('estatus', $v))
                ->when(empty($f['estatus']) && empty($f['incluir_canceladas']), fn ($q) => $q->whereIn('estatus', Incidencia::VIGENTES))
                ->orderByDesc('fecha_inicio')->paginate(100);
        }, 'Error al obtener las incidencias.', false);
    }

    /** Qué tipos puede registrar el usuario a un colaborador (para armar el formulario). */
    public function getTiposIncidenciaPermitidos(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = $this->validar($request, ['id_colaborador' => 'required|integer'])['id_colaborador'];
            $c = Colaborador::findOrFail($id);
            return TipoIncidencia::where('estatus', 1)->orderBy('nombre')->get()
                ->filter(fn (TipoIncidencia $t) => $this->servicio->puedeRegistrar($this->usuario(), $c, $t))
                ->values();
        }, 'Error al obtener los tipos de incidencia.', false);
    }

    public function registrarIncidencia(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_colaborador' => 'required|integer|exists:fh_colaboradores,id',
                'id_tipo_incidencia' => 'required|integer|exists:fh_cat_tipos_incidencia,id',
                'fecha_inicio' => 'required|date',
                'fecha_fin' => 'required|date|after_or_equal:fecha_inicio',
                'folio' => 'nullable|string|max:40',
                'comentario' => 'nullable|string|max:255',
                'archivo' => 'nullable|file|max:' . config('fh.max_archivo_kb') . '|mimes:' . config('fh.mimes_permitidos'),
            ]);
            return $this->servicio->registrar(
                Colaborador::findOrFail($d['id_colaborador']),
                TipoIncidencia::findOrFail($d['id_tipo_incidencia']),
                $d,
                $request->file('archivo'),
                $this->usuario()
            );
        }, 'Error al registrar la incidencia.');
    }

    public function cancelarIncidencia(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, ['id' => 'required|integer', 'motivo_cancelacion' => 'required|string|max:255']);
            return $this->servicio->cancelar(Incidencia::findOrFail($d['id']), $d['motivo_cancelacion'], $this->usuario());
        }, 'Error al cancelar la incidencia.');
    }

    /** Comprobante (p. ej. incapacidad del IMSS). Lo ve quien ve la incidencia y puede descargar documentos de esa persona. */
    public function descargarArchivoIncidencia(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            $i = Incidencia::findOrFail($id);
            if ($i->registrado_por !== $this->usuario()->id) {
                $this->colaborador($i->id_colaborador, 'documentos.descargar');
            }
            $disco = Storage::disk(config('fh.disco_documentos'));
            if (!$i->archivo_path || !$disco->exists($i->archivo_path)) {
                throw new ReglaNegocioException('La incidencia no tiene comprobante.');
            }
            return $disco->download($i->archivo_path, 'comprobante-incidencia-' . $i->id . '.' . pathinfo($i->archivo_path, PATHINFO_EXTENSION));
        }, 'Error al descargar el comprobante.', false);
    }
}
