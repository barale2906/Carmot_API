<?php

namespace Tests\Feature\Api\Inventarios;

use App\Models\Inventarios\InvProductoAlterno;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Pruebas Feature del CRUD de productos alternos (compras ocasionales).
 */
class InvProductoAlternoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permisos = ['inv_productosAlternos', 'inv_productosAlternosCrear', 'inv_productosAlternosEditar', 'inv_productosAlternosInactivar'];
        foreach ($permisos as $permiso) {
            Permission::create(['name' => $permiso, 'descripcion' => $permiso]);
        }

        $this->admin = User::factory()->create();
        $this->admin->givePermissionTo($permisos);
    }

    /** @test */
    public function index_lista_y_filtra_por_grupo_y_busqueda(): void
    {
        InvProductoAlterno::factory()->create(['nombre' => 'Bobina de ignición', 'grupo' => 'repuesto']);
        InvProductoAlterno::factory()->create(['nombre' => 'Kit de empalme', 'grupo' => 'herramienta']);

        $this->actingAs($this->admin)
            ->getJson(route('inv-productos-alternos.index', ['grupo' => 'repuesto']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonStructure(['meta' => ['current_page', 'total']]);

        $this->actingAs($this->admin)
            ->getJson(route('inv-productos-alternos.index', ['search' => 'empalme']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Kit de empalme');
    }

    /** @test */
    public function activos_excluye_inactivos(): void
    {
        InvProductoAlterno::factory()->create();
        InvProductoAlterno::factory()->inactivo()->create();

        $this->actingAs($this->admin)
            ->getJson(route('inv-productos-alternos.activos'))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    /** @test */
    public function store_crea_producto_con_lugares_de_compra(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('inv-productos-alternos.store'), [
                'nombre' => 'Sockets tipo banana',
                'grupo' => 'insumo',
                'precio_estimado' => 35000,
                'fuentes_compra' => [['lugar' => 'Mercado Libre', 'url' => 'https://www.mercadolibre.com.co/x']],
            ])
            ->assertCreated()
            ->assertJsonPath('data.grupo', 'insumo')
            ->assertJsonPath('data.fuentes_compra.0.lugar', 'Mercado Libre')
            ->assertJsonPath('data.status', 1);

        $this->assertDatabaseHas('inv_productos_alternos', ['nombre' => 'Sockets tipo banana']);
    }

    /** @test */
    public function store_valida_campos(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('inv-productos-alternos.store'), [
                'grupo' => 'otro',
                'fuentes_compra' => [['url' => 'no-es-url']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre', 'grupo', 'fuentes_compra.0.lugar', 'fuentes_compra.0.url']);
    }

    /** @test */
    public function update_modifica_solo_los_campos_enviados(): void
    {
        $producto = InvProductoAlterno::factory()->create(['nombre' => 'Original', 'grupo' => 'repuesto']);

        $this->actingAs($this->admin)
            ->putJson(route('inv-productos-alternos.update', $producto), ['precio_estimado' => 1200])
            ->assertOk();

        $producto->refresh();
        $this->assertSame('Original', $producto->nombre);
        $this->assertSame('1200.00', $producto->precio_estimado);
    }

    /** @test */
    public function show_devuelve_el_producto(): void
    {
        $producto = InvProductoAlterno::factory()->create();

        $this->actingAs($this->admin)
            ->getJson(route('inv-productos-alternos.show', $producto))
            ->assertOk()
            ->assertJsonPath('data.id', $producto->id);
    }

    /** @test */
    public function destroy_restore_y_force_delete(): void
    {
        $producto = InvProductoAlterno::factory()->create();

        $this->actingAs($this->admin)->deleteJson(route('inv-productos-alternos.destroy', $producto))->assertOk();
        $this->assertSoftDeleted($producto);

        $this->actingAs($this->admin)
            ->getJson(route('inv-productos-alternos.trashed'))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->admin)->postJson(route('inv-productos-alternos.restore', $producto->id))->assertOk();
        $this->assertNotSoftDeleted($producto);

        $producto->delete();
        $this->actingAs($this->admin)->deleteJson(route('inv-productos-alternos.force-delete', $producto->id))->assertOk();
        $this->assertDatabaseMissing('inv_productos_alternos', ['id' => $producto->id]);
    }

    /** @test */
    public function restore_de_un_producto_inexistente_devuelve_404(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('inv-productos-alternos.restore', 999))
            ->assertNotFound();
    }

    /** @test */
    public function deniega_sin_permisos(): void
    {
        $sinPermiso = User::factory()->create();
        $producto = InvProductoAlterno::factory()->create();

        $this->actingAs($sinPermiso)->getJson(route('inv-productos-alternos.index'))->assertForbidden();
        $this->actingAs($sinPermiso)->postJson(route('inv-productos-alternos.store'), [])->assertForbidden();
        $this->actingAs($sinPermiso)->putJson(route('inv-productos-alternos.update', $producto), [])->assertForbidden();
        $this->actingAs($sinPermiso)->deleteJson(route('inv-productos-alternos.destroy', $producto))->assertForbidden();
    }
}
