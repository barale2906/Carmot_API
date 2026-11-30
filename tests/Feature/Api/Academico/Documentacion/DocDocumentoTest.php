<?php

namespace Tests\Feature\Api\Academico\Documentacion;

use App\Models\Academico\Curso;
use App\Models\Academico\Documentacion\DocDocumento;
use App\Models\Academico\Documentacion\DocPlantilla;
use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\Academico\Matricula;
use App\Models\Configuracion\Instituto;
use App\Models\Financiero\Cartera\Cartera;
use App\Models\User;
use App\Services\Academico\Documentacion\DocPlantillaPublicacionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Pruebas de la impresión de documentos y de la bitácora de emisiones.
 *
 * Los documentos no se almacenan: se arman en cada impresión con los datos del
 * estudiante y la plantilla que corresponde según el tipo.
 */
class DocDocumentoTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    private DocTipoDocumento $tipo;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permisos = [
            'aca_documentos' => 'ver la bitácora de documentos',
            'aca_documentoGenerar' => 'imprimir documentos',
            'aca_documentoAnular' => 'eliminar registros de la bitácora',
        ];

        foreach ($permisos as $nombre => $descripcion) {
            Permission::create(['name' => $nombre, 'descripcion' => $descripcion]);
        }

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo(array_keys($permisos));

        $this->tipo = DocTipoDocumento::factory()->conformaMatricula()->create([
            'codigo' => 'CONTRATO',
            'nombre' => 'Contrato de matrícula',
        ]);

        foreach (['numero_matricula', 'estudiante.name', 'monto_letras'] as $variable) {
            $this->tipo->variables()->create(['variable_key' => $variable]);
        }
    }

    /**
     * Crea una versión activa del tipo con el contenido indicado.
     */
    private function plantillaActiva(string $fechaInicio, string $contenido, int $version = 1): DocPlantilla
    {
        return DocPlantilla::factory()->activa($fechaInicio)->create([
            'tipo_documento_id' => $this->tipo->id,
            'contenido_html' => $contenido,
            'version' => $version,
        ]);
    }

    /**
     * Pide el documento en HTML para una matrícula.
     *
     * @return \Illuminate\Testing\TestResponse
     */
    private function render(Matricula $matricula)
    {
        return $this->actingAs($this->usuario)
            ->getJson(route('documentacion.documentos.render', [
                'tipo_documento_id' => $this->tipo->id,
                'entidad_id' => $matricula->id,
            ]));
    }

    /** @test */
    public function arma_el_documento_resolviendo_las_variables(): void
    {
        $plantilla = $this->plantillaActiva(
            '2020-01-01',
            '<p>Matrícula {{ numero_matricula }}: {{ estudiante.name }} pagará {{ monto_letras }}.</p>'
        );

        $matricula = Matricula::factory()->create([
            'fecha_matricula' => '2024-06-15',
            'monto' => 1250000,
        ]);

        $response = $this->render($matricula);

        $response->assertOk()
            ->assertJsonPath('data.plantilla_id', $plantilla->id)
            ->assertJsonPath('data.fecha_referencia', '2024-06-15');

        $contenido = $response->json('data.contenido');

        $this->assertStringContainsString('Matrícula '.$matricula->id, $contenido);
        $this->assertStringContainsString($matricula->estudiante->name, $contenido);
        $this->assertStringContainsString('UN MILLÓN DOSCIENTOS CINCUENTA MIL PESOS M/CTE', $contenido);
        $this->assertStringNotContainsString('{{', $contenido);
    }

    /** @test */
    public function arma_el_documento_con_el_dia_de_pago_del_cuadro_de_cartera(): void
    {
        foreach (['dia_pago', 'dia_pago_letras'] as $variable) {
            $this->tipo->variables()->create(['variable_key' => $variable]);
        }

        $this->plantillaActiva(
            '2020-01-01',
            '<p>Pagará los días {{ dia_pago_letras }} ({{ dia_pago }}) de cada mes.</p>'
        );

        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);
        $matricula->carteras()->delete();

        foreach ([[0, '2024-06-15'], [1, '2024-07-10'], [2, '2024-08-10']] as [$numero, $fecha]) {
            Cartera::factory()->activa()->create([
                'matricula_id' => $matricula->id,
                'estudiante_id' => $matricula->estudiante_id,
                'numero_cuota' => $numero,
                'fecha_vencimiento' => $fecha,
            ]);
        }

        $this->render($matricula)
            ->assertOk()
            ->assertJsonPath('data.contenido', '<p>Pagará los días DIEZ (10) de cada mes.</p>');
    }

    /** @test */
    public function no_guarda_el_contenido_del_documento(): void
    {
        $this->plantillaActiva('2020-01-01', '<p>{{ estudiante.name }}</p>');
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $this->render($matricula)->assertOk();

        // La bitácora guarda el rastro de la impresión, no el documento.
        $emision = DocDocumento::firstOrFail();

        $this->assertSame(DocDocumento::ORIGEN_GENERADO, $emision->origen);
        $this->assertSame($matricula->id, $emision->entidad_id);
        $this->assertSame($this->usuario->id, $emision->generado_por);
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('doc_documentos', 'contenido_renderizado'));
    }

    /** @test */
    public function un_documento_de_matricula_usa_la_plantilla_vigente_a_su_fecha(): void
    {
        DocPlantilla::factory()->historica('2020-01-01', '2025-12-31')->create([
            'tipo_documento_id' => $this->tipo->id,
            'contenido_html' => '<p>Condiciones antiguas de {{ estudiante.name }}</p>',
            'version' => 1,
        ]);
        $this->plantillaActiva('2026-01-01', '<p>Condiciones nuevas de {{ estudiante.name }}</p>', 2);

        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $this->assertStringContainsString(
            'Condiciones antiguas',
            $this->render($matricula)->assertOk()->json('data.contenido')
        );
    }

    /** @test */
    public function reimprimir_devuelve_lo_mismo_aunque_se_publique_una_version_nueva(): void
    {
        $original = $this->plantillaActiva('2020-01-01', '<p>Contenido original de {{ estudiante.name }}</p>');
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $primera = $this->render($matricula)->assertOk()->json('data');

        $nueva = DocPlantilla::factory()->aprobada()->create([
            'tipo_documento_id' => $this->tipo->id,
            'contenido_html' => '<p>Contenido nuevo de {{ estudiante.name }}</p>',
            'version' => 2,
        ]);
        app(DocPlantillaPublicacionService::class)->activar($nueva, Carbon::today());

        $segunda = $this->render($matricula)->assertOk()->json('data');

        $this->assertSame($original->id, $segunda['plantilla_id']);
        $this->assertSame($primera['contenido'], $segunda['contenido']);
        $this->assertStringContainsString('Contenido original', $segunda['contenido']);
    }

    /** @test */
    public function un_documento_que_no_conforma_matricula_usa_la_plantilla_vigente_hoy(): void
    {
        $certificado = DocTipoDocumento::factory()->sinFecha()->create([
            'codigo' => 'CERTIFICADO',
            'nombre' => 'Certificado de estudio',
        ]);

        DocPlantilla::factory()->historica('2020-01-01', '2025-12-31')->create([
            'tipo_documento_id' => $certificado->id,
            'contenido_html' => '<p>Formato antiguo</p>',
            'version' => 1,
        ]);
        DocPlantilla::factory()->activa('2026-01-01')->create([
            'tipo_documento_id' => $certificado->id,
            'contenido_html' => '<p>Formato vigente</p>',
            'version' => 2,
        ]);

        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $response = $this->actingAs($this->usuario)
            ->getJson(route('documentacion.documentos.render', [
                'tipo_documento_id' => $certificado->id,
                'entidad_id' => $matricula->id,
            ]));

        $this->assertStringContainsString('Formato vigente', $response->assertOk()->json('data.contenido'));
    }

    /** @test */
    public function se_puede_imprimir_cuantas_veces_sea_necesario(): void
    {
        $this->plantillaActiva('2020-01-01', '<p>{{ estudiante.name }}</p>');
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        foreach (range(1, 3) as $vez) {
            $this->render($matricula)->assertOk();
        }

        // Cada impresión deja su rastro, sin bloquear las siguientes.
        $this->assertDatabaseCount('doc_documentos', 3);
    }

    /** @test */
    public function el_titulo_lo_define_la_plantilla_y_no_su_nombre_de_version(): void
    {
        DocPlantilla::factory()->activa('2020-01-01')->create([
            'tipo_documento_id' => $this->tipo->id,
            'nombre' => 'Contrato versión 100',
            'titulo' => 'Contrato de matrícula',
            'version' => 100,
        ]);
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $this->render($matricula)
            ->assertOk()
            ->assertJsonPath('data.titulo', 'Contrato de matrícula')
            ->assertJsonPath('data.version', 100);
    }

    /** @test */
    public function sin_titulo_en_la_plantilla_se_usa_el_nombre_del_tipo(): void
    {
        DocPlantilla::factory()->activa('2020-01-01')->create([
            'tipo_documento_id' => $this->tipo->id,
            'nombre' => 'Versión interna 7',
            'titulo' => null,
        ]);
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $this->render($matricula)
            ->assertOk()
            ->assertJsonPath('data.titulo', $this->tipo->nombre);
    }

    /** @test */
    public function el_pdf_imprime_el_titulo_de_la_plantilla_y_no_el_nombre_de_la_version(): void
    {
        $html = view('pdf.documentacion', [
            'tipoDocumento' => $this->tipo,
            'titulo' => 'Hoja de matrícula',
            'contenido' => '<p>Cuerpo</p>',
            'instituto' => ['nombre' => 'CARMOT'],
            'logoBase64' => null,
        ])->render();

        $this->assertStringContainsString('<div class="titulo">Hoja de matrícula</div>', $html);
        $this->assertStringNotContainsString('Versión', $html);
    }

    /** @test */
    public function el_titulo_de_la_plantilla_llega_en_los_documentos_de_la_matricula(): void
    {
        $this->plantillaActiva('2020-01-01', '<p>Contenido</p>')->update(['titulo' => 'Contrato de estudios']);
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $this->generarMatricula($matricula)
            ->assertOk()
            ->assertJsonPath('data.documentos.0.titulo', 'Contrato de estudios')
            ->assertJsonPath('data.documentos.0.tipo_documento', $this->tipo->nombre);
    }

    /** @test */
    public function descarga_el_pdf_sin_almacenarlo(): void
    {
        Storage::fake('public');

        $this->plantillaActiva('2020-01-01', '<h1>Contrato</h1><p>{{ estudiante.name }}</p>');
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $response = $this->actingAs($this->usuario)
            ->get(route('documentacion.documentos.pdf', [
                'tipo_documento_id' => $this->tipo->id,
                'entidad_id' => $matricula->id,
            ]));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('CONTRATO-'.$matricula->id.'.pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertEmpty(Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('doc_documentos', 1);
    }

    /** @test */
    public function rechaza_imprimir_si_no_hay_plantilla_vigente(): void
    {
        DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id]);
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $this->render($matricula)->assertStatus(422);

        $this->assertDatabaseCount('doc_documentos', 0);
    }

    /** @test */
    public function rechaza_imprimir_sin_el_registro_asociado(): void
    {
        $this->plantillaActiva('2020-01-01', '<p>Contenido</p>');

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.documentos.render', ['tipo_documento_id' => $this->tipo->id]))
            ->assertJsonValidationErrors(['entidad_id']);
    }

    /** @test */
    public function rechaza_imprimir_con_un_tipo_inactivo(): void
    {
        $this->plantillaActiva('2020-01-01', '<p>Contenido</p>');
        $this->tipo->update(['status' => 0]);

        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $this->render($matricula)->assertJsonValidationErrors(['tipo_documento_id']);
    }

    /** @test */
    public function la_bitacora_se_filtra_por_registro(): void
    {
        $this->plantillaActiva('2020-01-01', '<p>{{ estudiante.name }}</p>');

        $matriculaUno = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);
        $matriculaDos = Matricula::factory()->create(['fecha_matricula' => '2024-07-20']);

        $this->render($matriculaUno)->assertOk();
        $this->render($matriculaDos)->assertOk();

        $response = $this->actingAs($this->usuario)
            ->getJson(route('documentacion.documentos.index', [
                'entidad_type' => Matricula::class,
                'entidad_id' => $matriculaUno->id,
            ]));

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.entidad_id', $matriculaUno->id)
            ->assertJsonPath('data.0.origen_text', 'Impresión generada');
    }

    /** @test */
    public function la_bitacora_no_expone_contenido(): void
    {
        $this->plantillaActiva('2020-01-01', '<p>{{ estudiante.name }}</p>');
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);
        $this->render($matricula)->assertOk();

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.documentos.index'))
            ->assertOk()
            ->assertJsonMissingPath('data.0.contenido')
            ->assertJsonMissingPath('data.0.contenido_renderizado');
    }

    /** @test */
    public function deniega_la_impresion_sin_permiso(): void
    {
        $this->plantillaActiva('2020-01-01', '<p>Contenido</p>');
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);
        $sinPermiso = User::factory()->create();

        $this->actingAs($sinPermiso)
            ->getJson(route('documentacion.documentos.render', [
                'tipo_documento_id' => $this->tipo->id,
                'entidad_id' => $matricula->id,
            ]))
            ->assertForbidden();
    }

    /**
     * Genera los documentos que conforman una matrícula.
     *
     * @return \Illuminate\Testing\TestResponse
     */
    private function generarMatricula(Matricula $matricula, ?User $usuario = null)
    {
        return $this->actingAs($usuario ?? $this->usuario)
            ->postJson(route('documentacion.documentos.matricula', $matricula));
    }

    /** @test */
    public function genera_los_documentos_vigentes_que_conforman_la_matricula(): void
    {
        $this->plantillaActiva('2020-01-01', '<p>Contrato {{ numero_matricula }}: {{ estudiante.name }}</p>');

        $pagare = DocTipoDocumento::factory()->conformaMatricula()->create(['nombre' => 'Pagaré']);
        $pagare->variables()->create(['variable_key' => 'numero_matricula']);
        $plantillaPagare = DocPlantilla::factory()->activa('2020-01-01')->create([
            'tipo_documento_id' => $pagare->id,
            'contenido_html' => '<p>Pagaré {{ numero_matricula }}</p>',
        ]);

        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $response = $this->generarMatricula($matricula);

        // Se ordenan por nombre del tipo.
        $response->assertOk()
            ->assertJsonCount(2, 'data.documentos')
            ->assertJsonCount(0, 'data.sin_plantilla')
            ->assertJsonPath('data.documentos.0.tipo_documento', 'Contrato de matrícula')
            ->assertJsonPath('data.documentos.0.fecha_referencia', '2024-06-15')
            ->assertJsonPath('data.documentos.1.tipo_documento', 'Pagaré')
            ->assertJsonPath('data.documentos.1.plantilla_id', $plantillaPagare->id);

        $this->assertStringContainsString($matricula->estudiante->name, $response->json('data.documentos.0.contenido'));
        $this->assertStringContainsString('Pagaré '.$matricula->id, $response->json('data.documentos.1.contenido'));

        $this->assertSame(2, DocDocumento::where('entidad_type', Matricula::class)
            ->where('entidad_id', $matricula->id)
            ->where('generado_por', $this->usuario->id)
            ->count());
    }

    /** @test */
    public function genera_cada_documento_con_la_version_vigente_a_la_fecha_de_la_matricula(): void
    {
        $anterior = $this->plantillaActiva('2020-01-01', '<p>Versión anterior</p>', 1);
        app(DocPlantillaPublicacionService::class)
            ->activar(DocPlantilla::factory()->aprobada()->create([
                'tipo_documento_id' => $this->tipo->id,
                'contenido_html' => '<p>Versión nueva</p>',
                'version' => 2,
            ]), Carbon::parse('2025-01-01'));

        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $this->generarMatricula($matricula)
            ->assertOk()
            ->assertJsonPath('data.documentos.0.plantilla_id', $anterior->id)
            ->assertJsonPath('data.documentos.0.contenido', '<p>Versión anterior</p>');
    }

    /** @test */
    public function omite_los_tipos_que_no_conforman_la_matricula_o_estan_inactivos(): void
    {
        $this->plantillaActiva('2020-01-01', '<p>Contrato</p>');

        foreach ([
            DocTipoDocumento::factory()->sinFecha()->create(),
            DocTipoDocumento::factory()->conformaMatricula()->inactivo()->create(),
            DocTipoDocumento::factory()->create(['conforma_matricula' => true]),
        ] as $tipo) {
            DocPlantilla::factory()->activa('2020-01-01')->create(['tipo_documento_id' => $tipo->id]);
        }

        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $this->generarMatricula($matricula)
            ->assertOk()
            ->assertJsonCount(1, 'data.documentos')
            ->assertJsonPath('data.documentos.0.tipo_documento_id', $this->tipo->id);

        $this->assertDatabaseCount('doc_documentos', 1);
    }

    /** @test */
    public function advierte_los_tipos_sin_plantilla_vigente_sin_generarlos(): void
    {
        // La única versión entra en vigencia después de la fecha de la matrícula.
        $this->plantillaActiva('2025-01-01', '<p>Contrato</p>');
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $this->generarMatricula($matricula)
            ->assertOk()
            ->assertJsonCount(0, 'data.documentos')
            ->assertJsonPath('data.sin_plantilla.0.tipo_documento_id', $this->tipo->id)
            ->assertJsonPath('data.sin_plantilla.0.nombre', 'Contrato de matrícula')
            ->assertJsonPath('message', 'No hay documentos vigentes que conformen la matrícula.');

        $this->assertDatabaseCount('doc_documentos', 0);
    }

    /** @test */
    public function responde_404_al_generar_para_una_matricula_inexistente(): void
    {
        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.documentos.matricula', 999999))
            ->assertNotFound();
    }

    /** @test */
    public function deniega_generar_los_documentos_de_matricula_sin_permiso(): void
    {
        $this->plantillaActiva('2020-01-01', '<p>Contrato</p>');
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $this->generarMatricula($matricula, User::factory()->create())->assertForbidden();

        $this->assertDatabaseCount('doc_documentos', 0);
    }

    /** @test */
    public function descarga_en_un_solo_pdf_la_hoja_y_los_documentos_de_la_matricula(): void
    {
        $this->plantillaActiva('2020-01-01', '<p>Contrato de {{ estudiante.name }}</p>');
        DocTipoDocumento::factory()->conformaMatricula()->create(['nombre' => 'Pagaré']);

        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $response = $this->actingAs($this->usuario)
            ->get(route('documentacion.documentos.matricula.pdf', $matricula));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('DOCUMENTOS-MAT-2024-'.str_pad((string) $matricula->id, 3, '0', STR_PAD_LEFT).'.pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());

        // Solo el contrato tiene versión vigente: el pagaré se omite y no deja rastro.
        $this->assertDatabaseCount('doc_documentos', 1);
        $this->assertDatabaseHas('doc_documentos', ['tipo_documento_id' => $this->tipo->id, 'entidad_id' => $matricula->id]);
    }

    /** @test */
    public function el_pdf_de_la_matricula_lleva_cada_documento_en_pagina_nueva_menos_el_primero(): void
    {
        $html = view('pdf.documentos_matricula', [
            'codigo' => 'MAT-2024-001',
            'documentos' => [
                ['tipo_documento' => 'Hoja de matrícula', 'titulo' => 'Hoja de matrícula', 'contenido' => '<p>Texto de la hoja</p>'],
                ['tipo_documento' => 'Contrato de matrícula', 'titulo' => 'Contrato de prestación de servicios', 'contenido' => '<p>Texto del contrato</p>'],
                ['tipo_documento' => 'Pagaré', 'titulo' => 'Pagaré', 'contenido' => '<p>Texto del pagaré</p>'],
            ],
            'instituto' => ['nombre' => 'CARMOT'],
            'logoBase64' => null,
        ])->render();

        $this->assertStringContainsString('Matrícula MAT-2024-001', $html);
        $this->assertStringContainsString('<div class="titulo">Hoja de matrícula</div>', $html);
        $this->assertStringContainsString('Texto de la hoja', $html);
        $this->assertStringContainsString('Texto del contrato', $html);
        $this->assertStringContainsString('Texto del pagaré', $html);
        $this->assertSame(2, substr_count($html, 'class="salto"'), 'El primer documento no lleva salto de página.');
    }

    /** @test */
    public function deniega_el_pdf_de_la_matricula_sin_permiso(): void
    {
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2024-06-15']);

        $this->actingAs(User::factory()->create())
            ->getJson(route('documentacion.documentos.matricula.pdf', $matricula))
            ->assertForbidden();
    }

    /** @test */
    public function responde_404_al_pedir_el_pdf_de_una_matricula_inexistente(): void
    {
        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.documentos.matricula.pdf', 999999))
            ->assertNotFound();
    }

    // ─── Datos del día de la matrícula ────────────────────────────────────────

    /**
     * Habilita variables en el tipo de documento de la prueba.
     *
     * @param  array<int, string>  $variables
     */
    private function habilitar(array $variables): void
    {
        foreach ($variables as $variable) {
            $this->tipo->variables()->create(['variable_key' => $variable]);
        }
    }

    /** @test */
    public function reimprimir_muestra_lo_registrado_el_dia_de_la_matricula(): void
    {
        $this->habilitar(['direccion', 'curso.nombre']);
        $this->plantillaActiva('2020-01-01', '<p>{{ direccion }} | {{ curso.nombre }}</p>');

        $this->travelTo(Carbon::parse('2026-06-10 09:00:00'));
        $curso = Curso::factory()->create(['nombre' => 'Soldadura básica']);
        $matricula = Matricula::factory()->create([
            'fecha_matricula' => '2026-06-10',
            'direccion' => 'Calle 1 # 2-3',
            'curso_id' => $curso->id,
            'status' => 0,
        ]);

        // Después de firmar: se corrige la dirección y se renombra el curso.
        $this->travelTo(Carbon::parse('2026-07-20 10:00:00'));
        $matricula->update(['direccion' => 'Carrera 9 # 8-7']);
        $curso->update(['nombre' => 'Soldadura industrial']);

        $this->render($matricula)
            ->assertOk()
            ->assertJsonPath('data.contenido', '<p>Calle 1 # 2-3 | Soldadura básica</p>');
    }

    /** @test */
    public function un_documento_que_no_conforma_la_matricula_usa_los_datos_actuales(): void
    {
        $constancia = DocTipoDocumento::factory()->create([
            'codigo' => 'CONSTANCIA',
            'entidad_type' => Matricula::class,
            'conforma_matricula' => false,
        ]);
        $constancia->variables()->create(['variable_key' => 'direccion']);
        DocPlantilla::factory()->activa('2020-01-01')->create([
            'tipo_documento_id' => $constancia->id,
            'contenido_html' => '<p>{{ direccion }}</p>',
        ]);

        $this->travelTo(Carbon::parse('2026-06-10 09:00:00'));
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2026-06-10', 'direccion' => 'Calle 1', 'status' => 0]);
        $this->travelTo(Carbon::parse('2026-07-20 10:00:00'));
        $matricula->update(['direccion' => 'Carrera 9']);

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.documentos.render', [
                'tipo_documento_id' => $constancia->id,
                'entidad_id' => $matricula->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.contenido', '<p>Carrera 9</p>');
    }

    /** @test */
    public function la_fecha_del_documento_de_matricula_es_la_fecha_de_la_matricula(): void
    {
        $this->habilitar(['documento.fecha', 'documento.fecha_larga']);
        $this->plantillaActiva('2020-01-01', '<p>{{ documento.fecha }} / {{ documento.fecha_larga }}</p>');

        $this->travelTo(Carbon::parse('2026-06-10 09:00:00'));
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2026-06-10', 'status' => 0]);
        $this->travelTo(Carbon::parse('2026-09-01 10:00:00'));

        $contenido = $this->render($matricula)->assertOk()->json('data.contenido');

        $this->assertStringContainsString('10/06/2026', $contenido);
        $this->assertStringContainsString('10 de junio de 2026', mb_strtolower($contenido));
    }

    /** @test */
    public function el_documento_muestra_el_instituto_que_estaba_activo_el_dia_de_la_matricula(): void
    {
        $this->habilitar(['instituto.razon_social', 'instituto.nit']);
        $this->plantillaActiva('2020-01-01', '<p>{{ instituto.razon_social }} NIT {{ instituto.nit }}</p>');

        $this->travelTo(Carbon::parse('2026-01-05 08:00:00'));
        $anterior = Instituto::factory()->create([
            'razon_social' => 'Carmot Antigua S.A.S.', 'nit' => '900111111', 'digito_verificacion' => '1',
        ]);
        $this->travelTo(Carbon::parse('2026-06-10 09:00:00'));
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2026-06-10', 'status' => 0]);

        // Cambio de razón social: se crea un instituto nuevo, que desactiva al anterior.
        $this->travelTo(Carbon::parse('2026-09-01 10:00:00'));
        Instituto::factory()->create(['razon_social' => 'Carmot Nueva S.A.S.', 'nit' => '900222222', 'digito_verificacion' => '2']);
        $this->assertSame(0, $anterior->fresh()->status);

        $this->render($matricula)
            ->assertOk()
            ->assertJsonPath('data.contenido', '<p>Carmot Antigua S.A.S. NIT 900111111-1</p>');
    }

    /** @test */
    public function el_documento_muestra_los_datos_del_instituto_como_estaban_ese_dia(): void
    {
        $this->habilitar(['instituto.direccion_principal']);
        $this->plantillaActiva('2020-01-01', '<p>{{ instituto.direccion_principal }}</p>');

        $this->travelTo(Carbon::parse('2026-01-05 08:00:00'));
        $instituto = Instituto::factory()->create(['direccion' => 'Calle Vieja 1']);
        $this->travelTo(Carbon::parse('2026-06-10 09:00:00'));
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2026-06-10', 'status' => 0]);
        $this->travelTo(Carbon::parse('2026-09-01 10:00:00'));
        $instituto->update(['direccion' => 'Calle Nueva 9']);

        $this->render($matricula)
            ->assertOk()
            ->assertJsonPath('data.contenido', '<p>Calle Vieja 1</p>');
    }

    /** @test */
    public function el_pdf_de_un_documento_de_matricula_se_arma_con_los_datos_del_dia(): void
    {
        $this->habilitar(['direccion']);
        $this->plantillaActiva('2020-01-01', '<p>Domicilio: {{ direccion }}</p>');

        $this->travelTo(Carbon::parse('2026-06-10 09:00:00'));
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2026-06-10', 'direccion' => 'Calle 1 # 2-3', 'status' => 0]);
        $this->travelTo(Carbon::parse('2026-07-20 10:00:00'));
        $matricula->update(['direccion' => 'Carrera 9 # 8-7']);

        $this->actingAs($this->usuario)
            ->get(route('documentacion.documentos.pdf', [
                'tipo_documento_id' => $this->tipo->id,
                'entidad_id' => $matricula->id,
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    // ─── Menores de edad ──────────────────────────────────────────────────────

    /** @test */
    public function el_contrato_de_un_menor_lo_firma_el_acudiente_y_el_de_un_mayor_el_estudiante(): void
    {
        $this->habilitar(['es_menor', 'contratante.nombre', 'contratante.rol', 'contratante.aclaracion_menor']);
        $this->plantillaActiva(
            '2020-01-01',
            '<p>{{ contratante.rol }}: {{ contratante.nombre }}.{{ si es_menor }} {{ contratante.aclaracion_menor }}{{ /si }}{{ si no es_menor }} Mayor de edad.{{ /si }}</p>'
        );

        $menor = Matricula::factory()->create([
            'fecha_nacimiento' => '2010-03-04', 'fecha_matricula' => '2026-06-10', 'status' => 0,
            'nombre_contacto' => 'Marta Gómez', 'acudiente_parentesco' => 'Madre',
            'acudiente_tipo_identificacion' => 'CC', 'acudiente_documento' => '52111222',
        ]);
        $mayor = Matricula::factory()->create(['fecha_nacimiento' => '1990-03-04', 'fecha_matricula' => '2026-06-10', 'status' => 0]);

        $contenidoMenor = $this->render($menor)->assertOk()->json('data.contenido');
        $contenidoMayor = $this->render($mayor)->assertOk()->json('data.contenido');

        $this->assertStringContainsString('EL ACUDIENTE, en representación de '.$menor->estudiante->name.': Marta Gómez.', $contenidoMenor);
        $this->assertStringContainsString('es menor de edad (16 años', $contenidoMenor);
        $this->assertStringNotContainsString('Mayor de edad', $contenidoMenor);

        $this->assertStringContainsString('EL ESTUDIANTE: '.$mayor->estudiante->name.'. Mayor de edad.', $contenidoMayor);
        $this->assertStringNotContainsString('menor de edad (', $contenidoMayor);
        $this->assertStringNotContainsString('{{', $contenidoMenor.$contenidoMayor);
    }
}
