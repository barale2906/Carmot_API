<?php

namespace App\Http\Requests\Api\Academico\Documentacion;

use App\Http\Requests\Api\Academico\Documentacion\Concerns\ReglasFirmaYHuella;
use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\Academico\Matricula;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CapturarDocFirmaRequest extends FormRequest
{
    use ReglasFirmaYHuella;

    /**
     * La autorización se resuelve con el middleware de permisos del controlador.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación para capturar la firma y/o la huella de un espacio.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tipo_documento_id' => 'required|integer|exists:doc_tipos_documento,id',
            'entidad_id' => 'required|integer|exists:matriculas,id',
            'clave' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,39}$/'],
            'dispositivo_firma' => 'nullable|string|max:100',
            'dispositivo_huella' => 'nullable|string|max:100',
        ] + $this->reglasFirmaYHuella();
    }

    /**
     * Verifica que el tipo de documento sea de matrícula: las firmas se capturan al matricular.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->has('tipo_documento_id')) {
                return;
            }

            $tipo = DocTipoDocumento::find($this->input('tipo_documento_id'));

            if ($tipo && $tipo->entidad_type !== Matricula::class) {
                $validator->errors()->add('tipo_documento_id', 'Las firmas se capturan solo en documentos de matrícula.');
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
            'tipo_documento_id.required' => 'El tipo de documento es obligatorio.',
            'tipo_documento_id.exists' => 'El tipo de documento seleccionado no existe.',
            'entidad_id.required' => 'La matrícula es obligatoria.',
            'entidad_id.exists' => 'La matrícula seleccionada no existe.',
            'clave.required' => 'El espacio de firma es obligatorio.',
            'clave.regex' => 'La clave del espacio de firma no es válida.',
            'huella.formato.in' => 'El formato de la huella debe ser uno de: '.implode(', ', config('firmas.formatos_huella')).'.',
            'huella.dedo.in' => 'El dedo de la huella no es válido.',
        ];
    }

    /**
     * Nombres legibles de los campos para los mensajes de error.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tipo_documento_id' => 'tipo de documento',
            'entidad_id' => 'matrícula',
            'clave' => 'espacio de firma',
            'dispositivo_firma' => 'dispositivo de firma',
            'dispositivo_huella' => 'dispositivo de huella',
        ] + $this->atributosFirmaYHuella();
    }
}
