<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega los datos que pide el informe de matriculados de los entes de control y que la
     * matrícula no capturaba: situación ocupacional (catálogo), nivel Sisbén y las marcas de
     * multiculturalidad que no son una identidad cultural (desplazado, frontera, cabeza de familia, reinsertado).
     */
    public function up(): void
    {
        Schema::table('matriculas', function (Blueprint $table) {
            $table->string('situacion_ocupacional', 2)->nullable()->after('ocupacion')
                ->comment('situación ocupacional (catálogo Matricula::SITUACIONES_OCUPACIONALES); la columna ocupacion queda como texto libre');
            $table->unsignedTinyInteger('nivel_sisben')->nullable()->after('regimen_salud')
                ->comment('nivel Sisbén (catálogo Matricula::NIVELES_SISBEN)');
            $table->boolean('desplazado')->default(false)->after('multiculturalidad')
                ->comment('población desplazada');
            $table->boolean('poblacion_frontera')->default(false)->after('desplazado')
                ->comment('población de frontera');
            $table->boolean('cabeza_familia')->default(false)->after('poblacion_frontera')
                ->comment('cabeza de familia');
            $table->boolean('reinsertado')->default(false)->after('cabeza_familia')
                ->comment('población reinsertada');
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::table('matriculas', function (Blueprint $table) {
            $table->dropColumn(['situacion_ocupacional', 'nivel_sisben', 'desplazado', 'poblacion_frontera', 'cabeza_familia', 'reinsertado']);
        });
    }
};
