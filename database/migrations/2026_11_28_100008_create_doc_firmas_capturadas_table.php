<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Firmas y huellas capturadas con tableta y lector de huellas al matricular (estudiante,
     * acudiente). Se guardan como códigos cifrados —trazos de la firma y plantilla ISO/IEC
     * 19794-2 de la huella—, nunca como imagen. Volver a capturar un espacio revoca la anterior,
     * que queda en la tabla como historial. Cada descifrado se registra en doc_firma_accesos.
     */
    public function up(): void
    {
        Schema::create('doc_firmas_capturadas', function (Blueprint $table) {
            $table->id();
            $table->string('entidad_type', 150)->comment('Registro firmado (matrícula)');
            $table->unsignedBigInteger('entidad_id');
            $table->foreignId('tipo_documento_id')->constrained('doc_tipos_documento');
            $table->foreignId('plantilla_id')->constrained('doc_plantillas')->comment('Versión firmada');
            $table->string('clave_firma', 40)->comment('Espacio de firma de la plantilla');
            $table->string('rol', 20)->comment('Quién firmó: estudiante | acudiente');
            $table->longText('firma_codigo')->nullable()->comment('Trazos cifrados (llave_id:base64)');
            $table->longText('huella_codigo')->nullable()->comment('Plantilla de minucias cifrada');
            $table->string('huella_hash', 64)->nullable()->comment('SHA-256 de la plantilla: código corto del sello');
            $table->string('huella_formato', 20)->nullable();
            $table->string('huella_dedo', 30)->nullable();
            $table->string('hash_contenido', 64)->comment('SHA-256 del contenido firmado, para detectar cambios posteriores');
            $table->unsignedBigInteger('consentimiento_id')->nullable()->comment('Captura de la autorización de datos biométricos');
            $table->foreign('consentimiento_id')->references('id')->on('doc_firmas_capturadas');
            $table->string('dispositivo_firma', 100)->nullable();
            $table->string('dispositivo_huella', 100)->nullable();
            $table->string('ip', 45)->nullable();
            $table->unsignedBigInteger('capturado_por')->nullable();
            $table->foreign('capturado_por')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('revocada_at')->nullable();
            $table->unsignedBigInteger('revocada_por')->nullable();
            $table->foreign('revocada_por')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['entidad_type', 'entidad_id', 'tipo_documento_id', 'clave_firma', 'revocada_at'], 'doc_firmas_capturadas_busqueda');
        });

        Schema::create('doc_firma_accesos', function (Blueprint $table) {
            $table->id();
            $table->string('origen_type', 150)->comment('DocFirmaCapturada o DocFirmante descifrado');
            $table->unsignedBigInteger('origen_id');
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->string('accion', 20)->comment('render');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['origen_type', 'origen_id']);
            $table->index('usuario_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_firma_accesos');
        Schema::dropIfExists('doc_firmas_capturadas');
    }
};
