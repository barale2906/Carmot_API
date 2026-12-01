<?php

namespace Tests\Feature\Seeders;

use App\Models\User;
use Database\Seeders\AddInventariosSolicitudCompraPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Verifica que el seeder de solicitudes de compra asigne cada permiso a los roles
 * correctos: quien enseña solicita, coordinación decide.
 */
class AddInventariosSolicitudCompraPermissionsSeederTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function profesor_y_auxiliar_solicitan_pero_no_aprueban(): void
    {
        $this->seed(AddInventariosSolicitudCompraPermissionsSeeder::class);

        foreach (['profesor', 'auxiliar'] as $rol) {
            $role = Role::findByName($rol);
            $this->assertTrue($role->hasPermissionTo('inv_solicitudes'), "{$rol} sin inv_solicitudes");
            $this->assertTrue($role->hasPermissionTo('inv_solicitudesCrear'), "{$rol} sin inv_solicitudesCrear");
            $this->assertFalse($role->hasPermissionTo('inv_solicitudesAprobar'), "{$rol} no debe aprobar");
            $this->assertFalse($role->hasPermissionTo('inv_productosAlternos'), "{$rol} no administra productos alternos");
        }
    }

    /** @test */
    public function coordinador_aprueba_y_solo_superusuario_elimina_productos_alternos(): void
    {
        $this->seed(AddInventariosSolicitudCompraPermissionsSeeder::class);

        $coordinador = Role::findByName('coordinador');
        $this->assertTrue($coordinador->hasPermissionTo('inv_solicitudesAprobar'));
        $this->assertTrue($coordinador->hasPermissionTo('inv_productosAlternosCrear'));
        $this->assertFalse($coordinador->hasPermissionTo('inv_productosAlternosInactivar'));
        $this->assertTrue(Role::findByName('superusuario')->hasPermissionTo('inv_productosAlternosInactivar'));
    }

    /** @test */
    public function un_superusuario_de_instalacion_limpia_puede_listar_solicitudes(): void
    {
        $this->seed(AddInventariosSolicitudCompraPermissionsSeeder::class);

        $usuario = User::factory()->create();
        $usuario->assignRole('superusuario');

        $this->actingAs($usuario, 'sanctum')
            ->getJson('/api/inventarios/solicitudes-compra')
            ->assertOk();
    }

    /** @test */
    public function se_puede_ejecutar_varias_veces_sin_duplicar(): void
    {
        $this->seed(AddInventariosSolicitudCompraPermissionsSeeder::class);
        $this->seed(AddInventariosSolicitudCompraPermissionsSeeder::class);

        $this->assertSame(7, Permission::where('name', 'like', 'inv_solicitudes%')
            ->orWhere('name', 'like', 'inv_productosAlternos%')->count());
    }
}
