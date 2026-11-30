<?php

namespace App\Http\Requests\Api\Academico\Documentacion;

class UpdateDocFirmanteRequest extends StoreDocFirmanteRequest
{
    /**
     * Reglas de validación para modificar un firmante En Proceso. Los campos son opcionales;
     * `firma` o `huella` en nulo las quitan.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $reglas = [];

        foreach (parent::rules() as $campo => $regla) {
            $reglas[$campo] = is_array($regla) ? array_merge(['sometimes'], $regla) : 'sometimes|'.$regla;
        }

        return $reglas;
    }
}
