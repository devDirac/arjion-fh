<?php

use App\Services\FH\TransferenciaService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Aplica las transferencias autorizadas cuya fecha efectiva ya llegó.
// En el servidor: cron "* * * * * php artisan schedule:run"
Artisan::command('fh:aplicar-transferencias', function (TransferenciaService $servicio) {
    $total = $servicio->aplicarVencidas();
    // Los cambios de sueldo autorizados también se aplican en su fecha de inicio
    $sueldos = app(\App\Services\FH\CambioSueldoService::class)->aplicarVencidos();
    if ($sueldos) {
        $this->info("Cambios de sueldo aplicados: {$sueldos}");
    }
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

// Migra catálogos y usuarios de Arjion (db_dirac, conexión mysql_arjion) a las tablas fh_*.
// Se puede repetir: cada registro se reconoce por su id de Arjion. Ver backend/README.md › Migración desde Arjion.
Artisan::command('fh:migrar-arjion
        {--simular : Corre todo y al final deshace los cambios (solo reporta)}
        {--solo-catalogos : Migra solo los catálogos}
        {--solo-nuevos : No actualiza lo que ya se migró antes, solo agrega lo nuevo}
        {--forzar : Corre aunque la base tenga datos demo}
        {--conexion= : Conexión de Arjion (por omisión mysql_arjion)}', function () {
    $conexion = $this->option('conexion') ?: config('fh.conexion_arjion', 'mysql_arjion');
    try {
        $tablas = \Illuminate\Support\Facades\DB::connection($conexion)->table('usuarios_dirac')->count();
    } catch (\Throwable $e) {
        $this->error("No se pudo leer Arjion con la conexión «{$conexion}»: " . $e->getMessage());
        $this->line('Revisa DB_HOST_ARJION, DB_DATABASE_ARJION, DB_USERNAME_ARJION y DB_PASSWORD_ARJION en backend/.env.');
        return 1;
    }
    if (!$this->option('forzar') && \App\Models\FH\Colaborador::where('correo', 'like', '%@demo.test')->exists()) {
        $this->error('Esta base tiene los datos demo (Laura, Mario, Fernanda...): sus ids chocan con los de Arjion.');
        $this->line('Empieza con una base limpia:  php artisan migrate:fresh  y luego  php artisan db:seed --class=FhCatalogosBaseSeeder');
        $this->line('(o usa --forzar si sabes lo que haces).');
        return 1;
    }

    $simular = (bool) $this->option('simular');
    $this->info(($simular ? 'SIMULACIÓN · ' : '') . "Migrando desde Arjion ({$tablas} usuarios en usuarios_dirac)...");
    $servicio = app(\App\Services\FH\MigracionArjionService::class)
        ->conexion($conexion)
        ->soloNuevos((bool) $this->option('solo-nuevos'));

    \Illuminate\Support\Facades\DB::beginTransaction();
    try {
        $servicio->migrar(!$this->option('solo-catalogos'));
        $simular ? \Illuminate\Support\Facades\DB::rollBack() : \Illuminate\Support\Facades\DB::commit();
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\DB::rollBack();
        $this->error('La migración se detuvo y no se guardó nada: ' . $e->getMessage());
        $this->line($e->getFile() . ':' . $e->getLine());
        return 1;
    }

    $this->table(
        ['Qué', 'Nuevos', 'Actualizados', 'Vinculados a existentes', 'Omitidos'],
        collect($servicio->conteo())->map(fn ($c, $que) => [$que, ...$c])->values()->all()
    );

    $avisos = $servicio->avisos();
    $archivo = storage_path('app/private/migracion-arjion/' . now()->format('Ymd-His-v') . ($simular ? '-simulacion' : '') . '.csv');
    @mkdir(dirname($archivo), 0775, true);
    $f = fopen($archivo, 'w');
    fwrite($f, "\xEF\xBB\xBF"); // BOM para que Excel respete acentos
    fputcsv($f, ['Qué', 'Id en Arjion', 'Estatus en Arjion', 'Aviso']);
    foreach ($avisos as $a) {
        fputcsv($f, $a);
    }
    fclose($f);

    if ($avisos) {
        $this->warn(count($avisos) . ' avisos (datos que se dejaron vacíos o no se migraron). Resumen:');
        $resumen = collect($avisos)->map(fn ($a) => preg_replace(['/«[^»]*»/u', '/\d+/'], ['«…»', 'N'], $a[3]))->countBy()->sortDesc();
        $this->table(['Aviso', 'Veces'], $resumen->map(fn ($n, $t) => [$t, $n])->values()->all());
    }
    $this->line("Detalle de avisos: {$archivo}");
    $this->info($simular ? 'Simulación terminada: no se guardó nada.' : 'Migración terminada.');
    return 0;
})->purpose('Migra catálogos y usuarios de Arjion (db_dirac) al módulo de Factor Humano');

// Da (o quita) un rol desde la terminal. Sirve para el primer administrador de Factor Humano después de
// migrar de Arjion, cuando todavía nadie puede entrar a Roles, permisos y flujos.
Artisan::command('fh:asignar-rol
        {colaborador : Usuario, correo o id de Arjion}
        {rol=ADMIN_FH : Clave del rol (ADMIN_FH, DIRECTOR_GENERAL, DIRECTOR, JEFE, COLABORADOR, CONSULTA)}
        {--quitar : Quita el rol en vez de darlo}', function () {
    $buscar = trim((string) $this->argument('colaborador'));
    $c = \App\Models\FH\Colaborador::where('usuario', $buscar)->orWhere('correo', \Illuminate\Support\Str::lower($buscar))
        ->when(ctype_digit($buscar), fn ($q) => $q->orWhere('legacy_id_usuario', (int) $buscar))
        ->get();
    if ($c->count() !== 1) {
        $this->error($c->isEmpty() ? "No encontré a «{$buscar}»." : "«{$buscar}» coincide con {$c->count()} colaboradores; usa su usuario o su correo.");
        return 1;
    }
    $c = $c->first();
    $rol = \App\Models\FH\Rol::where('clave', \Illuminate\Support\Str::upper($this->argument('rol')))->first();
    if (!$rol) {
        $this->error('Ese rol no existe. Roles: ' . \App\Models\FH\Rol::orderBy('clave')->pluck('clave')->implode(', '));
        return 1;
    }
    if ($this->option('quitar')) {
        $c->roles()->detach($rol->id);
        $this->info("Se quitó el rol {$rol->clave} a {$c->nombre_completo}.");
    } else {
        $c->roles()->syncWithoutDetaching([$rol->id]);
        $this->info("{$c->nombre_completo} ya tiene el rol {$rol->clave}.");
    }
    \App\Services\FH\BitacoraService::registrar('ASIGNAR_ROLES', $c, ($this->option('quitar') ? 'Rol quitado' : 'Rol asignado') . " desde la terminal: {$rol->clave}", null, null, $c->id);
    $this->line('Roles actuales: ' . $c->roles()->pluck('clave')->implode(', '));
    return 0;
})->purpose('Da o quita un rol a un colaborador (por ejemplo, el primer administrador de Factor Humano)');
