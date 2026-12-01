<?php

namespace Tests\Feature\Seeders;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Verifica que los superusuarios iniciales se creen sin depender de Faker
 * (dependencia de desarrollo ausente en producción con `composer install --no-dev`).
 */
class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function crea_los_dos_superusuarios_con_rol_y_contrasena(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(UserSeeder::class);

        foreach (['alexanderbarajas@gmail.com', 'danielnastar@gmail.com'] as $email) {
            $usuario = User::where('email', $email)->first();

            $this->assertNotNull($usuario, "Falta el usuario {$email}");
            $this->assertTrue($usuario->hasRole('superusuario'));
            $this->assertTrue(Hash::check('10203040', $usuario->password));
            $this->assertNotNull($usuario->email_verified_at);
        }
    }

    /** @test */
    public function no_usa_la_factory_de_usuarios(): void
    {
        $this->assertStringNotContainsString(
            'factory(',
            file_get_contents(database_path('seeders/UserSeeder.php'))
        );
    }
}
