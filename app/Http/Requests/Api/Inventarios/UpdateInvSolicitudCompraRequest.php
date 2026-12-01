<?php

namespace App\Http\Requests\Api\Inventarios;

/**
 * Validación para actualizar una solicitud de compra en borrador: la sede y los
 * ítems son opcionales, pero si se envían los ítems reemplazan a los actuales.
 */
class UpdateInvSolicitudCompraRequest extends StoreInvSolicitudCompraRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $reglas = parent::rules();

        foreach (['sede_id', 'items'] as $campo) {
            array_unshift($reglas[$campo], 'sometimes');
        }

        return $reglas;
    }
}
