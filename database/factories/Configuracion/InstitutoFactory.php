<?php

namespace Database\Factories\Configuracion;

use App\Models\Configuracion\Instituto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Configuracion\Instituto>
 */
class InstitutoFactory extends Factory
{
    protected $model = Instituto::class;

    public function definition(): array
    {
        return [
            'razon_social' => fake()->unique()->company().' S.A.S.',
            'nombre_comercial' => fake()->company(),
            'nit' => fake()->unique()->numerify('9########'),
            'digito_verificacion' => fake()->numerify('#'),
            'direccion' => fake()->streetAddress(),
            'telefono' => fake()->numerify('3#########'),
            'email' => fake()->safeEmail(),
            'status' => 1,
        ];
    }

    public function inactivo(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 0]);
    }
}
