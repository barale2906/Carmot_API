<?php

namespace Tests\Feature\Api\Academico;

use App\Models\Academico\Ciclo;
use App\Models\Academico\Curso;
use App\Models\Academico\Matricula;
use App\Models\Configuracion\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Datos que la matrícula captura para el informe de matriculados de los entes de control:
 * situación ocupacional, nivel Sisbén, marcas de población y los valores ampliados de los catálogos.
 */
class MatriculaDatosInformeTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['aca_matriculas' => 'ver', 'aca_matriculaCrear' => 'crear', 'aca_matriculaEditar' => 'editar'] as $name => $desc) {
            Permission::create(['name' => $name, 'descripcion' => "$desc matricula"]);
        }

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo(['aca_matriculas', 'aca_matriculaCrear', 'aca_matriculaEditar']);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'sede_id' => Sede::factory()->create()->id,
            'curso_id' => Curso::factory()->create()->id,
            'ciclo_id' => Ciclo::factory()->create()->id,
            'estudiante_id' => User::factory()->create()->id,
            'matriculado_por_id' => $this->usuario->id,
            'comercial_id' => $this->usuario->id,
            'fecha_matricula' => now()->format('Y-m-d'),
            'fecha_inicio' => now()->addDay()->format('Y-m-d'),
            'monto' => 500000,
        ], $overrides);
    }

    private function crear(array $overrides = [])
    {
        return $this->actingAs($this->usuario)->postJson(route('matriculas.store'), $this->payload($overrides));
    }

    /** @test */
    public function guarda_la_situacion_ocupacional_el_sisben_y_las_marcas_de_poblacion(): void
    {
        $this->crear([
            'ocupacion' => 'Electricista',
            'situacion_ocupacional' => 'IN',
            'regimen_salud' => 'SU',
            'nivel_sisben' => 5,
            'desplazado' => true,
            'poblacion_frontera' => true,
            'cabeza_familia' => true,
            'reinsertado' => false,
        ])->assertCreated()
            ->assertJsonPath('data.ocupacion', 'Electricista')
            ->assertJsonPath('data.situacion_ocupacional', 'IN')
            ->assertJsonPath('data.situacion_ocupacional_texto', 'Independiente')
            ->assertJsonPath('data.nivel_sisben', 5)
            ->assertJsonPath('data.nivel_sisben_texto', 'Sisbén V3 - Rango de 10% a 19%')
            ->assertJsonPath('data.desplazado', true)
            ->assertJsonPath('data.poblacion_frontera', true)
            ->assertJsonPath('data.cabeza_familia', true)
            ->assertJsonPath('data.reinsertado', false);
    }

    /** @test */
    public function las_marcas_de_poblacion_nacen_apagadas_y_los_demas_datos_son_opcionales(): void
    {
        $this->crear()->assertCreated()
            ->assertJsonPath('data.situacion_ocupacional', null)
            ->assertJsonPath('data.nivel_sisben', null)
            ->assertJsonPath('data.desplazado', false)
            ->assertJsonPath('data.poblacion_frontera', false)
            ->assertJsonPath('data.cabeza_familia', false)
            ->assertJsonPath('data.reinsertado', false);
    }

    /** @test */
    public function acepta_los_valores_ampliados_de_los_catalogos(): void
    {
        $this->crear([
            'tipo_identificacion' => 'PT',
            'genero' => 'N',
            'nivel_educacion' => 'ME',
            'discapacidad' => true,
            'tipo_discapacidad' => 'paralisis_cerebral',
        ])->assertCreated()
            ->assertJsonPath('data.tipo_identificacion_texto', 'Permiso por protección temporal')
            ->assertJsonPath('data.genero_texto', 'No binario')
            ->assertJsonPath('data.nivel_educacion_texto', 'Media')
            ->assertJsonPath('data.tipo_discapacidad_texto', 'Parálisis cerebral');
    }

    /** @test */
    public function acepta_genero_trans_y_nivel_sin_estudios(): void
    {
        $this->crear(['genero' => 'T', 'nivel_educacion' => 'SN'])->assertCreated()
            ->assertJsonPath('data.genero_texto', 'Trans')
            ->assertJsonPath('data.nivel_educacion_texto', 'Sin estudios');
    }

    /** @test */
    public function rechaza_valores_fuera_de_los_catalogos(): void
    {
        $this->crear(['situacion_ocupacional' => 'XX', 'nivel_sisben' => 14, 'desplazado' => 'tal vez'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['situacion_ocupacional', 'nivel_sisben', 'desplazado']);
    }

    /** @test */
    public function rechaza_el_nivel_sisben_cero(): void
    {
        $this->crear(['nivel_sisben' => 0])->assertUnprocessable()->assertJsonValidationErrors('nivel_sisben');
    }

    /** @test */
    public function actualiza_los_datos_del_informe(): void
    {
        $id = $this->crear(['desplazado' => true, 'situacion_ocupacional' => 'DE'])->assertCreated()->json('data.id');

        $this->actingAs($this->usuario)
            ->putJson(route('matriculas.update', $id), ['desplazado' => false, 'reinsertado' => true, 'situacion_ocupacional' => 'EM', 'nivel_sisben' => 2])
            ->assertOk()
            ->assertJsonPath('data.desplazado', false)
            ->assertJsonPath('data.reinsertado', true)
            ->assertJsonPath('data.situacion_ocupacional_texto', 'Empleado')
            ->assertJsonPath('data.nivel_sisben', 2);

        $this->actingAs($this->usuario)
            ->putJson(route('matriculas.update', $id), ['situacion_ocupacional' => 'ZZ', 'nivel_sisben' => 99])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['situacion_ocupacional', 'nivel_sisben']);
    }

    /** @test */
    public function la_actualizacion_sin_estos_campos_no_los_modifica(): void
    {
        $id = $this->crear(['cabeza_familia' => true, 'nivel_sisben' => 7])->assertCreated()->json('data.id');

        $this->actingAs($this->usuario)
            ->putJson(route('matriculas.update', $id), ['observaciones' => 'Sin cambios en el informe'])
            ->assertOk()
            ->assertJsonPath('data.cabeza_familia', true)
            ->assertJsonPath('data.nivel_sisben', 7);
    }

    /** @test */
    public function la_precarga_del_estudiante_incluye_los_datos_del_informe(): void
    {
        $estudiante = User::factory()->create();
        Matricula::factory()->conDatosPersonales()->create([
            'estudiante_id' => $estudiante->id,
            'situacion_ocupacional' => 'ES',
            'nivel_sisben' => 3,
            'desplazado' => true,
            'reinsertado' => true,
        ]);

        $this->actingAs($this->usuario)
            ->getJson(route('matriculas.precarga-estudiante', $estudiante->id))
            ->assertOk()
            ->assertJsonPath('data.situacion_ocupacional', 'ES')
            ->assertJsonPath('data.situacion_ocupacional_texto', 'Estudiante superior')
            ->assertJsonPath('data.nivel_sisben', 3)
            ->assertJsonPath('data.desplazado', true)
            ->assertJsonPath('data.reinsertado', true)
            ->assertJsonPath('data.cabeza_familia', false);
    }

    /** @test */
    public function el_catalogo_de_filtros_incluye_los_nuevos_catalogos(): void
    {
        $this->actingAs($this->usuario)
            ->getJson(route('matriculas.filters'))
            ->assertOk()
            ->assertJsonPath('data.situaciones_ocupacionales', Matricula::SITUACIONES_OCUPACIONALES)
            ->assertJsonPath('data.niveles_sisben', Matricula::NIVELES_SISBEN)
            ->assertJsonPath('data.tipos_identificacion.PT', 'Permiso por protección temporal')
            ->assertJsonPath('data.generos.N', 'No binario')
            ->assertJsonPath('data.niveles_educacion.ME', 'Media')
            ->assertJsonPath('data.tipos_discapacidad.paralisis_cerebral', 'Parálisis cerebral');
    }
}
