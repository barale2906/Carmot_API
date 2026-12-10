<?php

namespace Tests\Feature\Seeders;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifica que la siembra completa deje solo lo indispensable para operar el sistema.
 */
class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function siembra_los_datos_base_del_sistema(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, User::role('superusuario')->count());

        foreach (['roles', 'permissions', 'poblacions', 'conceptos_pago', 'bancos', 'tipo_aplazamientos', 'ld_tipos_movimiento', 'ld_impuestos', 'doc_tipos_documento', 'institutos'] as $tabla) {
            $this->assertDatabaseHas($tabla, []);
        }
    }

    /** @test */
    public function no_siembra_contenido_academico(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (['cursos', 'modulos', 'topicos', 'temas'] as $tabla) {
            $this->assertDatabaseCount($tabla, 0);
        }
    }
}
