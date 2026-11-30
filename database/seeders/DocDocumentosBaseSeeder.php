<?php

namespace Database\Seeders;

use App\Models\Academico\Documentacion\DocPlantilla;
use App\Models\Academico\Documentacion\DocPlantillaFirma;
use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\Academico\Matricula;
use App\Services\Academico\Documentacion\DocVariableResolverService;
use Illuminate\Database\Seeder;

/**
 * Crea los dos documentos base del paquete de matrícula, como tipos con plantilla versionable:
 *
 *  - HOJA_MATRICULA: la hoja de matrícula que antes dibujaba un archivo fijo del backend. Conserva
 *    todos sus campos, suma la sección del acudiente (solo si el estudiante es menor) y los espacios
 *    de firma y huella. Se siembra Activa desde el 2000-01-01 para que las matrículas anteriores
 *    sigan resolviéndola. Desde aquí se edita como cualquier plantilla (nueva versión → aprobar → activar).
 *  - AUTORIZACION_TRATAMIENTO_DATOS: la autorización de datos personales y biométricos que debe firmar
 *    el contratante antes de capturar su huella. Se siembra En Proceso con un texto base: **lo redacta
 *    el área jurídica**, que debe revisarlo, aprobarlo y activarlo. Mientras no esté activo no se puede
 *    capturar ninguna huella.
 *
 * Solo actúa sobre lo que no existe: no pisa tipos ni plantillas ya creados. Seguro de correr varias veces.
 *
 * Ejecutar con: php artisan db:seed --class=DocDocumentosBaseSeeder
 */
class DocDocumentosBaseSeeder extends Seeder
{
    /**
     * Ejecuta el seeder.
     */
    public function run(): void
    {
        $this->sembrar(
            DocTipoDocumento::CODIGO_HOJA_MATRICULA,
            'Hoja de matrícula',
            'Datos del estudiante, del curso y de la matrícula que se firman al matricular.',
            $this->hojaDeMatricula(),
            DocPlantilla::STATUS_ACTIVA,
            $this->espaciosDeLaHoja()
        );

        $this->sembrar(
            DocTipoDocumento::CODIGO_AUTORIZACION_DATOS,
            'Autorización de tratamiento de datos personales y biométricos',
            'Autorización previa a la captura de la huella. El texto lo redacta el área jurídica.',
            $this->autorizacionDeDatos(),
            DocPlantilla::STATUS_EN_PROCESO,
            [['clave' => 'firma_1', 'etiqueta' => 'Contratante', 'rol' => DocPlantillaFirma::ROL_CONTRATANTE, 'con_huella' => true, 'orden' => 0]]
        );
    }

    /**
     * Crea el tipo, sus variables habilitadas, la primera versión y sus espacios de firma.
     *
     * Las variables habilitadas son las que usa el contenido, para que tipo y plantilla no se desfasen.
     *
     * @param  array<int, array<string, mixed>>  $espacios
     */
    private function sembrar(string $codigo, string $nombre, string $descripcion, string $contenido, int $status, array $espacios): void
    {
        $tipo = DocTipoDocumento::firstOrCreate(['codigo' => $codigo], [
            'nombre' => $nombre,
            'descripcion' => $descripcion,
            'entidad_type' => Matricula::class,
            'conforma_matricula' => true,
            'campo_fecha_referencia' => 'fecha_matricula',
            'status' => 1,
        ]);

        if ($tipo->plantillas()->exists()) {
            return;
        }

        $variables = app(DocVariableResolverService::class);
        $catalogo = $variables->clavesValidas(Matricula::class);
        $usadas = array_unique(array_merge($variables->clavesUsadas($contenido), $variables->clavesCondicionales($contenido)));

        foreach (array_intersect($usadas, $catalogo) as $clave) {
            $tipo->variables()->firstOrCreate(['variable_key' => $clave]);
        }

        $plantilla = $tipo->plantillas()->create([
            'nombre' => 'Versión inicial',
            'titulo' => $nombre,
            'version' => 1,
            'contenido_html' => $contenido,
            'status' => $status,
            'fecha_inicio' => $status === DocPlantilla::STATUS_ACTIVA ? '2000-01-01' : null,
        ]);

        foreach ($espacios as $espacio) {
            $plantilla->firmas()->create($espacio);
        }
    }

    /**
     * Espacios de firma de la hoja: el estudiante y, si es menor, su acudiente.
     *
     * @return array<int, array<string, mixed>>
     */
    private function espaciosDeLaHoja(): array
    {
        return [
            ['clave' => 'firma_1', 'etiqueta' => 'Estudiante', 'rol' => DocPlantillaFirma::ROL_ESTUDIANTE, 'con_huella' => true, 'orden' => 0],
            ['clave' => 'firma_2', 'etiqueta' => 'Acudiente', 'rol' => DocPlantillaFirma::ROL_ACUDIENTE, 'con_huella' => true, 'orden' => 1],
        ];
    }

    /**
     * Celda de la hoja: etiqueta y valor, con «—» cuando el dato está vacío.
     */
    private function campo(string $etiqueta, string $variable, int $colspan = 1): string
    {
        $span = $colspan > 1 ? " colspan=\"{$colspan}\"" : '';

        return "<td{$span}><span>{$etiqueta}</span><br>{$this->valor($variable)}</td>";
    }

    /**
     * Valor de una variable, o «—» si está vacía.
     */
    private function valor(string $variable): string
    {
        return "{{ si {$variable} }}{{ {$variable} }}{{ /si }}{{ si no {$variable} }}—{{ /si }}";
    }

    /**
     * Contenido de la hoja de matrícula. Reproduce todos los campos de la hoja que antes se
     * dibujaba con un archivo fijo, y agrega el acudiente y los espacios de firma.
     */
    private function hojaDeMatricula(): string
    {
        $c = fn (string $etiqueta, string $variable, int $colspan = 1) => $this->campo($etiqueta, $variable, $colspan);

        $enfermedad = '{{ si enfermedad_prioritaria }}{{ si enfermedad_detalle }}{{ enfermedad_detalle }}{{ /si }}{{ si no enfermedad_detalle }}Sí, requiere atención{{ /si }}{{ /si }}{{ si no enfermedad_prioritaria }}Ninguna{{ /si }}';
        $discapacidad = '{{ si discapacidad }}{{ si tipo_discapacidad_texto }}{{ tipo_discapacidad_texto }}{{ /si }}{{ si no tipo_discapacidad_texto }}Sí{{ /si }}{{ /si }}{{ si no discapacidad }}Ninguna{{ /si }}';
        $multiculturalidad = '{{ si multiculturalidad }}{{ multiculturalidad }}{{ /si }}{{ si no multiculturalidad }}Ninguna{{ /si }}';

        return implode("\n", [
            '<table class="hoja-cabecera"><tr>',
            '<td><span class="hoja-sub">Sede: '.$this->valor('sede.nombre').'</span></td>',
            '<td class="derecha"><span class="hoja-codigo">{{ codigo_matricula }}</span><br><span class="hoja-sub">Fecha: '.$this->valor('fecha_matricula').'</span></td>',
            '</tr></table>',

            '<div class="hoja-seccion">Información personal</div>',
            '<table class="hoja-campos">',
            '<tr>'.$c('Nombres', 'estudiante.nombres').$c('Apellidos', 'estudiante.apellidos').$c('Tipo de identificación', 'tipo_identificacion_texto').$c('Documento', 'estudiante.documento').'</tr>',
            '<tr>'.$c('Expedición', 'expedicion').$c('Fecha de nacimiento', 'fecha_nacimiento').$c('Lugar de origen', 'lugar_origen_texto').$c('Género', 'genero_texto').'</tr>',
            '<tr>'.$c('Estado civil', 'estado_civil_texto').$c('Tipo de sangre', 'tipo_sangre', 3).'</tr>',
            '</table>',

            '<div class="hoja-seccion">Información de contacto</div>',
            '<table class="hoja-campos">',
            '<tr>'.$c('Dirección', 'direccion', 2).$c('Teléfono fijo', 'telefono').$c('Celular', 'celular').'</tr>',
            '<tr>'.$c('Correo electrónico', 'estudiante.email', 4).'</tr>',
            '</table>',

            '<div class="hoja-seccion">Información académica y laboral</div>',
            '<table class="hoja-campos">',
            '<tr>'.$c('Nivel de estudios', 'nivel_educacion_texto').$c('Ocupación', 'ocupacion').$c('Régimen de salud', 'regimen_salud_texto').$c('EPS', 'eps.nombre').'</tr>',
            '<tr>'.$c('Empresa', 'empresa', 3).$c('Estrato', 'estrato').'</tr>',
            '</table>',

            '<div class="hoja-seccion">Información médica y otros</div>',
            '<table class="hoja-campos">',
            '<tr><td><span>Enfermedades de atención prioritaria</span><br>'.$enfermedad.'</td>'
                .'<td><span>Discapacidad</span><br>'.$discapacidad.'</td>'
                .'<td><span>Aprueba uso de imagen</span><br>{{ aprueba_uso_imagen }}</td>'
                .'<td><span>Multiculturalidad</span><br>'.$multiculturalidad.'</td></tr>',
            '</table>',

            '<div class="hoja-seccion">Información del curso</div>',
            '<table class="hoja-campos resaltado">',
            '<tr>'.$c('Técnico', 'curso.nombre', 2).$c('Ciclo', 'ciclo.nombre').$c('Fecha de inicio', 'fecha_inicio').'</tr>',
            '</table>',

            '<div class="hoja-seccion">Overol / botas y contacto de emergencia</div>',
            '<table class="hoja-campos">',
            '<tr>'.$c('Talla overol', 'talla_overol').$c('Talla botas', 'talla_botas').$c('Contacto de emergencia', 'nombre_contacto')
                .'<td><span>Teléfono / correo</span><br>{{ si telefono_contacto }}{{ telefono_contacto }}{{ /si }}{{ si telefono_contacto }}{{ si correo_contacto }} · {{ /si }}{{ /si }}{{ si correo_contacto }}{{ correo_contacto }}{{ /si }}{{ si no telefono_contacto }}{{ si no correo_contacto }}—{{ /si }}{{ /si }}</td></tr>',
            '</table>',

            '{{ si es_menor }}',
            '<div class="hoja-seccion">Acudiente (el estudiante es menor de edad)</div>',
            '<table class="hoja-campos resaltado">',
            '<tr>'.$c('Nombre', 'nombre_contacto').$c('Tipo de identificación', 'acudiente_tipo_identificacion_texto').$c('Documento', 'acudiente_documento').$c('Expedición', 'acudiente_expedicion').'</tr>',
            '<tr>'.$c('Parentesco', 'acudiente_parentesco').$c('Dirección', 'acudiente_direccion', 2).$c('Teléfono', 'telefono_contacto').'</tr>',
            '</table>',
            '<p class="hoja-sub">{{ contratante.aclaracion_menor }}</p>',
            '{{ /si }}',

            '{{ si observaciones }}',
            '<div class="hoja-seccion">Observaciones</div>',
            '<table class="hoja-campos"><tr><td colspan="4">{{ observaciones }}</td></tr></table>',
            '{{ /si }}',

            '<table class="hoja-firmas">',
            '<tr><td class="caja">{{ foto.estudiante }}</td><td class="caja">{{ huella.firma_1 }}</td><td>{{ firma.firma_1 }}</td><td></td></tr>',
            '<tr><td class="rotulo">Foto del estudiante</td><td class="rotulo">Huella del estudiante</td>'
                .'<td class="firma"><strong>Firma del estudiante</strong><br><span>C.C. '.$this->valor('estudiante.documento').'</span></td>'
                .'<td class="firma"><strong>Firma asistente {{ instituto.nombre }}</strong><br><span>{{ si matriculado_por.name }}{{ matriculado_por.name }}{{ /si }}{{ si no matriculado_por.name }}Autorizado{{ /si }}</span></td></tr>',
            '</table>',

            '{{ si es_menor }}',
            '<table class="hoja-firmas">',
            '<tr><td class="caja">{{ huella.firma_2 }}</td><td>{{ firma.firma_2 }}</td><td></td><td></td></tr>',
            '<tr><td class="rotulo">Huella del acudiente</td>'
                .'<td class="firma"><strong>Firma del acudiente</strong><br><span>{{ firma.firma_2.tipo_identificacion }} {{ firma.firma_2.documento }} · {{ firma.firma_2.nombre }}</span></td><td></td><td></td></tr>',
            '</table>',
            '{{ /si }}',
        ]);
    }

    /**
     * Texto base de la autorización de datos. Es un borrador para el área jurídica: define qué
     * información debe llevar el documento, no su redacción final.
     */
    private function autorizacionDeDatos(): string
    {
        return implode("\n", [
            '<p><strong>[BORRADOR — pendiente de redacción y aprobación del área jurídica]</strong></p>',
            '<p>{{ contratante.rol }}: {{ contratante.nombre }}, identificado(a) con {{ contratante.tipo_identificacion }} número {{ contratante.documento }} expedida en {{ contratante.expedicion }}.</p>',
            '{{ si es_menor }}<p>{{ contratante.aclaracion_menor }}</p>{{ /si }}',
            '<p>Autorizo a {{ instituto.razon_social }}, NIT {{ instituto.nit }}, para recolectar, almacenar y usar los datos personales y biométricos '
                .'(firma electrónica y huella digital) de {{ estudiante.name }}, con la finalidad que defina el área jurídica.</p>',
            '<p>Fecha: {{ documento.fecha_larga }}</p>',
            '<table class="hoja-firmas"><tr><td class="caja">{{ huella.firma_1 }}</td><td>{{ firma.firma_1 }}</td></tr>'
                .'<tr><td class="rotulo">Huella</td><td class="firma"><strong>{{ firma.firma_1.nombre }}</strong><br><span>{{ firma.firma_1.tipo_identificacion }} {{ firma.firma_1.documento }}</span></td></tr></table>',
        ]);
    }
}
