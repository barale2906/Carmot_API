<?php

namespace App\Http\Requests\Api\Inventarios;

/**
 * Validación para actualizar un producto alterno: los campos son opcionales.
 */
class UpdateInvProductoAlternoRequest extends StoreInvProductoAlternoRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $reglas = parent::rules();

        foreach (['nombre', 'grupo'] as $campo) {
            array_unshift($reglas[$campo], 'sometimes');
        }

        return $reglas;
    }
}
