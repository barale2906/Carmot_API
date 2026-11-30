<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida que un valor sea una firma capturada como trazos vectoriales.
 *
 * Formato: `{"ancho": 600, "alto": 200, "trazos": [[{"x": 10, "y": 20, "p": 0.5, "t": 0}, …], …]}`
 * donde `p` (presión, 0 a 1) y `t` (milisegundos desde el primer punto) son opcionales.
 * Cada trazo es la secuencia de puntos entre apoyar y levantar el lápiz.
 */
class FirmaTrazos implements ValidationRule
{
    /**
     * Ejecuta la validación.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)
            || ! $this->dimension($value['ancho'] ?? null)
            || ! $this->dimension($value['alto'] ?? null)
            || ! is_array($value['trazos'] ?? null)
            || $value['trazos'] === []
        ) {
            $fail('La firma debe traer el ancho, el alto y al menos un trazo.');

            return;
        }

        $puntos = 0;

        foreach ($value['trazos'] as $trazo) {
            if (! is_array($trazo) || $trazo === []) {
                $fail('Cada trazo de la firma debe tener puntos.');

                return;
            }

            foreach ($trazo as $punto) {
                $puntos++;

                if (! is_array($punto) || ! $this->dentro($punto['x'] ?? null, $value['ancho']) || ! $this->dentro($punto['y'] ?? null, $value['alto'])) {
                    $fail('Cada punto de la firma debe tener coordenadas x e y dentro del área de firma.');

                    return;
                }

                if (isset($punto['p']) && (! is_numeric($punto['p']) || $punto['p'] < 0 || $punto['p'] > 1)) {
                    $fail('La presión de un punto de la firma debe estar entre 0 y 1.');

                    return;
                }
            }
        }

        if ($puntos > (int) config('firmas.maximo_puntos_firma')) {
            $fail('La firma tiene demasiados puntos.');
        }
    }

    /**
     * Ancho o alto válido del área de firma, en píxeles.
     */
    private function dimension(mixed $valor): bool
    {
        return is_int($valor) && $valor >= 1 && $valor <= 4000;
    }

    /**
     * Coordenada numérica dentro del área de firma.
     */
    private function dentro(mixed $valor, int $limite): bool
    {
        return is_numeric($valor) && $valor >= 0 && $valor <= $limite;
    }
}
