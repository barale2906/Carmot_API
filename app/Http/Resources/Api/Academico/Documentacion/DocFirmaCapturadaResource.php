<?php

namespace App\Http\Resources\Api\Academico\Documentacion;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Da forma a la respuesta JSON de una firma capturada.
 *
 * Nunca incluye la firma ni la huella: solo si existen y los datos de trazabilidad. El
 * contenido cifrado se descifra únicamente al imprimir el documento.
 */
class DocFirmaCapturadaResource extends JsonResource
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
            'entidad_type' => $this->entidad_type,
            'entidad_id' => $this->entidad_id,
            'tipo_documento_id' => $this->tipo_documento_id,
            'plantilla_id' => $this->plantilla_id,
            'clave_firma' => $this->clave_firma,
            'rol' => $this->rol,
            'tiene_firma' => $this->tiene_firma,
            'tiene_huella' => $this->tiene_huella,
            'huella_formato' => $this->huella_formato,
            'huella_dedo' => $this->huella_dedo,
            'huella_codigo_corto' => $this->huella_codigo_corto,
            'consentimiento_id' => $this->consentimiento_id,
            'dispositivo_firma' => $this->dispositivo_firma,
            'dispositivo_huella' => $this->dispositivo_huella,
            'capturado_por' => $this->capturado_por,
            'capturado_at' => $this->created_at?->toDateTimeString(),
            'revocada_at' => $this->revocada_at?->toDateTimeString(),
        ];
    }
}
