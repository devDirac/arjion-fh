<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisión de roles (25/11/2026):
 * - Un paso de autorización puede quedar asignado a un rol (y opcionalmente a una empresa) en lugar de a una persona:
 *   cualquiera con ese rol puede responderlo (p. ej. "Director General de la empresa del colaborador").
 * - Las incidencias pasan por autorización: POR_AUTORIZAR -> AUTORIZADA | RECHAZADA, o CANCELADA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fh_autorizaciones', function (Blueprint $table) {
            $table->unsignedBigInteger('id_autorizador')->nullable()->change();
            $table->foreignId('id_rol')->nullable()->after('id_autorizador')->constrained('fh_roles');
            $table->foreignId('id_empresa')->nullable()->after('id_rol')->constrained('fh_cat_empresas');
            $table->index(['id_rol', 'estatus']);
        });

        Schema::table('fh_incidencias', function (Blueprint $table) {
            $table->string('estatus', 15)->default('POR_AUTORIZAR')->change();
        });
        // Lo que ya estaba registrado se considera autorizado
        DB::table('fh_incidencias')->where('estatus', 'REGISTRADA')->update(['estatus' => 'AUTORIZADA']);
    }

    public function down(): void
    {
        DB::table('fh_incidencias')->whereIn('estatus', ['AUTORIZADA', 'POR_AUTORIZAR'])->update(['estatus' => 'REGISTRADA']);
        DB::table('fh_incidencias')->where('estatus', 'RECHAZADA')->update(['estatus' => 'CANCELADA']);
        Schema::table('fh_incidencias', function (Blueprint $table) {
            $table->string('estatus', 15)->default('REGISTRADA')->change();
        });
        Schema::table('fh_autorizaciones', function (Blueprint $table) {
            $table->dropIndex(['id_rol', 'estatus']);
            $table->dropConstrainedForeignId('id_empresa');
            $table->dropConstrainedForeignId('id_rol');
        });
    }
};
