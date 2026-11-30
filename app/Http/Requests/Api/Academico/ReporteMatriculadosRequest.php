<?php

namespace App\Http\Requests\Api\Academico;

use App\Models\Academico\Matricula;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReporteMatriculadosRequest extends FormRequest
{
    /**
     * Filtros del informe de matriculados para los entes de control.
     */
    private const FILTROS = [
        'sede_id', 'curso_id', 'ciclo_id', 'estado_academico', 'fecha_matricula_inicio', 'fecha_matricula_fin',
    ];

    /**
     * Determina si el usuario está autorizado para realizar esta petición.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Obtiene las reglas de validación. El rango de fechas es el de la matrícula y se envía completo
     * (inicio y fin): con solo una de las dos fechas el filtro no se aplicaría.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sede_id' => ['nullable', 'integer', 'exists:sedes,id'],
            'curso_id' => ['nullable', 'integer', 'exists:cursos,id'],
            'ciclo_id' => ['nullable', 'integer', 'exists:ciclos,id'],
            'estado_academico' => ['nullable', Rule::in(array_keys(Matricula::ESTADOS_ACADEMICOS))],
            'fecha_matricula_inicio' => ['nullable', 'date', 'required_with:fecha_matricula_fin'],
            'fecha_matricula_fin' => ['nullable', 'date', 'required_with:fecha_matricula_inicio', 'after_or_equal:fecha_matricula_inicio'],
        ];
    }

    /**
     * Obtiene los mensajes de validación personalizados.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sede_id.exists' => 'La sede seleccionada no existe.',
            'curso_id.exists' => 'El curso seleccionado no existe.',
            'ciclo_id.exists' => 'El ciclo seleccionado no existe.',
            'estado_academico.in' => 'El estado académico no es válido.',
            'fecha_matricula_inicio.required_with' => 'Indique también la fecha inicial del rango de matrícula.',
            'fecha_matricula_fin.required_with' => 'Indique también la fecha final del rango de matrícula.',
            'fecha_matricula_fin.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
        ];
    }

    /**
     * Obtiene los atributos personalizados para los mensajes de validación.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'sede_id' => 'sede',
            'curso_id' => 'curso',
            'ciclo_id' => 'ciclo',
            'estado_academico' => 'estado académico',
            'fecha_matricula_inicio' => 'fecha inicial de matrícula',
            'fecha_matricula_fin' => 'fecha final de matrícula',
        ];
    }

    /**
     * Filtros a aplicar sobre las matrículas.
     *
     * @return array<string, mixed>
     */
    public function filtros(): array
    {
        return $this->only(self::FILTROS);
    }
}
