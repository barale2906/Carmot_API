<?php

namespace Database\Factories\Inventarios;

use App\Models\Configuracion\Sede;
use App\Models\Inventarios\InvSolicitudCompra;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvSolicitudCompra>
 */
class InvSolicitudCompraFactory extends Factory
{
    protected $model = InvSolicitudCompra::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sede_id' => Sede::factory(),
            'curso_id' => null,
            'solicitante_id' => User::factory(),
            'fecha_solicitud' => now()->toDateString(),
            'status' => InvSolicitudCompra::STATUS_BORRADOR,
            'observaciones' => null,
        ];
    }

    /**
     * Solicitud radicada que espera decisión.
     */
    public function pendiente(): static
    {
        return $this->state(['status' => InvSolicitudCompra::STATUS_PENDIENTE]);
    }
}
