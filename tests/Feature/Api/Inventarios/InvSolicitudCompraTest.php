<?php

namespace Tests\Feature\Api\Inventarios;

use App\Models\Academico\Curso;
use App\Models\Configuracion\Sede;
use App\Models\Inventarios\InvAlmacen;
use App\Models\Inventarios\InvOrdenCompra;
use App\Models\Inventarios\InvProducto;
use App\Models\Inventarios\InvProductoAlterno;
use App\Models\Inventarios\InvProveedor;
use App\Models\Inventarios\InvSolicitudCompra;
use App\Models\Inventarios\InvSolicitudCompraItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Pruebas Feature del ciclo de vida de las solicitudes de compra: registro,
 * radicación, decisión por ítem y generación de órdenes de compra.
 */
class InvSolicitudCompraTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $aprobador;

    private Sede $sede;

    private InvProducto $producto;

    protected function setUp(): void
    {
        parent::setUp();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['inv_solicitudes', 'inv_solicitudesCrear', 'inv_solicitudesAprobar'] as $permiso) {
            Permission::create(['name' => $permiso, 'descripcion' => $permiso]);
        }

        $this->instructor = User::factory()->create();
        $this->instructor->givePermissionTo(['inv_solicitudes', 'inv_solicitudesCrear']);

        $this->aprobador = User::factory()->create();
        $this->aprobador->givePermissionTo(['inv_solicitudes', 'inv_solicitudesAprobar']);

        $this->sede = Sede::factory()->create();
        $this->producto = InvProducto::factory()->create(['tipo' => 'simple']);
    }

    /**
     * Crea una solicitud del instructor con un ítem de inventario y uno alterno.
     *
     * @return array{0: InvSolicitudCompra, 1: InvSolicitudCompraItem, 2: InvSolicitudCompraItem}
     */
    private function solicitudConItems(string $status = InvSolicitudCompra::STATUS_PENDIENTE): array
    {
        $solicitud = InvSolicitudCompra::factory()->create([
            'solicitante_id' => $this->instructor->id,
            'sede_id' => $this->sede->id,
            'status' => $status,
        ]);

        $inventario = InvSolicitudCompraItem::factory()->create([
            'solicitud_id' => $solicitud->id,
            'producto_id' => $this->producto->id,
            'cantidad' => 10,
        ]);
        $alterno = InvSolicitudCompraItem::factory()->alterno()->create([
            'solicitud_id' => $solicitud->id,
            'cantidad' => 2,
        ]);

        return [$solicitud, $inventario, $alterno];
    }

    // ─── store ────────────────────────────────────────────────────────────────

    /** @test */
    public function store_crea_solicitud_en_borrador_con_productos_de_inventario_y_alternos(): void
    {
        $existente = InvProductoAlterno::factory()->create();
        $curso = Curso::factory()->create();

        $response = $this->actingAs($this->instructor)
            ->postJson(route('inv-solicitudes-compra.store'), [
                'sede_id' => $this->sede->id,
                'curso_id' => $curso->id,
                'items' => [
                    ['producto_id' => $this->producto->id, 'cantidad' => 3],
                    ['producto_alterno_id' => $existente->id, 'cantidad' => 1, 'justificacion' => 'Prueba de ignición'],
                    [
                        'producto_alterno' => [
                            'nombre' => 'Punta lógica AUTEL PS100',
                            'grupo' => 'herramienta',
                            'fuentes_compra' => [['lugar' => 'Amazon', 'url' => 'https://www.amazon.com/dp/B0BW48DKFG']],
                        ],
                        'cantidad' => 1,
                        'aplicacion' => 'maqueta práctica',
                        'justificacion' => 'Leer voltajes e identificar tipos de señales',
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'borrador')
            ->assertJsonPath('data.solicitante.id', $this->instructor->id)
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.0.origen', 'inventario')
            ->assertJsonPath('data.items.2.origen', 'alterno');

        $this->assertSame(now()->toDateString(), $response->json('data.fecha_solicitud'));

        $nuevo = InvProductoAlterno::where('nombre', 'Punta lógica AUTEL PS100')->first();
        $this->assertNotNull($nuevo, 'El producto nuevo debe quedar en la base alterna.');
        $this->assertSame('Amazon', $nuevo->fuentes_compra[0]['lugar']);
    }

    /** @test */
    public function store_exige_justificacion_en_productos_alternos_pero_no_en_los_de_inventario(): void
    {
        $this->actingAs($this->instructor)
            ->postJson(route('inv-solicitudes-compra.store'), [
                'sede_id' => $this->sede->id,
                'items' => [
                    ['producto_id' => $this->producto->id, 'cantidad' => 1],
                    ['producto_alterno' => ['nombre' => 'Cinta', 'grupo' => 'consumible'], 'cantidad' => 1],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.1.justificacion'])
            ->assertJsonMissingValidationErrors(['items.0.justificacion']);
    }

    /** @test */
    public function store_rechaza_items_sin_origen_o_con_dos_origenes(): void
    {
        $alterno = InvProductoAlterno::factory()->create();

        $this->actingAs($this->instructor)
            ->postJson(route('inv-solicitudes-compra.store'), [
                'sede_id' => $this->sede->id,
                'items' => [
                    ['cantidad' => 1, 'justificacion' => 'sin origen'],
                    ['producto_id' => $this->producto->id, 'producto_alterno_id' => $alterno->id, 'cantidad' => 1],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.producto_id', 'items.1.producto_id']);
    }

    /** @test */
    public function store_no_admite_productos_grupo_ni_alternos_inactivos(): void
    {
        $grupo = InvProducto::factory()->grupo()->create();
        $inactivo = InvProductoAlterno::factory()->inactivo()->create();

        $this->actingAs($this->instructor)
            ->postJson(route('inv-solicitudes-compra.store'), [
                'sede_id' => $this->sede->id,
                'items' => [
                    ['producto_id' => $grupo->id, 'cantidad' => 1],
                    ['producto_alterno_id' => $inactivo->id, 'cantidad' => 1, 'justificacion' => 'x'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.producto_id', 'items.1.producto_alterno_id']);
    }

    /** @test */
    public function store_valida_sede_cantidad_y_items(): void
    {
        $this->actingAs($this->instructor)
            ->postJson(route('inv-solicitudes-compra.store'), [
                'items' => [['producto_id' => $this->producto->id, 'cantidad' => 0]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sede_id', 'items.0.cantidad']);

        $this->actingAs($this->instructor)
            ->postJson(route('inv-solicitudes-compra.store'), ['sede_id' => $this->sede->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);
    }

    /** @test */
    public function store_deniega_sin_permiso(): void
    {
        $this->actingAs($this->aprobador)
            ->postJson(route('inv-solicitudes-compra.store'), [])
            ->assertForbidden();
    }

    // ─── index / show ─────────────────────────────────────────────────────────

    /** @test */
    public function index_solo_muestra_las_solicitudes_del_solicitante(): void
    {
        $this->solicitudConItems();
        InvSolicitudCompra::factory()->pendiente()->create(); // de otro usuario

        $this->actingAs($this->instructor)
            ->getJson(route('inv-solicitudes-compra.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.items_count', 2)
            ->assertJsonStructure(['meta' => ['current_page', 'total']]);
    }

    /** @test */
    public function index_del_aprobador_incluye_radicadas_de_todos_pero_no_borradores_ajenos(): void
    {
        $this->solicitudConItems(InvSolicitudCompra::STATUS_PENDIENTE);
        $this->solicitudConItems(InvSolicitudCompra::STATUS_BORRADOR);

        $this->actingAs($this->aprobador)
            ->getJson(route('inv-solicitudes-compra.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    /** @test */
    public function index_filtra_por_status(): void
    {
        $this->solicitudConItems(InvSolicitudCompra::STATUS_PENDIENTE);
        $this->solicitudConItems(InvSolicitudCompra::STATUS_BORRADOR);

        $this->actingAs($this->instructor)
            ->getJson(route('inv-solicitudes-compra.index', ['status' => 'borrador']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'borrador');
    }

    /** @test */
    public function show_devuelve_detalle_con_ambos_tipos_de_producto(): void
    {
        [$solicitud] = $this->solicitudConItems();

        $this->actingAs($this->instructor)
            ->getJson(route('inv-solicitudes-compra.show', $solicitud))
            ->assertOk()
            ->assertJsonPath('data.items.0.producto.id', $this->producto->id)
            ->assertJsonStructure(['data' => ['items' => [1 => ['producto_alterno' => ['nombre', 'fuentes_compra']]]]]);
    }

    /** @test */
    public function show_niega_solicitud_ajena_y_borrador_ajeno(): void
    {
        [$pendiente] = $this->solicitudConItems(InvSolicitudCompra::STATUS_PENDIENTE);
        [$borrador] = $this->solicitudConItems(InvSolicitudCompra::STATUS_BORRADOR);
        $otro = User::factory()->create();
        $otro->givePermissionTo('inv_solicitudes');

        $this->actingAs($otro)->getJson(route('inv-solicitudes-compra.show', $pendiente))->assertForbidden();
        $this->actingAs($this->aprobador)->getJson(route('inv-solicitudes-compra.show', $pendiente))->assertOk();
        $this->actingAs($this->aprobador)->getJson(route('inv-solicitudes-compra.show', $borrador))->assertForbidden();
    }

    /** @test */
    public function show_conserva_los_productos_aunque_hayan_sido_eliminados(): void
    {
        [$solicitud, $inventario, $alterno] = $this->solicitudConItems();
        $this->producto->delete();
        $alterno->productoAlterno->delete();

        $this->actingAs($this->instructor)
            ->getJson(route('inv-solicitudes-compra.show', $solicitud))
            ->assertOk()
            ->assertJsonPath('data.items.0.producto.id', $this->producto->id)
            ->assertJsonPath('data.items.1.producto_alterno.id', $alterno->producto_alterno_id);
    }

    /** @test */
    public function filters_devuelve_clasificaciones_y_estados(): void
    {
        $this->actingAs($this->instructor)
            ->getJson(route('inv-solicitudes-compra.filters'))
            ->assertOk()
            ->assertJsonPath('data.grupos', ['repuesto', 'herramienta', 'insumo', 'consumible'])
            ->assertJsonPath('data.estados.0', 'borrador');
    }

    // ─── update ───────────────────────────────────────────────────────────────

    /** @test */
    public function update_reemplaza_los_items_de_un_borrador(): void
    {
        [$solicitud] = $this->solicitudConItems(InvSolicitudCompra::STATUS_BORRADOR);

        $this->actingAs($this->instructor)
            ->putJson(route('inv-solicitudes-compra.update', $solicitud), [
                'observaciones' => 'Urgente',
                'items' => [['producto_id' => $this->producto->id, 'cantidad' => 7]],
            ])
            ->assertOk()
            ->assertJsonPath('data.observaciones', 'Urgente')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.cantidad', 7);

        $this->assertSame(1, $solicitud->items()->count());
    }

    /** @test */
    public function update_sin_items_conserva_los_actuales(): void
    {
        [$solicitud] = $this->solicitudConItems(InvSolicitudCompra::STATUS_BORRADOR);

        $this->actingAs($this->instructor)
            ->putJson(route('inv-solicitudes-compra.update', $solicitud), ['observaciones' => 'Solo nota'])
            ->assertOk();

        $this->assertSame(2, $solicitud->items()->count());
    }

    /** @test */
    public function update_rechaza_solicitud_ya_enviada(): void
    {
        [$solicitud] = $this->solicitudConItems(InvSolicitudCompra::STATUS_PENDIENTE);

        $this->actingAs($this->instructor)
            ->putJson(route('inv-solicitudes-compra.update', $solicitud), ['observaciones' => 'x'])
            ->assertUnprocessable();
    }

    /** @test */
    public function update_solo_lo_hace_el_autor(): void
    {
        [$solicitud] = $this->solicitudConItems(InvSolicitudCompra::STATUS_BORRADOR);
        $otro = User::factory()->create();
        $otro->givePermissionTo(['inv_solicitudes', 'inv_solicitudesCrear']);

        $this->actingAs($otro)
            ->putJson(route('inv-solicitudes-compra.update', $solicitud), ['observaciones' => 'x'])
            ->assertForbidden();
    }

    // ─── enviar / cancelar ────────────────────────────────────────────────────

    /** @test */
    public function enviar_pasa_de_borrador_a_pendiente(): void
    {
        [$solicitud] = $this->solicitudConItems(InvSolicitudCompra::STATUS_BORRADOR);

        $this->actingAs($this->instructor)
            ->postJson(route('inv-solicitudes-compra.enviar', $solicitud))
            ->assertOk()
            ->assertJsonPath('data.status', 'pendiente');
    }

    /** @test */
    public function enviar_rechaza_solicitud_sin_items_o_ya_enviada(): void
    {
        $vacia = InvSolicitudCompra::factory()->create(['solicitante_id' => $this->instructor->id]);
        [$enviada] = $this->solicitudConItems(InvSolicitudCompra::STATUS_PENDIENTE);

        $this->actingAs($this->instructor)->postJson(route('inv-solicitudes-compra.enviar', $vacia))->assertUnprocessable();
        $this->actingAs($this->instructor)->postJson(route('inv-solicitudes-compra.enviar', $enviada))->assertUnprocessable();
    }

    /** @test */
    public function enviar_deniega_sin_permiso_y_a_quien_no_es_el_autor(): void
    {
        [$solicitud] = $this->solicitudConItems(InvSolicitudCompra::STATUS_BORRADOR);
        $otro = User::factory()->create();
        $otro->givePermissionTo('inv_solicitudesCrear');

        $this->actingAs($this->aprobador)->postJson(route('inv-solicitudes-compra.enviar', $solicitud))->assertForbidden();
        $this->actingAs($otro)->postJson(route('inv-solicitudes-compra.enviar', $solicitud))->assertForbidden();
    }

    /** @test */
    public function cancelar_funciona_en_borrador_y_en_pendiente_sin_decisiones(): void
    {
        [$borrador] = $this->solicitudConItems(InvSolicitudCompra::STATUS_BORRADOR);
        [$pendiente] = $this->solicitudConItems(InvSolicitudCompra::STATUS_PENDIENTE);

        $this->actingAs($this->instructor)
            ->postJson(route('inv-solicitudes-compra.cancelar', $borrador))
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelada');
        $this->actingAs($this->instructor)
            ->postJson(route('inv-solicitudes-compra.cancelar', $pendiente))
            ->assertOk();
    }

    /** @test */
    public function cancelar_rechaza_solicitud_con_items_decididos_o_resuelta(): void
    {
        [$parcial, $inventario] = $this->solicitudConItems();
        $inventario->update(['status' => InvSolicitudCompraItem::STATUS_RECHAZADO]);
        [$resuelta] = $this->solicitudConItems(InvSolicitudCompra::STATUS_RESUELTA);

        $this->actingAs($this->instructor)->postJson(route('inv-solicitudes-compra.cancelar', $parcial))->assertUnprocessable();
        $this->actingAs($this->instructor)->postJson(route('inv-solicitudes-compra.cancelar', $resuelta))->assertUnprocessable();
    }

    // ─── decidir ──────────────────────────────────────────────────────────────

    /** @test */
    public function decidir_aprobando_un_producto_de_inventario_genera_la_orden_de_compra(): void
    {
        [$solicitud, $inventario] = $this->solicitudConItems();
        $proveedor = InvProveedor::factory()->create();
        $almacen = InvAlmacen::factory()->create(['sede_id' => $this->sede->id]);

        $response = $this->actingAs($this->aprobador)
            ->postJson(route('inv-solicitudes-compra.decidir', $solicitud), [
                'almacen_id' => $almacen->id,
                'decisiones' => [[
                    'item_id' => $inventario->id,
                    'aprobado' => true,
                    'cantidad_aprobada' => 8,
                    'proveedor_id' => $proveedor->id,
                    'precio_costo_unitario' => 2500,
                ]],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'ordenes_compra')
            ->assertJsonPath('data.status', 'pendiente');

        $orden = InvOrdenCompra::with('items')->findOrFail($response->json('ordenes_compra.0.id'));
        $this->assertSame(InvOrdenCompra::STATUS_BORRADOR, $orden->status);
        $this->assertSame($proveedor->id, $orden->proveedor_id);
        $this->assertSame($almacen->id, $orden->almacen_id);
        $this->assertSame($this->aprobador->id, $orden->responsable_id);
        $this->assertSame(20000.0, (float) $orden->total);
        $this->assertSame($this->producto->id, $orden->items[0]->producto_id);
        $this->assertSame(8, $orden->items[0]->cantidad_solicitada);

        $inventario->refresh();
        $this->assertSame('aprobado', $inventario->status);
        $this->assertSame(8, $inventario->cantidad_aprobada);
        $this->assertSame($orden->id, $inventario->orden_compra_id);
        $this->assertSame($this->aprobador->id, $inventario->decidido_por);
        $this->assertNotNull($inventario->decidido_en);
    }

    /** @test */
    public function decidir_un_producto_alterno_no_genera_orden_de_compra(): void
    {
        [$solicitud, , $alterno] = $this->solicitudConItems();

        $this->actingAs($this->aprobador)
            ->postJson(route('inv-solicitudes-compra.decidir', $solicitud), [
                'decisiones' => [['item_id' => $alterno->id, 'aprobado' => true]],
            ])
            ->assertOk()
            ->assertJsonCount(0, 'ordenes_compra');

        $alterno->refresh();
        $this->assertSame('aprobado', $alterno->status);
        $this->assertSame(2, $alterno->cantidad_aprobada);
        $this->assertNull($alterno->orden_compra_id);
        $this->assertSame(0, InvOrdenCompra::count());
    }

    /** @test */
    public function decidir_rechazando_exige_motivo_y_no_genera_orden(): void
    {
        [$solicitud, $inventario] = $this->solicitudConItems();

        $this->actingAs($this->aprobador)
            ->postJson(route('inv-solicitudes-compra.decidir', $solicitud), [
                'decisiones' => [['item_id' => $inventario->id, 'aprobado' => false]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['decisiones.0.observacion']);

        $this->actingAs($this->aprobador)
            ->postJson(route('inv-solicitudes-compra.decidir', $solicitud), [
                'decisiones' => [['item_id' => $inventario->id, 'aprobado' => false, 'observacion' => 'Hay stock en bodega']],
            ])
            ->assertOk();

        $inventario->refresh();
        $this->assertSame('rechazado', $inventario->status);
        $this->assertSame('Hay stock en bodega', $inventario->observacion_decision);
        $this->assertSame(0, InvOrdenCompra::count());
    }

    /** @test */
    public function decidir_todos_los_items_resuelve_la_solicitud(): void
    {
        [$solicitud, $inventario, $alterno] = $this->solicitudConItems();
        $proveedor = InvProveedor::factory()->create();
        $almacen = InvAlmacen::factory()->create(['sede_id' => $this->sede->id]);

        $this->actingAs($this->aprobador)
            ->postJson(route('inv-solicitudes-compra.decidir', $solicitud), [
                'almacen_id' => $almacen->id,
                'decisiones' => [
                    ['item_id' => $inventario->id, 'aprobado' => true, 'proveedor_id' => $proveedor->id],
                    ['item_id' => $alterno->id, 'aprobado' => false, 'observacion' => 'No es prioritario'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'resuelta');
    }

    /** @test */
    public function decidir_agrupa_en_una_orden_por_proveedor(): void
    {
        [$solicitud, $inventario] = $this->solicitudConItems();
        $segundo = InvSolicitudCompraItem::factory()->create([
            'solicitud_id' => $solicitud->id,
            'producto_id' => InvProducto::factory()->create()->id,
        ]);
        $tercero = InvSolicitudCompraItem::factory()->create([
            'solicitud_id' => $solicitud->id,
            'producto_id' => InvProducto::factory()->create()->id,
        ]);
        [$a, $b] = InvProveedor::factory()->count(2)->create();
        $almacen = InvAlmacen::factory()->create(['sede_id' => $this->sede->id]);

        $this->actingAs($this->aprobador)
            ->postJson(route('inv-solicitudes-compra.decidir', $solicitud), [
                'almacen_id' => $almacen->id,
                'decisiones' => [
                    ['item_id' => $inventario->id, 'aprobado' => true, 'proveedor_id' => $a->id],
                    ['item_id' => $segundo->id, 'aprobado' => true, 'proveedor_id' => $a->id],
                    ['item_id' => $tercero->id, 'aprobado' => true, 'proveedor_id' => $b->id],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'ordenes_compra');

        $this->assertSame(2, InvOrdenCompra::where('proveedor_id', $a->id)->first()->items()->count());
        $this->assertSame(1, InvOrdenCompra::where('proveedor_id', $b->id)->first()->items()->count());
    }

    /** @test */
    public function decidir_exige_proveedor_y_almacen_al_aprobar_inventario(): void
    {
        [$solicitud, $inventario] = $this->solicitudConItems();

        $this->actingAs($this->aprobador)
            ->postJson(route('inv-solicitudes-compra.decidir', $solicitud), [
                'decisiones' => [['item_id' => $inventario->id, 'aprobado' => true]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['decisiones.0.proveedor_id', 'almacen_id']);

        $this->assertSame('pendiente', $inventario->fresh()->status);
    }

    /** @test */
    public function decidir_no_admite_aprobar_mas_de_lo_solicitado(): void
    {
        [$solicitud, , $alterno] = $this->solicitudConItems();

        $this->actingAs($this->aprobador)
            ->postJson(route('inv-solicitudes-compra.decidir', $solicitud), [
                'decisiones' => [['item_id' => $alterno->id, 'aprobado' => true, 'cantidad_aprobada' => 5]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['decisiones.0.cantidad_aprobada']);
    }

    /** @test */
    public function decidir_rechaza_items_de_otra_solicitud(): void
    {
        [$solicitud] = $this->solicitudConItems();
        [, , $ajeno] = $this->solicitudConItems();

        $this->actingAs($this->aprobador)
            ->postJson(route('inv-solicitudes-compra.decidir', $solicitud), [
                'decisiones' => [['item_id' => $ajeno->id, 'aprobado' => true]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['decisiones.0.item_id']);
    }

    /** @test */
    public function decidir_no_permite_decidir_dos_veces_el_mismo_item(): void
    {
        [$solicitud, , $alterno] = $this->solicitudConItems();
        $payload = ['decisiones' => [['item_id' => $alterno->id, 'aprobado' => true]]];

        $this->actingAs($this->aprobador)->postJson(route('inv-solicitudes-compra.decidir', $solicitud), $payload)->assertOk();
        $this->actingAs($this->aprobador)
            ->postJson(route('inv-solicitudes-compra.decidir', $solicitud), $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', "El ítem #{$alterno->id} ya fue decidido.");
    }

    /** @test */
    public function decidir_exige_solicitud_pendiente(): void
    {
        [$borrador, , $alterno] = $this->solicitudConItems(InvSolicitudCompra::STATUS_BORRADOR);

        $this->actingAs($this->aprobador)
            ->postJson(route('inv-solicitudes-compra.decidir', $borrador), [
                'decisiones' => [['item_id' => $alterno->id, 'aprobado' => true]],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Solo se pueden decidir solicitudes pendientes.');
    }

    /** @test */
    public function decidir_deniega_sin_permiso_de_aprobar(): void
    {
        [$solicitud, , $alterno] = $this->solicitudConItems();

        $this->actingAs($this->instructor)
            ->postJson(route('inv-solicitudes-compra.decidir', $solicitud), [
                'decisiones' => [['item_id' => $alterno->id, 'aprobado' => true]],
            ])
            ->assertForbidden();
    }
}
