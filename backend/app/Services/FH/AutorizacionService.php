<?php

namespace App\Services\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Area;
use App\Models\FH\Autorizacion;
use App\Models\FH\Colaborador;
use App\Models\FH\Delegacion;
use App\Models\FH\EmpresaDireccion;
use App\Models\FH\FlujoAutorizacion;
use App\Models\FH\Proyecto;
use App\Models\FH\Rol;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Motor genérico de autorizaciones. El flujo de cada tipo de trámite se configura en
 * fh_flujos_autorizacion con autorizadores relativos (jefe inmediato, director de la dirección
 * origen/destino, Director General de la empresa, un rol o una persona), nunca con ids fijos en código.
 *
 * Un paso queda asignado a una persona (id_autorizador) o a un rol (id_rol + id_empresa opcional):
 * en el segundo caso cualquiera que tenga el rol (en esa empresa) puede responderlo.
 *
 * Trámites: TRANSFERENCIA, REQUISICION, INCIDENCIA.
 */
class AutorizacionService
{
    public const RESULTADO_PENDIENTE = 'PENDIENTE';
    public const RESULTADO_AUTORIZADO = 'AUTORIZADA';
    public const RESULTADO_RECHAZADO = 'RECHAZADA';

    public const ROL_DIRECTOR_GENERAL = 'DIRECTOR_GENERAL';

    public function __construct(private NotificacionService $notificaciones)
    {
    }

    /**
     * Crea los pasos de autorización del trámite.
     *
     * $contexto: colaborador (Colaborador afectado), solicitante (Colaborador),
     *            area_origen (?Area), area_destino (?Area), proyecto_destino (?Proyecto),
     *            id_empresa (?int, empresa del trámite; por defecto la del colaborador), descripcion (string para el correo)
     *
     * Si el solicitante puede responder un paso (es el autorizador o tiene el rol), ese paso queda autorizado en automático.
     * Devuelve AUTORIZADA si no quedó ningún paso por responder.
     */
    public function iniciar(string $tipoTramite, int $idTramite, array $contexto): string
    {
        $pasos = FlujoAutorizacion::where('tipo_tramite', $tipoTramite)
            ->where('estatus', 1)->orderBy('orden')->get();

        /** @var Colaborador $solicitante */
        $solicitante = $contexto['solicitante'];
        $anterior = null;
        $hayPendiente = false;

        foreach ($pasos as $paso) {
            $destino = $this->resolverAutorizador($paso, $contexto);
            $llave = implode('|', $destino);
            if ($llave === $anterior) {
                continue; // mismo autorizador en dos pasos seguidos: se pide una sola vez
            }
            $anterior = $llave;

            $autorizacion = new Autorizacion([
                'tipo_tramite' => $tipoTramite,
                'id_tramite' => $idTramite,
                'orden' => $paso->orden,
            ] + $destino);

            $automatico = $this->califica($autorizacion, $solicitante);
            $autorizacion->fill([
                'estatus' => $automatico ? Autorizacion::AUTORIZADA
                    : ($hayPendiente ? Autorizacion::EN_ESPERA : Autorizacion::PENDIENTE),
                'id_respondio' => $automatico ? $solicitante->id : null,
                'comentario' => $automatico ? 'Autorizado al solicitar (el solicitante es el autorizador).' : null,
                'respondida_at' => $automatico ? now() : null,
            ])->save();

            if ($autorizacion->estatus === Autorizacion::PENDIENTE) {
                $hayPendiente = true;
                $this->notificaciones->autorizacionPendiente($autorizacion, $contexto['descripcion'] ?? '', $this->quienesPuedenResponder($autorizacion));
            }
        }

        return $hayPendiente ? self::RESULTADO_PENDIENTE : self::RESULTADO_AUTORIZADO;
    }

    /** Registra la respuesta del autorizador (o su suplente) y avanza el flujo. */
    public function responder(Autorizacion $a, Colaborador $usuario, bool $autoriza, ?string $comentario, string $descripcion = ''): string
    {
        if ($a->estatus !== Autorizacion::PENDIENTE) {
            throw new ReglaNegocioException('Esta autorización ya no está pendiente.');
        }
        if (!$this->puedeResponder($a, $usuario)) {
            throw new ReglaNegocioException('No eres el autorizador de este paso ni su suplente vigente.');
        }
        if (!$autoriza && !trim((string) $comentario)) {
            throw new ReglaNegocioException('Para rechazar es obligatorio indicar el motivo.');
        }

        $a->update([
            'estatus' => $autoriza ? Autorizacion::AUTORIZADA : Autorizacion::RECHAZADA,
            'id_respondio' => $usuario->id,
            'comentario' => $comentario,
            'respondida_at' => now(),
        ]);

        $resto = Autorizacion::where('tipo_tramite', $a->tipo_tramite)
            ->where('id_tramite', $a->id_tramite)
            ->where('estatus', Autorizacion::EN_ESPERA)
            ->orderBy('orden');

        if (!$autoriza) {
            $resto->update(['estatus' => Autorizacion::CANCELADA]);
            return self::RESULTADO_RECHAZADO;
        }

        $siguiente = $resto->first();
        if ($siguiente) {
            $siguiente->update(['estatus' => Autorizacion::PENDIENTE]);
            $this->notificaciones->autorizacionPendiente($siguiente, $descripcion, $this->quienesPuedenResponder($siguiente));
            return self::RESULTADO_PENDIENTE;
        }
        return self::RESULTADO_AUTORIZADO;
    }

    public function cancelar(string $tipoTramite, int $idTramite): void
    {
        Autorizacion::where('tipo_tramite', $tipoTramite)->where('id_tramite', $idTramite)
            ->whereIn('estatus', [Autorizacion::PENDIENTE, Autorizacion::EN_ESPERA])
            ->update(['estatus' => Autorizacion::CANCELADA]);
    }

    /** El usuario puede responder si el paso es suyo (por persona o por rol) o si se lo delegó alguien a quien le corresponde. */
    public function puedeResponder(Autorizacion $a, Colaborador $usuario): bool
    {
        if ($this->califica($a, $usuario)) {
            return true;
        }
        foreach ($this->delegantesDe($usuario) as $idDelegante) {
            $delegante = Colaborador::find($idDelegante);
            if ($delegante && $this->califica($a, $delegante)) {
                return true;
            }
        }
        return false;
    }

    /** Autorizaciones pendientes del usuario, incluidas las de su rol y las que le delegaron. */
    public function pendientesDe(Colaborador $usuario, ?string $tipoTramite = null): Collection
    {
        $personas = Colaborador::whereIn('id', [$usuario->id, ...$this->delegantesDe($usuario)])->get();
        $rolesDe = DB::table('fh_colaborador_rol')->whereIn('id_colaborador', $personas->pluck('id'))
            ->get(['id_colaborador', 'id_rol'])->groupBy('id_colaborador');

        return Autorizacion::with(['autorizador:id,nombre,apellido_paterno,apellido_materno', 'rol:id,clave,nombre', 'empresa:id,clave,nombre'])
            ->where('estatus', Autorizacion::PENDIENTE)
            ->where(function (Builder $q) use ($personas, $rolesDe) {
                foreach ($personas as $p) {
                    $q->orWhere('id_autorizador', $p->id);
                    $roles = $p->estatus === Colaborador::ACTIVO ? ($rolesDe[$p->id] ?? collect())->pluck('id_rol')->all() : [];
                    if ($roles) {
                        $q->orWhere(fn ($w) => $w->whereNull('id_autorizador')->whereIn('id_rol', $roles)
                            ->where(fn ($e) => $e->whereNull('id_empresa')->orWhere('id_empresa', $p->id_empresa)));
                    }
                }
            })
            ->when($tipoTramite, fn ($q) => $q->where('tipo_tramite', $tipoTramite))
            ->orderBy('created_at')
            ->get();
    }

    /** ¿Esta persona, por sí misma, es quien debe responder el paso? */
    private function califica(Autorizacion $a, Colaborador $persona): bool
    {
        if ($a->id_autorizador) {
            return (int) $a->id_autorizador === $persona->id;
        }
        if (!$a->id_rol || $persona->estatus !== Colaborador::ACTIVO) {
            return false;
        }
        if ($a->id_empresa && (int) $a->id_empresa !== (int) $persona->id_empresa) {
            return false;
        }
        return $persona->roles()->where('fh_roles.id', $a->id_rol)->exists();
    }

    /** Personas que hoy pueden responder el paso (para avisarles por correo). */
    private function quienesPuedenResponder(Autorizacion $a): Collection
    {
        if ($a->id_autorizador) {
            return Colaborador::whereKey($a->id_autorizador)->get();
        }
        return $this->conRol($a->id_rol, $a->id_empresa)->limit(20)->get();
    }

    private function conRol(int $idRol, ?int $idEmpresa): Builder
    {
        return Colaborador::activos()
            ->whereHas('roles', fn ($q) => $q->where('fh_roles.id', $idRol))
            ->when($idEmpresa, fn ($q) => $q->where('id_empresa', $idEmpresa));
    }

    /** Ids de quienes delegaron hoy sus autorizaciones en $usuario. */
    private function delegantesDe(Colaborador $usuario): array
    {
        $hoy = Carbon::today()->toDateString();
        return Delegacion::where('id_suplente', $usuario->id)->where('estatus', 1)
            ->where('fecha_inicio', '<=', $hoy)->where('fecha_fin', '>=', $hoy)
            ->pluck('id_autorizador')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * Director que recibe al colaborador: el de la dirección del área destino; si solo cambia de
     * proyecto, el de la dirección responsable del proyecto; si no hay ninguno, el de origen.
     */
    private function directorDestino(?Area $destino, ?Area $origen, ?Proyecto $proyecto): ?int
    {
        if ($destino) {
            return $destino->empresaDireccion?->id_director;
        }
        if ($proyecto && $proyecto->id_empresa && $proyecto->id_direccion) {
            $id = EmpresaDireccion::where('id_empresa', $proyecto->id_empresa)
                ->where('id_direccion', $proyecto->id_direccion)->value('id_director');
            if ($id) {
                return (int) $id;
            }
        }
        return $origen?->empresaDireccion?->id_director;
    }

    /** @return array{id_autorizador: ?int, id_rol: ?int, id_empresa: ?int} */
    private function resolverAutorizador(FlujoAutorizacion $paso, array $ctx): array
    {
        /** @var Colaborador $colaborador */
        $colaborador = $ctx['colaborador'];
        /** @var ?Area $origen */
        $origen = $ctx['area_origen'] ?? null;
        /** @var ?Area $destino */
        $destino = $ctx['area_destino'] ?? null;
        $idEmpresa = $ctx['id_empresa'] ?? $colaborador->id_empresa;

        if ($paso->tipo_autorizador === FlujoAutorizacion::ROL) {
            if (!$paso->id_rol || !$this->conRol($paso->id_rol, null)->exists()) {
                throw new ReglaNegocioException("No hay colaboradores activos con el rol autorizador (paso {$paso->orden} del flujo {$paso->tipo_tramite}).");
            }
            return ['id_autorizador' => null, 'id_rol' => (int) $paso->id_rol, 'id_empresa' => null];
        }

        if ($paso->tipo_autorizador === FlujoAutorizacion::DIRECTOR_GENERAL) {
            $idRol = Rol::where('clave', self::ROL_DIRECTOR_GENERAL)->value('id');
            if (!$idRol || !$idEmpresa || !$this->conRol($idRol, $idEmpresa)->exists()) {
                throw new ReglaNegocioException("La empresa no tiene un Director General activo con el rol asignado (paso {$paso->orden} del flujo {$paso->tipo_tramite}).");
            }
            return ['id_autorizador' => null, 'id_rol' => (int) $idRol, 'id_empresa' => (int) $idEmpresa];
        }

        $id = match ($paso->tipo_autorizador) {
            FlujoAutorizacion::JEFE_INMEDIATO => $colaborador->id_jefe_inmediato,
            FlujoAutorizacion::DIRECTOR_ORIGEN => $origen?->empresaDireccion?->id_director,
            FlujoAutorizacion::DIRECTOR_DESTINO => $this->directorDestino($destino, $origen, $ctx['proyecto_destino'] ?? null),
            FlujoAutorizacion::COLABORADOR => $paso->id_colaborador,
            default => null,
        };

        if (!$id) {
            $quien = match ($paso->tipo_autorizador) {
                FlujoAutorizacion::JEFE_INMEDIATO => 'El colaborador no tiene jefe inmediato',
                FlujoAutorizacion::DIRECTOR_ORIGEN => 'La dirección de origen no tiene director asignado',
                FlujoAutorizacion::DIRECTOR_DESTINO => 'La dirección destino no tiene director asignado',
                default => 'El paso de autorización no tiene autorizador configurado',
            };
            throw new ReglaNegocioException("{$quien} (paso {$paso->orden} del flujo {$paso->tipo_tramite}).");
        }
        return ['id_autorizador' => (int) $id, 'id_rol' => null, 'id_empresa' => null];
    }
}
