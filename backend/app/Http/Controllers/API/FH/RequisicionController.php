<?php

namespace App\Http\Controllers\API\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Autorizacion;
use App\Models\FH\Requisicion;
use App\Models\FH\RequisicionCandidato;
use App\Services\FH\PdfService;
use App\Services\FH\PermisoService;
use App\Services\FH\RequisicionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Requisición de personal: solicitud, autorización, candidatos, notificación de alta, alta y formatos PDF. */
class RequisicionController extends FhController
{
    public function __construct(
        private RequisicionService $servicio,
        private PermisoService $permisos,
        private PdfService $pdf,
    ) {
    }

    public function getRequisiciones(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $f = $this->validar($request, [
                'estatus' => ['nullable', Rule::in(Requisicion::ESTATUS)],
                'search' => 'nullable|string|max:100',
                'por_alta' => 'nullable|boolean', // con candidato seleccionado que falta dar de alta
            ]);
            $u = $this->usuario();
            $involucrado = Autorizacion::where('tipo_tramite', Requisicion::TRAMITE)->where('id_autorizador', $u->id)->select('id_tramite');

            return Requisicion::with(['puesto:id,nombre', 'area:id,nombre', 'empresa:id,clave', 'solicitante:id,nombre,apellido_paterno'])
                ->withCount(['candidatos', 'candidatos as contratados_count' => fn ($q) => $q->where('estatus', RequisicionCandidato::CONTRATADO),
                    'candidatos as por_alta_count' => fn ($q) => $q->where('estatus', RequisicionCandidato::SELECCIONADO)])
                ->where(fn ($q) => $q
                    ->where(fn ($w) => $this->permisos->filtrarPorArea($w, $u, 'requisiciones.ver', 'id_area', 'id_empresa'))
                    ->orWhere('solicitado_por', $u->id)
                    ->orWhereIn('id', $involucrado))
                ->when($f['estatus'] ?? null, fn ($q, $v) => $q->where('estatus', $v))
                ->when($f['por_alta'] ?? null, fn ($q) => $q->where('estatus', Requisicion::AUTORIZADA)
                    ->whereHas('candidatos', fn ($c) => $c->where('estatus', RequisicionCandidato::SELECCIONADO)))
                ->when($f['search'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('folio', 'like', "%{$t}%")
                    ->orWhereHas('puesto', fn ($p) => $p->where('nombre', 'like', "%{$t}%"))))
                ->orderByDesc('id')->paginate(50);
        }, 'Error al obtener las requisiciones.', false);
    }

    public function getRequisicionPorId(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $r = $this->requisicion($this->validar($request, ['id' => 'required|integer'])['id']);
            $r->load(['empresa:id,clave,nombre', 'area.empresaDireccion.direccion:id,clave,nombre', 'puesto:id,clave,nombre', 'proyecto:id,clave,nombre',
                'ubicacion:id,nombre', 'escolaridad:id,nombre', 'area.empresaDireccion.empresa:id,clave,nombre', 'jefe:id,nombre,apellido_paterno,apellido_materno',
                'entrevistador:id,nombre,apellido_paterno,apellido_materno', 'sustituye:id,nombre,apellido_paterno,apellido_materno',
                'solicitante:id,nombre,apellido_paterno,apellido_materno', 'candidatos.colaborador:id,nombre,apellido_paterno,estatus',
                'autorizaciones.autorizador:id,nombre,apellido_paterno', 'autorizaciones.rol:id,clave,nombre',
                'autorizaciones.empresa:id,clave', 'autorizaciones.respondio:id,nombre,apellido_paterno']);
            $u = $this->usuario();
            $r->setAttribute('puedo', [
                'atender' => $this->permisos->puede($u, 'requisiciones.atender'),
                'seleccionar' => $this->permisos->puede($u, 'requisiciones.atender') || $r->solicitado_por === $u->id,
                'cancelar' => $this->permisos->puede($u, 'requisiciones.atender') || $r->solicitado_por === $u->id,
            ]);
            return $r;
        }, 'Error al obtener la requisición.', false);
    }

    public function createRequisicion(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_area' => 'nullable|integer|exists:fh_cat_areas,id', // el director siempre solicita para su área
                'lugar_trabajo' => 'nullable|string|max:255',
                'id_puesto' => 'required|integer|exists:fh_cat_puestos,id',
                'id_proyecto' => 'nullable|integer|exists:fh_cat_proyectos,id',
                'id_ubicacion' => 'nullable|integer|exists:fh_cat_ubicaciones,id',
                'plazas' => 'required|integer|min:1|max:50',
                'tipo_vacante' => ['required', Rule::in(Requisicion::TIPOS_VACANTE)],
                'id_colaborador_sustituye' => 'nullable|integer|exists:fh_colaboradores,id',
                'temporalidad' => ['required', Rule::in(Requisicion::TEMPORALIDADES)],
                'duracion_meses' => 'nullable|integer|min:1|max:120',
                'sueldo_pretendido' => 'required|numeric|min:0',
                'fecha_requerida' => 'nullable|date',
                'justificacion' => 'required|string|max:3000',
                'id_escolaridad' => 'nullable|integer|exists:fh_cat_escolaridades,id',
                'experiencia' => 'nullable|string|max:3000',
                'formacion' => 'nullable|string|max:3000',
                'habilidades' => 'nullable|string|max:3000',
                'funciones' => 'required|string|max:5000',
                'actividades_ocasionales' => 'nullable|string|max:3000',
                'especialidad' => 'nullable|string|max:150',
                'caracteristicas_especiales' => 'nullable|string|max:3000',
                'requiere_computo' => 'boolean',
                'id_jefe' => 'nullable|integer|exists:fh_colaboradores,id',
                'id_entrevistador' => 'nullable|integer|exists:fh_colaboradores,id',
            ]);
            return $this->servicio->solicitar($d, $this->usuario())->load('autorizaciones');
        }, 'Error al solicitar la requisición.');
    }

    public function cancelarRequisicion(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, ['id' => 'required|integer', 'motivo' => 'required|string|max:500']);
            return $this->servicio->cancelar($this->requisicion($d['id']), $d['motivo'], $this->usuario());
        }, 'Error al cancelar la requisición.');
    }

    /* ---------------- Candidatos ---------------- */

    public function createCandidato(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_requisicion' => 'required|integer',
                'nombre' => 'required|string|max:100',
                'apellido_paterno' => 'required|string|max:100',
                'apellido_materno' => 'nullable|string|max:100',
                'correo' => 'nullable|email|max:150',
                'telefono' => 'nullable|string|max:20',
                'curp' => ['nullable', 'string', 'size:18', 'regex:/^[A-Z]{4}\d{6}[HMX][A-Z]{5}[A-Z0-9]\d$/'],
                'fecha_entrevista' => 'nullable|date',
                'comentario' => 'nullable|string|max:1000',
                'cv' => 'nullable|file|max:' . config('fh.max_archivo_kb') . '|mimes:pdf,doc,docx',
            ]);
            return $this->servicio->agregarCandidato($this->requisicion($d['id_requisicion']), $d, $request->file('cv'), $this->usuario());
        }, 'Error al registrar el candidato.');
    }

    public function cambiarEstatusCandidato(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id' => 'required|integer',
                'estatus' => ['required', Rule::in([RequisicionCandidato::REGISTRADO, RequisicionCandidato::EN_ENTREVISTA,
                    RequisicionCandidato::SELECCIONADO, RequisicionCandidato::DESCARTADO])],
                'comentario' => 'nullable|string|max:1000',
                'fecha_entrevista' => 'nullable|date',
            ]);
            $candidato = RequisicionCandidato::findOrFail($d['id']);
            $this->requisicion($candidato->id_requisicion);
            return $this->servicio->cambiarEstatusCandidato($candidato, $d['estatus'], $d['comentario'] ?? null, $d['fecha_entrevista'] ?? null, $this->usuario());
        }, 'Error al actualizar el candidato.');
    }

    public function guardarNotificacionAlta(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id' => 'required|integer',
                'fecha_notificacion' => 'nullable|date',
                'fecha_inicio_labores' => 'required|date',
                'sueldo_base' => 'required|numeric|min:0',
                'compensacion' => 'nullable|numeric|min:0',
                'lugar_labores' => 'nullable|string|max:255',
            ]);
            return $this->servicio->guardarNotificacionAlta(RequisicionCandidato::findOrFail($d['id']), $d);
        }, 'Error al guardar la notificación de alta.');
    }

    public function altaDesdeCandidato(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $this->autorizar('colaboradores.crear');
            $d = $this->validar($request, [
                'id' => 'required|integer',
                // Opcional: datos de la notificación de alta, para hacerlo en un solo paso
                'fecha_notificacion' => 'nullable|date',
                'fecha_inicio_labores' => 'nullable|date',
                'sueldo_base' => 'nullable|numeric|min:0|required_with:fecha_inicio_labores',
                'compensacion' => 'nullable|numeric|min:0',
                'lugar_labores' => 'nullable|string|max:255',
            ]);
            return $this->servicio->darDeAlta(RequisicionCandidato::findOrFail($d['id']), $d);
        }, 'Error al dar de alta al candidato.');
    }

    public function descargarCvCandidato(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $candidato = RequisicionCandidato::findOrFail($this->validar($request, ['id' => 'required|integer'])['id']);
            $this->requisicion($candidato->id_requisicion);
            $disco = Storage::disk(config('fh.disco_documentos'));
            if (!$candidato->cv_path || !$disco->exists($candidato->cv_path)) {
                throw new ReglaNegocioException('El candidato no tiene CV.');
            }
            return $disco->download($candidato->cv_path, $candidato->cv_nombre ?: 'cv.pdf');
        }, 'Error al descargar el CV.', false);
    }

    /* ---------------- PDF ---------------- */

    public function pdfRequisicion(Request $request)
    {
        return $this->ejecutar(fn () => $this->pdf->requisicion(
            $this->requisicion($this->validar($request, ['id' => 'required|integer'])['id'])
        ), 'Error al generar la requisición.', false);
    }

    public function pdfNotificacionAlta(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $candidato = RequisicionCandidato::findOrFail($this->validar($request, ['id' => 'required|integer'])['id']);
            $this->requisicion($candidato->id_requisicion);
            if (!$candidato->fecha_inicio_labores || $candidato->sueldo_base === null) {
                throw new ReglaNegocioException('Primero captura la notificación de alta.');
            }
            return $this->pdf->notificacionAlta($candidato, $this->usuario());
        }, 'Error al generar la notificación de alta.', false);
    }

    /** Solicitud de empleo de un colaborador, con los datos de su expediente. */
    public function pdfSolicitudEmpleo(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = $this->validar($request, ['id_colaborador' => 'required|integer'])['id_colaborador'];
            $c = $this->colaborador($id, 'documentos.descargar');
            $sensibles = $c->id === $this->usuario()->id
                || $this->permisos->puedeSobre($this->usuario(), 'colaboradores.ver_sensibles', $c);
            return $this->pdf->solicitudEmpleo($c, $sensibles);
        }, 'Error al generar la solicitud de empleo.', false);
    }

    /** Ve la requisición quien la solicitó, quien la autoriza, Factor Humano o quien tiene requisiciones.ver sobre el área. */
    private function requisicion(int $id): Requisicion
    {
        $r = Requisicion::findOrFail($id);
        $u = $this->usuario();
        $puede = $r->solicitado_por === $u->id
            || $this->permisos->puede($u, 'requisiciones.atender')
            || $this->permisos->puedeSobreArea($u, 'requisiciones.ver', $r->id_area, $r->id_empresa)
            || $r->autorizaciones()->get()->contains(fn (Autorizacion $a) => app(\App\Services\FH\AutorizacionService::class)->puedeResponder($a, $u)
                || $a->id_autorizador === $u->id);
        if (!$puede) {
            throw new AuthorizationException('No tienes acceso a esta requisición.');
        }
        return $r;
    }
}
