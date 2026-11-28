<?php

namespace Tests\Feature\Api\Financiero\Cartera;

use App\Models\Academico\Ciclo;
use App\Models\Academico\Curso;
use App\Models\Academico\Matricula;
use App\Models\Configuracion\Sede;
use App\Models\Financiero\Cartera\Cartera;
use App\Models\Financiero\ReciboPago\ReciboPago;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Pruebas del módulo Cartera: consultas, anulación y estados.
 */
class CarteraTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;
    private Matricula $matricula;
    private Sede $sede;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::create(['name' => 'fin_carteras',       'descripcion' => 'ver carteras']);
        Permission::create(['name' => 'fin_carteraAnular',  'descripcion' => 'anular cartera']);
        Permission::create(['name' => 'fin_carteraAcuerdo', 'descripcion' => 'acuerdo de pago']);

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo(['fin_carteras', 'fin_carteraAnular', 'fin_carteraAcuerdo']);

        $this->sede = Sede::first() ?? Sede::factory()->create();

        // Matrícula con estudiante
        $this->matricula = Matricula::factory()->create([
            'status'         => 1,
            'lp_precio_producto_id' => null, // sin LP para no disparar el servicio en setUp
        ]);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function crearCartera(array $attrs = []): Cartera
    {
        return Cartera::factory()->create(array_merge([
            'matricula_id'  => $this->matricula->id,
            'sede_id'       => $this->sede->id,
            'estudiante_id' => $this->matricula->estudiante_id,
        ], $attrs));
    }

    // ─── index ────────────────────────────────────────────────────────────────

    /** @test */
    public function lista_carteras_agrupadas_por_matricula(): void
    {
        $this->crearCartera(['numero_cuota' => 0, 'valor' => 100000, 'abono' => 0, 'descuento' => 0, 'saldo' => 100000]);
        $this->crearCartera(['numero_cuota' => 1, 'valor' => 200000, 'abono' => 30000, 'descuento' => 20000, 'saldo' => 150000]);

        $response = $this->actingAs($this->usuario)
            ->getJson(route('carteras.index'));

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [[
                    'matricula_id',
                    'matricula' => ['id', 'curso', 'fecha_matricula'],
                    'estudiante' => ['id', 'nombre'],
                    'sede'       => ['id', 'nombre'],
                    'total_valor',
                    'total_saldo',
                    'total_abono',
                    'total_descuento',
                    'carteras',
                ]],
                'meta' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'total_saldo_filtrado',
                    'total_valor_filtrado',
                ],
            ]);

        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertCount(2, $data[0]['carteras']);
        // Valor total = abonado + descuento + saldo (F16)
        $this->assertEquals(
            $data[0]['total_valor'],
            $data[0]['total_abono'] + $data[0]['total_descuento'] + $data[0]['total_saldo']
        );
        $this->assertEquals($this->matricula->id, $data[0]['matricula_id']);

        // Totales globales reflejan la suma de todas las cuotas (sin paginación)
        $this->assertEquals(250000, $response->json('meta.total_saldo_filtrado'));
        $this->assertEquals(300000, $response->json('meta.total_valor_filtrado'));
    }

    /** @test */
    public function index_indica_las_transferencias_pendientes_de_aprobacion_del_estudiante(): void
    {
        $this->crearCartera(['numero_cuota' => 1, 'valor' => 200000, 'abono' => 0, 'descuento' => 0, 'saldo' => 200000]);
        $estudianteId = $this->matricula->estudiante_id;
        ReciboPago::factory()->pendienteAprobacion()->count(2)->create([
            'estudiante_id' => $estudianteId, 'sede_id' => $this->sede->id, 'valor_total' => 50000,
        ]);
        // Ni la aprobada ni la rechazada cuentan como pendientes
        ReciboPago::factory()->creado()->create(['estudiante_id' => $estudianteId, 'sede_id' => $this->sede->id, 'valor_total' => 70000]);
        ReciboPago::factory()->rechazado()->create(['estudiante_id' => $estudianteId, 'sede_id' => $this->sede->id, 'valor_total' => 90000]);

        $this->actingAs($this->usuario)
            ->getJson(route('carteras.index'))
            ->assertOk()
            ->assertJsonPath('data.0.transferencias_pendientes', 2)
            ->assertJsonPath('data.0.valor_transferencias_pendientes', 100000);
    }

    /** @test */
    public function index_sin_transferencias_pendientes_las_reporta_en_cero(): void
    {
        $this->crearCartera(['numero_cuota' => 1, 'saldo' => 200000]);
        // Transferencia pendiente de otro estudiante: no se mezcla
        ReciboPago::factory()->pendienteAprobacion()->create([
            'estudiante_id' => User::factory()->create()->id, 'sede_id' => $this->sede->id, 'valor_total' => 50000,
        ]);

        $this->actingAs($this->usuario)
            ->getJson(route('carteras.index'))
            ->assertOk()
            ->assertJsonPath('data.0.transferencias_pendientes', 0)
            ->assertJsonPath('data.0.valor_transferencias_pendientes', 0);
    }

    /** @test */
    public function index_filtra_solo_estudiantes_con_transferencia_por_validar(): void
    {
        $this->crearCartera(['numero_cuota' => 1, 'saldo' => 200000]);

        // Sin transferencias pendientes el filtro no devuelve nada
        $this->actingAs($this->usuario)
            ->getJson(route('carteras.index', ['con_transferencia_pendiente' => true]))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        ReciboPago::factory()->pendienteAprobacion()->create([
            'estudiante_id' => $this->matricula->estudiante_id, 'sede_id' => $this->sede->id, 'valor_total' => 50000,
        ]);

        $this->actingAs($this->usuario)
            ->getJson(route('carteras.index', ['con_transferencia_pendiente' => true]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.matricula_id', $this->matricula->id)
            ->assertJsonPath('meta.total_saldo_filtrado', 200000)
            ->assertJsonPath('meta.total_transferencias_pendientes', 50000)
            ->assertJsonPath('meta.total_cartera_neta', 150000);
    }

    /** @test */
    public function meta_totales_respetan_filtros_aplicados(): void
    {
        // Cuota activa con saldo
        $this->crearCartera(['valor' => 100000, 'saldo' => 100000, 'status' => Cartera::getStatusKey('Activa')]);
        // Cuota cerrada (saldo 0)
        $this->crearCartera(['valor' => 50000, 'saldo' => 0, 'abono' => 50000, 'status' => Cartera::getStatusKey('Cerrada')]);

        $response = $this->actingAs($this->usuario)
            ->getJson(route('carteras.index', ['solo_pendientes' => true]));

        $response->assertOk();
        // Con filtro solo_pendientes, solo cuenta la cuota activa
        $this->assertEquals(100000, $response->json('meta.total_saldo_filtrado'));
        $this->assertEquals(100000, $response->json('meta.total_valor_filtrado'));
    }

    /** @test */
    public function index_agrupa_distintas_matriculas_como_filas_separadas(): void
    {
        $this->crearCartera();

        $otraMatricula = Matricula::factory()->create(['lp_precio_producto_id' => null]);
        Cartera::factory()->create([
            'matricula_id'  => $otraMatricula->id,
            'sede_id'       => $this->sede->id,
            'estudiante_id' => $otraMatricula->estudiante_id,
        ]);

        $response = $this->actingAs($this->usuario)
            ->getJson(route('carteras.index'));

        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
    }

    /** @test */
    public function rechaza_index_sin_permiso(): void
    {
        $sinPermiso = User::factory()->create();

        $this->actingAs($sinPermiso)
            ->getJson(route('carteras.index'))
            ->assertForbidden();
    }

    /** @test */
    public function filtra_carteras_por_matricula_id(): void
    {
        $this->crearCartera();
        $otraMatricula = Matricula::factory()->create(['lp_precio_producto_id' => null]);
        Cartera::factory()->create(['matricula_id' => $otraMatricula->id, 'sede_id' => $this->sede->id, 'estudiante_id' => $otraMatricula->estudiante_id]);

        $response = $this->actingAs($this->usuario)
            ->getJson(route('carteras.index', ['matricula_id' => $this->matricula->id]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($this->matricula->id, $data[0]['matricula_id']);
    }

    /** @test */
    public function filtra_carteras_por_ciclo_id(): void
    {
        $cicloA = Ciclo::factory()->create();
        $cicloB = Ciclo::factory()->create();

        $matriculaA = Matricula::factory()->create(['ciclo_id' => $cicloA->id, 'lp_precio_producto_id' => null]);
        $matriculaB = Matricula::factory()->create(['ciclo_id' => $cicloB->id, 'lp_precio_producto_id' => null]);

        Cartera::factory()->create(['matricula_id' => $matriculaA->id, 'sede_id' => $this->sede->id, 'estudiante_id' => $matriculaA->estudiante_id]);
        Cartera::factory()->create(['matricula_id' => $matriculaB->id, 'sede_id' => $this->sede->id, 'estudiante_id' => $matriculaB->estudiante_id]);

        $response = $this->actingAs($this->usuario)
            ->getJson(route('carteras.index', ['ciclo_id' => $cicloA->id]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($matriculaA->id, $data[0]['matricula_id']);
    }

    /** @test */
    public function filtra_carteras_por_curso_id(): void
    {
        $cursoA = Curso::factory()->create();
        $cursoB = Curso::factory()->create();

        $matriculaA = Matricula::factory()->create(['curso_id' => $cursoA->id, 'lp_precio_producto_id' => null]);
        $matriculaB = Matricula::factory()->create(['curso_id' => $cursoB->id, 'lp_precio_producto_id' => null]);

        Cartera::factory()->create(['matricula_id' => $matriculaA->id, 'sede_id' => $this->sede->id, 'estudiante_id' => $matriculaA->estudiante_id]);
        Cartera::factory()->create(['matricula_id' => $matriculaB->id, 'sede_id' => $this->sede->id, 'estudiante_id' => $matriculaB->estudiante_id]);

        $response = $this->actingAs($this->usuario)
            ->getJson(route('carteras.index', ['curso_id' => $cursoA->id]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($matriculaA->id, $data[0]['matricula_id']);
    }

    /** @test */
    public function filtra_carteras_por_concepto_matricula(): void
    {
        // Cuota 0 = cargo de matrícula
        $this->crearCartera(['numero_cuota' => 0, 'saldo' => 100000]);
        // Cuota 1 = mensualidad
        $this->crearCartera(['numero_cuota' => 1, 'saldo' => 200000]);

        $response = $this->actingAs($this->usuario)
            ->getJson(route('carteras.index', ['concepto' => 'matricula']));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertCount(1, $data[0]['carteras']);
        $this->assertEquals(0, $data[0]['carteras'][0]['numero_cuota']);
        // Los totales solo reflejan la cuota filtrada
        $this->assertEquals(100000, $response->json('meta.total_saldo_filtrado'));
    }

    /** @test */
    public function filtra_carteras_por_concepto_mensualidad(): void
    {
        $this->crearCartera(['numero_cuota' => 0, 'saldo' => 100000]);
        $this->crearCartera(['numero_cuota' => 1, 'saldo' => 200000]);
        $this->crearCartera(['numero_cuota' => 2, 'saldo' => 200000]);

        $response = $this->actingAs($this->usuario)
            ->getJson(route('carteras.index', ['concepto' => 'mensualidad']));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertCount(2, $data[0]['carteras']);
        $this->assertEquals(400000, $response->json('meta.total_saldo_filtrado'));
    }

    // ─── show ─────────────────────────────────────────────────────────────────

    /** @test */
    public function muestra_detalle_de_una_cartera(): void
    {
        $cartera = $this->crearCartera();

        $this->actingAs($this->usuario)
            ->getJson(route('carteras.show', $cartera))
            ->assertOk()
            ->assertJsonPath('data.id', $cartera->id)
            ->assertJsonPath('data.status_text', 'Activa');
    }

    /** @test */
    public function cartera_resource_expone_concepto_segun_numero_cuota(): void
    {
        $matricula = Cartera::factory()->create([
            'matricula_id'  => $this->matricula->id,
            'sede_id'       => $this->sede->id,
            'estudiante_id' => $this->matricula->estudiante_id,
            'numero_cuota'  => 0,
        ]);

        $mensualidad = Cartera::factory()->create([
            'matricula_id'  => $this->matricula->id,
            'sede_id'       => $this->sede->id,
            'estudiante_id' => $this->matricula->estudiante_id,
            'numero_cuota'  => 1,
        ]);

        $this->actingAs($this->usuario)
            ->getJson(route('carteras.show', $matricula))
            ->assertOk()
            ->assertJsonPath('data.concepto', 'Matrícula');

        $this->actingAs($this->usuario)
            ->getJson(route('carteras.show', $mensualidad))
            ->assertOk()
            ->assertJsonPath('data.concepto', 'Pago de mensualidad');
    }

    // ─── Totales: solo lo que se cobra ────────────────────────────────────────

    /** Una cuota activa, una abonada, una cerrada, una anulada y una en acuerdo. */
    private function crearCuotasEnTodosLosEstados(): void
    {
        $estado = fn (string $nombre) => Cartera::getStatusKey($nombre);

        $this->crearCartera(['numero_cuota' => 1, 'valor' => 100000, 'abono' => 0, 'descuento' => 0, 'saldo' => 100000, 'status' => $estado('Activa')]);
        $this->crearCartera(['numero_cuota' => 2, 'valor' => 100000, 'abono' => 40000, 'descuento' => 0, 'saldo' => 60000, 'status' => $estado('Abonada')]);
        $this->crearCartera(['numero_cuota' => 3, 'valor' => 100000, 'abono' => 100000, 'descuento' => 0, 'saldo' => 0, 'status' => $estado('Cerrada')]);
        $this->crearCartera(['numero_cuota' => 4, 'valor' => 100000, 'abono' => 0, 'descuento' => 0, 'saldo' => 100000, 'status' => $estado('Anulada')]);
        $this->crearCartera(['numero_cuota' => 5, 'valor' => 100000, 'abono' => 0, 'descuento' => 0, 'saldo' => 100000, 'status' => $estado('En Acuerdo')]);
    }

    /** @test */
    public function los_totales_del_listado_no_suman_las_cuotas_anuladas_ni_en_acuerdo(): void
    {
        $this->crearCuotasEnTodosLosEstados();

        $response = $this->actingAs($this->usuario)->getJson(route('carteras.index'))->assertOk();

        // Se listan las 5 cuotas, pero solo cuentan la activa, la abonada y la cerrada
        $this->assertCount(5, $response->json('data.0.carteras'));
        $this->assertEquals(300000, $response->json('data.0.total_valor'));
        $this->assertEquals(140000, $response->json('data.0.total_abono'));
        $this->assertEquals(160000, $response->json('data.0.total_saldo'));
        $this->assertEquals(
            $response->json('data.0.total_valor'),
            $response->json('data.0.total_abono') + $response->json('data.0.total_descuento') + $response->json('data.0.total_saldo')
        );
        $this->assertEquals(160000, $response->json('meta.total_saldo_filtrado'));
        $this->assertEquals(300000, $response->json('meta.total_valor_filtrado'));
        $this->assertEquals(160000, $response->json('meta.total_cartera_neta'));
    }

    /** @test */
    public function los_reportes_no_suman_las_cuotas_anuladas_ni_en_acuerdo(): void
    {
        $this->crearCuotasEnTodosLosEstados();

        $response = $this->actingAs($this->usuario)->getJson(route('carteras.reportes'))->assertOk();

        $this->assertEquals(300000, $response->json('data.total_valor'));
        $this->assertEquals(160000, $response->json('data.total_saldo'));
        $this->assertEquals(140000, $response->json('data.total_abono'));

        $porStatus = collect($response->json('data.por_status'))->keyBy('status');
        $this->assertCount(5, $porStatus);
        $this->assertEquals(0, $porStatus[Cartera::getStatusKey('Anulada')]['total_saldo']);
        $this->assertEquals(0, $porStatus[Cartera::getStatusKey('En Acuerdo')]['total_saldo']);
        $this->assertEquals(100000, $porStatus[Cartera::getStatusKey('Activa')]['total_saldo']);
    }

    /** @test */
    public function las_cuotas_se_listan_primero_las_que_se_deben_luego_las_pagadas_y_al_final_las_anuladas(): void
    {
        $this->crearCuotasEnTodosLosEstados();

        $respuesta = $this->actingAs($this->usuario)->getJson(route('carteras.index'))->assertOk();

        // Activa (1), Abonada (2), Cerrada (3), Anulada (4), En Acuerdo (5)
        $this->assertSame([1, 2, 3, 4, 5], collect($respuesta->json('data.0.carteras'))->pluck('numero_cuota')->all());

        // Con la cuota 1 pagada y la 4 aún pendiente, pasa la 4 delante de las pagadas
        $this->matricula->carteras()->where('numero_cuota', 1)->update(['status' => Cartera::getStatusKey('Cerrada'), 'saldo' => 0]);
        $this->matricula->carteras()->where('numero_cuota', 4)->update(['status' => Cartera::getStatusKey('Activa')]);

        $respuesta = $this->actingAs($this->usuario)->getJson(route('carteras.index'))->assertOk();

        $this->assertSame([2, 4, 1, 3, 5], collect($respuesta->json('data.0.carteras'))->pluck('numero_cuota')->all());
    }

    /** @test */
    public function el_total_del_listado_es_cero_al_filtrar_solo_las_anuladas(): void
    {
        $this->crearCuotasEnTodosLosEstados();

        $this->actingAs($this->usuario)
            ->getJson(route('carteras.index', ['status' => Cartera::getStatusKey('Anulada')]))
            ->assertOk()
            ->assertJsonPath('meta.total_saldo_filtrado', 0)
            ->assertJsonPath('data.0.total_saldo', 0);
    }

    // ─── deudasEstudiante ─────────────────────────────────────────────────────

    /** @test */
    public function deudas_estudiante_agrupa_por_matricula(): void
    {
        // Dos cuotas de la misma matrícula
        $this->crearCartera(['saldo' => 100000, 'valor' => 100000]);
        $this->crearCartera(['saldo' => 150000, 'valor' => 150000]);

        $response = $this->actingAs($this->usuario)
            ->getJson(route('carteras.deudas-estudiante', ['estudiante_id' => $this->matricula->estudiante_id]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals(250000, $data[0]['total_saldo']);
        $this->assertEquals(2, $data[0]['carteras_count']);
    }

    /** @test */
    public function deudas_estudiante_requiere_estudiante_id(): void
    {
        $this->actingAs($this->usuario)
            ->getJson(route('carteras.deudas-estudiante'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['estudiante_id']);
    }

    // ─── detalleMatricula ─────────────────────────────────────────────────────

    /** @test */
    public function detalle_matricula_separa_vencidas_y_proximas(): void
    {
        $hoy = now()->toDateString();

        $this->crearCartera(['fecha_vencimiento' => now()->subDays(10)->toDateString()]);  // vencida
        $this->crearCartera(['fecha_vencimiento' => now()->addDays(15)->toDateString()]);  // próxima

        $response = $this->actingAs($this->usuario)
            ->getJson(route('carteras.detalle-matricula', ['matricula_id' => $this->matricula->id]));

        $response->assertOk()
            ->assertJsonStructure(['data' => ['vencidas', 'proximas', 'siguiente_cuota', 'total_saldo', 'descuento_disponible']]);

        $this->assertCount(1, $response->json('data.vencidas'));
        $this->assertCount(1, $response->json('data.proximas'));
    }

    // ─── anular ───────────────────────────────────────────────────────────────

    /** @test */
    public function anula_una_cartera_activa(): void
    {
        $cartera = $this->crearCartera(['status' => Cartera::getStatusKey('Activa')]);

        $this->actingAs($this->usuario)
            ->postJson(route('carteras.anular', $cartera))
            ->assertOk()
            ->assertJsonPath('data.status_text', 'Anulada');

        $this->assertDatabaseHas('carteras', [
            'id'     => $cartera->id,
            'status' => Cartera::getStatusKey('Anulada'),
        ]);
    }

    /** @test */
    public function no_puede_anular_cartera_cerrada(): void
    {
        $cartera = $this->crearCartera(['status' => Cartera::getStatusKey('Cerrada')]);

        $this->actingAs($this->usuario)
            ->postJson(route('carteras.anular', $cartera))
            ->assertUnprocessable();
    }

    /** @test */
    public function rechaza_anulacion_sin_permiso(): void
    {
        $sinPermiso = User::factory()->create();
        $cartera    = $this->crearCartera();

        $this->actingAs($sinPermiso)
            ->postJson(route('carteras.anular', $cartera))
            ->assertForbidden();
    }

    // ─── acuerdo de pago ──────────────────────────────────────────────────────

    /** @test */
    public function registra_un_acuerdo_de_pago(): void
    {
        $this->crearCartera(['status' => Cartera::getStatusKey('Activa'), 'valor' => 350000, 'abono' => 0, 'descuento' => 0, 'saldo' => 350000]);

        $response = $this->actingAs($this->usuario)
            ->postJson(route('carteras.acuerdo-pago'), [
                'matricula_id'  => $this->matricula->id,
                'monto_inicial' => 50000,
                'numero_cuotas' => 3,
                'valor_cuota'   => 100000,
                'observaciones' => 'Acuerdo de prueba',
            ]);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['carteras_acuerdo', 'total_reestructurado']]);

        // La cartera original debe quedar "En Acuerdo"
        $this->assertDatabaseHas('carteras', [
            'matricula_id' => $this->matricula->id,
            'status'       => Cartera::getStatusKey('En Acuerdo'),
        ]);

        // Deben existir 1 cartera inicial + 3 cuotas del acuerdo
        $nuevas = Cartera::where('matricula_id', $this->matricula->id)
            ->where('status', Cartera::getStatusKey('Activa'))
            ->count();

        $this->assertEquals(4, $nuevas);

        // Conceptos del acuerdo, no "Matrícula"/"Mensualidad" (B38)
        $conceptos = collect($response->json('data.carteras_acuerdo'))->pluck('concepto')->unique()->values()->all();
        $this->assertSame(['Inicial Acuerdo', 'Cuota Acuerdo'], $conceptos);
    }

    /** @test */
    public function acuerdo_de_pago_de_fin_de_mes_no_se_corre_al_mes_siguiente(): void
    {
        $this->travelTo(Carbon::parse('2027-01-31'));
        $this->crearCartera(['status' => Cartera::getStatusKey('Activa'), 'valor' => 300000, 'abono' => 0, 'descuento' => 0, 'saldo' => 300000]);

        $this->actingAs($this->usuario)
            ->postJson(route('carteras.acuerdo-pago'), [
                'matricula_id'  => $this->matricula->id,
                'monto_inicial' => 0,
                'numero_cuotas' => 3,
                'valor_cuota'   => 100000,
            ])
            ->assertCreated();

        $fechas = Cartera::where('matricula_id', $this->matricula->id)
            ->where('status', Cartera::getStatusKey('Activa'))
            ->orderBy('numero_cuota')
            ->pluck('fecha_vencimiento')
            ->map(fn ($fecha) => $fecha->toDateString())
            ->all();

        $this->assertEquals(['2027-02-28', '2027-03-31', '2027-04-30'], $fechas);
    }

    /** @test */
    public function el_acuerdo_de_pago_debe_cubrir_el_saldo_pendiente(): void
    {
        $this->crearCartera(['status' => Cartera::getStatusKey('Activa'), 'valor' => 4800000, 'abono' => 0, 'descuento' => 0, 'saldo' => 4800000]);

        $this->actingAs($this->usuario)
            ->postJson(route('carteras.acuerdo-pago'), [
                'matricula_id'  => $this->matricula->id,
                'monto_inicial' => 500000,
                'numero_cuotas' => 8,
                'valor_cuota'   => 500000,
            ])
            ->assertUnprocessable()
            ->assertJsonFragment(['El acuerdo suma $4.500.000 y no cubre el saldo pendiente de $4.800.000 (faltan $300.000).']);

        // La cartera original no se reemplaza
        $this->assertDatabaseMissing('carteras', ['matricula_id' => $this->matricula->id, 'status' => Cartera::getStatusKey('En Acuerdo')]);
    }

    /** @test */
    public function acuerdo_pago_valida_campos_requeridos(): void
    {
        $this->actingAs($this->usuario)
            ->postJson(route('carteras.acuerdo-pago'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['matricula_id', 'monto_inicial', 'numero_cuotas', 'valor_cuota']);
    }

    // ─── HasCarteraStatus ─────────────────────────────────────────────────────

    /** @test */
    public function getStatusKey_retorna_el_entero_correcto(): void
    {
        $this->assertEquals(0, Cartera::getStatusKey('Activa'));
        $this->assertEquals(1, Cartera::getStatusKey('Abonada'));
        $this->assertEquals(2, Cartera::getStatusKey('Cerrada'));
        $this->assertEquals(3, Cartera::getStatusKey('Anulada'));
        $this->assertEquals(4, Cartera::getStatusKey('En Acuerdo'));
        $this->assertNull(Cartera::getStatusKey('Inexistente'));
    }

    /** @test */
    public function aplicar_pago_actualiza_saldo_y_status(): void
    {
        $cartera = $this->crearCartera(['valor' => 200000, 'saldo' => 200000]);
        $cartera->aplicarPago(100000);

        $cartera->refresh();
        $this->assertEquals(100000, $cartera->saldo);
        $this->assertEquals(100000, $cartera->abono);
        $this->assertEquals(Cartera::getStatusKey('Abonada'), $cartera->status);
    }

    /** @test */
    public function aplicar_pago_total_cierra_la_cartera(): void
    {
        $cartera = $this->crearCartera(['valor' => 100000, 'saldo' => 100000]);
        $cartera->aplicarPago(100000);

        $cartera->refresh();
        $this->assertEquals(0, $cartera->saldo);
        $this->assertEquals(Cartera::getStatusKey('Cerrada'), $cartera->status);
    }

    /** @test */
    public function revertir_pago_restaura_el_saldo(): void
    {
        $cartera = $this->crearCartera([
            'valor'  => 100000,
            'saldo'  => 0,
            'abono'  => 100000,
            'status' => Cartera::getStatusKey('Cerrada'),
        ]);

        $cartera->revertirPago(100000);
        $cartera->refresh();

        $this->assertEquals(100000, $cartera->saldo);
        $this->assertEquals(0, $cartera->abono);
        $this->assertEquals(Cartera::getStatusKey('Activa'), $cartera->status);
    }
}
