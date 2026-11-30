<?php

namespace App\Http\Requests\Api\Configuracion;

use App\Traits\HasActiveStatus;
use App\Traits\HasActiveStatusValidation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInstitutoRequest extends FormRequest
{
    use HasActiveStatus, HasActiveStatusValidation;

    /**
     * La autorización se resuelve con el middleware de permisos del controlador.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación para crear un instituto.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'razon_social' => ['required', 'string', 'max:255'],
            'nombre_comercial' => ['required', 'string', 'max:255'],
            'nit' => ['required', 'string', 'max:20', Rule::unique('institutos', 'nit')->whereNull('deleted_at')],
            'digito_verificacion' => ['nullable', 'digits:1'],
            'poblacion_id' => ['nullable', 'integer', 'exists:poblacions,id'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'sitio_web' => ['nullable', 'string', 'max:255'],
            'resolucion_numero' => ['nullable', 'string', 'max:100'],
            'resolucion_fecha' => ['nullable', 'date'],
            'resolucion_entidad' => ['nullable', 'string', 'max:255'],
            'logo_path' => ['nullable', 'string', 'max:255'],
            'status' => self::getStatusValidationRule(),
        ];
    }

    /**
     * Mensajes de validación en español.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge([
            'razon_social.required' => 'La razón social es obligatoria.',
            'nombre_comercial.required' => 'El nombre comercial es obligatorio.',
            'nit.required' => 'El NIT es obligatorio.',
            'nit.unique' => 'Ya existe un instituto con este NIT.',
            'digito_verificacion.digits' => 'El dígito de verificación es un solo número.',
            'poblacion_id.exists' => 'La ciudad seleccionada no existe.',
            'email.email' => 'El correo electrónico no es válido.',
        ], self::getStatusValidationMessages());
    }

    /**
     * Nombres legibles de los campos.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'razon_social' => 'razón social',
            'nombre_comercial' => 'nombre comercial',
            'nit' => 'NIT',
            'digito_verificacion' => 'dígito de verificación',
            'poblacion_id' => 'ciudad',
            'direccion' => 'dirección',
            'telefono' => 'teléfono',
            'email' => 'correo electrónico',
            'sitio_web' => 'sitio web',
            'resolucion_numero' => 'número de resolución',
            'resolucion_fecha' => 'fecha de la resolución',
            'resolucion_entidad' => 'entidad de la resolución',
            'logo_path' => 'logo',
            'status' => 'estado',
        ];
    }
}
