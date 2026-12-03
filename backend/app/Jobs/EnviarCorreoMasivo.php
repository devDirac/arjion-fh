<?php

namespace App\Jobs;

use App\Models\FH\CorreoMasivo;
use App\Services\FH\CorreoMasivoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class EnviarCorreoMasivo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;
    public int $tries = 1;

    public function __construct(public int $idCorreo)
    {
    }

    public function handle(CorreoMasivoService $servicio): void
    {
        $correo = CorreoMasivo::find($this->idCorreo);
        if ($correo) {
            $servicio->procesar($correo);
        }
    }
}
