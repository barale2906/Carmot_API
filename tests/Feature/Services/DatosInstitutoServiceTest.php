<?php

namespace Tests\Feature\Services;

use App\Models\Academico\Matricula;
use App\Models\Configuracion\Instituto;
use App\Models\Configuracion\Poblacion;
use App\Models\Configuracion\Sede;
use App\Services\Academico\Documentacion\DatosInstitutoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Los documentos muestran la dirección y el teléfono de la sede del registro (decisión B17).
 */
class DatosInstitutoServiceTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function toma_direccion_y_telefono_de_la_sede_de_la_matricula(): void
    {
        $sede = Sede::factory()->create(['direccion' => 'Cra 13 # 60-20', 'telefono' => '6015550000']);
        $matricula = Matricula::factory()->create(['sede_id' => $sede->id, 'status' => 0]);

        $datos = app(DatosInstitutoService::class)->paraEntidad($matricula);

        $this->assertSame('Cra 13 # 60-20', $datos['direccion']);
        $this->assertSame('6015550000', $datos['telefono']);
        $this->assertSame(config('documentacion.instituto.nombre'), $datos['nombre']);
    }

    /** @test */
    public function sin_registro_usa_los_datos_de_respaldo(): void
    {
        config(['documentacion.instituto.direccion' => 'Respaldo 123']);

        $this->assertSame('Respaldo 123', app(DatosInstitutoService::class)->paraEntidad(null)['direccion']);
    }

    /** @test */
    public function con_instituto_activo_usa_la_tabla_y_no_el_env(): void
    {
        $ciudad = Poblacion::factory()->create(['nombre' => 'Bogotá']);
        Instituto::factory()->create([
            'razon_social' => 'Carmot S.A.S.', 'nombre_comercial' => 'Carmot', 'nit' => '900123456',
            'digito_verificacion' => '7', 'poblacion_id' => $ciudad->id, 'direccion' => 'Calle Principal 1',
            'telefono' => '6010000000', 'email' => 'info@carmot.test', 'resolucion_numero' => '555',
            'resolucion_fecha' => '2021-03-02', 'resolucion_entidad' => 'Secretaría de Educación',
        ]);

        $datos = app(DatosInstitutoService::class)->paraEntidad(null);

        $this->assertSame('Carmot', $datos['nombre']);
        $this->assertSame('Carmot S.A.S.', $datos['razon_social']);
        $this->assertSame('900123456-7', $datos['nit']);
        $this->assertSame('7', $datos['dv']);
        $this->assertSame('Bogotá', $datos['ciudad']);
        $this->assertSame('Calle Principal 1', $datos['direccion']);
        $this->assertSame('info@carmot.test', $datos['email']);
        $this->assertSame('2021-03-02', $datos['resolucion_fecha']);
    }

    /** @test */
    public function la_sede_manda_en_direccion_y_el_instituto_conserva_la_principal(): void
    {
        Instituto::factory()->create(['direccion' => 'Calle Principal 1', 'telefono' => '6010000000']);
        $sede = Sede::factory()->create(['direccion' => 'Sede Norte 5', 'telefono' => '6019999999']);
        $matricula = Matricula::factory()->create(['sede_id' => $sede->id, 'status' => 0]);

        $datos = app(DatosInstitutoService::class)->paraEntidad($matricula);

        $this->assertSame('Sede Norte 5', $datos['direccion']);
        $this->assertSame('6019999999', $datos['telefono']);
        $this->assertSame('Calle Principal 1', $datos['direccion_principal']);
    }

    /** @test */
    public function un_instituto_inactivo_se_ignora_y_vuelve_el_respaldo(): void
    {
        Instituto::factory()->create(['nombre_comercial' => 'Inactivo', 'status' => 0]);

        $this->assertSame(
            config('documentacion.instituto.nombre'),
            app(DatosInstitutoService::class)->paraEntidad(null)['nombre']
        );
    }
}
