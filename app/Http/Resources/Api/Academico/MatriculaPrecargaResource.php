<?php

namespace App\Http\Resources\Api\Academico;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Resource de precarga de matrícula.
 *
 * Expone exclusivamente los datos personales, socioeconómicos y de contacto
 * de una matrícula existente para precargar el formulario de inscripción a
 * un nuevo curso, permitiendo al operador validar y actualizar la información
 * sin necesidad de re-ingresarla desde cero.
 *
 * Campos omitidos intencionalmente (corresponden al nuevo proceso):
 * curso_id, ciclo_id, fecha_matricula, fecha_inicio, monto, valor_cuota,
 * observaciones, matriculado_por_id, comercial_id y status.
 *
 * @property-read int         $id
 * @property-read string|null $tipo_identificacion
 * @property-read string|null $departamento_expedicion
 * @property-read string|null $ciudad_expedicion
 * @property-read string|null $fecha_nacimiento
 * @property-read string|null $genero
 * @property-read string|null $estado_civil
 * @property-read string|null $grupo_sanguineo
 * @property-read string|null $rh
 * @property-read string|null $direccion
 * @property-read string|null $celular
 * @property-read string|null $telefono
 * @property-read int|null    $lugar_origen_id
 * @property-read string|null $nivel_educacion
 * @property-read string|null $ocupacion
 * @property-read string|null $situacion_ocupacional
 * @property-read string|null $situacion_ocupacional_texto
 * @property-read int|null $nivel_sisben
 * @property-read string|null $nivel_sisben_texto
 * @property-read bool $desplazado
 * @property-read bool $poblacion_frontera
 * @property-read bool $cabeza_familia
 * @property-read bool $reinsertado
 * @property-read string|null $empresa
 * @property-read int|null    $estrato
 * @property-read string|null $regimen_salud
 * @property-read bool|null   $enfermedad_prioritaria
 * @property-read bool|null   $discapacidad
 * @property-read string|null $enfermedad_detalle
 * @property-read string|null $tipo_discapacidad
 * @property-read bool|null   $conocimiento_curso
 * @property-read string|null $como_entero_curso
 * @property-read string|null $talla_overol
 * @property-read string|null $talla_botas
 * @property-read string|null $nombre_contacto
 * @property-read string|null $telefono_contacto
 * @property-read string|null $correo_contacto
 * @property-read bool        $aprueba_uso_imagen
 * @property-read string|null $multiculturalidad
 * @property-read string|null $foto
 */
class MatriculaPrecargaResource extends JsonResource
{
    /**
     * Transforma el recurso en un array con solo los campos personales.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'matricula_referencia_id' => $this->id,

            // ── Identificación ───────────────────────────────────────────────
            'tipo_identificacion' => $this->tipo_identificacion,
            'tipo_identificacion_texto' => $this->tipo_identificacion_texto,
            'departamento_expedicion' => $this->departamento_expedicion,
            'ciudad_expedicion' => $this->ciudad_expedicion,

            // ── Datos personales ─────────────────────────────────────────────
            'fecha_nacimiento' => $this->fecha_nacimiento?->format('Y-m-d'),
            'genero' => $this->genero,
            'genero_texto' => $this->genero_texto,
            'estado_civil' => $this->estado_civil,
            'estado_civil_texto' => $this->estado_civil_texto,
            'grupo_sanguineo' => $this->grupo_sanguineo,
            'rh' => $this->rh,
            'rh_texto' => $this->rh_texto,
            'direccion' => $this->direccion,
            'celular' => $this->celular,
            'telefono' => $this->telefono,
            'lugar_origen_id' => $this->lugar_origen_id,
            'lugar_origen' => $this->whenLoaded('lugarOrigen', fn () => $this->lugarOrigen ? [
                'id' => $this->lugarOrigen->id,
                'pais' => $this->lugarOrigen->pais,
                'provincia' => $this->lugarOrigen->provincia,
                'nombre' => $this->lugarOrigen->nombre,
            ] : null),

            // ── Datos socioeconómicos ────────────────────────────────────────
            'nivel_educacion' => $this->nivel_educacion,
            'nivel_educacion_texto' => $this->nivel_educacion_texto,
            'ocupacion' => $this->ocupacion,
            'situacion_ocupacional' => $this->situacion_ocupacional,
            'situacion_ocupacional_texto' => $this->situacion_ocupacional_texto,
            'empresa' => $this->empresa,
            'estrato' => $this->estrato,
            'regimen_salud' => $this->regimen_salud,
            'regimen_salud_texto' => $this->regimen_salud_texto,
            'nivel_sisben' => $this->nivel_sisben,
            'nivel_sisben_texto' => $this->nivel_sisben_texto,
            'enfermedad_prioritaria' => $this->enfermedad_prioritaria,
            'enfermedad_detalle' => $this->enfermedad_detalle,
            'discapacidad' => $this->discapacidad,
            'tipo_discapacidad' => $this->tipo_discapacidad,
            'tipo_discapacidad_texto' => $this->tipo_discapacidad_texto,

            // ── Proceso de inscripción ───────────────────────────────────────
            'conocimiento_curso' => $this->conocimiento_curso,
            'como_entero_curso' => $this->como_entero_curso,

            // ── Dotación ─────────────────────────────────────────────────────
            'talla_overol' => $this->talla_overol,
            'talla_botas' => $this->talla_botas,

            // ── Contacto de emergencia ───────────────────────────────────────
            'nombre_contacto' => $this->nombre_contacto,
            'telefono_contacto' => $this->telefono_contacto,
            'correo_contacto' => $this->correo_contacto,
            'acudiente_tipo_identificacion' => $this->acudiente_tipo_identificacion,
            'acudiente_documento' => $this->acudiente_documento,
            'acudiente_departamento_expedicion' => $this->acudiente_departamento_expedicion,
            'acudiente_ciudad_expedicion' => $this->acudiente_ciudad_expedicion,
            'acudiente_parentesco' => $this->acudiente_parentesco,
            'acudiente_direccion' => $this->acudiente_direccion,

            // ── Consentimientos e identidad cultural ─────────────────────────
            'aprueba_uso_imagen' => $this->aprueba_uso_imagen,
            'multiculturalidad' => $this->multiculturalidad,
            'desplazado' => $this->desplazado,
            'poblacion_frontera' => $this->poblacion_frontera,
            'cabeza_familia' => $this->cabeza_familia,
            'reinsertado' => $this->reinsertado,
            'foto' => $this->foto,
            'foto_url' => $this->foto && Storage::disk('public')->exists($this->foto)
                                        ? asset('storage/'.$this->foto)
                                        : null,
        ];
    }
}
