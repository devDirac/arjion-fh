<?php

namespace App\Http\Controllers\API\FH;

use App\Exceptions\ReglaNegocioException;
use App\Jobs\EnviarCorreoMasivo;
use App\Models\FH\CorreoDestinatario;
use App\Models\FH\CorreoMasivo;
use App\Services\FH\CorreoMasivoService;
use App\Services\FH\PermisoService;
use Illuminate\Http\Request;

/** Envío masivo de correos a colaboradores (permiso correos.enviar; el alcance limita a quién se puede escribir). */
class CorreoMasivoController extends FhController
{
    private const FILTROS = [
        'filtros' => 'nullable|array',
        'filtros.id_empresa' => 'nullable|integer',
        'filtros.id_direccion' => 'nullable|integer',
        'filtros.id_area' => 'nullable|integer',
        'filtros.id_proyecto' => 'nullable|integer',
        'filtros.id_puesto' => 'nullable|integer',
        'filtros.genero' => 'nullable|in:M,F,X',
        'filtros.ids' => 'nullable|array|max:2000',
        'filtros.ids.*' => 'integer',
    ];

    public function __construct(private CorreoMasivoService $servicio, private PermisoService $permisos)
    {
    }

    /** Vista previa de destinatarios: total, cuántos no tienen correo y los primeros 300. */
    public function getDestinatariosCorreo(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $f = $this->validar($request, self::FILTROS)['filtros'] ?? [];
            $q = $this->servicio->destinatarios($f, $this->usuario());
            $total = (clone $q)->count();
            $sinCorreo = (clone $q)->where(fn ($w) => $w->whereNull('correo')->orWhere('correo', ''))
                ->where(fn ($w) => $w->whereNull('correo_personal')->orWhere('correo_personal', ''))->count();
            $lista = $q->orderBy('apellido_paterno')->orderBy('nombre')->limit(300)
                ->get(['id', 'nombre', 'apellido_paterno', 'apellido_materno', 'correo', 'correo_personal', 'id_puesto', 'id_area'])
                ->map(fn ($c) => ['id' => $c->id, 'nombre_completo' => $c->nombre_completo, 'correo' => $c->correo ?: $c->correo_personal,
                    'puesto' => $c->puesto?->nombre, 'area' => $c->area?->nombre]);
            return ['total' => $total, 'sin_correo' => $sinCorreo, 'destinatarios' => $lista, 'variables' => CorreoMasivoService::VARIABLES];
        }, 'Error al obtener los destinatarios.', false);
    }

    /** multipart: asunto, cuerpo (HTML), filtros (JSON), adjuntos[] */
    public function enviarCorreoMasivo(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            if (is_string($request->input('filtros'))) {
                $request->merge(['filtros' => json_decode($request->input('filtros'), true) ?: []]);
            }
            $d = $this->validar($request, self::FILTROS + [
                'asunto' => 'required|string|max:200',
                'cuerpo' => 'required|string|max:200000',
                'adjuntos' => 'nullable|array|max:5',
                'adjuntos.*' => 'file|max:' . config('fh.max_adjuntos_kb') . '|mimes:pdf,jpg,jpeg,png,docx,xlsx,pptx',
            ]);
            $d['filtros'] = array_filter($d['filtros'] ?? [], fn ($v) => $v !== null && $v !== '' && $v !== []);
            if (!trim(strip_tags($d['cuerpo']))) {
                throw new ReglaNegocioException('El mensaje está vacío.');
            }
            return $this->servicio->enviar($d, $request->file('adjuntos', []), $this->usuario());
        }, 'Error al enviar el correo.', false);
    }

    /** Cómo se verá el correo con la plantilla, personalizado con los datos de quien lo envía. */
    public function vistaPreviaCorreo(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, ['asunto' => 'nullable|string|max:200', 'cuerpo' => 'nullable|string|max:200000']);
            return ['html' => $this->servicio->vistaPrevia($d['asunto'] ?? '', $d['cuerpo'] ?? '', $this->usuario())];
        }, 'Error al generar la vista previa.', false);
    }

    public function getCorreosMasivos()
    {
        return $this->ejecutar(fn () => CorreoMasivo::with('remitente:id,nombre,apellido_paterno')
            ->when($this->permisos->alcance($this->usuario(), 'correos.enviar') !== 'TODO', fn ($q) => $q->where('enviado_por', $this->usuario()->id))
            ->orderByDesc('id')->paginate(30, ['id', 'asunto', 'total', 'enviados', 'errores', 'estatus', 'enviado_por', 'created_at', 'terminado_at', 'adjuntos']),
            'Error al obtener el historial.', false);
    }

    public function getCorreoMasivoPorId(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $correo = $this->correo($this->validar($request, ['id' => 'required|integer'])['id']);
            return $correo->load(['remitente:id,nombre,apellido_paterno',
                'destinatarios' => fn ($q) => $q->orderByRaw("CASE estatus WHEN 'ERROR' THEN 0 WHEN 'SIN_CORREO' THEN 1 ELSE 2 END")->orderBy('id'),
                'destinatarios.colaborador:id,nombre,apellido_paterno,apellido_materno']);
        }, 'Error al obtener el correo.', false);
    }

    /** Vuelve a intentar los destinatarios con error. */
    public function reintentarCorreoMasivo(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $correo = $this->correo($this->validar($request, ['id' => 'required|integer'])['id']);
            if (!CorreoDestinatario::where('id_correo', $correo->id)->where('estatus', CorreoDestinatario::ERROR)->exists()) {
                throw new ReglaNegocioException('No hay envíos con error para reintentar.');
            }
            config('queue.default') === 'sync' ? EnviarCorreoMasivo::dispatchAfterResponse($correo->id) : EnviarCorreoMasivo::dispatch($correo->id);
            $correo->update(['estatus' => CorreoMasivo::EN_COLA]);
            return $correo;
        }, 'Error al reintentar el envío.', false);
    }

    private function correo(int $id): CorreoMasivo
    {
        $correo = CorreoMasivo::findOrFail($id);
        if ($correo->enviado_por !== $this->usuario()->id && $this->permisos->alcance($this->usuario(), 'correos.enviar') !== 'TODO') {
            abort(403, 'Solo puedes consultar los envíos que hiciste.');
        }
        return $correo;
    }
}
