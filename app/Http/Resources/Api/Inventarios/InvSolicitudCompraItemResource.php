<?php

namespace App\Http\Resources\Api\Inventarios;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para un ítem (renglón) de una solicitud de compra.
 *
 * `origen` indica si el ítem es del catálogo ('inventario') o de la base de
 * datos alterna ('alterno'); solo uno de `producto` / `producto_alterno` viene lleno.
 */
class InvSolicitudCompraItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'solicitud_id' => $this->solicitud_id,
            'origen' => $this->esDeInventario() ? 'inventario' : 'alterno',
            'producto' => $this->whenLoaded('producto', fn () => $this->producto ? [
                'id' => $this->producto->id,
                'codigo' => $this->producto->codigo,
                'nombre' => $this->producto->nombre,
            ] : null),
            'producto_alterno' => $this->whenLoaded('productoAlterno', fn () => $this->productoAlterno ? [
                'id' => $this->productoAlterno->id,
                'nombre' => $this->productoAlterno->nombre,
                'descripcion' => $this->productoAlterno->descripcion,
                'grupo' => $this->productoAlterno->grupo,
                'precio_estimado' => $this->productoAlterno->precio_estimado,
                'fuentes_compra' => $this->productoAlterno->fuentes_compra ?? [],
            ] : null),
            'cantidad' => $this->cantidad,
            'detalle' => $this->detalle,
            'aplicacion' => $this->aplicacion,
            'justificacion' => $this->justificacion,
            'enlace_referencia' => $this->enlace_referencia,
            'status' => $this->status,
            'cantidad_aprobada' => $this->cantidad_aprobada,
            'observacion_decision' => $this->observacion_decision,
            'decidido_por' => $this->whenLoaded('decisor', fn () => $this->decisor ? [
                'id' => $this->decisor->id,
                'nombre' => $this->decisor->name,
            ] : null),
            'decidido_en' => $this->decidido_en?->format('Y-m-d H:i:s'),
            'orden_compra_id' => $this->orden_compra_id,
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
        ];
    }
}
