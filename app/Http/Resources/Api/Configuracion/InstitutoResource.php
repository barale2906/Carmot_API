<?php

namespace App\Http\Resources\Api\Configuracion;

use App\Traits\HasActiveStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InstitutoResource extends JsonResource
{
    use HasActiveStatus;

    /**
     * Transforma el recurso en un array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'razon_social' => $this->razon_social,
            'nombre_comercial' => $this->nombre_comercial,
            'nit' => $this->nit,
            'digito_verificacion' => $this->digito_verificacion,
            'nit_completo' => $this->nit_completo,
            'poblacion_id' => $this->poblacion_id,
            'poblacion' => $this->whenLoaded('poblacion', fn () => [
                'id' => $this->poblacion->id,
                'nombre' => $this->poblacion->nombre,
            ]),
            'direccion' => $this->direccion,
            'telefono' => $this->telefono,
            'email' => $this->email,
            'sitio_web' => $this->sitio_web,
            'resolucion_numero' => $this->resolucion_numero,
            'resolucion_fecha' => $this->resolucion_fecha?->format('Y-m-d'),
            'resolucion_entidad' => $this->resolucion_entidad,
            'logo_path' => $this->logo_path,
            'status' => $this->status,
            'status_text' => self::getActiveStatusText($this->status),
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
            'deleted_at' => $this->deleted_at?->format('Y-m-d H:i:s'),
        ];
    }
}
