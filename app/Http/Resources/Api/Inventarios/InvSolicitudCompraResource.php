<?php

namespace App\Http\Resources\Api\Inventarios;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para una solicitud de compra (formato de solicitud de insumos).
 */
class InvSolicitudCompraResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sede' => $this->whenLoaded('sede', fn () => [
                'id' => $this->sede->id,
                'nombre' => $this->sede->nombre,
            ]),
            'curso' => $this->whenLoaded('curso', fn () => $this->curso ? [
                'id' => $this->curso->id,
                'nombre' => $this->curso->nombre,
            ] : null),
            'solicitante' => $this->whenLoaded('solicitante', fn () => [
                'id' => $this->solicitante->id,
                'nombre' => $this->solicitante->name,
            ]),
            'fecha_solicitud' => $this->fecha_solicitud?->format('Y-m-d'),
            'status' => $this->status,
            'observaciones' => $this->observaciones,
            'items_count' => $this->whenCounted('items'),
            'items' => InvSolicitudCompraItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
        ];
    }
}
