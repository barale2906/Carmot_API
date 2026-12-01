<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Crea los superusuarios iniciales del sistema.
 *
 * No usa la factory de User: Faker es una dependencia de desarrollo y este seeder
 * debe poder correr en producción (`composer install --no-dev`).
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $superusuarios = [
            [
                'primer_nombre' => 'Ing Alexander',
                'segundo_nombre' => null,
                'primer_apellido' => 'Barajas',
                'segundo_apellido' => 'V',
                'email' => 'alexanderbarajas@gmail.com',
                'documento' => '10215300',
            ],
            [
                'primer_nombre' => 'Daniel',
                'segundo_nombre' => null,
                'primer_apellido' => 'Nastar',
                'segundo_apellido' => null,
                'email' => 'danielnastar@gmail.com',
                'documento' => '10215500',
            ],
        ];

        foreach ($superusuarios as $datos) {
            $usuario = new User($datos);
            $usuario->password = Hash::make('10203040');
            $usuario->email_verified_at = now();
            $usuario->save();
            $usuario->assignRole('superusuario');
        }
    }
}
