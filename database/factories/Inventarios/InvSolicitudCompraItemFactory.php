<?php

namespace Database\Factories\Inventarios;

use App\Models\Inventarios\InvProducto;
use App\Models\Inventarios\InvProductoAlterno;
use App\Models\Inventarios\InvSolicitudCompra;
use App\Models\Inventarios\InvSolicitudCompraItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Por defecto genera un ítem de producto de inventario; use alterno() para el otro origen.
 *
 * @extends Factory<InvSolicitudCompraItem>
 */
class InvSolicitudCompraItemFactory extends Factory
{
    protected $model = InvSolicitudCompraItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'solicitud_id' => InvSolicitudCompra::factory(),
            'producto_id' => InvProducto::factory(),
            'producto_alterno_id' => null,
            'cantidad' => $this->faker->numberBetween(1, 20),
            'detalle' => null,
            'aplicacion' => null,
            'justificacion' => $this->faker->sentence(),
            'enlace_referencia' => null,
            'status' => InvSolicitudCompraItem::STATUS_PENDIENTE,
        ];
    }

    /**
     * Ítem de un producto alterno (fuera del catálogo de inventario).
     */
    public function alterno(): static
    {
        return $this->state([
            'producto_id' => null,
            'producto_alterno_id' => InvProductoAlterno::factory(),
        ]);
    }
}
