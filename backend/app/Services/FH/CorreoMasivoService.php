<?php

namespace App\Services\FH;

use App\Exceptions\ReglaNegocioException;
use App\Jobs\EnviarCorreoMasivo;
use App\Models\FH\Colaborador;
use App\Models\FH\CorreoDestinatario;
use App\Models\FH\CorreoMasivo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Envío masivo (sustituye "Enviar correos" de GFH): destinatarios por filtros (empresa, dirección, área, proyecto,
 * puesto, género) o seleccionados uno a uno, siempre dentro del alcance del permiso correos.enviar.
 * Variables en asunto y cuerpo: {nombre}, {nombre_completo}, {puesto}, {area}.
 */
class CorreoMasivoService
{
    public const VARIABLES = ['{nombre}', '{nombre_completo}', '{puesto}', '{area}'];

    public function __construct(private PermisoService $permisos)
    {
    }

    public function destinatarios(array $f, Colaborador $usuario): Builder
    {
        $q = Colaborador::activos()->with(['puesto:id,nombre', 'area:id,nombre']);
        if (!empty($f['ids'])) {
            $q->whereIn('id', $f['ids']);
        } else {
            foreach (['id_empresa', 'id_area', 'id_puesto', 'genero'] as $campo) {
                if (!empty($f[$campo])) {
                    $q->where($campo, $f[$campo]);
                }
            }
            if (!empty($f['id_direccion'])) {
                $q->whereHas('area.empresaDireccion', fn ($w) => $w->where('id_direccion', $f['id_direccion']));
            }
            if (!empty($f['id_proyecto'])) {
                $q->whereHas('asignacionesVigentes', fn ($w) => $w->where('id_proyecto', $f['id_proyecto']));
            }
        }
        return $this->permisos->filtrarColaboradores($q, $usuario, 'correos.enviar');
    }

    /** @param \Illuminate\Http\UploadedFile[] $adjuntos */
    public function enviar(array $d, array $adjuntos, Colaborador $usuario): CorreoMasivo
    {
        $personas = $this->destinatarios($d['filtros'], $usuario)->orderBy('apellido_paterno')->get();
        if ($personas->isEmpty()) {
            throw new ReglaNegocioException('No hay destinatarios con esos filtros.');
        }
        if ($personas->count() > config('fh.max_destinatarios')) {
            throw new ReglaNegocioException('Son ' . $personas->count() . ' destinatarios; el máximo por envío es ' . config('fh.max_destinatarios') . '.');
        }
        $pesoKb = array_sum(array_map(fn ($a) => $a->getSize(), $adjuntos)) / 1024;
        if ($pesoKb > config('fh.max_adjuntos_kb')) {
            throw new ReglaNegocioException('Los adjuntos suman ' . round($pesoKb / 1024, 1) . ' MB; el máximo es ' . round(config('fh.max_adjuntos_kb') / 1024) . ' MB.');
        }

        $correo = DB::transaction(function () use ($d, $adjuntos, $usuario, $personas) {
            $correo = CorreoMasivo::create([
                'asunto' => $d['asunto'],
                'cuerpo_html' => self::limpiarHtml($d['cuerpo']),
                'filtros' => $d['filtros'],
                'total' => $personas->count(),
                'enviado_por' => $usuario->id,
                'estatus' => CorreoMasivo::EN_COLA,
            ]);
            $guardados = [];
            foreach ($adjuntos as $a) {
                $guardados[] = [
                    'path' => $a->store("fh/correos/{$correo->id}", config('fh.disco_documentos')),
                    'nombre' => $a->getClientOriginalName(),
                    'tamano' => $a->getSize(),
                ];
            }
            $correo->update(['adjuntos' => $guardados]);
            foreach ($personas->chunk(500) as $bloque) {
                CorreoDestinatario::insert($bloque->map(fn (Colaborador $c) => [
                    'id_correo' => $correo->id,
                    'id_colaborador' => $c->id,
                    'correo' => $c->correo ?: $c->correo_personal,
                    'estatus' => ($c->correo ?: $c->correo_personal) ? CorreoDestinatario::PENDIENTE : CorreoDestinatario::SIN_CORREO,
                ])->all());
            }
            BitacoraService::registrar('CORREO_MASIVO', $correo, "«{$correo->asunto}» a {$correo->total} colaboradores");
            return $correo;
        });

        // Con cola real (QUEUE_CONNECTION=database/redis) lo envía el worker; con "sync" se envía al terminar la respuesta
        if (config('queue.default') === 'sync') {
            EnviarCorreoMasivo::dispatchAfterResponse($correo->id);
        } else {
            EnviarCorreoMasivo::dispatch($correo->id);
        }
        return $correo;
    }

    /** Envía los pendientes. Se puede volver a llamar (reintento): solo toca PENDIENTE y ERROR. */
    public function procesar(CorreoMasivo $correo): void
    {
        $correo->update(['estatus' => CorreoMasivo::ENVIANDO]);
        $disco = Storage::disk(config('fh.disco_documentos'));

        CorreoDestinatario::with('colaborador.puesto:id,nombre', 'colaborador.area:id,nombre')
            ->where('id_correo', $correo->id)
            ->whereIn('estatus', [CorreoDestinatario::PENDIENTE, CorreoDestinatario::ERROR])
            ->chunkById(100, function ($destinatarios) use ($correo, $disco) {
                foreach ($destinatarios as $dest) {
                    $c = $dest->colaborador;
                    try {
                        CorreoService::enviar($dest->correo, $c->nombre_completo, self::personalizar($correo->asunto, $c, false),
                            self::personalizar($correo->cuerpo_html, $c, true), [], function ($m) use ($correo, $disco) {
                                foreach ($correo->adjuntos ?? [] as $a) {
                                    if ($disco->exists($a['path'])) {
                                        $m->attachData($disco->get($a['path']), $a['nombre'], ['mime' => $disco->mimeType($a['path']) ?: 'application/octet-stream']);
                                    }
                                }
                            });
                        $dest->update(['estatus' => CorreoDestinatario::ENVIADO, 'error' => null, 'enviado_at' => now()]);
                    } catch (\Throwable $e) {
                        $dest->update(['estatus' => CorreoDestinatario::ERROR, 'error' => mb_substr($e->getMessage(), 0, 500)]);
                    }
                }
            });

        $conteo = CorreoDestinatario::where('id_correo', $correo->id)
            ->selectRaw('estatus, count(*) as n')->groupBy('estatus')->pluck('n', 'estatus');
        $correo->update([
            'enviados' => (int) ($conteo[CorreoDestinatario::ENVIADO] ?? 0),
            'errores' => (int) ($conteo[CorreoDestinatario::ERROR] ?? 0) + (int) ($conteo[CorreoDestinatario::SIN_CORREO] ?? 0),
            'estatus' => CorreoMasivo::TERMINADO,
            'terminado_at' => now(),
        ]);
    }

    /** Vista previa con la plantilla, personalizada con los datos de quien la pide. */
    public function vistaPrevia(string $asunto, string $cuerpo, Colaborador $ejemplo): string
    {
        $ejemplo->loadMissing('puesto:id,nombre', 'area:id,nombre');
        return CorreoService::html(self::personalizar($asunto, $ejemplo, false), self::personalizar(self::limpiarHtml($cuerpo), $ejemplo, true));
    }

    public static function personalizar(string $texto, Colaborador $c, bool $html): string
    {
        $valores = [$c->nombre, $c->nombre_completo, $c->puesto?->nombre ?? '', $c->area?->nombre ?? ''];
        return str_replace(self::VARIABLES, $html ? array_map('e', $valores) : $valores, $texto);
    }

    /** Deja solo formato básico (lo que produce el editor) y quita scripts, estilos y eventos. */
    public static function limpiarHtml(string $html): string
    {
        $permitidas = '<p><br><b><strong><i><em><u><s><ul><ol><li><a><h1><h2><h3><h4><blockquote><span><div><hr><table><thead><tbody><tr><td><th>';
        $html = preg_replace('#<(script|style|iframe|object|embed)[^>]*>.*?</\1>#is', '', $html);
        $html = strip_tags($html, $permitidas);
        $html = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        $html = preg_replace('/(href|src)\s*=\s*(["\']?)\s*(javascript|data|vbscript):[^"\'>\s]*\2/i', '$1="#"', $html);
        return $html;
    }
}
