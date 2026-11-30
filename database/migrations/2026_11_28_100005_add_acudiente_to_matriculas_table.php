<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Datos del acudiente de los estudiantes menores de edad. El nombre, el teléfono y
     * el correo del acudiente reutilizan los del contacto de emergencia
     * (`nombre_contacto`, `telefono_contacto`, `correo_contacto`).
     */
    public function up(): void
    {
        Schema::table('matriculas', function (Blueprint $table) {
            $table->string('acudiente_tipo_identificacion', 2)->nullable()->after('correo_contacto')
                ->comment('CC | CE | TI | RC | PA | OT');
            $table->string('acudiente_documento', 30)->nullable()->after('acudiente_tipo_identificacion');
            $table->string('acudiente_departamento_expedicion', 100)->nullable()->after('acudiente_documento');
            $table->string('acudiente_ciudad_expedicion', 100)->nullable()->after('acudiente_departamento_expedicion');
            $table->string('acudiente_parentesco', 50)->nullable()->after('acudiente_ciudad_expedicion')
                ->comment('Relación con el estudiante: madre, padre, tutor…');
            $table->string('acudiente_direccion', 255)->nullable()->after('acudiente_parentesco');
        });
    }

    public function down(): void
    {
        Schema::table('matriculas', function (Blueprint $table) {
            $table->dropColumn([
                'acudiente_tipo_identificacion',
                'acudiente_documento',
                'acudiente_departamento_expedicion',
                'acudiente_ciudad_expedicion',
                'acudiente_parentesco',
                'acudiente_direccion',
            ]);
        });
    }
};
