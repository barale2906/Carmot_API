<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla inv_solicitud_compra_items: cada renglón del formato de
     * solicitud. Un ítem apunta a un producto del catálogo de inventario o a
     * un producto alterno (nunca a ambos). Al aprobar un ítem de inventario se
     * enlaza la orden de compra que lo origina.
     */
    public function up(): void
    {
        Schema::create('inv_solicitud_compra_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('solicitud_id')
                ->constrained('inv_solicitudes_compra')
                ->onDelete('cascade');

            $table->foreignId('producto_id')
                ->nullable()
                ->constrained('inv_productos')
                ->onDelete('restrict');

            $table->foreignId('producto_alterno_id')
                ->nullable()
                ->constrained('inv_productos_alternos')
                ->onDelete('restrict');

            $table->unsignedInteger('cantidad');
            $table->text('detalle')->nullable()->comment('Especificaciones del elemento (referencia, foto adjunta, etc.)');
            $table->string('aplicacion', 255)->nullable()->comment('Vehículo, motor o práctica donde se usará');
            $table->text('justificacion')->nullable()->comment('Para qué se pide; obligatoria en productos alternos');
            $table->text('enlace_referencia')->nullable()->comment('Link o lugar de compra de referencia');

            $table->enum('status', ['pendiente', 'aprobado', 'rechazado'])->default('pendiente');
            $table->unsignedInteger('cantidad_aprobada')->nullable();
            $table->text('observacion_decision')->nullable();
            $table->foreignId('decidido_por')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('decidido_en')->nullable();

            $table->foreignId('orden_compra_id')
                ->nullable()
                ->constrained('inv_ordenes_compra')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(['solicitud_id', 'status'], 'idx_inv_sci_solicitud_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_solicitud_compra_items');
    }
};
