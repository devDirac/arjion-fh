<?php

namespace App\Http\Controllers\API\FH;

use App\Models\FH\Horario;
use App\Services\FH\BitacoraService;
use Illuminate\Http\Request;

/**
 * Horarios generales (por empresa o proyecto) y personalizados por colaborador.
 * Personalizar = crear una copia del horario solo para esa persona.
 */
class HorarioController extends FhController
{
    private const REGLAS_DIAS = [
        'dias' => 'required|array|min:1|max:7',
        'dias.*.dia_semana' => 'required|integer|between:1,7|distinct',
        'dias.*.hora_entrada' => 'nullable|date_format:H:i|required_if:dias.*.laborable,true',
        'dias.*.hora_salida' => 'nullable|date_format:H:i|after:dias.*.hora_entrada|required_if:dias.*.laborable,true',
        'dias.*.minutos_comida' => 'nullable|integer|min:0|max:240',
        'dias.*.laborable' => 'required|boolean',
    ];

    public function getHorarios(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $f = $this->validar($request, ['id_empresa' => 'nullable|integer', 'id_proyecto' => 'nullable|integer']);
            return Horario::with(['dias', 'empresa:id,nombre', 'proyecto:id,nombre'])
                ->whereNull('id_colaborador')->where('estatus', 1)
                ->when($f['id_empresa'] ?? null, fn ($q, $v) => $q->where('id_empresa', $v))
                ->when($f['id_proyecto'] ?? null, fn ($q, $v) => $q->where('id_proyecto', $v))
                ->orderBy('nombre')->get();
        }, 'Error al obtener los horarios.', false);
    }

    public function createHorario(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, self::REGLAS_DIAS + [
                'nombre' => 'required|string|max:120',
                'descripcion' => 'nullable|string|max:255',
                'id_empresa' => 'nullable|integer|exists:fh_cat_empresas,id',
                'id_proyecto' => 'nullable|integer|exists:fh_cat_proyectos,id',
                'es_default' => 'boolean',
            ]);
            $horario = Horario::create(collect($d)->except('dias')->all());
            $horario->dias()->createMany($d['dias']);
            BitacoraService::registrar('CREAR', $horario, 'Horario creado');
            return $horario->load('dias');
        }, 'Error al crear el horario.');
    }

    public function editarHorario(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, self::REGLAS_DIAS + [
                'id' => 'required|integer',
                'nombre' => 'sometimes|required|string|max:120',
                'descripcion' => 'nullable|string|max:255',
                'es_default' => 'boolean',
            ]);
            $horario = Horario::findOrFail($d['id']);
            if ($horario->id_colaborador) {
                $this->colaborador($horario->id_colaborador, 'expediente.editar');
            } else {
                $this->autorizar('catalogos.editar');
            }
            $horario->update(collect($d)->except(['dias', 'id'])->all());
            $horario->dias()->delete();
            $horario->dias()->createMany($d['dias']);
            BitacoraService::registrar('EDITAR', $horario, 'Horario editado', null, null, $horario->id_colaborador);
            return $horario->load('dias');
        }, 'Error al editar el horario.');
    }

    /** Asigna un horario general, o crea uno personalizado si se envían los días. */
    public function asignarHorarioColaborador(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'id_colaborador' => 'required|integer',
                'id_horario' => 'nullable|integer|exists:fh_horarios,id|required_without:dias',
            ] + array_map(fn ($r) => str_replace('required|array', 'nullable|array', $r), self::REGLAS_DIAS));
            $c = $this->colaborador($d['id_colaborador'], 'expediente.editar');

            if (!empty($d['dias'])) {
                $horario = Horario::firstOrCreate(
                    ['id_colaborador' => $c->id],
                    ['nombre' => "Horario personalizado de {$c->nombre_completo}"]
                );
                $horario->dias()->delete();
                $horario->dias()->createMany($d['dias']);
            } else {
                $horario = Horario::findOrFail($d['id_horario']);
            }
            $anterior = $c->id_horario;
            $c->update(['id_horario' => $horario->id]);
            BitacoraService::registrar('ASIGNAR_HORARIO', $c, null, ['id_horario' => $anterior], ['id_horario' => $horario->id], $c->id);
            return $horario->load('dias');
        }, 'Error al asignar el horario.');
    }
}
