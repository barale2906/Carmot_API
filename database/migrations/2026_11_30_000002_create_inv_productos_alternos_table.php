<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla inv_productos_alternos: base de datos de productos que no
     * forman parte del catálogo de inventario porque se compran de forma
     * ocasional (repuestos, herramientas, insumos de clase). Se alimenta cuando
     * un solicitante registra un elemento nuevo en una solicitud de compra.
     */
    public function up(): void
    {
        Schema::create('inv_productos_alternos', function (Blueprint $table) {
            $table->id()->comment('Identificador único del producto alterno');
            $table->string('nombre', 255)->comment('Nombre del producto');
            $table->text('descripcion')->nullable()->comment('Descripción completa del elemento');
            $table->string('grupo', 20)->comment('Clasificación: repuesto, herramienta, insumo o consumible');
            $table->decimal('precio_estimado', 14, 2)->nullable()->comment('Precio de referencia para quien aprueba');
            $table->json('fuentes_compra')->nullable()->comment('Lugares donde se puede buscar y comprar: [{lugar, url}]');
            $table->tinyInteger('status')->default(1)->comment('Estado: 0=Inactivo, 1=Activo');

            $table->timestamps();
            $table->softDeletes();

            $table->index('nombre', 'idx_inv_palt_nombre');
            $table->index(['grupo', 'status'], 'idx_inv_palt_grupo_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_productos_alternos');
    }
};
