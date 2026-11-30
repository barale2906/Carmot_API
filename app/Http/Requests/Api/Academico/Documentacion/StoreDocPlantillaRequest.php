<?php

namespace App\Http\Requests\Api\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Services\Academico\Documentacion\DocBloqueRenderService;
use App\Services\Academico\Documentacion\DocVariableResolverService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la creación de una versión de plantilla de documento.
 */
class StoreDocPlantillaRequest extends FormRequest
{
    /**
     * Determina si el usuario está autorizado (los permisos se validan por middleware).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de la petición.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tipo_documento_id' => 'required|integer|exists:doc_tipos_documento,id',
            'nombre' => 'required|string|max:255',
            'titulo' => 'nullable|string|max:255',
            'contenido_html' => 'required|string',
        ];
    }

    /**
     * Verifica que el contenido solo use variables y bloques habilitados para el tipo.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $tipoDocumento = DocTipoDocumento::find($this->input('tipo_documento_id'));

            if (! $tipoDocumento) {
                return;
            }

            $noHabilitadas = app(DocVariableResolverService::class)
                ->variablesNoHabilitadas($this->input('contenido_html', ''), $tipoDocumento);

            foreach ($noHabilitadas as $variable) {
                $validator->errors()->add(
                    'contenido_html',
                    "La variable \"{$variable}\" no está habilitada para este tipo de documento."
                );
            }

            foreach (app(DocVariableResolverService::class)->erroresDeCondicionales($this->input('contenido_html', '')) as $error) {
                $validator->errors()->add('contenido_html', $error);
            }

            $bloques = app(DocBloqueRenderService::class);
            $validos = $bloques->clavesValidas($tipoDocumento->entidad_type);

            foreach (array_diff($bloques->clavesUsadas($this->input('contenido_html', '')), $validos) as $bloque) {
                $validator->errors()->add(
                    'contenido_html',
                    "El bloque \"{$bloque}\" no está disponible para la entidad de este tipo de documento."
                );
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
            'nombre.required' => 'El nombre de la versión es obligatorio.',
            'contenido_html.required' => 'El contenido de la plantilla es obligatorio.',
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
            'nombre' => 'nombre',
            'titulo' => 'título',
            'contenido_html' => 'contenido',
        ];
    }
}
