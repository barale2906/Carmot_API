<?php

namespace App\Http\Requests\Api\Academico\Concerns;

use App\Models\Academico\Matricula;
use Carbon\Carbon;
use Illuminate\Validation\Rule;

/**
 * Validación compartida al crear y editar matrículas: un estudiante menor de edad
 * (menos de 18 años cumplidos el día de la matrícula) no firma los contratos, los firma
 * su acudiente, así que los datos del acudiente son obligatorios.
 *
 * Los datos del acudiente son el nombre, el teléfono y el correo del contacto de
 * emergencia más las columnas `acudiente_*` de la matrícula.
 */
trait ValidaAcudienteDeMenor
{
    /**
     * Reglas de formato de los campos propios del acudiente.
     *
     * @param  string  $prefijo  `sometimes|` al editar, vacío al crear.
     * @return array<string, mixed>
     */
    protected function reglasAcudiente(string $prefijo = ''): array
    {
        return [
            'acudiente_tipo_identificacion' => $prefijo.'nullable|string|'.Rule::in(array_keys(Matricula::TIPOS_IDENTIFICACION)),
            'acudiente_documento' => $prefijo.'nullable|string|max:30',
            'acudiente_departamento_expedicion' => $prefijo.'nullable|string|max:100',
            'acudiente_ciudad_expedicion' => $prefijo.'nullable|string|max:100',
            'acudiente_parentesco' => $prefijo.'nullable|string|max:50',
            'acudiente_direccion' => $prefijo.'nullable|string|max:255',
        ];
    }

    /**
     * Nombres legibles de los campos del acudiente para los mensajes de error.
     *
     * @return array<string, string>
     */
    protected function atributosAcudiente(): array
    {
        return [
            'acudiente_tipo_identificacion' => 'tipo de identificación del acudiente',
            'acudiente_documento' => 'documento del acudiente',
            'acudiente_departamento_expedicion' => 'departamento de expedición del acudiente',
            'acudiente_ciudad_expedicion' => 'ciudad de expedición del acudiente',
            'acudiente_parentesco' => 'parentesco del acudiente',
            'acudiente_direccion' => 'dirección del acudiente',
        ];
    }

    /**
     * Exige los datos del acudiente cuando el estudiante es menor de edad el día de la matrícula.
     *
     * Al editar se tienen en cuenta los valores que ya tiene la matrícula para los campos
     * que no vienen en el payload, de modo que corregir un teléfono no obliga a reenviarlo todo.
     *
     * @param  \Illuminate\Validation\Validator  $validator
     * @param  Matricula|null  $matricula  Matrícula que se edita; null al crear.
     */
    protected function validarAcudienteDeMenor($validator, ?Matricula $matricula = null): void
    {
        if ($validator->errors()->has('fecha_nacimiento') || $validator->errors()->has('fecha_matricula')) {
            return;
        }

        $valor = fn (string $campo) => $this->has($campo) ? $this->input($campo) : $matricula?->{$campo};

        $nacimiento = $valor('fecha_nacimiento');
        $matriculadoEl = $valor('fecha_matricula');

        if (! Matricula::esMenorDeEdadEn($nacimiento, $matriculadoEl ?: Carbon::today())) {
            return;
        }

        $obligatorios = [
            'nombre_contacto' => 'el nombre del acudiente (contacto)',
            'telefono_contacto' => 'el teléfono del acudiente (contacto)',
            'acudiente_tipo_identificacion' => 'el tipo de identificación del acudiente',
            'acudiente_documento' => 'el documento del acudiente',
            'acudiente_parentesco' => 'el parentesco del acudiente',
        ];

        foreach ($obligatorios as $campo => $descripcion) {
            if ($validator->errors()->has($campo) || filled($valor($campo))) {
                continue;
            }

            $validator->errors()->add(
                $campo,
                "El estudiante es menor de edad: se requiere $descripcion, porque quien firma los contratos es su acudiente."
            );
        }
    }
}
