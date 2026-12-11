<?php

namespace App\Services\FH;

/** Foto del colaborador: recorte cuadrado al centro y JPG del tamaño configurado. */
class FotoService
{
    /** Devuelve el JPG o null si la imagen no se puede leer (o no está GD). */
    public static function cuadrada(string $bytes, ?int $lado = null): ?string
    {
        $lado ??= (int) config('fh.foto_lado_px');
        $origen = function_exists('imagecreatefromstring') ? @imagecreatefromstring($bytes) : false;
        if (!$origen) {
            return null;
        }
        $ancho = imagesx($origen);
        $alto = imagesy($origen);
        $corte = min($ancho, $alto);
        $destino = imagecreatetruecolor(min($lado, $corte), min($lado, $corte));
        imagecopyresampled($destino, $origen, 0, 0, (int) (($ancho - $corte) / 2), (int) (($alto - $corte) / 2),
            imagesx($destino), imagesy($destino), $corte, $corte);
        ob_start();
        imagejpeg($destino, null, 85);
        $jpg = ob_get_clean();
        imagedestroy($origen);
        imagedestroy($destino);
        return $jpg;
    }
}
