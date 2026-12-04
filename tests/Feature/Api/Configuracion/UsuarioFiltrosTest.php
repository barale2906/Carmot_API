<?php

namespace Tests\Feature\Api\Configuracion;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Los filtros y el listado de usuarios y grupos deben responder aunque falte un rol base
 * (p. ej. `profesor` eliminado o renombrado), para que el formulario siga cargando los roles.
 */
class UsuarioFiltrosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::create(['name' => 'co_users', 'descripcion' => 'ver usuarios']);
        Permission::create(['name' => 'aca_grupos', 'descripcion' => 'ver grupos']);
        Role::create(['name' => 'superusuario']);

        $this->admin = User::factory()->create();
        $this->admin->givePermissionTo('co_users', 'aca_grupos');
        $this->admin->assignRole('superusuario');
        $this->actingAs($this->admin);
    }

    /** @test */
    public function los_filtros_de_usuarios_cargan_los_roles_aunque_no_exista_el_rol_profesor(): void
    {
        Role::create(['name' => 'recepcion']);

        $this->getJson(route('users.filters'))
            ->assertOk()
            ->assertJsonCount(2, 'data.roles')
            ->assertJsonFragment(['name' => 'recepcion'])
            ->assertJsonCount(0, 'data.profesores');
    }

    /** @test */
    public function los_filtros_de_usuarios_listan_solo_a_los_profesores(): void
    {
        $profesor = $this->crearProfesor();

        $this->getJson(route('users.filters'))
            ->assertOk()
            ->assertJsonCount(1, 'data.profesores')
            ->assertJsonPath('data.profesores.0.id', $profesor->id);
    }

    /** @test */
    public function los_filtros_de_grupos_responden_aunque_no_exista_el_rol_profesor(): void
    {
        $this->getJson(route('grupos.filters'))
            ->assertOk()
            ->assertJsonCount(0, 'data.profesores');
    }

    /** @test */
    public function el_listado_se_filtra_por_rol_y_queda_vacio_si_el_rol_no_existe(): void
    {
        $profesor = $this->crearProfesor();

        $this->getJson(route('users.index', ['role' => User::ROL_PROFESOR]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $profesor->id);

        $this->getJson(route('users.index', ['role' => 'inexistente']))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    /** @test */
    public function el_listado_de_usuarios_exige_permiso(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson(route('users.index', ['role' => User::ROL_PROFESOR]))->assertForbidden();
    }

    private function crearProfesor(): User
    {
        Role::create(['name' => User::ROL_PROFESOR]);

        $profesor = User::factory()->create();
        $profesor->assignRole(User::ROL_PROFESOR);

        return $profesor;
    }
}
