<?php

namespace App\Services\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Area;
use App\Models\FH\Autorizacion;
use App\Models\FH\Colaborador;
use App\Models\FH\Requisicion;
use App\Models\FH\RequisicionCandidato;
use App\Models\FH\Rol;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Requisición de personal: solicitud -> autorizaciones (flujo REQUISICION) -> candidatos -> selección ->
 * notificación de alta -> alta del colaborador -> plaza cubierta.
 */
class RequisicionService
{
    public const CAMPOS = [
        'id_area', 'id_puesto', 'id_proyecto', 'id_ubicacion', 'lugar_trabajo', 'plazas', 'tipo_vacante', 'id_colaborador_sustituye',
        'temporalidad', 'duracion_meses', 'sueldo_pretendido', 'fecha_requerida', 'justificacion', 'id_escolaridad',
        'experiencia', 'formacion', 'habilidades', 'funciones', 'actividades_ocasionales', 'especialidad',
        'caracteristicas_especiales', 'requiere_computo', 'id_jefe', 'id_entrevistador',
    ];

    public function __construct(
        private AutorizacionService $autorizaciones,
        private PermisoService $permisos,
        private NotificacionService $notificaciones,
        private ColaboradorService $colaboradores,
    ) {
    }

    public function solicitar(array $d, Colaborador $usuario): Requisicion
    {
        // El director solicita para su propia área; solo quien tiene alcance TODO (Factor Humano) elige el área
        if ($this->permisos->alcance($usuario, 'requisiciones.solicitar') !== Rol::TODO) {
            if (!$usuario->id_area) {
                throw new ReglaNegocioException('No tienes un área asignada; pide a Factor Humano que la registre.');
            }
            $d['id_area'] = $usuario->id_area;
        } elseif (empty($d['id_area'])) {
            throw new ReglaNegocioException('Indica el área de la vacante.');
        }
        $area = Area::with('empresaDireccion')->findOrFail($d['id_area']);
        if (!$this->permisos->puedeSobreArea($usuario, 'requisiciones.solicitar', $area->id, $area->empresaDireccion->id_empresa)) {
            throw new AuthorizationException('Solo puedes solicitar personal para las áreas de tu dirección.');
        }
        if ($d['tipo_vacante'] === 'SUSTITUCION' && empty($d['id_colaborador_sustituye'])) {
            throw new ReglaNegocioException('Indica a quién sustituye la vacante.');
        }

        $r = new Requisicion(Arr::only($d, self::CAMPOS));
        $r->fill([
            'folio' => $this->siguienteFolio(),
            'id_empresa' => $area->empresaDireccion->id_empresa,
            'estatus' => Requisicion::POR_AUTORIZAR,
            'solicitado_por' => $usuario->id,
        ])->save();

        $resultado = $this->autorizaciones->iniciar(Requisicion::TRAMITE, $r->id, [
            'colaborador' => $usuario,
            'solicitante' => $usuario,
            'area_origen' => $area,
            'id_empresa' => $r->id_empresa,
            'descripcion' => $this->describir($r),
        ]);
        if ($resultado === AutorizacionService::RESULTADO_AUTORIZADO) {
            $this->marcarAutorizada($r);
        }
        BitacoraService::registrar('SOLICITAR_REQUISICION', $r, "Requisición {$r->folio}: " . $this->describir($r), null, $r->toArray());
        return $r->fresh();
    }

    /** Quien autoriza puede ajustar el sueldo (como el "sueldo autorizado por DG" de Arjion). */
    public function responder(Requisicion $r, int $idAutorizacion, Colaborador $usuario, bool $autoriza, ?string $comentario, ?float $sueldoAutorizado): Requisicion
    {
        if ($r->estatus !== Requisicion::POR_AUTORIZAR) {
            throw new ReglaNegocioException('La requisición ya no está por autorizar.');
        }
        $a = Autorizacion::where('tipo_tramite', Requisicion::TRAMITE)->where('id_tramite', $r->id)->findOrFail($idAutorizacion);
        $resultado = $this->autorizaciones->responder($a, $usuario, $autoriza, $comentario, $this->describir($r));

        if ($autoriza && $sueldoAutorizado !== null && (float) $sueldoAutorizado !== (float) $r->sueldo_vigente) {
            $antes = $r->sueldo_vigente;
            $r->update(['sueldo_autorizado' => $sueldoAutorizado]);
            BitacoraService::registrar('AJUSTAR_SUELDO_REQUISICION', $r, "Sueldo ajustado al autorizar {$r->folio}", ['sueldo' => $antes], ['sueldo' => $sueldoAutorizado]);
        }

        if ($resultado === AutorizacionService::RESULTADO_AUTORIZADO) {
            $this->marcarAutorizada($r);
        } elseif ($resultado === AutorizacionService::RESULTADO_RECHAZADO) {
            $r->update(['estatus' => Requisicion::RECHAZADA]);
            BitacoraService::registrar('RECHAZAR_REQUISICION', $r, "{$r->folio} rechazada: {$comentario}");
            $this->notificaciones->resultadoTramite($r->solicitante, 'Requisición', 'Rechazada', $this->describir($r) . " Motivo: {$comentario}");
        }
        return $r->fresh();
    }

    public function cancelar(Requisicion $r, string $motivo, Colaborador $usuario): Requisicion
    {
        if (!in_array($r->estatus, [Requisicion::POR_AUTORIZAR, Requisicion::AUTORIZADA], true)) {
            throw new ReglaNegocioException('Solo se cancelan requisiciones por autorizar o en reclutamiento.');
        }
        if ($r->solicitado_por !== $usuario->id && !$this->permisos->puede($usuario, 'requisiciones.atender')) {
            throw new AuthorizationException('Solo quien la solicitó o Factor Humano puede cancelarla.');
        }
        $this->autorizaciones->cancelar(Requisicion::TRAMITE, $r->id);
        $r->update(['estatus' => Requisicion::CANCELADA, 'motivo_cancelacion' => $motivo]);
        BitacoraService::registrar('CANCELAR_REQUISICION', $r, "{$r->folio} cancelada: {$motivo}");
        return $r->fresh();
    }

    /* ---------------- Candidatos ---------------- */

    public function agregarCandidato(Requisicion $r, array $d, ?UploadedFile $cv, Colaborador $usuario): RequisicionCandidato
    {
        $this->exigirEnReclutamiento($r);
        $candidato = new RequisicionCandidato(Arr::only($d, ['nombre', 'apellido_paterno', 'apellido_materno', 'correo', 'telefono', 'curp', 'comentario', 'fecha_entrevista']));
        $candidato->fill(['id_requisicion' => $r->id, 'estatus' => RequisicionCandidato::REGISTRADO, 'registrado_por' => $usuario->id]);
        if ($cv) {
            $candidato->cv_path = $cv->store(config('fh.carpeta_documentos') . "/requisiciones/{$r->id}", config('fh.disco_documentos'));
            $candidato->cv_nombre = $cv->getClientOriginalName();
        }
        $candidato->save();
        BitacoraService::registrar('AGREGAR_CANDIDATO', $r, "Candidato {$candidato->nombre_completo} en {$r->folio}");
        return $candidato;
    }

    /**
     * Cambio de estatus del candidato. Factor Humano lo manda a entrevista; quien solicitó (o FH) lo selecciona o descarta.
     * No se seleccionan más candidatos que plazas.
     */
    public function cambiarEstatusCandidato(RequisicionCandidato $candidato, string $estatus, ?string $comentario, ?string $fechaEntrevista, Colaborador $usuario): RequisicionCandidato
    {
        $r = $candidato->requisicion;
        $this->exigirEnReclutamiento($r);
        if ($candidato->estatus === RequisicionCandidato::CONTRATADO || $candidato->id_colaborador) {
            throw new ReglaNegocioException('El candidato ya fue dado de alta.');
        }
        $esFH = $this->permisos->puede($usuario, 'requisiciones.atender');
        $esSolicitante = $r->solicitado_por === $usuario->id;
        if (!$esFH && !$esSolicitante) {
            throw new AuthorizationException('Solo Factor Humano o quien solicitó la requisición puede actualizar candidatos.');
        }
        if ($estatus === RequisicionCandidato::SELECCIONADO) {
            $ocupadas = $r->candidatos()->whereIn('estatus', [RequisicionCandidato::SELECCIONADO, RequisicionCandidato::CONTRATADO])
                ->where('id', '!=', $candidato->id)->count();
            if ($ocupadas >= $r->plazas) {
                throw new ReglaNegocioException("Ya hay {$ocupadas} candidato(s) seleccionado(s) para {$r->plazas} plaza(s).");
            }
        }
        $antes = $candidato->estatus;
        $candidato->update([
            'estatus' => $estatus,
            'comentario' => $comentario ?? $candidato->comentario,
            'fecha_entrevista' => $fechaEntrevista ?? $candidato->fecha_entrevista,
        ]);
        BitacoraService::registrar('CANDIDATO_' . $estatus, $r, "{$candidato->nombre_completo}: {$antes} → {$estatus}" . ($comentario ? " ({$comentario})" : ''));

        if ($estatus === RequisicionCandidato::SELECCIONADO) {
            foreach ($this->atendedores() as $fh) {
                $this->notificaciones->avisar($fh, "Arjion · Candidato seleccionado {$r->folio}",
                    '<p>Se seleccionó a <b>' . e($candidato->nombre_completo) . '</b> para ' . e($this->describir($r))
                    . '</p><p>Captura la notificación de alta en el módulo de Factor Humano.</p>');
            }
        }
        return $candidato->fresh();
    }

    /** Datos de la Notificación de Alta y Contratación de Personal (SC-FO-DAF-03). */
    public function guardarNotificacionAlta(RequisicionCandidato $candidato, array $d): RequisicionCandidato
    {
        if (!in_array($candidato->estatus, [RequisicionCandidato::SELECCIONADO, RequisicionCandidato::CONTRATADO], true)) {
            throw new ReglaNegocioException('La notificación de alta es para candidatos seleccionados.');
        }
        $candidato->update(Arr::only($d, ['fecha_notificacion', 'fecha_inicio_labores', 'sueldo_base', 'compensacion', 'lugar_labores'])
            + ['fecha_notificacion' => $d['fecha_notificacion'] ?? now()->toDateString()]);
        BitacoraService::registrar('NOTIFICACION_ALTA', $candidato->requisicion, "Notificación de alta de {$candidato->nombre_completo}");
        return $candidato->fresh();
    }

    /**
     * Crea el colaborador en BORRADOR con lo que ya se sabe de la requisición; FH completa y activa en el alta por pasos.
     * Si llegan los datos de la notificación de alta, se guardan en el mismo paso.
     */
    public function darDeAlta(RequisicionCandidato $candidato, array $notificacion = []): Colaborador
    {
        $r = $candidato->requisicion;
        if ($candidato->estatus !== RequisicionCandidato::SELECCIONADO) {
            throw new ReglaNegocioException('Solo se da de alta a candidatos seleccionados.');
        }
        if (!empty($notificacion['fecha_inicio_labores'])) {
            $candidato = $this->guardarNotificacionAlta($candidato, $notificacion);
        }
        if ($candidato->id_colaborador) {
            throw new ReglaNegocioException('El candidato ya tiene alta.');
        }
        if (!$candidato->fecha_inicio_labores || $candidato->sueldo_base === null) {
            throw new ReglaNegocioException('Captura primero la notificación de alta (fecha de inicio y sueldo base).');
        }
        if ($candidato->curp && Colaborador::where('curp', $candidato->curp)->exists()) {
            throw new ReglaNegocioException('Ya existe un colaborador con esa CURP; si es un reingreso, reactívalo desde su expediente.');
        }

        $c = $this->colaboradores->crear(array_filter([
            'nombre' => $candidato->nombre,
            'apellido_paterno' => $candidato->apellido_paterno,
            'apellido_materno' => $candidato->apellido_materno,
            'correo_personal' => $candidato->correo,
            'celular' => $candidato->telefono,
            'curp' => $candidato->curp,
            'id_area' => $r->id_area,
            'id_puesto' => $r->id_puesto,
            'id_ubicacion' => $r->id_ubicacion,
            'id_jefe_inmediato' => $r->id_jefe,
            'id_proyecto_principal' => $r->id_proyecto,
            'id_escolaridad' => $r->id_escolaridad,
            'fecha_ingreso' => $candidato->fecha_inicio_labores->toDateString(),
            'sueldo_contrato' => $candidato->sueldo_base,
        ], fn ($v) => $v !== null && $v !== ''), false);

        $candidato->update(['id_colaborador' => $c->id]);
        BitacoraService::registrar('ALTA_DESDE_REQUISICION', $c, "Alta desde la requisición {$r->folio}", null, null, $c->id);
        return $c;
    }

    /** Llamado al activar a un colaborador: si salió de una requisición, cuenta como plaza cubierta. */
    public function colaboradorActivado(Colaborador $c): void
    {
        $candidato = RequisicionCandidato::where('id_colaborador', $c->id)->where('estatus', RequisicionCandidato::SELECCIONADO)->first();
        if (!$candidato) {
            return;
        }
        $candidato->update(['estatus' => RequisicionCandidato::CONTRATADO]);
        $r = $candidato->requisicion;
        if ($r->estatus === Requisicion::AUTORIZADA && $r->contratados() >= $r->plazas) {
            $r->update(['estatus' => Requisicion::CUBIERTA, 'cubierta_at' => now()]);
            BitacoraService::registrar('REQUISICION_CUBIERTA', $r, "{$r->folio} cubierta");
            $this->notificaciones->resultadoTramite($r->solicitante, 'Requisición', 'Cubierta', $this->describir($r));
        }
    }

    public function describir(Requisicion $r): string
    {
        $r->loadMissing('puesto:id,nombre', 'area:id,nombre');
        return sprintf('%s · %d plaza%s de %s en %s, sueldo hasta $%s.', $r->folio, $r->plazas, $r->plazas === 1 ? '' : 's',
            $r->puesto?->nombre, $r->area?->nombre, number_format((float) $r->sueldo_vigente, 2));
    }

    public function borrarCv(RequisicionCandidato $candidato): void
    {
        if ($candidato->cv_path) {
            Storage::disk(config('fh.disco_documentos'))->delete($candidato->cv_path);
        }
    }

    private function marcarAutorizada(Requisicion $r): void
    {
        $r->update(['estatus' => Requisicion::AUTORIZADA, 'autorizada_at' => now()]);
        BitacoraService::registrar('AUTORIZAR_REQUISICION', $r, "{$r->folio} autorizada; pasa a Factor Humano para reclutamiento");
        $this->notificaciones->resultadoTramite($r->solicitante, 'Requisición', 'Autorizada', $this->describir($r));
        foreach ($this->atendedores() as $fh) {
            $this->notificaciones->avisar($fh, "Arjion · Requisición autorizada {$r->folio}",
                '<p>Se autorizó la requisición ' . e($this->describir($r)) . '</p><p>Ya puedes registrar candidatos en el módulo de Factor Humano.</p>');
        }
    }

    private function exigirEnReclutamiento(Requisicion $r): void
    {
        if ($r->estatus !== Requisicion::AUTORIZADA) {
            throw new ReglaNegocioException('La requisición no está en reclutamiento (debe estar autorizada).');
        }
    }

    /** Quienes atienden requisiciones (Factor Humano). */
    private function atendedores()
    {
        return Colaborador::activos()->whereNotNull('correo')
            ->whereHas('roles.permisos', fn ($q) => $q->where('fh_permisos.clave', 'requisiciones.atender'))
            ->limit(20)->get();
    }

    private function siguienteFolio(): string
    {
        $anio = now()->year;
        $ultimo = DB::table('fh_requisiciones')->where('folio', 'like', "REQ-{$anio}-%")->lockForUpdate()->max('folio');
        $consecutivo = $ultimo ? ((int) substr($ultimo, -4)) + 1 : 1;
        return sprintf('REQ-%d-%04d', $anio, $consecutivo);
    }
}
