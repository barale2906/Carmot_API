<?php

namespace Tests\Feature\Services;

use App\Models\Academico\Curso;
use App\Models\Academico\Matricula;
use App\Models\Configuracion\Sede;
use App\Models\User;
use App\Services\DatosALaFechaService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DatosALaFechaService reconstruye un registro como estaba el día de la matrícula.
 */
class DatosALaFechaServiceTest extends TestCase
{
    use RefreshDatabase;

    private DatosALaFechaService $servicio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->servicio = app(DatosALaFechaService::class);
    }

    /**
     * Matricula el 10 de junio de 2026 a las 9:00, con datos conocidos.
     */
    private function matricular(array $extra = []): Matricula
    {
        $this->travelTo(Carbon::parse('2026-06-10 09:00:00'));

        return Matricula::factory()->create(array_merge([
            'fecha_matricula' => '2026-06-10',
            'direccion' => 'Calle 1',
            'status' => 0,
        ], $extra));
    }

    /** @test */
    public function devuelve_el_valor_que_tenia_el_dia_de_la_matricula(): void
    {
        $matricula = $this->matricular();

        $this->travelTo(Carbon::parse('2026-06-12 10:00:00'));
        $matricula->update(['direccion' => 'Calle 9']);

        $registrada = $this->servicio->rebobinar($matricula->fresh(), $this->servicio->corteDe($matricula->fresh()));

        $this->assertSame('Calle 1', $registrada->direccion);
        $this->assertSame('Calle 9', $matricula->fresh()->direccion, 'No debe tocar el registro real.');
    }

    /** @test */
    public function conserva_las_correcciones_hechas_el_mismo_dia_de_la_matricula(): void
    {
        $matricula = $this->matricular();

        $this->travelTo(Carbon::parse('2026-06-10 11:00:00'));
        $matricula->update(['direccion' => 'Calle 2']);
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));
        $matricula->update(['direccion' => 'Calle 9']);

        $registrada = $this->servicio->rebobinar($matricula->fresh(), $this->servicio->corteDe($matricula->fresh()));

        $this->assertSame('Calle 2', $registrada->direccion);
    }

    /** @test */
    public function con_varios_cambios_posteriores_toma_el_anterior_al_primero(): void
    {
        $matricula = $this->matricular();

        foreach (['2026-06-11', '2026-06-12', '2026-06-13'] as $i => $dia) {
            $this->travelTo(Carbon::parse("$dia 10:00:00"));
            $matricula->update(['direccion' => 'Calle '.($i + 2)]);
        }

        $registrada = $this->servicio->rebobinar($matricula->fresh(), $this->servicio->corteDe($matricula->fresh()));

        $this->assertSame('Calle 1', $registrada->direccion);
    }

    /** @test */
    public function un_campo_sin_cambios_posteriores_conserva_su_valor_actual(): void
    {
        $matricula = $this->matricular(['empresa' => 'ACME']);

        $this->travelTo(Carbon::parse('2026-06-12 10:00:00'));
        $matricula->update(['direccion' => 'Calle 9']);

        $registrada = $this->servicio->rebobinar($matricula->fresh(), $this->servicio->corteDe($matricula->fresh()));

        $this->assertSame('ACME', $registrada->empresa);
    }

    /** @test */
    public function sin_historial_devuelve_los_datos_actuales(): void
    {
        $matricula = $this->matricular();

        // Actualización masiva: no pasa por eventos y por eso no deja historial.
        Matricula::whereKey($matricula->id)->update(['direccion' => 'Calle 9']);

        $registrada = $this->servicio->rebobinar($matricula->fresh(), $this->servicio->corteDe($matricula->fresh()));

        $this->assertSame('Calle 9', $registrada->direccion);
    }

    /** @test */
    public function reconstruye_las_relaciones_que_citan_las_rutas(): void
    {
        $curso = Curso::factory()->create(['nombre' => 'Mecánica básica']);
        $sede = Sede::factory()->create(['direccion' => 'Sede Norte 5']);
        $matricula = $this->matricular(['curso_id' => $curso->id, 'sede_id' => $sede->id]);

        $this->travelTo(Carbon::parse('2026-07-01 10:00:00'));
        $curso->update(['nombre' => 'Mecánica avanzada']);
        $sede->update(['direccion' => 'Sede Sur 7']);

        $registrada = $this->servicio->rebobinar(
            $matricula->fresh(),
            $this->servicio->corteDe($matricula->fresh()),
            ['curso.nombre', 'sede.direccion']
        );

        $this->assertSame('Mecánica básica', $registrada->curso->nombre);
        $this->assertSame('Sede Norte 5', $registrada->sede->direccion);
        $this->assertSame('Mecánica avanzada', $matricula->fresh()->curso->nombre);
    }

    /** @test */
    public function un_traslado_posterior_no_cambia_el_curso_ni_la_sede_de_entonces(): void
    {
        $curso = Curso::factory()->create(['nombre' => 'Curso original']);
        $sede = Sede::factory()->create(['nombre' => 'Sede original']);
        $matricula = $this->matricular(['curso_id' => $curso->id, 'sede_id' => $sede->id]);

        $this->travelTo(Carbon::parse('2026-08-01 10:00:00'));
        $matricula->update([
            'curso_id' => Curso::factory()->create(['nombre' => 'Curso destino'])->id,
            'sede_id' => Sede::factory()->create(['nombre' => 'Sede destino'])->id,
        ]);

        $registrada = $this->servicio->rebobinar(
            $matricula->fresh(),
            $this->servicio->corteDe($matricula->fresh()),
            ['curso.nombre', 'sede.nombre']
        );

        $this->assertSame('Curso original', $registrada->curso->nombre);
        $this->assertSame('Sede original', $registrada->sede->nombre);
    }

    /** @test */
    public function el_estudiante_se_ve_con_el_nombre_que_tenia(): void
    {
        $estudiante = User::factory()->create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Pérez']);
        $matricula = $this->matricular(['estudiante_id' => $estudiante->id]);

        $this->travelTo(Carbon::parse('2026-07-01 10:00:00'));
        $estudiante->update(['primer_nombre' => 'Beatriz']);

        $registrada = $this->servicio->rebobinar(
            $matricula->fresh(),
            $this->servicio->corteDe($matricula->fresh()),
            ['estudiante.name']
        );

        $this->assertSame('Ana', $registrada->estudiante->primer_nombre);
        $this->assertStringContainsString('Ana', $registrada->estudiante->name);
    }

    /** @test */
    public function ignora_los_segmentos_de_la_ruta_que_no_son_relaciones(): void
    {
        $matricula = $this->matricular();

        // `codigo` es un accessor y `delete` un método destructivo: no deben tratarse como relaciones.
        $registrada = $this->servicio->rebobinar(
            $matricula->fresh(),
            $this->servicio->corteDe($matricula->fresh()),
            ['codigo', 'delete.algo', 'noExiste.x']
        );

        $this->assertSame($matricula->id, $registrada->id);
        $this->assertNull(Matricula::onlyTrashed()->find($matricula->id));
    }

    /** @test */
    public function el_corte_es_el_fin_del_dia_de_la_matricula(): void
    {
        $matricula = $this->matricular();

        $this->assertSame('2026-06-10 23:59:59', $this->servicio->corteDe($matricula)->format('Y-m-d H:i:s'));
    }

    /** @test */
    public function en_una_matricula_con_fecha_retroactiva_el_corte_es_el_momento_de_crearla(): void
    {
        $this->travelTo(Carbon::parse('2026-06-20 09:00:00'));
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2026-06-10', 'direccion' => 'Calle 1', 'status' => 0]);

        // Una corrección de digitación poco después de crearla debe verse en el documento.
        $this->travelTo(Carbon::parse('2026-06-20 09:05:00'));
        $matricula->update(['direccion' => 'Calle 1 corregida']);
        $this->travelTo(Carbon::parse('2026-06-25 10:00:00'));
        $matricula->update(['direccion' => 'Calle 9']);

        $corte = $this->servicio->corteDe($matricula->fresh());
        $registrada = $this->servicio->rebobinar($matricula->fresh(), $corte);

        $this->assertSame('2026-06-20 09:00:00', $corte->format('Y-m-d H:i:s'));
        $this->assertSame('Calle 1', $registrada->direccion);
    }

    /** @test */
    public function no_hay_corte_para_entidades_que_no_son_matricula(): void
    {
        $this->assertNull($this->servicio->corteDe(null));
        $this->assertNull($this->servicio->corteDe(Curso::factory()->create()));
    }
}
