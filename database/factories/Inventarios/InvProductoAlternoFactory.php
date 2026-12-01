<?php

namespace Database\Factories\Inventarios;

use App\Models\Inventarios\InvProductoAlterno;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvProductoAlterno>
 */
class InvProductoAlternoFactory extends Factory
{
    protected $model = InvProductoAlterno::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => $this->faker->unique()->words(3, true),
            'descripcion' => $this->faker->optional()->sentence(),
            'grupo' => $this->faker->randomElement(InvProductoAlterno::GRUPOS),
            'precio_estimado' => $this->faker->optional()->randomFloat(2, 1000, 500000),
            'fuentes_compra' => [['lugar' => 'Mercado Libre', 'url' => 'https://www.mercadolibre.com.co/item']],
            'status' => 1,
        ];
    }

    public function activo(): static
    {
        return $this->state(['status' => 1]);
    }

    public function inactivo(): static
    {
        return $this->state(['status' => 0]);
    }
}
