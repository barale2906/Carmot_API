<?php

namespace App\Http\Requests\Api\Academico\Documentacion;

use App\Http\Requests\Api\Academico\Documentacion\Concerns\ReglasFirmaYHuella;
use App\Models\Academico\Matricula;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocFirmanteRequest extends FormRequest
{
    use ReglasFirmaYHuella;

    /**
     * La autorización se resuelve con el middleware de permisos del controlador.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación para registrar un firmante. La firma y la huella son opcionales.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nombre' => 'required|string|max:255',
            'tipo_identificacion' => ['required', 'string', Rule::in(array_keys(Matricula::TIPOS_IDENTIFICACION))],
            'documento' => 'required|string|max:30',
            'cargo' => 'required|string|max:150',
            'user_id' => 'nullable|integer|exists:users,id',
        ] + $this->reglasFirmaYHuella();
    }

    /**
     * Mensajes de validación personalizados.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del firmante es obligatorio.',
            'tipo_identificacion.required' => 'El tipo de identificación es obligatorio.',
            'tipo_identificacion.in' => 'El tipo de identificación no es válido.',
            'documento.required' => 'El documento del firmante es obligatorio.',
            'cargo.required' => 'El cargo del firmante es obligatorio.',
            'user_id.exists' => 'El usuario seleccionado no existe.',
            'huella.formato.in' => 'El formato de la huella debe ser uno de: '.implode(', ', config('firmas.formatos_huella')).'.',
            'huella.dedo.in' => 'El dedo de la huella no es válido.',
        ];
    }

    /**
     * Nombres legibles de los campos para los mensajes de error.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombre' => 'nombre',
            'tipo_identificacion' => 'tipo de identificación',
            'documento' => 'documento',
            'cargo' => 'cargo',
            'user_id' => 'usuario',
        ] + $this->atributosFirmaYHuella();
    }
}
