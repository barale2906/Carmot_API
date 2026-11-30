<?php

namespace Tests\Feature\Api\Academico;

use App\Models\Academico\Ciclo;
use App\Models\Academico\Matricula;
use App\Models\Financiero\Cartera\Cartera;
use App\Models\Financiero\Lp\LpPrecioProducto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Historial de cambios de la matrícula y día de pago fijado al matricular.
 */
class MatriculaHistorialCambiosTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['aca_matriculas', 'aca_matriculaEditar'] as $permiso) {
            Permission::create(['name' => $permiso, 'descripcion' => $permiso]);
        }

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo(['aca_matriculas', 'aca_matriculaEditar']);
    }

    /** @test */
    public function el_historial_lista_los_cambios_con_usuario_y_motivo(): void
    {
        $matricula = Matricula::factory()->create(['direccion' => 'Calle 1', 'celular' => '3001111111', 'status' => 0]);

        $this->actingAs($this->usuario)
            ->putJson(route('matriculas.update', $matricula), [
                'direccion' => 'Calle 2',
                'motivo_cambio' => 'Corrección de digitación',
            ])
            ->assertOk();

        $this->actingAs($this->usuario)
            ->getJson(route('matriculas.historial-cambios', $matricula))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.campo', 'direccion')
            ->assertJsonPath('data.0.valor_anterior', 'Calle 1')
            ->assertJsonPath('data.0.valor_nuevo', 'Calle 2')
            ->assertJsonPath('data.0.motivo', 'Corrección de digitación')
            ->assertJsonPath('data.0.usuario.id', $this->usuario->id)
            ->assertJsonStructure(['meta' => ['current_page', 'last_page', 'per_page', 'total']]);
    }

    /** @test */
    public function el_historial_se_filtra_por_campo(): void
    {
        $matricula = Matricula::factory()->create(['direccion' => 'Calle 1', 'celular' => '3001111111', 'status' => 0]);
        $matricula->update(['direccion' => 'Calle 2', 'celular' => '3002222222']);

        $this->actingAs($this->usuario)
            ->getJson(route('matriculas.historial-cambios', ['matricula' => $matricula, 'campo' => 'celular']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.campo', 'celular');
    }

    /** @test */
    public function el_historial_de_otra_matricula_no_se_mezcla(): void
    {
        $a = Matricula::factory()->create(['direccion' => 'A1', 'status' => 0]);
        $b = Matricula::factory()->create(['direccion' => 'B1', 'status' => 0]);
        $a->update(['direccion' => 'A2']);

        $this->actingAs($this->usuario)
            ->getJson(route('matriculas.historial-cambios', $b))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    /** @test */
    public function el_historial_deniega_sin_permiso(): void
    {
        $matricula = Matricula::factory()->create(['status' => 0]);

        $this->actingAs(User::factory()->create())
            ->getJson(route('matriculas.historial-cambios', $matricula))
            ->assertForbidden();
    }

    /** @test */
    public function el_motivo_del_cambio_se_valida(): void
    {
        $matricula = Matricula::factory()->create(['status' => 0]);

        $this->actingAs($this->usuario)
            ->putJson(route('matriculas.update', $matricula), ['motivo_cambio' => str_repeat('x', 300)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['motivo_cambio']);
    }

    // ─── Día de pago fijado al matricular ─────────────────────────────────────

    /**
     * Matrícula activa con plan a cuotas: el ciclo inicia el día 10, así que las cuotas vencen el 10.
     */
    private function matriculaConPlan(): Matricula
    {
        $lp = LpPrecioProducto::factory()->financiable()->conValores(
            precioContado: 1600000,
            precioTotal: 1200000,
            matricula: 400000,
            numeroCuotas: 3
        )->create();
        $ciclo = Ciclo::factory()->create(['fecha_inicio' => '2026-09-10']);

        return Matricula::factory()->create([
            'lp_precio_producto_id' => $lp->id,
            'ciclo_id' => $ciclo->id,
            'fecha_matricula' => '2026-06-30',
            'status' => 1,
        ]);
    }

    /** @test */
    public function al_generar_la_cartera_se_guarda_el_dia_de_pago(): void
    {
        $matricula = $this->matriculaConPlan();

        $this->assertDatabaseHas('matriculas', ['id' => $matricula->id, 'dia_pago' => 10]);
        $this->assertSame(10, $matricula->fresh()->dia_pago);
    }

    /** @test */
    public function el_dia_de_pago_guardado_no_cambia_con_la_cartera(): void
    {
        $matricula = $this->matriculaConPlan()->fresh();

        // Un aplazamiento reprograma las cuotas pendientes al día 25.
        Cartera::where('matricula_id', $matricula->id)->where('numero_cuota', '>=', 1)
            ->get()
            ->each(fn (Cartera $cuota) => $cuota->update(['fecha_vencimiento' => $cuota->fecha_vencimiento->copy()->day(25)]));

        $matricula = $matricula->fresh();

        $this->assertSame(25, $matricula->diaPagoVigente(), 'La cartera vigente sí cambió.');
        $this->assertSame(10, $matricula->dia_pago, 'Lo firmado al matricular no cambia.');
    }

    /** @test */
    public function sin_dia_guardado_se_calcula_de_la_cartera(): void
    {
        $matricula = $this->matriculaConPlan();
        Matricula::whereKey($matricula->id)->update(['dia_pago' => null]);

        $this->assertSame(10, $matricula->fresh()->dia_pago);
    }

    /** @test */
    public function una_matricula_de_contado_no_tiene_dia_de_pago(): void
    {
        $lp = LpPrecioProducto::factory()->noFinanciable()->create(['precio_contado' => 800000]);
        $matricula = Matricula::factory()->create(['lp_precio_producto_id' => $lp->id, 'status' => 1]);

        $this->assertNull($matricula->fresh()->dia_pago);
    }
}
