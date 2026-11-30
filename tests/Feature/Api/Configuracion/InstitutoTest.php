<?php

namespace Tests\Feature\Api\Configuracion;

use App\Models\Configuracion\Instituto;
use App\Models\Configuracion\Poblacion;
use App\Models\User;
use Database\Seeders\InstitutoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Pruebas Feature para los datos institucionales (Configuración → Instituto).
 */
class InstitutoTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['co_institutos', 'co_institutosCrear', 'co_institutosEditar', 'co_institutosInactivar'] as $permiso) {
            Permission::create(['name' => $permiso, 'descripcion' => $permiso]);
        }

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo(['co_institutos', 'co_institutosCrear', 'co_institutosEditar', 'co_institutosInactivar']);
    }

    /** @return array<string, mixed> */
    private function payload(array $extra = []): array
    {
        return array_merge([
            'razon_social' => 'Centro de Capacitaciones CARMOT S.A.S.',
            'nombre_comercial' => 'CARMOT',
            'nit' => '900123456',
            'digito_verificacion' => '7',
        ], $extra);
    }

    /** @test */
    public function index_lista_paginado_y_filtra_por_busqueda(): void
    {
        Instituto::factory()->create(['razon_social' => 'Alfa S.A.S.', 'status' => 0]);
        Instituto::factory()->create(['razon_social' => 'Beta S.A.S.']);

        $this->actingAs($this->usuario)
            ->getJson(route('institutos.index', ['search' => 'beta']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.razon_social', 'Beta S.A.S.')
            ->assertJsonStructure(['meta' => ['current_page', 'last_page', 'per_page', 'total']]);
    }

    /** @test */
    public function index_filtra_por_estado(): void
    {
        Instituto::factory()->create(['status' => 0]);
        Instituto::factory()->create(['status' => 1]);

        $this->actingAs($this->usuario)
            ->getJson(route('institutos.index', ['status' => 0]))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    /** @test */
    public function index_deniega_sin_permiso(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route('institutos.index'))
            ->assertForbidden();
    }

    /** @test */
    public function store_crea_el_instituto_con_nit_completo_y_ciudad(): void
    {
        $poblacion = Poblacion::factory()->create();

        $this->actingAs($this->usuario)
            ->postJson(route('institutos.store'), $this->payload([
                'poblacion_id' => $poblacion->id,
                'resolucion_numero' => '1234',
                'resolucion_fecha' => '2020-05-10',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.nit_completo', '900123456-7')
            ->assertJsonPath('data.poblacion.id', $poblacion->id)
            ->assertJsonPath('data.resolucion_fecha', '2020-05-10')
            ->assertJsonPath('data.status', 1);

        $this->assertDatabaseHas('institutos', ['nit' => '900123456']);
    }

    /** @test */
    public function store_valida_campos_obligatorios_y_formato(): void
    {
        $this->actingAs($this->usuario)
            ->postJson(route('institutos.store'), ['email' => 'no-es-correo', 'digito_verificacion' => '12'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['razon_social', 'nombre_comercial', 'nit', 'email', 'digito_verificacion']);
    }

    /** @test */
    public function store_rechaza_nit_duplicado_y_ciudad_inexistente(): void
    {
        Instituto::factory()->create(['nit' => '900123456']);

        $this->actingAs($this->usuario)
            ->postJson(route('institutos.store'), $this->payload(['poblacion_id' => 999999]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nit', 'poblacion_id']);
    }

    /** @test */
    public function store_deniega_sin_permiso(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('institutos.store'), $this->payload())
            ->assertForbidden();
    }

    /** @test */
    public function al_activar_un_instituto_los_demas_quedan_inactivos(): void
    {
        $anterior = Instituto::factory()->create(['status' => 1]);

        $this->actingAs($this->usuario)
            ->postJson(route('institutos.store'), $this->payload())
            ->assertCreated();

        $this->assertSame(0, $anterior->fresh()->status);
        $this->assertSame(1, Instituto::vigente()->count());
    }

    /** @test */
    public function update_reactivar_un_instituto_desactiva_el_vigente(): void
    {
        $vigente = Instituto::factory()->create(['status' => 1]);
        $viejo = Instituto::factory()->create(['status' => 0]);

        $this->actingAs($this->usuario)
            ->putJson(route('institutos.update', $viejo), ['status' => 1])
            ->assertOk();

        $this->assertSame(0, $vigente->fresh()->status);
        $this->assertSame(1, $viejo->fresh()->status);
    }

    /** @test */
    public function update_modifica_datos_y_permite_conservar_el_mismo_nit(): void
    {
        $instituto = Instituto::factory()->create(['nit' => '900111222']);

        $this->actingAs($this->usuario)
            ->putJson(route('institutos.update', $instituto), ['nit' => '900111222', 'telefono' => '6015551234'])
            ->assertOk()
            ->assertJsonPath('data.telefono', '6015551234');
    }

    /** @test */
    public function update_rechaza_el_nit_de_otro_instituto(): void
    {
        Instituto::factory()->create(['nit' => '900111222']);
        $otro = Instituto::factory()->create(['nit' => '900333444', 'status' => 0]);

        $this->actingAs($this->usuario)
            ->putJson(route('institutos.update', $otro), ['nit' => '900111222'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nit']);
    }

    /** @test */
    public function update_deniega_sin_permiso(): void
    {
        $instituto = Instituto::factory()->create();
        $sinEditar = User::factory()->create();
        $sinEditar->givePermissionTo('co_institutos');

        $this->actingAs($sinEditar)
            ->putJson(route('institutos.update', $instituto), ['telefono' => '1'])
            ->assertForbidden();
    }

    /** @test */
    public function vigente_devuelve_el_activo_o_nulo(): void
    {
        $this->actingAs($this->usuario)
            ->getJson(route('institutos.vigente'))
            ->assertOk()
            ->assertJsonPath('data', null);

        $activo = Instituto::factory()->create();
        Instituto::factory()->create(['status' => 0]);

        $this->actingAs($this->usuario)
            ->getJson(route('institutos.vigente'))
            ->assertJsonPath('data.id', $activo->id);
    }

    /** @test */
    public function show_devuelve_el_instituto(): void
    {
        $instituto = Instituto::factory()->create();

        $this->actingAs($this->usuario)
            ->getJson(route('institutos.show', $instituto))
            ->assertOk()
            ->assertJsonPath('data.id', $instituto->id);
    }

    /** @test */
    public function destroy_no_permite_eliminar_el_instituto_activo(): void
    {
        $activo = Instituto::factory()->create(['status' => 1]);

        $this->actingAs($this->usuario)
            ->deleteJson(route('institutos.destroy', $activo))
            ->assertUnprocessable();

        $this->assertNotSoftDeleted('institutos', ['id' => $activo->id]);
    }

    /** @test */
    public function destroy_restore_y_trashed_funcionan_con_un_instituto_inactivo(): void
    {
        $inactivo = Instituto::factory()->create(['status' => 0]);

        $this->actingAs($this->usuario)
            ->deleteJson(route('institutos.destroy', $inactivo))
            ->assertOk();
        $this->assertSoftDeleted('institutos', ['id' => $inactivo->id]);

        $this->actingAs($this->usuario)
            ->getJson(route('institutos.trashed'))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->usuario)
            ->postJson(route('institutos.restore', $inactivo->id))
            ->assertOk();
        $this->assertNotSoftDeleted('institutos', ['id' => $inactivo->id]);
    }

    /** @test */
    public function destroy_deniega_sin_permiso(): void
    {
        $inactivo = Instituto::factory()->create(['status' => 0]);

        $this->actingAs(User::factory()->create())
            ->deleteJson(route('institutos.destroy', $inactivo))
            ->assertForbidden();
    }

    /** @test */
    public function filters_devuelve_las_opciones_de_estado(): void
    {
        $this->actingAs($this->usuario)
            ->getJson(route('institutos.filters'))
            ->assertOk()
            ->assertJsonStructure(['data' => ['status']]);
    }

    /** @test */
    public function el_seeder_crea_el_instituto_desde_el_env_y_no_duplica(): void
    {
        config(['documentacion.instituto' => [
            'nombre' => 'Instituto del Env', 'nit' => '1.048.849.874-0', 'direccion' => 'Calle 1', 'telefono' => '',
        ]]);

        $this->seed(InstitutoSeeder::class);
        $this->seed(InstitutoSeeder::class);

        $this->assertSame(1, Instituto::count());
        $instituto = Instituto::first();
        $this->assertSame('Instituto del Env', $instituto->nombre_comercial);
        $this->assertSame('1.048.849.874', $instituto->nit);
        $this->assertSame('0', $instituto->digito_verificacion);
        $this->assertNull($instituto->telefono);
    }
}
