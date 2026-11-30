<?php

namespace App\Http\Requests\Api\Configuracion;

use Illuminate\Validation\Rule;

class UpdateInstitutoRequest extends StoreInstitutoRequest
{
    /**
     * Reglas de validación para actualizar un instituto: los campos son opcionales
     * y el NIT ignora al propio registro.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $reglas = parent::rules();

        foreach (['razon_social', 'nombre_comercial'] as $campo) {
            array_unshift($reglas[$campo], 'sometimes');
        }

        $reglas['nit'] = [
            'sometimes', 'required', 'string', 'max:20',
            Rule::unique('institutos', 'nit')->ignore($this->route('instituto'))->whereNull('deleted_at'),
        ];

        return $reglas;
    }
}
