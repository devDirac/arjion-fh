<?php

namespace App\Services\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Autorizacion;
use App\Models\FH\Colaborador;
use App\Models\FH\Incidencia;
use App\Models\FH\TipoIncidencia;
use Carbon\CarbonPeriod;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Home Office, vacaciones e incapacidades.
 *
 * Quién registra (definido por Sistemas, 25/11 y 01/12/2026):
 * - incidencias.registrar: el director registra cualquier incidencia de su dirección (y FH, de todos).
 * - incidencias.equipo: quien tiene colaboradores a su cargo (p. ej. el gerente) registra vacaciones y Home Office
 *   propios y de su equipo. Las incapacidades solo las registra el director del área.
 * Toda incidencia pasa por el flujo INCIDENCIA (por defecto: el director del área del colaborador).
 */
class IncidenciaService
{
    public function __construct(
        private AutorizacionService $autorizaciones,
        private PermisoService $permisos,
        private NotificacionService $notificaciones,
    ) {
    }

    /** Tipos que registra el jefe para sí y su equipo; el resto (incapacidad) solo el director del área. */
    public const TIPOS_EQUIPO = ['VACACIONES', 'HOME_OFFICE'];

    /** ¿Puede el usuario registrar este tipo de incidencia a este colaborador? */
    public function puedeRegistrar(Colaborador $usuario, Colaborador $c, TipoIncidencia $tipo): bool
    {
        if ($this->permisos->puedeSobre($usuario, 'incidencias.registrar', $c)) {
            return true;
        }
        return in_array($tipo->clave, self::TIPOS_EQUIPO, true)
            && $this->permisos->tieneEquipo($usuario)
            && $this->permisos->puedeSobre($usuario, 'incidencias.equipo', $c);
    }

    public function registrar(Colaborador $c, TipoIncidencia $tipo, array $d, ?UploadedFile $archivo, Colaborador $usuario): Incidencia
    {
        if (!$this->puedeRegistrar($usuario, $c, $tipo)) {
            throw new AuthorizationException(in_array($tipo->clave, self::TIPOS_EQUIPO, true)
                ? "{$tipo->nombre}: lo registra el jefe (para sí y su equipo) o el director del área."
                : "{$tipo->nombre}: lo registra el director del área.");
        }
        if ($c->estatus !== Colaborador::ACTIVO) {
            throw new ReglaNegocioException('Solo se registran incidencias a colaboradores activos.');
        }
        if ($tipo->requiere_folio && empty($d['folio'])) {
            throw new ReglaNegocioException("El tipo {$tipo->nombre} requiere folio.");
        }

        $traslape = Incidencia::with('tipo:id,nombre')->where('id_colaborador', $c->id)
            ->whereIn('estatus', Incidencia::VIGENTES)
            ->where('fecha_inicio', '<=', $d['fecha_fin'])->where('fecha_fin', '>=', $d['fecha_inicio'])->first();
        if ($traslape) {
            throw new ReglaNegocioException(sprintf(
                'Se traslapa con %s del %s al %s.',
                $traslape->tipo->nombre, $traslape->fecha_inicio->format('d/m/Y'), $traslape->fecha_fin->format('d/m/Y')
            ));
        }

        $path = $archivo?->store(config('fh.carpeta_documentos') . "/{$c->id}/incidencias", config('fh.disco_documentos'));

        $incidencia = Incidencia::create([
            'id_colaborador' => $c->id,
            'id_tipo_incidencia' => $tipo->id,
            'fecha_inicio' => $d['fecha_inicio'],
            'fecha_fin' => $d['fecha_fin'],
            'dias' => $this->diasLaborables($c, $d['fecha_inicio'], $d['fecha_fin']),
            'folio' => $d['folio'] ?? null,
            'comentario' => $d['comentario'] ?? null,
            'archivo_path' => $path,
            'registrado_por' => $usuario->id,
            'estatus' => Incidencia::POR_AUTORIZAR,
        ]);

        $resultado = $this->autorizaciones->iniciar(Incidencia::TRAMITE, $incidencia->id, [
            'colaborador' => $c,
            'solicitante' => $usuario,
            'area_origen' => $c->area,
            'id_empresa' => $c->id_empresa,
            'descripcion' => $this->describir($incidencia->load('tipo', 'colaborador')),
        ]);
        if ($resultado === AutorizacionService::RESULTADO_AUTORIZADO) {
            $incidencia->update(['estatus' => Incidencia::AUTORIZADA]);
        }

        BitacoraService::registrar('REGISTRAR_INCIDENCIA', $incidencia, "{$tipo->nombre}: registrada"
            . ($incidencia->estatus === Incidencia::AUTORIZADA ? ' y autorizada' : ', por autorizar'), null, $incidencia->toArray(), $c->id);
        return $incidencia->fresh(['tipo', 'autorizaciones']);
    }

    public function responder(Incidencia $incidencia, int $idAutorizacion, Colaborador $usuario, bool $autoriza, ?string $comentario): Incidencia
    {
        if ($incidencia->estatus !== Incidencia::POR_AUTORIZAR) {
            throw new ReglaNegocioException('La incidencia ya no está por autorizar.');
        }
        $a = Autorizacion::where('tipo_tramite', Incidencia::TRAMITE)->where('id_tramite', $incidencia->id)->findOrFail($idAutorizacion);
        $descripcion = $this->describir($incidencia->load('tipo', 'colaborador'));
        $resultado = $this->autorizaciones->responder($a, $usuario, $autoriza, $comentario, $descripcion);

        if ($resultado !== AutorizacionService::RESULTADO_PENDIENTE) {
            $estatus = $resultado === AutorizacionService::RESULTADO_AUTORIZADO ? Incidencia::AUTORIZADA : Incidencia::RECHAZADA;
            $incidencia->update(['estatus' => $estatus]);
            BitacoraService::registrar($autoriza ? 'AUTORIZAR_INCIDENCIA' : 'RECHAZAR_INCIDENCIA', $incidencia,
                $incidencia->tipo->nombre . ': ' . mb_strtolower($estatus) . ($comentario ? " ({$comentario})" : ''), null, null, $incidencia->id_colaborador);
            $avisar = Colaborador::whereIn('id', array_unique([$incidencia->registrado_por, $incidencia->id_colaborador]))->get();
            foreach ($avisar as $persona) {
                $this->notificaciones->resultadoTramite($persona, 'Incidencia', $estatus, $descripcion . ($comentario ? " Comentario: {$comentario}" : ''));
            }
        }
        return $incidencia->fresh(['tipo', 'autorizaciones']);
    }

    /** Cancela quien la registró o quien puede registrar incidencias a ese colaborador. */
    public function cancelar(Incidencia $incidencia, string $motivo, Colaborador $usuario): Incidencia
    {
        if (!in_array($incidencia->estatus, Incidencia::VIGENTES, true)) {
            throw new ReglaNegocioException('Solo se cancelan incidencias por autorizar o autorizadas.');
        }
        $c = $incidencia->colaborador;
        $puede = $incidencia->registrado_por === $usuario->id
            || $this->permisos->puedeSobre($usuario, 'incidencias.registrar', $c);
        if (!$puede) {
            throw new AuthorizationException('Solo quien la registró o el director del área puede cancelarla.');
        }
        $this->autorizaciones->cancelar(Incidencia::TRAMITE, $incidencia->id);
        $incidencia->update([
            'estatus' => Incidencia::CANCELADA,
            'cancelado_por' => $usuario->id,
            'cancelado_at' => now(),
            'motivo_cancelacion' => $motivo,
        ]);
        BitacoraService::registrar('CANCELAR_INCIDENCIA', $incidencia, $motivo, null, null, $incidencia->id_colaborador);
        return $incidencia->fresh(['tipo', 'autorizaciones']);
    }

    public function describir(Incidencia $i): string
    {
        return sprintf('%s de %s, del %s al %s (%d día%s hábil%s).',
            $i->tipo->nombre, $i->colaborador->nombre_completo, $i->fecha_inicio->format('d/m/Y'), $i->fecha_fin->format('d/m/Y'),
            $i->dias, $i->dias === 1 ? '' : 's', $i->dias === 1 ? '' : 'es');
    }

    /** Días del periodo que son laborables según el horario del colaborador (lunes a viernes si no tiene). */
    private function diasLaborables(Colaborador $c, string $inicio, string $fin): int
    {
        $laborables = $c->horario?->dias()->where('laborable', true)->pluck('dia_semana')->all() ?: [1, 2, 3, 4, 5];
        $laborables = array_map('intval', $laborables);
        $dias = 0;
        foreach (CarbonPeriod::create(Carbon::parse($inicio), Carbon::parse($fin)) as $dia) {
            if (in_array($dia->dayOfWeekIso, $laborables, true)) {
                $dias++;
            }
        }
        return $dias;
    }
}
