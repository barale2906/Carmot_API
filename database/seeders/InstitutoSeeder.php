<?php

namespace Database\Seeders;

use App\Models\Configuracion\Instituto;
use Illuminate\Database\Seeder;

/**
 * Crea el instituto inicial con los valores de INSTITUTO_* del .env.
 * Solo actúa si todavía no hay ningún instituto, así que es seguro correrlo varias veces.
 *
 * Ejecutar con: php artisan db:seed --class=InstitutoSeeder
 */
class InstitutoSeeder extends Seeder
{
    /**
     * Ejecuta el seeder.
     */
    public function run(): void
    {
        if (Instituto::withTrashed()->exists()) {
            return;
        }

        $datos = config('documentacion.instituto');

        // El NIT del .env puede traer el dígito de verificación ("1.048.849.874-0").
        [$nit, $dv] = array_pad(explode('-', (string) $datos['nit'], 2), 2, null);

        Instituto::create([
            'razon_social' => $datos['nombre'],
            'nombre_comercial' => $datos['nombre'],
            'nit' => $nit,
            'digito_verificacion' => $dv,
            'direccion' => $datos['direccion'] ?: null,
            'telefono' => $datos['telefono'] ?: null,
            'status' => 1,
        ]);
    }
}
