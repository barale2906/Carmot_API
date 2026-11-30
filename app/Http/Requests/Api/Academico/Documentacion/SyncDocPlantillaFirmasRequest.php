<?php

namespace App\Http\Requests\Api\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocFirmante;
use App\Models\Academico\Documentacion\DocPlantillaFirma;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SyncDocPlantillaFirmasRequest extends FormRequest
{
    /**
     * La autorización se resuelve con el middleware de permisos del controlador.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de los espacios de firma de una versión de plantilla.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'firmas' => 'present|array|max:20',
            'firmas.*.clave' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,39}$/', 'distinct'],
            'firmas.*.etiqueta' => 'required|string|max:120',
            'firmas.*.rol' => ['required', 'string', Rule::in(DocPlantillaFirma::ROLES)],
            'firmas.*.firmante_id' => 'nullable|integer|exists:doc_firmantes,id',
            'firmas.*.con_huella' => 'sometimes|boolean',
            'firmas.*.orden' => 'sometimes|integer|min:0',
        ];
    }

    /**
     * Verifica que los espacios de rol funcionario tengan un firmante aprobado y que los
     * demás no tengan firmante: estudiante, acudiente y contratante se capturan al matricular.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->input('firmas', []) as $i => $firma) {
                $esFuncionario = $firma['rol'] === DocPlantillaFirma::ROL_FUNCIONARIO;
                $firmanteId = $firma['firmante_id'] ?? null;

                if ($esFuncionario && ! $firmanteId) {
                    $validator->errors()->add("firmas.$i.firmante_id", 'Un espacio de funcionario necesita un firmante aprobado.');
                } elseif ($esFuncionario && ! DocFirmante::aprobados()->whereKey($firmanteId)->exists()) {
                    $validator->errors()->add("firmas.$i.firmante_id", 'Solo se puede elegir un firmante aprobado.');
                } elseif (! $esFuncionario && $firmanteId) {
                    $validator->errors()->add("firmas.$i.firmante_id", 'Solo los espacios de funcionario llevan firmante: los demás se firman al matricular.');
                }
            }
        });
    }

    /**
     * Mensajes de validación personalizados.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'firmas.present' => 'Envíe la lista de espacios de firma (puede ir vacía).',
            'firmas.*.clave.required' => 'Cada espacio de firma necesita una clave.',
            'firmas.*.clave.regex' => 'La clave del espacio debe empezar con una letra minúscula y usar solo minúsculas, números y guion bajo (firma_1).',
            'firmas.*.clave.distinct' => 'No puede repetir la clave de un espacio de firma.',
            'firmas.*.etiqueta.required' => 'Cada espacio de firma necesita una etiqueta.',
            'firmas.*.rol.required' => 'Cada espacio de firma necesita un rol.',
            'firmas.*.rol.in' => 'El rol debe ser estudiante, acudiente, contratante o funcionario.',
            'firmas.*.firmante_id.exists' => 'El firmante seleccionado no existe.',
        ];
    }
}
