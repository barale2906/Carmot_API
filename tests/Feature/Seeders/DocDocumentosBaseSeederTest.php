<?php

namespace Tests\Feature\Seeders;

use App\Models\Academico\Documentacion\DocPlantilla;
use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\Academico\Matricula;
use App\Models\User;
use App\Services\Academico\Documentacion\DocMarcadoresService;
use App\Services\Academico\Documentacion\DocVariableResolverService;
use Database\Seeders\DocDocumentosBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * La hoja de matrícula y la autorización de datos sembradas como documentos con plantilla.
 */
class DocDocumentosBaseSeederTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['aca_documentos', 'aca_documentoGenerar', 'aca_firmaRender'] as $permiso) {
            Permission::create(['name' => $permiso, 'descripcion' => $permiso]);
        }

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo(['aca_documentos', 'aca_documentoGenerar', 'aca_firmaRender']);

        $this->seed(DocDocumentosBaseSeeder::class);
    }

    private function hoja(): DocPlantilla
    {
        return DocTipoDocumento::where('codigo', DocTipoDocumento::CODIGO_HOJA_MATRICULA)->firstOrFail()->plantillas()->firstOrFail();
    }

    private function renderHoja(Matricula $matricula)
    {
        return $this->actingAs($this->usuario)->getJson(route('documentacion.documentos.render', [
            'tipo_documento_id' => $this->hoja()->tipo_documento_id, 'entidad_id' => $matricula->id,
        ]));
    }

    /** @test */
    public function crea_la_hoja_activa_desde_el_2000_y_la_autorizacion_en_proceso(): void
    {
        $hoja = $this->hoja();
        $autorizacion = DocTipoDocumento::where('codigo', DocTipoDocumento::CODIGO_AUTORIZACION_DATOS)->firstOrFail()->plantillas()->firstOrFail();

        $this->assertSame(DocPlantilla::STATUS_ACTIVA, $hoja->status);
        $this->assertSame('2000-01-01', $hoja->fecha_inicio->toDateString());
        $this->assertSame('Hoja de matrícula', $hoja->tituloImpreso());
        $this->assertSame(['firma_1', 'firma_2'], $hoja->firmas->pluck('clave')->all());
        $this->assertSame(['estudiante', 'acudiente'], $hoja->firmas->pluck('rol')->all());

        $this->assertSame(DocPlantilla::STATUS_EN_PROCESO, $autorizacion->status);
        $this->assertNull($autorizacion->fecha_inicio);
        $this->assertStringContainsString('BORRADOR', $autorizacion->contenido_html);
        $this->assertSame('contratante', $autorizacion->firmas->first()->rol);
    }

    /** @test */
    public function los_tipos_conforman_la_matricula_y_habilitan_las_variables_que_usan(): void
    {
        foreach ([DocTipoDocumento::CODIGO_HOJA_MATRICULA, DocTipoDocumento::CODIGO_AUTORIZACION_DATOS] as $codigo) {
            $tipo = DocTipoDocumento::where('codigo', $codigo)->firstOrFail();
            $plantilla = $tipo->plantillas()->first();
            $variables = app(DocVariableResolverService::class);

            $this->assertTrue($tipo->conforma_matricula);
            $this->assertSame(Matricula::class, $tipo->entidad_type);
            $this->assertSame('fecha_matricula', $tipo->campo_fecha_referencia);
            $this->assertSame([], $variables->variablesNoHabilitadas($plantilla->contenido_html, $tipo), $codigo);
            $this->assertSame([], $variables->erroresDeCondicionales($plantilla->contenido_html), $codigo);
            $this->assertSame([], app(DocMarcadoresService::class)->erroresDeMarcadores($plantilla->contenido_html, $plantilla), $codigo);
        }
    }

    /** @test */
    public function es_idempotente_y_no_pisa_lo_que_ya_existe(): void
    {
        $hoja = $this->hoja();
        $hoja->update(['contenido_html' => '<p>Editada por el instituto</p>']);

        $this->seed(DocDocumentosBaseSeeder::class);

        $this->assertSame(2, DocTipoDocumento::count());
        $this->assertSame(1, DocPlantilla::where('tipo_documento_id', $hoja->tipo_documento_id)->count());
        $this->assertSame('<p>Editada por el instituto</p>', $hoja->fresh()->contenido_html);
    }

    /** @test */
    public function la_hoja_conserva_todos_los_campos_de_la_hoja_anterior(): void
    {
        $estudiante = User::factory()->create(['documento' => '1030535869', 'email' => 'alumna@example.com']);
        $matricula = Matricula::factory()->create([
            'estudiante_id' => $estudiante->id,
            'fecha_matricula' => '2026-06-10', 'fecha_nacimiento' => '1990-05-15', 'status' => 0,
            'tipo_identificacion' => 'CC', 'departamento_expedicion' => 'Cundinamarca', 'ciudad_expedicion' => 'Bogotá',
            'genero' => 'F', 'estado_civil' => 'SO', 'grupo_sanguineo' => 'O', 'rh' => 'P',
            'direccion' => 'Calle 5 # 6-7', 'telefono' => '6011234567', 'celular' => '3001234567',
            'nivel_educacion' => 'TC', 'ocupacion' => 'Soldadora', 'regimen_salud' => 'CO', 'empresa' => 'Metales SAS', 'estrato' => 3,
            'enfermedad_prioritaria' => true, 'enfermedad_detalle' => 'Asma', 'discapacidad' => false,
            'aprueba_uso_imagen' => true, 'multiculturalidad' => 'Afrodescendiente',
            'talla_overol' => 'M', 'talla_botas' => '38', 'nombre_contacto' => 'Pedro Ruiz', 'telefono_contacto' => '3110000000',
            'correo_contacto' => 'pedro@example.com', 'observaciones' => 'Llega en la tarde',
        ]);

        $contenido = $this->renderHoja($matricula)->assertOk()->assertJsonPath('data.titulo', 'Hoja de matrícula')->json('data.contenido');

        $this->assertStringNotContainsString('{{', $contenido);

        foreach ([
            // Cabecera
            $matricula->codigo, e($matricula->sede->nombre), '10/06/2026',
            // Información personal
            e($matricula->estudiante->nombres), e($matricula->estudiante->apellidos), 'Cédula de Ciudadanía', '1030535869',
            'Cundinamarca, Bogotá', '15/05/1990', 'Femenino', 'Soltero', 'O Positivo',
            // Contacto
            'Calle 5 # 6-7', '6011234567', '3001234567', 'alumna@example.com',
            // Académica y laboral
            'Soldadora', 'Metales SAS',
            // Médica y otros
            'Asma', 'Ninguna', 'Afrodescendiente',
            // Curso
            e($matricula->curso->nombre), e($matricula->ciclo->nombre),
            // Dotación y contacto de emergencia
            'M', '38', 'Pedro Ruiz', '3110000000 · pedro@example.com',
            // Observaciones y firmas
            'Llega en la tarde', 'Firma del estudiante', 'Huella del estudiante', 'Foto del estudiante', 'Firma asistente',
        ] as $esperado) {
            $this->assertStringContainsString($esperado, $contenido, "Falta «{$esperado}» en la hoja.");
        }

        foreach (['Información personal', 'Información de contacto', 'Información académica y laboral', 'Información médica y otros', 'Información del curso', 'Overol / botas y contacto de emergencia', 'Observaciones'] as $seccion) {
            $this->assertStringContainsString($seccion, $contenido);
        }

        $this->assertStringNotContainsString('Acudiente (el estudiante es menor de edad)', $contenido);
    }

    /** @test */
    public function los_datos_vacios_se_imprimen_con_raya_y_los_valores_por_defecto(): void
    {
        $matricula = Matricula::factory()->create([
            'fecha_matricula' => '2026-06-10', 'status' => 0, 'empresa' => null, 'ocupacion' => null,
            'enfermedad_prioritaria' => false, 'discapacidad' => false, 'multiculturalidad' => null,
            'observaciones' => null, 'nombre_contacto' => null, 'telefono_contacto' => null, 'correo_contacto' => null,
            'aprueba_uso_imagen' => false,
        ]);

        $contenido = $this->renderHoja($matricula)->assertOk()->json('data.contenido');

        $this->assertStringContainsString('<span>Empresa</span><br>—', $contenido);
        $this->assertStringContainsString('<span>Ocupación</span><br>—', $contenido);
        $this->assertStringContainsString('<span>Contacto de emergencia</span><br>—', $contenido);
        $this->assertStringContainsString('<span>Teléfono / correo</span><br>—', $contenido);
        $this->assertStringContainsString('<span>Enfermedades de atención prioritaria</span><br>Ninguna', $contenido);
        $this->assertStringContainsString('<span>Discapacidad</span><br>Ninguna', $contenido);
        $this->assertStringContainsString('<span>Multiculturalidad</span><br>Ninguna', $contenido);
        $this->assertStringContainsString('<span>Aprueba uso de imagen</span><br>No', $contenido);
        $this->assertStringNotContainsString('Observaciones</div>', $contenido);
    }

    /** @test */
    public function un_menor_lleva_la_seccion_del_acudiente_y_su_firma(): void
    {
        $matricula = Matricula::factory()->create([
            'fecha_matricula' => '2026-06-10', 'fecha_nacimiento' => '2010-03-04', 'status' => 0,
            'nombre_contacto' => 'Marta Gómez', 'acudiente_tipo_identificacion' => 'CC', 'acudiente_documento' => '52111222',
            'acudiente_parentesco' => 'Madre', 'acudiente_direccion' => 'Carrera 9 # 8-7',
            'acudiente_departamento_expedicion' => 'Cundinamarca', 'acudiente_ciudad_expedicion' => 'Bogotá',
        ]);

        $contenido = $this->renderHoja($matricula)->assertOk()->json('data.contenido');

        $this->assertStringContainsString('Acudiente (el estudiante es menor de edad)', $contenido);
        $this->assertStringContainsString('52111222', $contenido);
        $this->assertStringContainsString('Madre', $contenido);
        $this->assertStringContainsString('Carrera 9 # 8-7', $contenido);
        $this->assertStringContainsString('es menor de edad (16 años', $contenido);
        $this->assertStringContainsString('Firma del acudiente', $contenido);
        $this->assertStringContainsString('Huella del acudiente', $contenido);
        $this->assertStringContainsString('CC 52111222 · Marta Gómez', str_replace('Cédula de Ciudadanía', 'CC', $contenido));
    }

    /** @test */
    public function el_paquete_de_la_matricula_lleva_la_hoja_primero(): void
    {
        $contrato = DocTipoDocumento::factory()->conformaMatricula()->create(['codigo' => 'CONTRATO', 'nombre' => 'Contrato de matrícula']);
        $contrato->variables()->create(['variable_key' => 'estudiante.name']);
        DocPlantilla::factory()->activa('2000-01-01')->create(['tipo_documento_id' => $contrato->id, 'contenido_html' => '<p>{{ estudiante.name }}</p>']);
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2026-06-10', 'status' => 0]);

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.documentos.matricula', $matricula))
            ->assertOk()
            ->assertJsonPath('data.documentos.0.codigo', DocTipoDocumento::CODIGO_HOJA_MATRICULA)
            ->assertJsonPath('data.documentos.0.titulo', 'Hoja de matrícula')
            ->assertJsonPath('data.documentos.1.codigo', 'CONTRATO')
            ->assertJsonPath('data.sin_plantilla.0.codigo', DocTipoDocumento::CODIGO_AUTORIZACION_DATOS);

        $pdf = $this->actingAs($this->usuario)->get(route('documentacion.documentos.matricula.pdf', $matricula))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    /** @test */
    public function la_hoja_de_una_matricula_anterior_a_la_siembra_tambien_se_resuelve(): void
    {
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-02-01', 'status' => 0]);

        $this->renderHoja($matricula)
            ->assertOk()
            ->assertJsonPath('data.plantilla_id', $this->hoja()->id);
    }
}
