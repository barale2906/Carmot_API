<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea el listado de firmantes aprobados del instituto (representante legal, profesores…)
     * que se eligen al armar una plantilla. La firma (trazos) y la huella (plantilla de
     * minucias) son opcionales y se guardan cifradas con la llave de config/firmas.php.
     * Una vez aprobado, el registro no se modifica: si cambia el cargo o la firma se crea uno
     * nuevo que lo reemplaza.
     */
    public function up(): void
    {
        Schema::create('doc_firmantes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 255)->comment('Nombre completo que se imprime');
            $table->string('tipo_identificacion', 2)->comment('CC | CE | TI | RC | PA | OT');
            $table->string('documento', 30);
            $table->string('cargo', 150)->comment('Representante legal, Docente, etc.');
            $table->unsignedBigInteger('user_id')->nullable()->comment('Usuario del sistema, si lo es');
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->longText('firma_codigo')->nullable()->comment('Trazos de la firma, cifrados (llave_id:base64)');
            $table->longText('huella_codigo')->nullable()->comment('Plantilla de minucias ISO/IEC 19794-2, cifrada');
            $table->string('huella_hash', 64)->nullable()->comment('SHA-256 de la plantilla: identifica la huella sin descifrarla');
            $table->string('huella_formato', 20)->nullable();
            $table->string('huella_dedo', 30)->nullable();
            $table->integer('status')->default(1)->comment('0=Inactivo, 1=En Proceso, 2=Aprobado');
            $table->unsignedBigInteger('aprobado_por')->nullable();
            $table->foreign('aprobado_por')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('aprobado_at')->nullable();
            $table->unsignedBigInteger('reemplaza_id')->nullable()->comment('Firmante al que sustituye');
            $table->foreign('reemplaza_id')->references('id')->on('doc_firmantes')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index('status');
            $table->index('documento');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_firmantes');
    }
};
