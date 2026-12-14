<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Suite de Arjion: módulos a los que se entra desde el portal (después del login) y quién ve cada uno.
 *  - tipo INTERNO: ruta dentro de esta misma app (Factor Humano en /fh, SGI en /sgi).
 *  - tipo ARJION_ID: otra app que recibe ?id=<id de usuario cifrado> (Sandbox SGI, Compras, Tareas).
 *  - tipo EXTERNO: un sitio aparte que se abre en otra pestaña (APM).
 *  - estado ACTIVO / PROXIMAMENTE (se muestra, pero no entra) / INACTIVO (no se muestra).
 *  - acceso_general: lo ven todos los usuarios; si no, solo los asignados en fh_colaborador_modulo.
 *
 * Los datos van aquí (no en el seeder) porque en el servidor las actualizaciones solo corren migraciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fh_modulos', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 30)->unique();
            $table->string('nombre', 80);
            $table->string('descripcion', 255)->nullable();
            $table->string('icono', 40)->default('apps'); // Material Icons
            $table->string('color', 7)->default('#4F46E5');
            $table->string('tipo', 15)->default('INTERNO');
            $table->string('ruta', 255)->nullable();     // INTERNO: /fh
            $table->string('url', 500)->nullable();      // ARJION_ID y EXTERNO
            $table->string('estado', 15)->default('ACTIVO');
            $table->boolean('acceso_general')->default(false);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
        });

        Schema::create('fh_colaborador_modulo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->foreignId('id_modulo')->constrained('fh_modulos')->cascadeOnDelete();
            $table->foreignId('id_asigno')->nullable()->constrained('fh_colaboradores')->nullOnDelete();
            $table->timestamps();
            $table->unique(['id_colaborador', 'id_modulo']);
        });

        $ahora = now();
        $modulos = [
            ['fh', 'Factor Humano', 'Expedientes, movimientos, incidencias y reclutamiento.', 'groups', '#4F46E5',
                'INTERNO', '/fh', null, 'ACTIVO', true],
            ['sgi', 'SGI', 'Sistema de Gestión Integral.', 'verified', '#0EA5E9',
                'INTERNO', '/sgi', null, 'PROXIMAMENTE', false],
            ['sandbox', 'Sandbox SGI', 'Digitalización de formatos del SGI.', 'science', '#14B8A6',
                'ARJION_ID', null, 'https://10.0.8.45:8443/sandbox/app/sandbox', 'ACTIVO', false],
            ['tareas', 'Tareas', 'Seguimiento de tareas y pendientes.', 'task_alt', '#F59E0B',
                'ARJION_ID', null, null, 'PROXIMAMENTE', false],
            ['apm', 'APM', 'Sitio de APM Dirac.', 'public', '#8B5CF6',
                'EXTERNO', null, 'https://apmdirac.com/', 'ACTIVO', false],
            ['compras', 'Compras', 'Requisiciones, cotizaciones y órdenes de compra.', 'shopping_cart', '#EC4899',
                'ARJION_ID', null, null, 'PROXIMAMENTE', false],
        ];
        foreach ($modulos as $i => [$clave, $nombre, $desc, $icono, $color, $tipo, $ruta, $url, $estado, $general]) {
            DB::table('fh_modulos')->insert([
                'clave' => $clave, 'nombre' => $nombre, 'descripcion' => $desc, 'icono' => $icono, 'color' => $color,
                'tipo' => $tipo, 'ruta' => $ruta, 'url' => $url, 'estado' => $estado, 'acceso_general' => $general,
                'orden' => $i + 1, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }

        // Permiso para asignar accesos. En una base ya instalada se le da al Administrador de Factor Humano;
        // en una instalación nueva lo hace el seeder (el rol todavía no existe aquí).
        $idPermiso = DB::table('fh_permisos')->where('clave', 'modulos.asignar')->value('id')
            ?? DB::table('fh_permisos')->insertGetId([
                'clave' => 'modulos.asignar', 'modulo' => 'Configuración',
                'nombre' => 'Asignar acceso a los módulos de la suite (Factor Humano, SGI, Sandbox, Tareas, APM, Compras)',
                'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        $idAdmin = DB::table('fh_roles')->where('clave', 'ADMIN_FH')->value('id');
        if ($idAdmin && !DB::table('fh_rol_permiso')->where(['id_rol' => $idAdmin, 'id_permiso' => $idPermiso])->exists()) {
            DB::table('fh_rol_permiso')->insert([
                'id_rol' => $idAdmin, 'id_permiso' => $idPermiso, 'alcance' => 'TODO',
                'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fh_colaborador_modulo');
        Schema::dropIfExists('fh_modulos');
        DB::table('fh_permisos')->where('clave', 'modulos.asignar')->delete();
    }
};
