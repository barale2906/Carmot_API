<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega el título impreso del documento a cada versión de plantilla.
     *
     * El título es parte del diseño de la plantilla: una hoja de matrícula se titula
     * siempre "Hoja de matrícula", sea cual sea su versión. El nombre de la versión
     * ("Contrato 2026") queda como etiqueta interna y no se imprime.
     */
    public function up(): void
    {
        Schema::table('doc_plantillas', function (Blueprint $table) {
            $table->string('titulo', 255)->nullable()->after('nombre')
                ->comment('Título impreso del documento; si es nulo se usa el nombre del tipo de documento');
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::table('doc_plantillas', function (Blueprint $table) {
            $table->dropColumn('titulo');
        });
    }
};
