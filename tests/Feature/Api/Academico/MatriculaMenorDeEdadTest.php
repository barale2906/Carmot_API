<?php

namespace Tests\Feature\Api\Academico;

use App\Models\Academico\Ciclo;
use App\Models\Academico\Curso;
use App\Models\Academico\Matricula;
use App\Models\Configuracion\Sede;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Estudiantes menores de edad: no firman los contratos, los firma su acudiente.
 */
class MatriculaMenorDeEdadTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['aca_matriculas', 'aca_matriculaCrear', 'aca_matriculaEditar'] as $permiso) {
            Permission::create(['name' => $permiso, 'descripcion' => $permiso]);
        }

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo(['aca_matriculas', 'aca_matriculaCrear', 'aca_matriculaEditar']);
    }

    /** @return array<string, mixed> */
    private function payload(array $extra = []): array
    {
        return array_merge([
            'sede_id' => Sede::factory()->create()->id,
            'curso_id' => Curso::factory()->create()->id,
            'ciclo_id' => Ciclo::factory()->create()->id,
            'estudiante_id' => User::factory()->create()->id,
            'matriculado_por_id' => $this->usuario->id,
            'comercial_id' => $this->usuario->id,
            'fecha_matricula' => '2026-06-10',
            'fecha_inicio' => '2026-06-11',
            'monto' => 500000,
        ], $extra);
    }

    /** @return array<string, mixed> */
    private function acudiente(array $extra = []): array
    {
        return array_merge([
            'nombre_contacto' => 'Marta Gómez',
            'telefono_contacto' => '3001234567',
            'correo_contacto' => 'marta@example.com',
            'acudiente_tipo_identificacion' => 'CC',
            'acudiente_documento' => '52111222',
            'acudiente_departamento_expedicion' => 'Cundinamarca',
            'acudiente_ciudad_expedicion' => 'Bogotá',
            'acudiente_parentesco' => 'Madre',
            'acudiente_direccion' => 'Calle 5 # 6-7',
        ], $extra);
    }

    private function crear(array $extra = [])
    {
        return $this->actingAs($this->usuario)->postJson(route('matriculas.store'), $this->payload($extra));
    }

    // ─── Edad el día de la matrícula ─────────────────────────────────────────

    /** @test */
    public function la_mayoria_de_edad_se_cumple_el_dia_del_cumpleanos_18(): void
    {
        $this->assertTrue(Matricula::esMenorDeEdadEn('2008-06-11', '2026-06-10'), '17 años y 364 días');
        $this->assertFalse(Matricula::esMenorDeEdadEn('2008-06-10', '2026-06-10'), '18 años cumplidos hoy');
        $this->assertFalse(Matricula::esMenorDeEdadEn('2000-01-01', '2026-06-10'));
    }

    /** @test */
    public function sin_fecha_de_nacimiento_se_trata_como_mayor_de_edad(): void
    {
        $this->assertFalse(Matricula::esMenorDeEdadEn(null, '2026-06-10'));
        $this->assertNull(Matricula::edadEn(null, '2026-06-10'));
        $this->assertNull(Matricula::edadEn('fecha-invalida', '2026-06-10'));
        $this->assertNull(Matricula::edadEn('2030-01-01', '2026-06-10'), 'Nacimiento posterior a la matrícula');
    }

    /** @test */
    public function la_edad_se_mide_el_dia_de_la_matricula_y_no_hoy(): void
    {
        $matricula = Matricula::factory()->make(['fecha_nacimiento' => '2010-01-01', 'fecha_matricula' => '2026-06-10']);

        $this->assertSame(16, $matricula->edad);
        $this->assertTrue($matricula->es_menor);

        $this->travelTo(Carbon::parse('2030-01-01'));
        $this->assertSame(16, $matricula->edad, 'No cambia con el paso del tiempo.');
    }

    // ─── Validación al crear ──────────────────────────────────────────────────

    /** @test */
    public function un_menor_sin_datos_del_acudiente_se_rechaza(): void
    {
        $this->crear(['fecha_nacimiento' => '2010-03-04'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'nombre_contacto', 'telefono_contacto', 'acudiente_tipo_identificacion',
                'acudiente_documento', 'acudiente_parentesco',
            ]);
    }

    /** @test */
    public function un_menor_con_acudiente_se_crea_y_guarda_sus_datos(): void
    {
        $this->crear(['fecha_nacimiento' => '2010-03-04'] + $this->acudiente())
            ->assertCreated()
            ->assertJsonPath('data.es_menor', true)
            ->assertJsonPath('data.edad', 16)
            ->assertJsonPath('data.acudiente_documento', '52111222')
            ->assertJsonPath('data.acudiente_parentesco', 'Madre');

        $this->assertDatabaseHas('matriculas', ['acudiente_documento' => '52111222', 'acudiente_ciudad_expedicion' => 'Bogotá']);
    }

    /** @test */
    public function un_mayor_de_edad_no_necesita_acudiente(): void
    {
        $this->crear(['fecha_nacimiento' => '1990-03-04'])
            ->assertCreated()
            ->assertJsonPath('data.es_menor', false);
    }

    /** @test */
    public function quien_cumple_18_el_dia_de_la_matricula_no_necesita_acudiente(): void
    {
        $this->crear(['fecha_nacimiento' => '2008-06-10'])->assertCreated();
        $this->crear(['fecha_nacimiento' => '2008-06-11'])->assertUnprocessable();
    }

    /** @test */
    public function sin_fecha_de_nacimiento_no_se_exige_acudiente(): void
    {
        $this->crear()->assertCreated();
    }

    /** @test */
    public function el_acudiente_valida_el_tipo_de_identificacion(): void
    {
        $this->crear(['fecha_nacimiento' => '1990-03-04', 'acudiente_tipo_identificacion' => 'XX'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['acudiente_tipo_identificacion']);
    }

    /** @test */
    public function validar_aplica_la_misma_regla_del_acudiente(): void
    {
        $datos = $this->payload(['fecha_nacimiento' => '2010-03-04']);

        $this->actingAs($this->usuario)->postJson(route('matriculas.validar'), $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['acudiente_documento']);

        $this->actingAs($this->usuario)->postJson(route('matriculas.validar'), $datos + $this->acudiente())
            ->assertOk();
    }

    // ─── Validación al editar ─────────────────────────────────────────────────

    /** @test */
    public function editar_un_dato_cualquiera_de_un_menor_con_acudiente_no_exige_reenviarlo(): void
    {
        $matricula = Matricula::factory()->create(
            ['fecha_nacimiento' => '2010-03-04', 'fecha_matricula' => '2026-06-10', 'status' => 0] + $this->acudiente()
        );

        $this->actingAs($this->usuario)
            ->putJson(route('matriculas.update', $matricula), ['direccion' => 'Otra calle'])
            ->assertOk();
    }

    /** @test */
    public function no_se_puede_dejar_a_un_menor_sin_acudiente_al_editar(): void
    {
        $matricula = Matricula::factory()->create(
            ['fecha_nacimiento' => '2010-03-04', 'fecha_matricula' => '2026-06-10', 'status' => 0] + $this->acudiente()
        );

        $this->actingAs($this->usuario)
            ->putJson(route('matriculas.update', $matricula), ['acudiente_documento' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['acudiente_documento']);
    }

    /** @test */
    public function corregir_la_fecha_de_nacimiento_a_menor_exige_acudiente(): void
    {
        $matricula = Matricula::factory()->create(
            ['fecha_nacimiento' => '1990-03-04', 'fecha_matricula' => '2026-06-10', 'status' => 0]
        );

        $this->actingAs($this->usuario)
            ->putJson(route('matriculas.update', $matricula), ['fecha_nacimiento' => '2010-03-04'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre_contacto', 'acudiente_documento']);

        $this->actingAs($this->usuario)
            ->putJson(route('matriculas.update', $matricula), ['fecha_nacimiento' => '2010-03-04'] + $this->acudiente())
            ->assertOk()
            ->assertJsonPath('data.es_menor', true);
    }

    // ─── El contratante ───────────────────────────────────────────────────────

    /** @test */
    public function el_contratante_de_un_mayor_es_el_estudiante(): void
    {
        $estudiante = User::factory()->create(['primer_nombre' => 'Luis', 'primer_apellido' => 'Rojas', 'documento' => '80123456']);
        $matricula = Matricula::factory()->make([
            'estudiante_id' => $estudiante->id, 'fecha_nacimiento' => '1990-01-01', 'fecha_matricula' => '2026-06-10',
            'tipo_identificacion' => 'CC', 'celular' => '3100000000', 'direccion' => 'Calle 1',
        ]);
        $matricula->setRelation('estudiante', $estudiante);

        $contratante = $matricula->contratante;

        $this->assertSame($estudiante->name, $contratante['nombre']);
        $this->assertSame('80123456', $contratante['documento']);
        $this->assertSame('Cédula de Ciudadanía', $contratante['tipo_identificacion']);
        $this->assertSame('3100000000', $contratante['telefono']);
        $this->assertSame('EL ESTUDIANTE', $contratante['rol']);
        $this->assertSame('', $contratante['aclaracion_menor']);
    }

    /** @test */
    public function el_contratante_de_un_menor_es_su_acudiente_con_la_aclaracion(): void
    {
        $estudiante = User::factory()->create(['primer_nombre' => 'Sofía', 'primer_apellido' => 'Rojas']);
        $matricula = Matricula::factory()->make(
            ['estudiante_id' => $estudiante->id, 'fecha_nacimiento' => '2010-03-04', 'fecha_matricula' => '2026-06-10'] + $this->acudiente()
        );
        $matricula->setRelation('estudiante', $estudiante);

        $contratante = $matricula->contratante;

        $this->assertSame('Marta Gómez', $contratante['nombre']);
        $this->assertSame('52111222', $contratante['documento']);
        $this->assertSame('Cédula de Ciudadanía', $contratante['tipo_identificacion']);
        $this->assertSame('Cundinamarca, Bogotá', $contratante['expedicion']);
        $this->assertSame('Madre', $contratante['parentesco']);
        $this->assertSame('EL ACUDIENTE, en representación de '.$estudiante->name, $contratante['rol']);
        $this->assertStringContainsString($estudiante->name.' es menor de edad (16 años', $contratante['aclaracion_menor']);
        $this->assertStringContainsString('Marta Gómez', $contratante['aclaracion_menor']);
        $this->assertStringContainsString('en calidad de Madre', $contratante['aclaracion_menor']);
    }
}
