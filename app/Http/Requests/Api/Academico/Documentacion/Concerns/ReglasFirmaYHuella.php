<?php

namespace App\Http\Requests\Api\Academico\Documentacion\Concerns;

use App\Rules\FirmaTrazos;
use Closure;

/**
 * Reglas compartidas para recibir una firma (trazos) y una huella (plantilla de minucias):
 * las usan los firmantes del instituto y la captura de firmas de la matrícula.
 */
trait ReglasFirmaYHuella
{
    /**
     * Reglas de `firma` y de `huella.{codigo,formato,dedo}`. Ambas son opcionales.
     *
     * @return array<string, mixed>
     */
    protected function reglasFirmaYHuella(): array
    {
        return [
            'firma' => ['nullable', new FirmaTrazos],
            'huella' => ['nullable', 'array'],
            'huella.codigo' => ['required_with:huella', 'string', function (string $atributo, mixed $valor, Closure $fail) {
                $binario = base64_decode((string) $valor, true);

                if ($binario === false || $binario === '') {
                    $fail('La plantilla de huella debe venir codificada en base64.');
                } elseif (strlen($binario) > (int) config('firmas.maximo_bytes_huella')) {
                    $fail('La plantilla de huella es demasiado grande.');
                }
            }],
            'huella.formato' => ['required_with:huella', 'string', 'in:'.implode(',', config('firmas.formatos_huella'))],
            'huella.dedo' => ['required_with:huella', 'string', 'in:'.implode(',', config('firmas.dedos'))],
        ];
    }

    /**
     * Nombres legibles de los campos de firma y huella.
     *
     * @return array<string, string>
     */
    protected function atributosFirmaYHuella(): array
    {
        return [
            'firma' => 'firma',
            'huella' => 'huella',
            'huella.codigo' => 'plantilla de la huella',
            'huella.formato' => 'formato de la huella',
            'huella.dedo' => 'dedo de la huella',
        ];
    }
}
