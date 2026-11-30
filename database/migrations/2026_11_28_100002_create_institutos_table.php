<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla institutos: los datos institucionales que se imprimen en los
     * documentos legales (antes vivían en el .env). Solo una fila está activa a la vez.
     */
    public function up(): void
    {
        Schema::create('institutos', function (Blueprint $table) {
            $table->id();
            $table->string('razon_social', 255)->comment('Razón social registrada');
            $table->string('nombre_comercial', 255)->comment('Nombre con el que se da a conocer');
            $table->string('nit', 20)->comment('NIT sin dígito de verificación');
            $table->string('digito_verificacion', 1)->nullable()->comment('Dígito de verificación del NIT');
            $table->unsignedBigInteger('poblacion_id')->nullable()->comment('Ciudad del domicilio principal');
            $table->foreign('poblacion_id')->references('id')->on('poblacions');
            $table->string('direccion', 255)->nullable()->comment('Dirección del domicilio principal');
            $table->string('telefono', 50)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('sitio_web', 255)->nullable();
            $table->string('resolucion_numero', 100)->nullable()->comment('Resolución de la licencia de funcionamiento');
            $table->date('resolucion_fecha')->nullable();
            $table->string('resolucion_entidad', 255)->nullable()->comment('Entidad que expidió la resolución');
            $table->string('logo_path', 255)->nullable()->comment('Logo para el encabezado de los documentos');
            $table->integer('status')->default(1)->comment('0=Inactivo, 1=Activo (solo uno a la vez)');
            $table->softDeletes();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institutos');
    }
};
