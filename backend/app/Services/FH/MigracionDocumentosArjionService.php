<?php

namespace App\Services\FH;

use App\Models\FH\ColaboradorDocumento;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Migra los documentos (usuarios_archivos) y las fotos (usuarios_dirac.imagen) de Arjion.
 *
 * - Los registros se leen de db_dirac (solo lectura); los archivos, de una copia de la carpeta
 *   /var/www/html/sgi-dirac/archivos del servidor de Arjion (--origen).
 * - Cada archivo se guarda en el almacenamiento privado, en la carpeta del colaborador, con un nombre fijo
 *   (arjion-<id>-<nombre>): si se repite la migración no se duplica ni se vuelve a copiar.
 * - Corre después de fh:migrar-arjion (necesita a los colaboradores y los tipos de documento ya migrados).
 */
class MigracionDocumentosArjionService
{
    private const ESTATUS = [1 => ColaboradorDocumento::CARGADO, 3 => ColaboradorDocumento::NO_APLICA, 4 => ColaboradorDocumento::NO_CUENTA];

    private ConnectionInterface $arjion;
    private string $origen;
    private ?string $origenFotos = null;
    private bool $simular = false;
    private bool $soloNuevos = false;
    private ?array $usuarios = null;
    private array $conteo = [];
    private array $avisos = [];

    public function configurar(string $conexion, string $origen, bool $simular, bool $soloNuevos, ?array $usuarios): static
    {
        $this->arjion = DB::connection($conexion);
        $this->origen = rtrim(str_replace('\\', '/', $origen), '/');
        $this->simular = $simular;
        $this->soloNuevos = $soloNuevos;
        $this->usuarios = $usuarios;
        return $this;
    }

    /** Carpeta con la copia de sgi-dirac/uploads/fotos (si no se da, las fotos se buscan en el origen de los documentos). */
    public function origenFotos(?string $carpeta): static
    {
        $this->origenFotos = $carpeta ? rtrim(str_replace('\\', '/', $carpeta), '/') : null;
        return $this;
    }

    public function conteo(): array
    {
        return $this->conteo;
    }

    public function avisos(): array
    {
        return $this->avisos;
    }

    public function documentos(): void
    {
        $this->conteo['documentos'] = [0, 0, 0, 0];
        $colaboradores = DB::table('fh_colaboradores')->whereNotNull('legacy_id_usuario')->pluck('id', 'legacy_id_usuario');
        $tipos = DB::table('fh_cat_tipos_documento')->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $existentes = DB::table('fh_colaborador_documentos')->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $disco = Storage::disk(config('fh.disco_documentos'));
        $tocados = [];

        $consulta = $this->arjion->table('usuarios_archivos')
            ->when($this->usuarios, fn ($q) => $q->whereIn('id_usuario', $this->usuarios));
        foreach ($consulta->lazyById(1000) as $r) {
            $estatus = self::ESTATUS[(int) $r->estatus] ?? null;
            if (!$estatus) {
                $this->conteo['documentos'][3]++; // pendientes: el sistema nuevo ya marca lo que falta
                continue;
            }
            $idColaborador = $colaboradores[$r->id_usuario] ?? null;
            $idTipo = $tipos[$r->id_tipo_documento_usuario] ?? null;
            if (!$idColaborador || !$idTipo) {
                $this->aviso($r->id, !$idColaborador
                    ? "El usuario {$r->id_usuario} no está migrado: no se migró su documento."
                    : "Tipo de documento {$r->id_tipo_documento_usuario} no migrado.");
                $this->conteo['documentos'][3]++;
                continue;
            }
            $idActual = $existentes[$r->id] ?? null;
            if ($idActual && $this->soloNuevos) {
                continue;
            }

            $nombre = $this->texto(basename(str_replace('\\', '/', (string) $r->nombre)), 255) ?? "documento-{$r->id}";
            $fila = [
                'id_colaborador' => $idColaborador,
                'id_tipo_documento' => $idTipo,
                'estatus' => $estatus,
                'archivo_path' => null,
                'nombre_original' => null,
                'mime' => null,
                'tamanio' => null,
                'validacion' => ColaboradorDocumento::VALIDADO,
                'comentario' => 'Migrado de Arjion',
                'legacy_id' => $r->id,
            ];
            if ($estatus === ColaboradorDocumento::CARGADO) {
                $archivo = $this->buscar((string) $r->path, (string) $r->nombre);
                if (!$archivo) {
                    $this->aviso($r->id, 'Archivo no encontrado en la copia: ' . $this->rutaLegada((string) $r->path, (string) $r->nombre));
                    $this->conteo['documentos'][3]++;
                    continue;
                }
                $destino = config('fh.carpeta_documentos') . "/{$idColaborador}/arjion-{$r->id}-" . $this->nombreSeguro($nombre);
                if (!$this->simular && (!$disco->exists($destino) || $disco->size($destino) !== filesize($archivo))) {
                    $flujo = fopen($archivo, 'rb');
                    $disco->writeStream($destino, $flujo);
                    is_resource($flujo) && fclose($flujo);
                }
                $fila = array_merge($fila, [
                    'archivo_path' => $destino,
                    'nombre_original' => $nombre,
                    'mime' => $this->mime($archivo),
                    'tamanio' => filesize($archivo),
                ]);
            }

            if ($idActual) {
                DB::table('fh_colaborador_documentos')->where('id', $idActual)->update($fila + ['updated_at' => now()]);
                $this->conteo['documentos'][1]++;
            } else {
                DB::table('fh_colaborador_documentos')->insert($fila + ['vigente' => false, 'created_at' => now(), 'updated_at' => now()]);
                $this->conteo['documentos'][0]++;
            }
            $tocados["{$idColaborador}|{$idTipo}"] = [$idColaborador, $idTipo];
        }

        // Vigente: el más reciente de Arjion, salvo que ya haya uno cargado en el sistema nuevo
        foreach ($tocados as [$idColaborador, $idTipo]) {
            $q = fn () => DB::table('fh_colaborador_documentos')->where(['id_colaborador' => $idColaborador, 'id_tipo_documento' => $idTipo]);
            $nuevoSistema = $q()->whereNull('legacy_id')->where('vigente', true)->exists();
            $q()->whereNotNull('legacy_id')->update(['vigente' => false]);
            if (!$nuevoSistema) {
                $ultimo = $q()->whereNotNull('legacy_id')->orderByDesc('legacy_id')->value('id');
                DB::table('fh_colaborador_documentos')->where('id', $ultimo)->update(['vigente' => true]);
            }
        }
    }

    /** Foto de cada colaborador (usuarios_dirac.imagen), recortada como las que se suben en el sistema nuevo. */
    /**
     * Fotos: en Arjion la foto del colaborador está en direcciones.foto (archivos de sgi-dirac/uploads/fotos);
     * usuarios_dirac.imagen casi siempre es el logo genérico (uploads/users/logo_dirac.jpg) y solo se usa si no hay otra.
     */
    public function fotos(): void
    {
        $this->conteo['fotos'] = [0, 0, 0, 0];
        $disco = Storage::disk(config('fh.disco_documentos'));
        $colaboradores = DB::table('fh_colaboradores')->whereNotNull('legacy_id_usuario')->get(['id', 'legacy_id_usuario', 'foto_path'])->keyBy('legacy_id_usuario');
        $consulta = $this->arjion->table('usuarios_dirac as u')
            ->leftJoin('direcciones as d', 'd.id_usuario', '=', 'u.id_usuario')
            ->when($this->usuarios, fn ($q) => $q->whereIn('u.id_usuario', $this->usuarios))
            ->select(['u.id_usuario', 'u.imagen', 'd.foto']);
        $vistos = [];
        foreach ($consulta->lazyById(500, 'u.id_usuario', 'id_usuario') as $u) {
            if (isset($vistos[$u->id_usuario])) {
                continue; // por si hay más de un domicilio
            }
            $vistos[$u->id_usuario] = true;
            $c = $colaboradores->get($u->id_usuario);
            $rutas = collect([$u->foto ?? null, $u->imagen ?? null])
                ->map(fn ($r) => preg_replace('/[?#].*$/', '', trim((string) $r)))
                ->filter(fn ($r) => $r !== '' && !preg_match('/(^|\/)(default|avatar|logo|icon|user|usuario|sin_?foto|no_?image)[^\/]*$/i', $r))
                ->unique()->values();
            if (!$c || $rutas->isEmpty()) {
                continue;
            }
            $destino = config('fh.carpeta_documentos') . "/{$c->id}/foto/arjion.jpg";
            if ($c->foto_path && $c->foto_path !== $destino) {
                continue; // ya tiene una foto subida en el sistema nuevo
            }
            if ($c->foto_path && $this->soloNuevos) {
                continue;
            }
            $archivo = null;
            foreach ($rutas as $r) {
                $archivo = $this->buscar($r, '', $this->origenFotos) ?? ($this->origenFotos ? $this->buscar($r, '') : null);
                if ($archivo) {
                    break;
                }
            }
            if (!$archivo) {
                $this->aviso($u->id_usuario, 'Foto no encontrada en la copia: ' . $rutas->implode(' | '), 'fotos');
                $this->conteo['fotos'][3]++;
                continue;
            }
            // Ya se procesó esta foto y no ha cambiado en Arjion (la sincronización diaria no la repite)
            if ($c->foto_path === $destino && $disco->exists($destino) && $disco->lastModified($destino) >= filemtime($archivo)) {
                continue;
            }
            if (!$this->simular) {
                $jpg = FotoService::cuadrada(file_get_contents($archivo));
                if ($jpg === null) {
                    $this->aviso($u->id_usuario, 'La foto no es una imagen válida: ' . basename($archivo), 'fotos');
                    $this->conteo['fotos'][3]++;
                    continue;
                }
                $disco->put($destino, $jpg);
            }
            DB::table('fh_colaboradores')->where('id', $c->id)->update(['foto_path' => $destino]);
            $this->conteo['fotos'][$c->foto_path ? 1 : 0]++;
        }
    }

    /**
     * Busca el archivo en la copia. Arjion guarda la ruta de varias formas ("archivos/12/x.pdf",
     * "../archivos/12/", solo la carpeta + nombre...): se prueba lo que sigue a "archivos/", la ruta
     * relativa, la carpeta + nombre y, al final, solo el nombre.
     */
    public function buscar(string $ruta, string $nombre, ?string $base = null): ?string
    {
        $base ??= $this->origen;
        $completa = $this->rutaLegada($ruta, $nombre);
        if ($completa === '') {
            return null;
        }
        $segmentos = array_values(array_filter(explode('/', $completa), fn ($s) => $s !== '' && $s !== '.'));
        $candidatas = [];
        if (($p = strrpos($completa, 'archivos/')) !== false) {
            $candidatas[] = substr($completa, $p + strlen('archivos/'));
        }
        $candidatas[] = preg_replace('#^(\.\./|\./|/)+#', '', $completa);
        if (count($segmentos) >= 2) {
            $candidatas[] = implode('/', array_slice($segmentos, -2));
        }
        $candidatas[] = end($segmentos);
        foreach (array_unique($candidatas) as $c) {
            if ($c === '' || $c === false || in_array('..', explode('/', $c), true)) {
                continue;
            }
            $archivo = "{$base}/{$c}";
            if (is_file($archivo)) {
                return $archivo;
            }
        }
        return null;
    }

    private function rutaLegada(string $ruta, string $nombre): string
    {
        $ruta = trim(str_replace('\\', '/', $ruta));
        $nombre = trim(str_replace('\\', '/', $nombre));
        if ($nombre === '' || basename($ruta) === basename($nombre)) {
            return $ruta;
        }
        return rtrim($ruta, '/') . '/' . ltrim($nombre, '/');
    }

    private function nombreSeguro(string $nombre): string
    {
        $ext = Str::lower(pathinfo($nombre, PATHINFO_EXTENSION));
        $base = Str::slug(pathinfo($nombre, PATHINFO_FILENAME)) ?: 'archivo';
        return Str::limit($base, 80, '') . ($ext !== '' ? ".{$ext}" : '');
    }

    private function mime(string $archivo): string
    {
        $mime = function_exists('mime_content_type') ? @mime_content_type($archivo) : false;
        if ($mime) {
            return $mime;
        }
        return match (Str::lower(pathinfo($archivo, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf', 'jpg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            default => 'application/octet-stream',
        };
    }

    private function texto(?string $v, int $largo): ?string
    {
        $v = trim((string) $v);
        return $v === '' ? null : Str::substr($v, 0, $largo);
    }

    private function aviso($legacyId, string $texto, string $entidad = 'documentos'): void
    {
        $this->avisos[] = [$entidad, $legacyId, '', $texto];
    }
}
