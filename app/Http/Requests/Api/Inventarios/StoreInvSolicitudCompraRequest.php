<?php

namespace App\Http\Requests\Api\Inventarios;

use App\Models\Inventarios\InvProductoAlterno;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación para crear una solicitud de compra.
 *
 * Cada ítem debe indicar exactamente un origen: un producto del catálogo de
 * inventario (producto_id), un producto alterno ya registrado
 * (producto_alterno_id) o los datos de uno nuevo (producto_alterno), que se
 * guarda en la base de datos alterna. Los productos fuera del catálogo exigen
 * justificación.
 */
class StoreInvSolicitudCompraRequest extends FormRequest
{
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
            'sede_id' => ['required', 'integer', 'exists:sedes,id'],
            'curso_id' => ['nullable', 'integer', 'exists:cursos,id'],
            'fecha_solicitud' => ['nullable', 'date'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.producto_id' => [
                'nullable',
                'integer',
                'required_without_all:items.*.producto_alterno_id,items.*.producto_alterno',
                'prohibits:items.*.producto_alterno_id,items.*.producto_alterno',
                Rule::exists('inv_productos', 'id')->where('status', 1)->whereNot('tipo', 'grupo')->whereNull('deleted_at'),
            ],
            'items.*.producto_alterno_id' => [
                'nullable',
                'integer',
                'prohibits:items.*.producto_alterno',
                Rule::exists('inv_productos_alternos', 'id')->where('status', 1)->whereNull('deleted_at'),
            ],
            'items.*.producto_alterno' => ['nullable', 'array'],
            'items.*.producto_alterno.nombre' => ['required_with:items.*.producto_alterno', 'string', 'max:255'],
            'items.*.producto_alterno.descripcion' => ['nullable', 'string', 'max:2000'],
            'items.*.producto_alterno.grupo' => ['required_with:items.*.producto_alterno', Rule::in(InvProductoAlterno::GRUPOS)],
            'items.*.producto_alterno.precio_estimado' => ['nullable', 'numeric', 'min:0'],
            'items.*.producto_alterno.fuentes_compra' => ['nullable', 'array', 'max:10'],
            'items.*.producto_alterno.fuentes_compra.*.lugar' => ['required', 'string', 'max:255'],
            'items.*.producto_alterno.fuentes_compra.*.url' => ['nullable', 'url', 'max:2000'],
            'items.*.cantidad' => ['required', 'integer', 'min:1'],
            'items.*.detalle' => ['nullable', 'string', 'max:2000'],
            'items.*.aplicacion' => ['nullable', 'string', 'max:255'],
            'items.*.justificacion' => ['required_without:items.*.producto_id', 'nullable', 'string', 'max:2000'],
            'items.*.enlace_referencia' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sede_id.required' => 'La sede es obligatoria.',
            'sede_id.exists' => 'La sede seleccionada no existe.',
            'curso_id.exists' => 'El programa seleccionado no existe.',
            'items.required' => 'Debe incluir al menos un elemento.',
            'items.min' => 'Debe incluir al menos un elemento.',
            'items.*.producto_id.required_without_all' => 'Cada elemento debe ser un producto del inventario o un producto alterno.',
            'items.*.producto_id.prohibits' => 'Un elemento no puede ser a la vez un producto del inventario y un producto alterno.',
            'items.*.producto_id.exists' => 'El producto de inventario no existe, está inactivo o es un grupo.',
            'items.*.producto_alterno_id.prohibits' => 'Indique un producto alterno existente o los datos de uno nuevo, no ambos.',
            'items.*.producto_alterno_id.exists' => 'El producto alterno no existe o está inactivo.',
            'items.*.producto_alterno.nombre.required_with' => 'El nombre del producto nuevo es obligatorio.',
            'items.*.producto_alterno.grupo.required_with' => 'La clasificación del producto nuevo es obligatoria.',
            'items.*.producto_alterno.grupo.in' => 'La clasificación debe ser repuesto, herramienta, insumo o consumible.',
            'items.*.producto_alterno.fuentes_compra.max' => 'Máximo 10 lugares de compra por producto.',
            'items.*.producto_alterno.fuentes_compra.*.lugar.required' => 'El nombre del lugar de compra es obligatorio.',
            'items.*.producto_alterno.fuentes_compra.*.url.url' => 'El enlace del lugar de compra no es válido.',
            'items.*.cantidad.required' => 'La cantidad es obligatoria.',
            'items.*.cantidad.min' => 'La cantidad debe ser al menos 1.',
            'items.*.justificacion.required_without' => 'Debe justificar para qué se necesita el producto que no es del inventario.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'sede_id' => 'sede',
            'curso_id' => 'programa',
            'fecha_solicitud' => 'fecha de solicitud',
            'items' => 'elementos',
            'items.*.aplicacion' => 'vehículo/motor',
            'items.*.enlace_referencia' => 'enlace de referencia',
        ];
    }
}
