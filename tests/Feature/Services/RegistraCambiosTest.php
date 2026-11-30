<?php

namespace Tests\Feature\Services;

use App\Models\Academico\Ciclo;
use App\Models\Academico\Matricula;
use App\Models\RegistroCambio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * El trait RegistraCambios deja una fila por cada campo que cambia.
 */
class RegistraCambiosTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function registra_valor_anterior_nuevo_usuario_y_motivo_de_cada_campo(): void
    {
        $usuario = User::factory()->create();
        $matricula = Matricula::factory()->create(['direccion' => 'Calle 1', 'celular' => '3001111111', 'status' => 0]);

        $this->actingAs($usuario);
        $matricula->motivoCambio = 'Corrección de digitación';
        $matricula->update(['direccion' => 'Calle 2', 'celular' => '3002222222']);

        $cambios = RegistroCambio::where('auditable_id', $matricula->id)->orderBy('campo')->get();

        $this->assertCount(2, $cambios);
        $this->assertSame('celular', $cambios[0]->campo);
        $this->assertSame('3001111111', $cambios[0]->valor_anterior);
        $this->assertSame('3002222222', $cambios[0]->valor_nuevo);
        $this->assertSame('direccion', $cambios[1]->campo);
        $this->assertSame($usuario->id, $cambios[1]->usuario_id);
        $this->assertSame('Corrección de digitación', $cambios[1]->motivo);
        $this->assertSame(Matricula::class, $cambios[1]->auditable_type);
    }

    /** @test */
    public function el_motivo_solo_aplica_a_la_actualizacion_en_que_se_indica(): void
    {
        $matricula = Matricula::factory()->create(['direccion' => 'Calle 1', 'status' => 0]);

        $matricula->motivoCambio = 'Error de digitación';
        $matricula->update(['direccion' => 'Calle 2']);
        $matricula->update(['direccion' => 'Calle 3']);

        $this->assertSame(
            ['Calle 3' => null, 'Calle 2' => 'Error de digitación'],
            RegistroCambio::where('auditable_id', $matricula->id)->orderByDesc('id')
                ->get()->pluck('motivo', 'valor_nuevo')->all()
        );
    }

    /** @test */
    public function no_registra_si_el_valor_no_cambia_ni_los_campos_de_sistema_ni_los_excluidos(): void
    {
        $matricula = Matricula::factory()->create(['direccion' => 'Calle 1', 'status' => 0]);

        $matricula->update(['direccion' => 'Calle 1']);
        $matricula->update(['status' => 1, 'estado_academico' => 2]);
        $matricula->touch();

        $this->assertSame(0, RegistroCambio::count());
    }

    /** @test */
    public function no_registra_la_creacion_del_registro(): void
    {
        Matricula::factory()->create(['status' => 0]);

        $this->assertSame(0, RegistroCambio::count());
    }

    /** @test */
    public function registra_los_cambios_a_nulo_y_desde_nulo(): void
    {
        $matricula = Matricula::factory()->create(['empresa' => 'ACME', 'status' => 0]);

        $matricula->update(['empresa' => null]);
        $matricula->update(['empresa' => 'Otra']);

        $cambios = RegistroCambio::where('campo', 'empresa')->orderBy('id')->get();

        $this->assertNull($cambios[0]->valor_nuevo);
        $this->assertSame('ACME', $cambios[0]->valor_anterior);
        $this->assertNull($cambios[1]->valor_anterior);
    }

    /** @test */
    public function el_usuario_solo_audita_los_datos_personales_que_se_imprimen(): void
    {
        $user = User::factory()->create(['primer_nombre' => 'Ana']);

        $user->update(['primer_nombre' => 'Beatriz', 'email_verified_at' => now()]);

        $this->assertSame(['primer_nombre'], RegistroCambio::where('auditable_id', $user->id)->pluck('campo')->all());
    }

    /** @test */
    public function el_contador_de_inscritos_del_ciclo_no_genera_historial(): void
    {
        $ciclo = Ciclo::factory()->create(['nombre' => 'Ciclo A', 'inscritos' => 1]);

        $ciclo->update(['inscritos' => 2]);
        $ciclo->update(['nombre' => 'Ciclo B']);

        $this->assertSame(['nombre'], RegistroCambio::where('auditable_id', $ciclo->id)->pluck('campo')->all());
    }

    /** @test */
    public function las_filas_del_historial_no_se_pueden_editar_ni_eliminar(): void
    {
        $matricula = Matricula::factory()->create(['direccion' => 'Calle 1', 'status' => 0]);
        $matricula->update(['direccion' => 'Calle 2']);
        $cambio = RegistroCambio::first();

        try {
            $cambio->update(['valor_anterior' => 'otro']);
            $this->fail('Debió impedir la edición.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('no se puede modificar', $e->getMessage());
        }

        $this->expectException(LogicException::class);
        $cambio->delete();
    }
}
