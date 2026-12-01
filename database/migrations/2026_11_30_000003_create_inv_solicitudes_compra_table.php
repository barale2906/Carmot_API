<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla inv_solicitudes_compra: cabecera del formato de solicitud de
     * insumos (sede, programa, instructor y fecha).
     *
     * Flujo: borrador → pendiente → resuelta | cancelada
     */
    public function up(): void
    {
        Schema::create('inv_solicitudes_compra', function (Blueprint $table) {
            $table->id();

            $table->foreignId('sede_id')
                ->constrained('sedes')
                ->onDelete('restrict');

            $table->foreignId('curso_id')
                ->nullable()
                ->constrained('cursos')
                ->nullOnDelete();

            $table->foreignId('solicitante_id')
                ->constrained('users')
                ->onDelete('restrict');

            $table->date('fecha_solicitud');

            $table->enum('status', ['borrador', 'pendiente', 'resuelta', 'cancelada'])
                ->default('borrador');

            $table->text('observaciones')->nullable();

            $table->timestamps();

            $table->index(['status', 'sede_id'], 'idx_inv_sc_status_sede');
            $table->index(['solicitante_id', 'status'], 'idx_inv_sc_solicitante_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_solicitudes_compra');
    }
};
