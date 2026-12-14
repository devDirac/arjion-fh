<?php

namespace App\Providers;

use App\Services\FH\JerarquiaService;
use App\Services\FH\ModuloService;
use App\Services\FH\PermisoService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una instancia por petición: PermisoService guarda en memoria los permisos ya consultados
        $this->app->scoped(PermisoService::class);
        $this->app->scoped(JerarquiaService::class);
        $this->app->scoped(ModuloService::class);
    }

    public function boot(): void
    {
        //
    }
}
