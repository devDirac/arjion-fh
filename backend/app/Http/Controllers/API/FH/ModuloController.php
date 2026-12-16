<?php

namespace App\Http\Controllers\API\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Colaborador;
use App\Models\FH\Modulo;
use App\Services\FH\BitacoraService;
use App\Services\FH\ModuloService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Suite de Arjion: tarjetas del portal (cualquier usuario con sesión) y administración de los módulos
 * y de quién los ve (permiso modulos.asignar, pantalla "Accesos a módulos" de Factor Humano).
 */
class ModuloController extends FhController
{
    public function __construct(private ModuloService $modulos)
    {
    }

    /** Portal: módulos a los que el usuario puede entrar y los que vienen próximamente. */
    public function getMisModulos()
    {
        return $this->ejecutar(fn () => $this->modulos->tarjetas($this->usuario()), 'Error al obtener los módulos.', false);
    }

    /* ---------------- Administración ---------------- */

    public function getModulos()
    {
        return $this->ejecutar(fn () => Modulo::withCount('colaboradores as asignados')
            ->orderBy('orden')->orderBy('id')->get(), 'Error al obtener los módulos.', false);
    }

    public function editarModulo(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id' => 'required|integer|exists:fh_modulos,id',
                'nombre' => 'required|string|max:80',
                'descripcion' => 'nullable|string|max:255',
                'icono' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
                'color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'tipo' => ['required', Rule::in(Modulo::TIPOS)],
                'ruta' => ['nullable', 'required_if:tipo,INTERNO', 'string', 'max:255', 'regex:/^\/[A-Za-z0-9\/_-]*$/'],
                // Dirección completa (https://…) o ruta de este mismo sitio (/sandbox/app/sandbox)
                'url' => ['nullable', 'string', 'max:500', 'regex:#^(/(?!/)[^\s]*|https?://[^\s/]+[^\s]*)$#i'],
                'estado' => ['required', Rule::in(Modulo::ESTADOS)],
                'acceso_general' => 'required|boolean',
                'orden' => 'nullable|integer|min:0|max:999',
            ]);
            $m = Modulo::findOrFail($d['id']);

            if ($m->clave === Modulo::FH
                && ($d['tipo'] !== Modulo::INTERNO || $d['estado'] !== Modulo::ACTIVO || ($d['ruta'] ?? '') !== '/fh')) {
                throw new ReglaNegocioException('Factor Humano siempre está activo en /fh: aquí se administran los accesos a la suite.');
            }
            if ($d['tipo'] !== Modulo::INTERNO && $d['estado'] === Modulo::ACTIVO && empty($d['url'])) {
                throw new ReglaNegocioException('Para activar un módulo externo captura su dirección (URL).');
            }

            $m->fill([
                ...collect($d)->only(['nombre', 'descripcion', 'icono', 'color', 'tipo', 'estado', 'acceso_general'])->all(),
                'ruta' => $d['tipo'] === Modulo::INTERNO ? $d['ruta'] : null,
                'url' => $d['tipo'] === Modulo::INTERNO ? null : ($d['url'] ?? null),
                'orden' => $d['orden'] ?? $m->orden,
            ])->save();
            BitacoraService::cambios($m, "Módulo de la suite: {$m->nombre}");
            return $m->loadCount('colaboradores as asignados');
        }, 'Error al guardar el módulo.');
    }

    /** Personas con el módulo asignado en lo particular. */
    public function getColaboradoresModulo(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, ['id_modulo' => 'required|integer|exists:fh_modulos,id']);
            return DB::table('fh_colaborador_modulo as cm')
                ->join('fh_colaboradores as c', 'c.id', '=', 'cm.id_colaborador')
                ->leftJoin('fh_cat_puestos as p', 'p.id', '=', 'c.id_puesto')
                ->leftJoin('fh_cat_areas as a', 'a.id', '=', 'c.id_area')
                ->leftJoin('fh_colaboradores as asg', 'asg.id', '=', 'cm.id_asigno')
                ->where('cm.id_modulo', $d['id_modulo'])
                ->orderBy('c.apellido_paterno')->orderBy('c.nombre')
                ->get([
                    'c.id', 'c.nombre', 'c.apellido_paterno', 'c.apellido_materno', 'c.estatus', 'c.no_control',
                    'p.nombre as puesto', 'a.nombre as area', 'cm.created_at as asignado_el',
                    'asg.nombre as asigno_nombre', 'asg.apellido_paterno as asigno_apellido',
                ])
                ->map(fn ($f) => [
                    'id' => $f->id,
                    'nombre_completo' => trim("{$f->nombre} {$f->apellido_paterno} {$f->apellido_materno}"),
                    'no_control' => $f->no_control,
                    'estatus' => $f->estatus,
                    'puesto' => $f->puesto,
                    'area' => $f->area,
                    'asignado_el' => $f->asignado_el,
                    'asignado_por' => trim("{$f->asigno_nombre} {$f->asigno_apellido}") ?: null,
                ]);
        }, 'Error al obtener las personas del módulo.', false);
    }

    /** Agrega personas a un módulo (las que ya lo tenían se quedan igual). */
    public function asignarModulo(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_modulo' => 'required|integer|exists:fh_modulos,id',
                'colaboradores' => 'required|array|min:1|max:2000',
                'colaboradores.*' => 'integer|distinct|exists:fh_colaboradores,id',
            ]);
            $m = Modulo::findOrFail($d['id_modulo']);
            $nuevos = array_values(array_diff($d['colaboradores'], $m->colaboradores()->pluck('fh_colaboradores.id')->all()));
            $m->colaboradores()->attach(array_fill_keys($nuevos, ['id_asigno' => $this->usuario()->id]));
            foreach ($nuevos as $id) {
                BitacoraService::registrar('ASIGNAR_MODULO', $m, "Acceso a {$m->nombre}", null, ['modulo' => $m->clave], $id);
            }
            return ['agregados' => count($nuevos)];
        }, 'Error al asignar el módulo.');
    }

    public function quitarModulo(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_modulo' => 'required|integer|exists:fh_modulos,id',
                'colaboradores' => 'required|array|min:1',
                'colaboradores.*' => 'integer',
            ]);
            $m = Modulo::findOrFail($d['id_modulo']);
            $quitados = $m->colaboradores()->whereIn('fh_colaboradores.id', $d['colaboradores'])->pluck('fh_colaboradores.id')->all();
            $m->colaboradores()->detach($quitados);
            foreach ($quitados as $id) {
                BitacoraService::registrar('QUITAR_MODULO', $m, "Sin acceso a {$m->nombre}", ['modulo' => $m->clave], null, $id);
            }
            return ['quitados' => count($quitados)];
        }, 'Error al quitar el módulo.');
    }

    /** Módulos de una persona: los asignados, los de acceso general y a cuáles entra hoy. */
    public function getModulosColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, ['id_colaborador' => 'required|integer|exists:fh_colaboradores,id']);
            $c = Colaborador::findOrFail($d['id_colaborador']);
            $asignados = $c->modulos()->pluck('fh_modulos.id')->all();
            return Modulo::orderBy('orden')->orderBy('id')->get()->map(fn (Modulo $m) => [
                'id' => $m->id,
                'clave' => $m->clave,
                'nombre' => $m->nombre,
                'icono' => $m->icono,
                'color' => $m->color,
                'estado' => $m->estado,
                'acceso_general' => $m->acceso_general,
                'asignado' => in_array($m->id, $asignados, true),
                'tiene_acceso' => $this->modulos->tieneAcceso($c, $m),
            ]);
        }, 'Error al obtener los módulos del colaborador.', false);
    }

    /** Reemplaza los módulos asignados a una persona. */
    public function guardarModulosColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_colaborador' => 'required|integer|exists:fh_colaboradores,id',
                'modulos' => 'present|array',
                'modulos.*' => 'integer|distinct|exists:fh_modulos,id',
            ]);
            $c = Colaborador::findOrFail($d['id_colaborador']);
            $antes = $c->modulos()->pluck('fh_modulos.clave')->all();
            $actuales = $c->modulos()->pluck('fh_modulos.id')->all();
            $c->modulos()->attach(array_fill_keys(array_diff($d['modulos'], $actuales), ['id_asigno' => $this->usuario()->id]));
            $c->modulos()->detach(array_diff($actuales, $d['modulos']));
            $despues = $c->modulos()->pluck('fh_modulos.clave')->all();
            if ($antes !== $despues) {
                BitacoraService::registrar('ASIGNAR_MODULOS', $c, 'Accesos a módulos de la suite', ['modulos' => $antes], ['modulos' => $despues], $c->id);
            }
            return $despues;
        }, 'Error al guardar los módulos del colaborador.');
    }
}
