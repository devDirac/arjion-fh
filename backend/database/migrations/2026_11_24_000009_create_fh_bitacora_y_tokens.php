<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fh_bitacora', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_colaborador')->nullable()->index(); // a quién afecta
            $table->string('entidad', 60);
            $table->unsignedBigInteger('id_entidad')->nullable();
            $table->string('accion', 40);
            $table->string('descripcion', 255)->nullable();
            $table->json('datos_anteriores')->nullable();
            $table->json('datos_nuevos')->nullable();
            $table->unsignedBigInteger('id_usuario')->nullable(); // quién lo hizo
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['entidad', 'id_entidad']);
        });

        // Tokens de Sanctum (el repo de Compras no versiona esta tabla)
        if (!Schema::hasTable('personal_access_tokens')) {
            Schema::create('personal_access_tokens', function (Blueprint $table) {
                $table->id();
                $table->morphs('tokenable');
                $table->text('name');
                $table->string('token', 64)->unique();
                $table->text('abilities')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fh_bitacora');
    }
};
