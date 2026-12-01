<?php

namespace App\Http\Requests\Api\Inventarios;

use App\Models\Inventarios\InvSolicitudCompraItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación de la decisión (aprobar / rechazar) sobre ítems de una solicitud.
 *
 * Aprobar un ítem del catálogo de inventario genera una orden de compra, por lo
 * que exige proveedor y, para la decisión, el almacén destino. Rechazar exige
 * el motivo.
 */
class DecidirInvSolicitudCompraRequest extends FormRequest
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
            'almacen_id' => [
                'nullable',
                'integer',
                Rule::exists('inv_almacenes', 'id')->where('status', 1)->whereNull('deleted_at'),
            ],
            'decisiones' => ['required', 'array', 'min:1'],
            'decisiones.*.item_id' => ['required', 'integer', 'distinct'],
            'decisiones.*.aprobado' => ['required', 'boolean'],
            'decisiones.*.cantidad_aprobada' => ['nullable', 'integer', 'min:1'],
            'decisiones.*.observacion' => ['nullable', 'string', 'max:2000'],
            'decisiones.*.proveedor_id' => [
                'nullable',
                'integer',
                Rule::exists('inv_proveedores', 'id')->where('status', 1)->whereNull('deleted_at'),
            ],
            'decisiones.*.precio_costo_unitario' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'almacen_id.exists' => 'El almacén seleccionado no existe o está inactivo.',
            'decisiones.required' => 'Debe indicar la decisión de al menos un elemento.',
            'decisiones.min' => 'Debe indicar la decisión de al menos un elemento.',
            'decisiones.*.item_id.required' => 'El elemento a decidir es obligatorio.',
            'decisiones.*.item_id.distinct' => 'Un elemento no puede decidirse dos veces en la misma petición.',
            'decisiones.*.aprobado.required' => 'Debe indicar si el elemento se aprueba o se rechaza.',
            'decisiones.*.aprobado.boolean' => 'La aprobación debe ser verdadero o falso.',
            'decisiones.*.cantidad_aprobada.min' => 'La cantidad aprobada debe ser al menos 1.',
            'decisiones.*.proveedor_id.exists' => 'El proveedor seleccionado no existe o está inactivo.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'almacen_id' => 'almacén',
            'decisiones' => 'decisiones',
            'decisiones.*.cantidad_aprobada' => 'cantidad aprobada',
            'decisiones.*.proveedor_id' => 'proveedor',
        ];
    }

    /**
     * Reglas que dependen de la solicitud y de cada ítem: pertenencia, cantidad
     * máxima, motivo del rechazo y datos de compra de los ítems de inventario.
     *
     * @param  \Illuminate\Validation\Validator  $validator
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $items = $this->route('solicitudCompra')->items()->get()->keyBy('id');
            $apruebaInventario = false;

            foreach ($this->input('decisiones') as $i => $decision) {
                /** @var InvSolicitudCompraItem|null $item */
                $item = $items->get($decision['item_id']);

                if (! $item) {
                    $validator->errors()->add("decisiones.{$i}.item_id", 'El elemento no pertenece a esta solicitud.');

                    continue;
                }

                if (! $this->boolean("decisiones.{$i}.aprobado")) {
                    if (blank($decision['observacion'] ?? null)) {
                        $validator->errors()->add("decisiones.{$i}.observacion", 'Debe indicar el motivo del rechazo.');
                    }

                    continue;
                }

                if (($decision['cantidad_aprobada'] ?? $item->cantidad) > $item->cantidad) {
                    $validator->errors()->add(
                        "decisiones.{$i}.cantidad_aprobada",
                        "La cantidad aprobada no puede superar la solicitada ({$item->cantidad})."
                    );
                }

                if ($item->esDeInventario()) {
                    $apruebaInventario = true;

                    if (blank($decision['proveedor_id'] ?? null)) {
                        $validator->errors()->add("decisiones.{$i}.proveedor_id", 'El proveedor es obligatorio para aprobar un producto del inventario.');
                    }
                }
            }

            if ($apruebaInventario && blank($this->input('almacen_id'))) {
                $validator->errors()->add('almacen_id', 'El almacén destino es obligatorio para generar las órdenes de compra.');
            }
        });
    }
}
