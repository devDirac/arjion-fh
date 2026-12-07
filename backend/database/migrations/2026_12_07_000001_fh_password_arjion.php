<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migración de usuarios de Arjion (07/12/2026): se guarda la contraseña de Arjion (MD5) para que cada quien
 * pueda entrar con la que ya usa. En su primer ingreso se cambia a bcrypt y este campo se borra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fh_colaboradores', function (Blueprint $table) {
            $table->string('password_legacy', 64)->nullable()->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('fh_colaboradores', function (Blueprint $table) {
            $table->dropColumn('password_legacy');
        });
    }
};
