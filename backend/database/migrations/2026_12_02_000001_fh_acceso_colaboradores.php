<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acceso propio al sistema (02/12/2026): usuario + contraseña para quien no entra desde Arjion
 * (por ejemplo, quien se da de alta desde una requisición). La entrada con ?id= de Arjion sigue igual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fh_colaboradores', function (Blueprint $table) {
            $table->string('password')->nullable()->after('usuario');
            $table->boolean('debe_cambiar_password')->default(false)->after('password');
            $table->timestamp('password_actualizado_at')->nullable()->after('debe_cambiar_password');
            $table->timestamp('ultimo_acceso_at')->nullable()->after('password_actualizado_at');
        });
    }

    public function down(): void
    {
        Schema::table('fh_colaboradores', function (Blueprint $table) {
            $table->dropColumn(['password', 'debe_cambiar_password', 'password_actualizado_at', 'ultimo_acceso_at']);
        });
    }
};
