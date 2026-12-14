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

    \App\Support\ReporteMigracion::mostrar($this, $servicio->conteo(), $servicio->avisos(), '', $simular);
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

// Migra los documentos (usuarios_archivos) y las fotos de Arjion. Los archivos se leen de una copia de
// /var/www/html/sgi-dirac/archivos (--origen). Va después de fh:migrar-arjion. Ver backend/README.md.
Artisan::command('fh:migrar-documentos-arjion
        {--origen= : Carpeta con la copia de sgi-dirac/archivos (o FH_ARCHIVOS_ARJION en .env)}
        {--simular : Revisa todo sin copiar archivos ni guardar nada}
        {--solo-nuevos : No toca lo que ya se migró antes}
        {--sin-fotos : No migra las fotos}
        {--solo-fotos : Solo las fotos (los documentos ya migrados no se tocan)}
        {--origen-fotos= : Carpeta con la copia de sgi-dirac/uploads/fotos (o FH_FOTOS_ARJION en .env)}
        {--usuarios= : Solo estos usuarios de Arjion (ids separados por coma), para probar}
        {--conexion= : Conexión de Arjion (por omisión mysql_arjion)}', function () {
    $soloFotos = (bool) $this->option('solo-fotos');
    $origenFotos = $this->option('origen-fotos') ?: config('fh.fotos_arjion');
    if ($origenFotos && !is_dir($origenFotos)) {
        $this->error("No existe o no se puede leer la carpeta de fotos: {$origenFotos}");
        return 1;
    }
    $origen = $this->option('origen') ?: config('fh.archivos_arjion') ?: ($soloFotos ? $origenFotos : null);
    if (!$origen || !is_dir($origen)) {
        $this->error('Indica la carpeta con la copia de los archivos de Arjion: --origen=/ruta/archivos' . ($soloFotos ? ' (o --origen-fotos=)' : ''));
        return 1;
    }
    $conexion = $this->option('conexion') ?: config('fh.conexion_arjion', 'mysql_arjion');
    try {
        $total = \Illuminate\Support\Facades\DB::connection($conexion)->table('usuarios_archivos')->count();
    } catch (\Throwable $e) {
        $this->error("No se pudo leer Arjion con la conexión «{$conexion}»: " . $e->getMessage());
        return 1;
    }
    if (!\Illuminate\Support\Facades\Schema::hasColumn('fh_colaborador_documentos', 'legacy_id')) {
        $this->error('Faltan migraciones de la base: corre primero php artisan migrate');
        return 1;
    }
    if (!\App\Models\FH\Colaborador::whereNotNull('legacy_id_usuario')->exists()) {
        $this->error('Primero migra los usuarios: php artisan fh:migrar-arjion');
        return 1;
    }
    $usuarios = $this->option('usuarios')
        ? array_values(array_filter(array_map('intval', explode(',', $this->option('usuarios')))))
        : null;
    $simular = (bool) $this->option('simular');
    $this->info(($simular ? 'SIMULACIÓN · ' : '') . "Documentos de Arjion: {$total} registros en usuarios_archivos" . ($usuarios ? ' (solo ' . count($usuarios) . ' usuarios)' : '') . "; archivos en {$origen}");

    $servicio = app(\App\Services\FH\MigracionDocumentosArjionService::class)
        ->configurar($conexion, $origen, $simular, (bool) $this->option('solo-nuevos'), $usuarios)
        ->origenFotos($origenFotos);
    \Illuminate\Support\Facades\DB::beginTransaction();
    try {
        if (!$soloFotos) {
            $servicio->documentos();
        }
        if (!$this->option('sin-fotos')) {
            $servicio->fotos();
        }
        $simular ? \Illuminate\Support\Facades\DB::rollBack() : \Illuminate\Support\Facades\DB::commit();
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\DB::rollBack();
        $this->error('La migración se detuvo y no se guardó nada en la base: ' . $e->getMessage());
        $this->line($e->getFile() . ':' . $e->getLine());
        return 1;
    }
    \App\Support\ReporteMigracion::mostrar($this, $servicio->conteo(), $servicio->avisos(), 'documentos-', $simular);
    $this->info($simular ? 'Simulación terminada: no se copió ni se guardó nada.' : 'Migración de documentos terminada.');
    return 0;
})->purpose('Migra documentos y fotos de los colaboradores desde Arjion');

// Prueba la configuración de correo (MAIL_* en .env) enviando un mensaje a una dirección
Artisan::command('fh:probar-correo {para : Correo al que se envía la prueba}', function () {
    $para = trim((string) $this->argument('para'));
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
        $this->error("«{$para}» no es un correo válido.");
        return 1;
    }
    $m = config('mail.mailers.' . config('mail.default'), []);
    $this->line('Mailer: ' . config('mail.default')
        . (config('mail.default') === 'smtp' ? " · {$m['host']}:{$m['port']} · usuario " . ($m['username'] ?: '(vacío)') . ' · contraseña ' . (empty($m['password']) ? '(vacía)' : 'configurada') : '')
        . ' · remitente ' . config('mail.from.name') . ' <' . config('mail.from.address') . '>');
    if (config('mail.default') === 'log') {
        $this->warn('MAIL_MAILER=log: el correo no sale, solo se escribe en storage/logs/laravel.log');
    }
    try {
        \App\Services\FH\CorreoService::enviar($para, null, 'Prueba de correo · Arjion Factor Humano',
            '<p>Si estás leyendo esto, el envío de correos de <b>Arjion · Factor Humano</b> funciona.</p><p>Enviado el ' . now()->format('d/m/Y \a \l\a\s H:i:s') . '.</p>',
            ['titulo' => 'Prueba de correo', 'boton' => \App\Services\FH\CorreoService::botonSistema()]);
    } catch (\Throwable $e) {
        $this->error('No se pudo enviar: ' . $e->getMessage());
        return 1;
    }
    $this->info("Enviado a {$para}. Revisa la bandeja (y spam) y el registro de actividad de SMTP2GO.");
    return 0;
})->purpose('Envía un correo de prueba con la configuración de .env');
