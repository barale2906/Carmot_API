<?php

namespace Database\Factories\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocFirmante;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Academico\Documentacion\DocFirmante>
 */
class DocFirmanteFactory extends Factory
{
    protected $model = DocFirmante::class;

    /**
     * Firmante En Proceso, sin firma ni huella.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->name(),
            'tipo_identificacion' => 'CC',
            'documento' => fake()->unique()->numerify('##########'),
            'cargo' => 'Representante legal',
            'status' => DocFirmante::STATUS_EN_PROCESO,
        ];
    }

    /**
     * Firmante aprobado: el único que se puede elegir en una plantilla.
     */
    public function aprobado(): static
    {
        return $this->state(fn () => [
            'status' => DocFirmante::STATUS_APROBADO,
            'aprobado_at' => now(),
        ]);
    }

    /**
     * Firmante inactivo.
     */
    public function inactivo(): static
    {
        return $this->state(fn () => ['status' => DocFirmante::STATUS_INACTIVO]);
    }
}
