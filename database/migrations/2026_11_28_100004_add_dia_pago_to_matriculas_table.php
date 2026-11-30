<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Guarda el día de pago al matricular. Antes se calculaba siempre de la cartera
     * vigente, y un aplazamiento o un acuerdo de pago cambiaba el día que muestra
     * el contrato ya firmado. Las matrículas anteriores quedan en nulo y siguen
     * calculándose de la cartera.
     */
    public function up(): void
    {
        Schema::table('matriculas', function (Blueprint $table) {
            $table->unsignedTinyInteger('dia_pago')->nullable()->after('numero_cuotas')
                ->comment('Día del mes en que vencen las mensualidades, fijado al matricular');
        });
    }

    public function down(): void
    {
        Schema::table('matriculas', function (Blueprint $table) {
            $table->dropColumn('dia_pago');
        });
    }
};
