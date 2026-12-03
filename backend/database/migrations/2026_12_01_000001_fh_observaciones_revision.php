<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Observaciones de la revisión del 01/12/2026:
 * - Transferencia por porcentaje: se puede pasar solo una parte del tiempo a otro proyecto.
 * - Requisición: el lugar de trabajo es texto libre.
 * - El permiso de equipo cubre vacaciones y Home Office: incidencias.vacaciones pasa a incidencias.equipo
 *   (se renombra la clave para conservar lo ya configurado en los roles).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fh_transferencias', function (Blueprint $table) {
            // 100 = cambia el proyecto principal; menos de 100 = asignación parcial al proyecto destino
            $table->decimal('porcentaje', 5, 2)->default(100)->after('id_proyecto_destino');
        });
        Schema::table('fh_requisiciones', function (Blueprint $table) {
            $table->string('lugar_trabajo', 255)->nullable()->after('id_ubicacion');
        });
        DB::table('fh_permisos')->where('clave', 'incidencias.vacaciones')->update([
            'clave' => 'incidencias.equipo',
            'nombre' => 'Registrar vacaciones y Home Office propios y de su equipo (solo si tiene colaboradores a su cargo)',
        ]);
    }

    public function down(): void
    {
        DB::table('fh_permisos')->where('clave', 'incidencias.equipo')->update(['clave' => 'incidencias.vacaciones']);
        Schema::table('fh_requisiciones', fn (Blueprint $t) => $t->dropColumn('lugar_trabajo'));
        Schema::table('fh_transferencias', fn (Blueprint $t) => $t->dropColumn('porcentaje'));
    }
};
