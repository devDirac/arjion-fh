<?php

namespace App\Services\FH;

use App\Models\FH\Autorizacion;
use App\Models\FH\Colaborador;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Correos del módulo. Un fallo de correo nunca revierte la operación: se registra en el log.
 * Se desactiva con FH_NOTIFICAR_CORREO=false (útil en pruebas y en ambientes de desarrollo).
 */
class NotificacionService
{
    /** @param iterable<Colaborador> $autorizadores quienes pueden responder (una persona o todos los del rol) */
    public function autorizacionPendiente(Autorizacion $a, string $descripcion, iterable $autorizadores = []): void
    {
        $tramite = mb_strtolower($a->tipo_tramite);
        foreach ($autorizadores as $autorizador) {
            if (!$autorizador->correo) {
                continue;
            }
            $this->enviar(
                $autorizador,
                "Arjion · Autorización pendiente de {$tramite}",
                '<p>Hola ' . e($autorizador->nombre) . ',</p>'
                . "<p>Tienes una {$tramite} pendiente de autorizar:</p>"
                . '<p>' . e($descripcion) . '</p>'
                . '<p>Ingresa a Arjion, módulo de Factor Humano, para autorizarla o rechazarla.</p>'
            );
        }
    }

    /** Aviso libre (p. ej. a Factor Humano cuando una requisición queda autorizada). */
    public function avisar(Colaborador $para, string $asunto, string $html): void
    {
        if ($para->correo) {
            $this->enviar($para, $asunto, $html);
        }
    }

    public function resultadoTramite(Colaborador $solicitante, string $tramite, string $resultado, string $descripcion): void
    {
        if (!$solicitante->correo) {
            return;
        }
        $this->enviar(
            $solicitante,
            "Arjion · {$tramite} " . mb_strtolower($resultado),
            '<p>Hola ' . e($solicitante->nombre) . ',</p><p>La ' . mb_strtolower($tramite) . ' que solicitaste fue <b>'
            . mb_strtolower($resultado) . '</b>.</p><p>' . e($descripcion) . '</p>'
        );
    }

    private function enviar(Colaborador $para, string $asunto, string $html): void
    {
        if (!config('fh.notificar_correo')) {
            return;
        }
        try {
            Mail::html($html, fn ($m) => $m->to($para->correo, $para->nombre_completo)->subject($asunto));
        } catch (\Throwable $e) {
            Log::warning('FH: no se pudo enviar correo', ['para' => $para->correo, 'error' => $e->getMessage()]);
        }
    }
}
