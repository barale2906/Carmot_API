<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Espacios de firma de una versión de plantilla: quién firma cada documento. Los espacios
     * de rol «funcionario» apuntan a un firmante aprobado; los de estudiante, acudiente o
     * contratante se capturan al matricular.
     */
    public function up(): void
    {
        Schema::create('doc_plantilla_firmas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plantilla_id')->constrained('doc_plantillas')->cascadeOnDelete();
            $table->string('clave', 40)->comment('firma_1, firma_2… usada en {{ firma.firma_1 }}');
            $table->string('etiqueta', 120)->comment('Representante legal, Estudiante…');
            $table->string('rol', 20)->comment('estudiante | acudiente | contratante | funcionario');
            $table->unsignedBigInteger('firmante_id')->nullable()->comment('Obligatorio si el rol es funcionario');
            $table->foreign('firmante_id')->references('id')->on('doc_firmantes');
            $table->boolean('con_huella')->default(false);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();

            $table->unique(['plantilla_id', 'clave'], 'uq_doc_plantilla_firma');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_plantilla_firmas');
    }
};
