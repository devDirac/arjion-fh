<?php

namespace App\Services\FH;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

/**
 * Todos los correos del módulo salen con la misma plantilla (resources/views/emails/fh.blade.php):
 * encabezado con el logo de Arjion, contenido y pie. El logo va incrustado en el mensaje.
 *
 * Opciones: titulo (encabezado del contenido), boton ['texto', 'url'], preheader (texto de vista previa
 * en la bandeja).
 */
class CorreoService
{
    public static function enviar(string $correo, ?string $nombre, string $asunto, string $contenido, array $opciones = [], ?callable $extra = null): void
    {
        Mail::send(['html' => 'emails.fh'], self::datos($asunto, $contenido, $opciones), function (Message $m) use ($correo, $nombre, $asunto, $extra) {
            $m->to($correo, $nombre)->subject($asunto);
            if ($extra) {
                $extra($m);
            }
        });
    }

    /** HTML completo del correo (vista previa en pantalla). */
    public static function html(string $asunto, string $contenido, array $opciones = []): string
    {
        return view('emails.fh', self::datos($asunto, $contenido, $opciones))->render();
    }

    /** Botón que lleva al sistema. */
    public static function botonSistema(string $texto = 'Ir a Factor Humano'): array
    {
        // Factor Humano vive en /fh dentro de la suite
        return ['texto' => $texto, 'url' => rtrim((string) config('fh.url_sistema'), '/') . '/fh'];
    }

    private static function datos(string $asunto, string $contenido, array $opciones): array
    {
        return [
            'asunto' => $asunto,
            'contenido' => $contenido,
            'titulo' => $opciones['titulo'] ?? null,
            'boton' => $opciones['boton'] ?? null,
            'preheader' => $opciones['preheader'] ?? trim(mb_substr(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($contenido))), 0, 120)),
        ];
    }
}
