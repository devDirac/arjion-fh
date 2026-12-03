<?php

namespace App\Http\Controllers\API\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Colaborador;
use App\Models\FH\Delegacion;
use App\Models\FH\FlujoAutorizacion;
use App\Models\FH\Permiso;
use App\Models\FH\Rol;
use App\Services\FH\BitacoraService;
use App\Services\FH\PermisoService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Panel de configuración: roles, permisos, flujos de autorización y delegaciones. */
class SeguridadController extends FhController
{
    public function getPermisos()
    {
        return $this->ejecutar(fn () => Permiso::orderBy('modulo')->orderBy('clave')->get(), 'Error al obtener permisos.', false);
    }

    public function getRoles()
    {
        return $this->ejecutar(fn () => Rol::with('permisos:id,clave,nombre,modulo')->withCount('colaboradores')
            ->orderBy('nombre')->get(), 'Error al obtener roles.', false);
    }

    public function createRol(Request $request)
    {
        return $this->guardarRol($request, null);
    }

    public function editarRol(Request $request)
    {
        $id = (int) $request->input('id');
        return $this->guardarRol($request, $id ?: -1);
    }

    /** permisos: [{id_permiso, alcance}] reemplaza la matriz completa del rol. */
    private function guardarRol(Request $request, ?int $id)
    {
        return $this->ejecutar(function () use ($request, $id) {
            $d = $this->validar($request, [
                'clave' => ['required', 'string', 'max:40', Rule::unique('fh_roles', 'clave')->ignore($id)],
                'nombre' => 'required|string|max:100',
                'descripcion' => 'nullable|string|max:255',
                'permisos' => 'array',
                'permisos.*.id_permiso' => 'required|integer|exists:fh_permisos,id|distinct',
                'permisos.*.alcance' => ['required', Rule::in(Rol::ALCANCES)],
            ]);
            $rol = $id ? Rol::findOrFail($id) : new Rol(['estatus' => 1]);
            $rol->fill(collect($d)->only(['clave', 'nombre', 'descripcion'])->all())->save();
            if (array_key_exists('permisos', $d)) {
                $rol->permisos()->sync(collect($d['permisos'])->mapWithKeys(
                    fn ($p) => [$p['id_permiso'] => ['alcance' => $p['alcance']]]
                )->all());
            }
            BitacoraService::registrar($id ? 'EDITAR_ROL' : 'CREAR_ROL', $rol, null, null, ['permisos' => $d['permisos'] ?? null]);
            return $rol->load('permisos');
        }, 'Error al guardar el rol.');
    }

    public function asignarRolesColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_colaborador' => 'required|integer|exists:fh_colaboradores,id',
                'roles' => 'present|array',
                'roles.*' => 'integer|exists:fh_roles,id',
            ]);
            $c = Colaborador::findOrFail($d['id_colaborador']);
            $antes = $c->roles()->pluck('fh_roles.id')->all();
            $c->roles()->sync($d['roles']);
            BitacoraService::registrar('ASIGNAR_ROLES', $c, null, ['roles' => $antes], ['roles' => $d['roles']], $c->id);
            return $c->roles()->get(['fh_roles.id', 'clave', 'nombre']);
        }, 'Error al asignar roles.');
    }

    public function getFlujosAutorizacion()
    {
        return $this->ejecutar(fn () => FlujoAutorizacion::with('colaborador:id,nombre,apellido_paterno,apellido_materno')
            ->leftJoin('fh_roles', 'fh_roles.id', '=', 'fh_flujos_autorizacion.id_rol')
            ->orderBy('tipo_tramite')->orderBy('orden')
            ->get(['fh_flujos_autorizacion.*', 'fh_roles.nombre as rol'])
            ->groupBy('tipo_tramite'), 'Error al obtener los flujos.', false);
    }

    /** Reemplaza los pasos de un tipo de trámite. pasos: [{tipo_autorizador, id_rol?, id_colaborador?}] en orden. */
    public function guardarFlujoAutorizacion(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'tipo_tramite' => ['required', Rule::in(FlujoAutorizacion::TRAMITES)],
                'pasos' => 'present|array|max:6',
                'pasos.*.tipo_autorizador' => ['required', Rule::in(FlujoAutorizacion::TIPOS)],
                'pasos.*.id_rol' => 'nullable|integer|exists:fh_roles,id|required_if:pasos.*.tipo_autorizador,ROL',
                'pasos.*.id_colaborador' => 'nullable|integer|exists:fh_colaboradores,id|required_if:pasos.*.tipo_autorizador,COLABORADOR',
            ]);
            FlujoAutorizacion::where('tipo_tramite', $d['tipo_tramite'])->delete();
            foreach (array_values($d['pasos']) as $i => $p) {
                FlujoAutorizacion::create([
                    'tipo_tramite' => $d['tipo_tramite'],
                    'orden' => $i + 1,
                    'tipo_autorizador' => $p['tipo_autorizador'],
                    'id_rol' => $p['id_rol'] ?? null,
                    'id_colaborador' => $p['id_colaborador'] ?? null,
                ]);
            }
            BitacoraService::registrar('GUARDAR_FLUJO', new FlujoAutorizacion(), $d['tipo_tramite'], null, $d);
            return FlujoAutorizacion::where('tipo_tramite', $d['tipo_tramite'])->orderBy('orden')->get();
        }, 'Error al guardar el flujo.');
    }

    public function getDelegaciones(PermisoService $permisos)
    {
        return $this->ejecutar(function () use ($permisos) {
            $u = $this->usuario();
            return Delegacion::with(['suplente:id,nombre,apellido_paterno', 'autorizador:id,nombre,apellido_paterno'])
                ->when(!$permisos->puede($u, 'seguridad.administrar'),
                    fn ($q) => $q->where(fn ($w) => $w->where('id_autorizador', $u->id)->orWhere('id_suplente', $u->id)))
                ->where('estatus', 1)->orderByDesc('fecha_inicio')->get();
        }, 'Error al obtener las delegaciones.', false);
    }

    /** Cualquiera delega sus propias autorizaciones; Factor Humano puede registrarla a nombre de otro. */
    public function createDelegacion(Request $request, PermisoService $permisos)
    {
        return $this->ejecutar(function () use ($request, $permisos) {
            $d = $this->validar($request, [
                'id_autorizador' => 'nullable|integer|exists:fh_colaboradores,id',
                'id_suplente' => 'required|integer|exists:fh_colaboradores,id',
                'fecha_inicio' => 'required|date',
                'fecha_fin' => 'required|date|after_or_equal:fecha_inicio',
            ]);
            $u = $this->usuario();
            $idAutorizador = $d['id_autorizador'] ?? $u->id;
            if ($idAutorizador !== $u->id && !$permisos->puede($u, 'seguridad.administrar')) {
                throw new ReglaNegocioException('Solo puedes delegar tus propias autorizaciones.');
            }
            if ($idAutorizador === (int) $d['id_suplente']) {
                throw new ReglaNegocioException('El suplente debe ser otra persona.');
            }
            if (Colaborador::whereKey($d['id_suplente'])->value('estatus') !== Colaborador::ACTIVO) {
                throw new ReglaNegocioException('El suplente debe ser un colaborador activo.');
            }
            $delegacion = Delegacion::create($d + ['id_autorizador' => $idAutorizador]);
            BitacoraService::registrar('DELEGAR', $delegacion, null, null, $delegacion->toArray(), $idAutorizador);
            return $delegacion->load('suplente:id,nombre,apellido_paterno');
        }, 'Error al registrar la delegación.');
    }

    public function cancelarDelegacion(Request $request, PermisoService $permisos)
    {
        return $this->ejecutar(function () use ($request, $permisos) {
            $id = $this->validar($request, ['id' => 'required|integer'])['id'];
            $delegacion = Delegacion::findOrFail($id);
            if ($delegacion->id_autorizador !== $this->usuario()->id && !$permisos->puede($this->usuario(), 'seguridad.administrar')) {
                throw new ReglaNegocioException('Solo quien delegó puede cancelar la delegación.');
            }
            $delegacion->update(['estatus' => 0]);
            BitacoraService::registrar('CANCELAR_DELEGACION', $delegacion, null, null, null, $delegacion->id_autorizador);
            return $delegacion;
        }, 'Error al cancelar la delegación.');
    }
}
