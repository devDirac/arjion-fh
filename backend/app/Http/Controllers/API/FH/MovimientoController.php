<?php

namespace App\Http\Controllers\API\FH;

use App\Models\FH\CambioSueldo;
use App\Services\FH\CambioSueldoService;
use App\Exceptions\ReglaNegocioException;
use App\Models\FH\AsignacionProyecto;
use App\Models\FH\Autorizacion;
use App\Models\FH\Colaborador;
use App\Models\FH\Incidencia;
use App\Models\FH\Requisicion;
use App\Models\FH\Transferencia;
use App\Services\FH\AsignacionService;
use App\Services\FH\AutorizacionService;
use App\Services\FH\IncidenciaService;
use App\Services\FH\RequisicionService;
use App\Services\FH\PermisoService;
use App\Services\FH\TransferenciaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Asignaciones a proyectos, transferencias y bandeja de autorizaciones. */
class MovimientoController extends FhController
{
    public function __construct(
        private AsignacionService $asignaciones,
        private TransferenciaService $transferencias,
        private AutorizacionService $autorizaciones,
        private PermisoService $permisos,
    ) {
    }

    /* ---------------- Asignaciones ---------------- */

    public function getAsignaciones(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $f = $this->validar($request, ['id_colaborador' => 'required|integer', 'historico' => 'nullable|boolean']);
            $c = $this->colaborador($f['id_colaborador'], 'asignaciones.ver');
            if (empty($f['historico'])) {
                return $this->asignaciones->vigentes($c);
            }
            return AsignacionProyecto::with('proyecto:id,clave,nombre')->where('id_colaborador', $c->id)
                ->orderByDesc('fecha_inicio')->orderByDesc('id')->get();
        }, 'Error al obtener las asignaciones.', false);
    }

    public function asignarProyectoAdicional(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_colaborador' => 'required|integer',
                'id_proyecto' => 'required|integer|exists:fh_cat_proyectos,id',
                'porcentaje' => 'required|numeric|min:0.5|max:99.5',
                'fecha_inicio' => 'nullable|date',
            ]);
            $c = $this->colaborador($d['id_colaborador'], 'asignaciones.editar');
            $this->asignaciones->asignarAdicional($c, $d['id_proyecto'], (float) $d['porcentaje'], $d['fecha_inicio'] ?? null);
            return $this->asignaciones->vigentes($c);
        }, 'Error al asignar el proyecto.');
    }

    public function finalizarAsignacion(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, ['id' => 'required|integer', 'fecha_fin' => 'nullable|date']);
            $a = AsignacionProyecto::findOrFail($d['id']);
            $c = $this->colaborador($a->id_colaborador, 'asignaciones.editar');
            $this->asignaciones->finalizarAdicional($a, $d['fecha_fin'] ?? null);
            return $this->asignaciones->vigentes($c);
        }, 'Error al finalizar la asignación.');
    }

    /* ---------------- Transferencias ---------------- */

    public function solicitarTransferencia(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_colaborador' => 'required|integer',
                'id_area_destino' => 'nullable|integer|exists:fh_cat_areas,id|required_without:id_proyecto_destino',
                'id_proyecto_destino' => 'nullable|integer|exists:fh_cat_proyectos,id|required_without:id_area_destino',
                'porcentaje' => 'nullable|numeric|min:1|max:100', // 100 = cambia el principal; menos = parte del tiempo
                'id_puesto_destino' => 'nullable|integer|exists:fh_cat_puestos,id',
                'id_jefe_destino' => 'nullable|integer|exists:fh_colaboradores,id',
                'id_jefe_reemplazo' => 'nullable|integer|exists:fh_colaboradores,id',
                'sueldo_destino' => 'nullable|numeric|min:0',
                'compensaciones_destino' => 'nullable|numeric|min:0',
                'viaticos_destino' => 'nullable|numeric|min:0',
                'fecha_efectiva' => 'required|date',
                'motivo' => 'required|string|max:2000',
            ]);
            $c = $this->colaborador($d['id_colaborador'], 'transferencias.solicitar');
            return $this->transferencias->solicitar($c, $d, $this->usuario())->load(['autorizaciones.autorizador:id,nombre,apellido_paterno', 'autorizaciones.rol:id,clave,nombre', 'autorizaciones.empresa:id,clave']);
        }, 'Error al solicitar la transferencia.');
    }

    public function getTransferencias(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $f = $this->validar($request, [
                'estatus' => ['nullable', Rule::in(['PENDIENTE', 'AUTORIZADA', 'RECHAZADA', 'CANCELADA', 'APLICADA'])],
                'id_colaborador' => 'nullable|integer',
            ]);
            $visibles = $this->permisos->filtrarColaboradores(Colaborador::query(), $this->usuario(), 'transferencias.ver')->select('id');
            return Transferencia::with(['colaborador:id,nombre,apellido_paterno,apellido_materno', 'areaOrigen:id,nombre', 'areaDestino:id,nombre',
                'proyectoOrigen:id,nombre', 'proyectoDestino:id,nombre', 'solicitante:id,nombre,apellido_paterno'])
                ->where(fn ($q) => $q->whereIn('id_colaborador', $visibles)->orWhere('solicitado_por', $this->usuario()->id))
                ->when($f['estatus'] ?? null, fn ($q, $v) => $q->where('estatus', $v))
                ->when($f['id_colaborador'] ?? null, fn ($q, $v) => $q->where('id_colaborador', $v))
                ->orderByDesc('id')->paginate(50);
        }, 'Error al obtener las transferencias.', false);
    }

    public function getTransferenciaPorId(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            $t = Transferencia::findOrFail($id);
            $this->puedeVerTransferencia($t);
            return $t->load(['colaborador:id,nombre,apellido_paterno,apellido_materno', 'areaOrigen', 'areaDestino', 'proyectoOrigen',
                'proyectoDestino', 'puestoDestino', 'jefeDestino:id,nombre,apellido_paterno', 'solicitante:id,nombre,apellido_paterno',
                'autorizaciones.autorizador:id,nombre,apellido_paterno', 'autorizaciones.rol:id,clave,nombre', 'autorizaciones.empresa:id,clave',
                'autorizaciones.respondio:id,nombre,apellido_paterno']);
        }, 'Error al obtener la transferencia.', false);
    }

    public function cancelarTransferencia(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, ['id' => 'required|integer', 'motivo' => 'required|string|max:500']);
            $t = Transferencia::findOrFail($d['id']);
            $esSolicitante = $t->solicitado_por === $this->usuario()->id;
            if (!$esSolicitante && $this->permisos->alcance($this->usuario(), 'transferencias.solicitar') !== 'TODO') {
                throw new ReglaNegocioException('Solo quien la solicitó o Factor Humano puede cancelar la transferencia.');
            }
            $this->transferencias->cancelar($t, $d['motivo']);
            return $t->fresh();
        }, 'Error al cancelar la transferencia.');
    }

    /* ---------------- Autorizaciones ---------------- */

    /** Bandeja del usuario: lo que debe autorizar él, su rol o alguien que le delegó. */
    public function getMisAutorizacionesPendientes()
    {
        return $this->ejecutar(function () {
            $pendientes = $this->autorizaciones->pendientesDe($this->usuario());
            $ids = fn (string $tipo) => $pendientes->where('tipo_tramite', $tipo)->pluck('id_tramite');

            $tramites = [
                Transferencia::TRAMITE => Transferencia::with(['colaborador:id,nombre,apellido_paterno,apellido_materno', 'areaOrigen:id,nombre',
                    'areaDestino:id,nombre', 'proyectoOrigen:id,nombre', 'proyectoDestino:id,nombre', 'solicitante:id,nombre,apellido_paterno'])
                    ->whereIn('id', $ids(Transferencia::TRAMITE))->get()->keyBy('id'),
                Incidencia::TRAMITE => Incidencia::with(['tipo:id,clave,nombre', 'colaborador:id,nombre,apellido_paterno,apellido_materno',
                    'registro:id,nombre,apellido_paterno'])
                    ->whereIn('id', $ids(Incidencia::TRAMITE))->get()->keyBy('id'),
                Requisicion::TRAMITE => Requisicion::with(['puesto:id,nombre', 'area:id,nombre', 'empresa:id,clave',
                    'solicitante:id,nombre,apellido_paterno'])
                    ->whereIn('id', $ids(Requisicion::TRAMITE))->get()->keyBy('id'),
                CambioSueldo::TRAMITE => CambioSueldo::with(['colaborador:id,nombre,apellido_paterno,apellido_materno,id_area,id_puesto',
                    'colaborador.area:id,nombre', 'colaborador.puesto:id,nombre', 'solicitante:id,nombre,apellido_paterno'])
                    ->whereIn('id', $ids(CambioSueldo::TRAMITE))->get()->keyBy('id'),
            ];

            return $pendientes->map(function (Autorizacion $a) use ($tramites) {
                $a->setAttribute('tramite', ($tramites[$a->tipo_tramite] ?? collect())->get($a->id_tramite));
                $a->setAttribute('delegada', $a->id_autorizador !== null && $a->id_autorizador !== $this->usuario()->id);
                return $a;
            })->filter(fn ($a) => $a->tramite !== null)->values();
        }, 'Error al obtener las autorizaciones pendientes.', false);
    }

    public function responderAutorizacion(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_autorizacion' => 'required|integer',
                'autoriza' => 'required|boolean',
                'comentario' => 'nullable|string|max:500',
                'sueldo_autorizado' => 'nullable|numeric|min:0', // solo requisiciones
            ]);
            $a = Autorizacion::findOrFail($d['id_autorizacion']);
            $u = $this->usuario();
            $autoriza = (bool) $d['autoriza'];
            $comentario = $d['comentario'] ?? null;
            return match ($a->tipo_tramite) {
                Transferencia::TRAMITE => $this->transferencias->responder(
                    Transferencia::findOrFail($a->id_tramite), $a->id, $u, $autoriza, $comentario
                )->load('autorizaciones'),
                Incidencia::TRAMITE => app(IncidenciaService::class)->responder(
                    Incidencia::findOrFail($a->id_tramite), $a->id, $u, $autoriza, $comentario
                ),
                Requisicion::TRAMITE => app(RequisicionService::class)->responder(
                    Requisicion::findOrFail($a->id_tramite), $a->id, $u, $autoriza, $comentario,
                    isset($d['sueldo_autorizado']) ? (float) $d['sueldo_autorizado'] : null
                )->load('autorizaciones'),
                CambioSueldo::TRAMITE => app(CambioSueldoService::class)->responder(
                    CambioSueldo::findOrFail($a->id_tramite), $a->id, $u, $autoriza, $comentario
                ),
                default => throw new ReglaNegocioException("Tipo de trámite no soportado: {$a->tipo_tramite}"),
            };
        }, 'Error al responder la autorización.');
    }

    private function puedeVerTransferencia(Transferencia $t): void
    {
        $u = $this->usuario();
        $involucrado = $t->solicitado_por === $u->id
            || $t->autorizaciones()->get()->contains(fn (Autorizacion $a) => $this->autorizaciones->puedeResponder($a, $u));
        if (!$involucrado) {
            $this->autorizarSobre('transferencias.ver', $t->colaborador);
        }
    }
}
