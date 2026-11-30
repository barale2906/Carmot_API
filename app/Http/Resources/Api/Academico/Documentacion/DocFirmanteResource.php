<?php

namespace App\Http\Resources\Api\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocFirmante;
use App\Models\Academico\Matricula;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Da forma a la respuesta JSON de un firmante.
 *
 * Nunca incluye la firma ni la huella: solo si existen, el formato y el dedo de la huella
 * y su código corto (el que se imprime en el sello).
 */
class DocFirmanteResource extends JsonResource
{
    /**
     * Transforma el recurso en un arreglo.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'tipo_identificacion' => $this->tipo_identificacion,
            'tipo_identificacion_texto' => Matricula::TIPOS_IDENTIFICACION[$this->tipo_identificacion] ?? null,
            'documento' => $this->documento,
            'cargo' => $this->cargo,
            'user_id' => $this->user_id,
            'tiene_firma' => $this->tiene_firma,
            'tiene_huella' => $this->tiene_huella,
            'huella_formato' => $this->huella_formato,
            'huella_dedo' => $this->huella_dedo,
            'huella_codigo_corto' => $this->huella_codigo_corto,
            'status' => $this->status,
            'status_text' => DocFirmante::getStatusText($this->status),
            'aprobado_por' => $this->aprobado_por,
            'aprobado_at' => $this->aprobado_at?->toDateTimeString(),
            'reemplaza_id' => $this->reemplaza_id,
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
            'deleted_at' => $this->deleted_at?->toDateTimeString(),
        ];
    }
}
