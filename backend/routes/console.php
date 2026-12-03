<?php

use App\Services\FH\TransferenciaService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Aplica las transferencias autorizadas cuya fecha efectiva ya llegó.
// En el servidor: cron "* * * * * php artisan schedule:run"
Artisan::command('fh:aplicar-transferencias', function (TransferenciaService $servicio) {
    $total = $servicio->aplicarVencidas();
    $this->info("Transferencias aplicadas: {$total}");
})->purpose('Aplica transferencias autorizadas con fecha efectiva vencida');

Schedule::command('fh:aplicar-transferencias')->dailyAt('00:15');

// Solo para desarrollo: genera token y el id cifrado (como lo enviaría Arjion) de un colaborador.
Artisan::command('fh:token {legacy_id_usuario}', function (string $legacy_id_usuario) {
    if (!app()->environment('local')) {
        $this->error('Solo disponible con APP_ENV=local.');
        return 1;
    }
    $c = \App\Models\FH\Colaborador::where('legacy_id_usuario', $legacy_id_usuario)->first();
    if (!$c) {
        $this->error("No existe colaborador con legacy_id_usuario = {$legacy_id_usuario}.");
        return 1;
    }
    $roles = $c->roles()->pluck('clave')->implode(', ') ?: 'sin rol';
    $this->info("{$c->nombre_completo} ({$roles})");
    $this->line('Token:       ' . $c->createToken('fh-local', ['*'], now()->addDay())->plainTextToken);
    $this->line('Id cifrado:  ' . cifrarTexto($legacy_id_usuario, config('app.key_arjion')));
    return 0;
})->purpose('Desarrollo: token de un colaborador demo para probar la API');
