<?php

namespace App\Http\Requests\Api\Inventarios;

use App\Models\Inventarios\InvProductoAlterno;
use App\Traits\HasActiveStatus;
use App\Traits\HasActiveStatusValidation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación para crear un producto alterno (compra ocasional fuera del catálogo).
 */
class StoreInvProductoAlternoRequest extends FormRequest
{
    use HasActiveStatus, HasActiveStatusValidation;

    /**
     * La autorización se resuelve con el middleware de permisos de la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'grupo' => ['required', Rule::in(InvProductoAlterno::GRUPOS)],
            'precio_estimado' => ['nullable', 'numeric', 'min:0'],
            'fuentes_compra' => ['nullable', 'array', 'max:10'],
            'fuentes_compra.*.lugar' => ['required', 'string', 'max:255'],
            'fuentes_compra.*.url' => ['nullable', 'url', 'max:2000'],
            'status' => self::getStatusValidationRule(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge([
            'nombre.required' => 'El nombre del producto es obligatorio.',
            'grupo.required' => 'La clasificación del producto es obligatoria.',
            'grupo.in' => 'La clasificación debe ser repuesto, herramienta, insumo o consumible.',
            'fuentes_compra.max' => 'Máximo 10 lugares de compra por producto.',
            'fuentes_compra.*.lugar.required' => 'El nombre del lugar de compra es obligatorio.',
            'fuentes_compra.*.url.url' => 'El enlace del lugar de compra no es válido.',
        ], self::getStatusValidationMessages());
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombre' => 'nombre',
            'descripcion' => 'descripción',
            'grupo' => 'clasificación',
            'precio_estimado' => 'precio estimado',
            'fuentes_compra' => 'lugares de compra',
            'status' => 'estado',
        ];
    }
}
