<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea el historial de cambios por campo. Solo se agregan filas: nunca se editan
     * ni se borran. Con él se reconstruye cómo era un dato en una fecha pasada.
     */
    public function up(): void
    {
        Schema::create('registro_cambios', function (Blueprint $table) {
            $table->id();
            $table->string('auditable_type', 150)->comment('Clase del registro que cambió');
            $table->unsignedBigInteger('auditable_id')->comment('Id del registro que cambió');
            $table->string('campo', 100)->comment('Atributo modificado');
            $table->longText('valor_anterior')->nullable();
            $table->longText('valor_nuevo')->nullable();
            $table->unsignedBigInteger('usuario_id')->nullable()->comment('Quién lo cambió; nulo si fue el sistema');
            $table->string('motivo', 255)->nullable()->comment('Razón del cambio (corrección de digitación, etc.)');
            $table->timestamp('created_at', 6)->useCurrent()->comment('Cuándo ocurrió el cambio');

            $table->index(['auditable_type', 'auditable_id', 'campo', 'created_at'], 'registro_cambios_busqueda');
            $table->index('usuario_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registro_cambios');
    }
};
