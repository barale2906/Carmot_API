<?php

namespace Tests\Feature\Api\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocFirmaAcceso;
use App\Models\Academico\Documentacion\DocFirmaCapturada;
use App\Models\Academico\Documentacion\DocFirmante;
use App\Models\Academico\Documentacion\DocPlantilla;
use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\Academico\Matricula;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Captura, revocación y estado de las firmas y huellas de los documentos de matrícula.
 */
class DocFirmaTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    private DocTipoDocumento $contrato;

    private DocTipoDocumento $autorizacion;

    private DocPlantilla $plantillaContrato;

    private DocPlantilla $plantillaAutorizacion;

    private DocFirmante $representante;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permisos = ['aca_documentos', 'aca_documentoGenerar', 'aca_firmaCapturar', 'aca_firmaRevocar', 'aca_firmaRender'];

        foreach ($permisos as $permiso) {
            Permission::create(['name' => $permiso, 'descripcion' => $permiso]);
        }

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo($permisos);

        $this->representante = new DocFirmante([
            'nombre' => 'Laura Mendoza', 'tipo_identificacion' => 'CC', 'documento' => '52998877',
            'cargo' => 'Representante legal', 'status' => DocFirmante::STATUS_APROBADO,
        ]);
        $this->representante->fijarFirma($this->trazos(5));
        $this->representante->fijarHuella($this->huella('REP'));
        $this->representante->save();

        $this->contrato = $this->tipo('CONTRATO', 'Contrato de matrícula', [
            'estudiante.name', 'contratante.nombre', 'es_menor',
        ]);
        $this->autorizacion = $this->tipo(DocTipoDocumento::CODIGO_AUTORIZACION_DATOS, 'Autorización de datos', ['estudiante.name']);

        $this->plantillaContrato = $this->plantilla(
            $this->contrato,
            '<p>Contrato de {{ estudiante.name }}</p>'
                .'<p>{{ firma.firma_1 }} {{ huella.firma_1 }} {{ firma.firma_1.nombre }} {{ firma.firma_1.cargo }}</p>'
                .'<p>{{ firma.firma_2 }} {{ firma.firma_2.nombre }} - {{ firma.firma_2.cargo }} {{ huella.firma_2 }}</p>'
                .'<p>{{ firma.firma_3 }} {{ firma.firma_3.nombre }}</p>',
            [
                ['clave' => 'firma_1', 'etiqueta' => 'Contratante', 'rol' => 'contratante', 'con_huella' => true],
                ['clave' => 'firma_2', 'etiqueta' => 'Representante legal', 'rol' => 'funcionario', 'firmante_id' => $this->representante->id, 'con_huella' => true],
                ['clave' => 'firma_3', 'etiqueta' => 'Acudiente', 'rol' => 'acudiente'],
            ]
        );
        $this->plantillaAutorizacion = $this->plantilla(
            $this->autorizacion,
            '<p>Autorizo a tratar mis datos. {{ firma.firma_1 }} {{ huella.firma_1 }}</p>',
            [['clave' => 'firma_1', 'etiqueta' => 'Contratante', 'rol' => 'contratante', 'con_huella' => true]]
        );
    }

    /**
     * @param  array<int, string>  $variables
     */
    private function tipo(string $codigo, string $nombre, array $variables): DocTipoDocumento
    {
        $tipo = DocTipoDocumento::factory()->conformaMatricula()->create(['codigo' => $codigo, 'nombre' => $nombre]);

        foreach ($variables as $variable) {
            $tipo->variables()->create(['variable_key' => $variable]);
        }

        return $tipo;
    }

    /**
     * @param  array<int, array<string, mixed>>  $espacios
     */
    private function plantilla(DocTipoDocumento $tipo, string $contenido, array $espacios): DocPlantilla
    {
        $plantilla = DocPlantilla::factory()->activa('2020-01-01')->create([
            'tipo_documento_id' => $tipo->id, 'contenido_html' => $contenido, 'version' => 1,
        ]);

        foreach ($espacios as $i => $espacio) {
            $plantilla->firmas()->create($espacio + ['orden' => $i]);
        }

        return $plantilla;
    }

    private function matricula(array $extra = []): Matricula
    {
        return Matricula::factory()->create(array_merge([
            'fecha_matricula' => '2026-06-10', 'fecha_nacimiento' => '1990-01-01', 'status' => 0,
        ], $extra));
    }

    private function menor(): Matricula
    {
        return $this->matricula([
            'fecha_nacimiento' => '2010-03-04', 'nombre_contacto' => 'Marta Gómez', 'acudiente_documento' => '52111222',
            'acudiente_tipo_identificacion' => 'CC', 'acudiente_parentesco' => 'Madre',
        ]);
    }

    /** @return array<string, mixed> */
    private function trazos(int $puntos = 4): array
    {
        $trazo = [];

        for ($i = 0; $i < $puntos; $i++) {
            $trazo[] = ['x' => 10 + $i * 20, 'y' => 30 + ($i % 2) * 40, 'p' => 0.5];
        }

        return ['ancho' => 600, 'alto' => 200, 'trazos' => [$trazo]];
    }

    /** @return array<string, string> */
    private function huella(string $semilla = 'ESTUDIANTE'): array
    {
        return ['codigo' => base64_encode("MINUCIAS-{$semilla}-ISO"), 'formato' => 'ISO_19794_2', 'dedo' => 'indice_derecho'];
    }

    private function capturar(DocTipoDocumento $tipo, Matricula $matricula, string $clave, array $extra = [], ?User $como = null)
    {
        return $this->actingAs($como ?? $this->usuario)->postJson(route('documentacion.firmas.store'), array_merge([
            'tipo_documento_id' => $tipo->id,
            'entidad_id' => $matricula->id,
            'clave' => $clave,
            'firma' => $this->trazos(),
            'dispositivo_firma' => 'Wacom STU-540',
        ], $extra));
    }

    private function render(DocTipoDocumento $tipo, Matricula $matricula, ?User $como = null)
    {
        return $this->actingAs($como ?? $this->usuario)->getJson(route('documentacion.documentos.render', [
            'tipo_documento_id' => $tipo->id, 'entidad_id' => $matricula->id,
        ]));
    }

    /** Firma la autorización de datos como el contratante de la matrícula. */
    private function firmarAutorizacion(Matricula $matricula): void
    {
        $this->capturar($this->autorizacion, $matricula, 'firma_1')->assertCreated();
    }

    // ─── Captura ──────────────────────────────────────────────────────────────

    /** @test */
    public function captura_la_firma_cifrada_y_no_devuelve_el_codigo(): void
    {
        $matricula = $this->matricula();

        $respuesta = $this->capturar($this->contrato, $matricula, 'firma_1')
            ->assertCreated()
            ->assertJsonPath('data.rol', 'estudiante')
            ->assertJsonPath('data.tiene_firma', true)
            ->assertJsonPath('data.tiene_huella', false)
            ->assertJsonPath('data.dispositivo_firma', 'Wacom STU-540')
            ->assertJsonPath('data.capturado_por', $this->usuario->id)
            ->assertJsonPath('data.plantilla_id', $this->plantillaContrato->id);

        $this->assertStringNotContainsString('firma_codigo', $respuesta->getContent());

        $fila = DB::table('doc_firmas_capturadas')->first();
        $this->assertStringStartsWith('1:', $fila->firma_codigo);
        $this->assertStringNotContainsString('trazos', $fila->firma_codigo);
        $this->assertSame(64, strlen($fila->hash_contenido));
        $this->assertNotNull($fila->ip);
    }

    /** @test */
    public function el_contratante_de_un_menor_se_registra_como_acudiente(): void
    {
        $this->capturar($this->contrato, $this->menor(), 'firma_1')
            ->assertCreated()
            ->assertJsonPath('data.rol', 'acudiente');
    }

    /** @test */
    public function la_huella_exige_la_autorizacion_de_datos_firmada(): void
    {
        $matricula = $this->matricula();

        $this->capturar($this->contrato, $matricula, 'firma_1', ['huella' => $this->huella()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['huella']);

        $this->assertSame(0, DocFirmaCapturada::count());

        $this->firmarAutorizacion($matricula);

        $respuesta = $this->capturar($this->contrato, $matricula, 'firma_1', ['huella' => $this->huella(), 'dispositivo_huella' => 'SecuGen Hamster Pro 20'])
            ->assertCreated()
            ->assertJsonPath('data.tiene_huella', true)
            ->assertJsonPath('data.huella_formato', 'ISO_19794_2')
            ->assertJsonPath('data.dispositivo_huella', 'SecuGen Hamster Pro 20');

        $autorizacion = DocFirmaCapturada::where('tipo_documento_id', $this->autorizacion->id)->first();
        $this->assertSame($autorizacion->id, $respuesta->json('data.consentimiento_id'));

        $fila = DB::table('doc_firmas_capturadas')->where('id', $respuesta->json('data.id'))->first();
        $this->assertStringStartsWith('1:', $fila->huella_codigo);
        $this->assertStringNotContainsString('MINUCIAS', $fila->huella_codigo);
        $this->assertStringNotContainsString($this->huella()['codigo'], $fila->huella_codigo);
        $this->assertSame(hash('sha256', $this->huella()['codigo']), $fila->huella_hash);
    }

    /** @test */
    public function la_propia_autorizacion_puede_llevar_huella_sin_autorizacion_previa(): void
    {
        $this->capturar($this->autorizacion, $this->matricula(), 'firma_1', ['huella' => $this->huella()])
            ->assertCreated()
            ->assertJsonPath('data.tiene_huella', true)
            ->assertJsonPath('data.consentimiento_id', null);
    }

    /** @test */
    public function sin_plantilla_de_autorizacion_vigente_no_se_captura_huella(): void
    {
        $matricula = $this->matricula();
        $this->firmarAutorizacion($matricula);
        $this->plantillaAutorizacion->update(['status' => DocPlantilla::STATUS_INACTIVA, 'fecha_fin' => '2026-01-01']);

        $this->capturar($this->contrato, $matricula, 'firma_1', ['huella' => $this->huella()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['huella']);
    }

    /** @test */
    public function la_autorizacion_de_un_mayor_no_cubre_la_huella_del_acudiente_de_un_menor(): void
    {
        $menor = $this->menor();

        // Firma la autorización un espacio de estudiante: no es el contratante del menor.
        $this->plantillaAutorizacion->firmas()->update(['rol' => 'estudiante']);
        $this->capturar($this->autorizacion, $menor, 'firma_1')->assertCreated();

        $this->capturar($this->contrato, $menor, 'firma_1', ['huella' => $this->huella()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['huella']);
    }

    /** @test */
    public function volver_a_capturar_revoca_la_anterior_y_la_conserva_como_historial(): void
    {
        $matricula = $this->matricula();

        $primera = $this->capturar($this->contrato, $matricula, 'firma_1')->assertCreated()->json('data.id');
        $segunda = $this->capturar($this->contrato, $matricula, 'firma_1')->assertCreated()->json('data.id');

        $this->assertNotSame($primera, $segunda);
        $this->assertSame(2, DocFirmaCapturada::count());
        $this->assertNotNull(DocFirmaCapturada::find($primera)->revocada_at);
        $this->assertNull(DocFirmaCapturada::find($segunda)->revocada_at);
        $this->assertSame(1, DocFirmaCapturada::activas()->count());
    }

    /** @test */
    public function rechaza_lo_que_no_se_puede_capturar(): void
    {
        $matricula = $this->matricula();

        $this->capturar($this->contrato, $matricula, 'firma_9')
            ->assertUnprocessable()->assertJsonValidationErrors(['clave']);

        $this->capturar($this->contrato, $matricula, 'firma_2')
            ->assertUnprocessable()->assertJsonValidationErrors(['clave']);

        $this->capturar($this->contrato, $matricula, 'firma_3')
            ->assertUnprocessable()->assertJsonValidationErrors(['clave']);

        $this->capturar($this->contrato, $matricula, 'firma_3', ['huella' => $this->huella()], $this->usuario)
            ->assertUnprocessable();

        $this->capturar($this->contrato, $this->menor(), 'firma_3', ['huella' => $this->huella()])
            ->assertUnprocessable()->assertJsonValidationErrors(['huella']);

        $this->capturar($this->contrato, $matricula, 'firma_1', ['firma' => null])
            ->assertUnprocessable()->assertJsonValidationErrors(['firma']);

        $this->assertSame(0, DocFirmaCapturada::count());
    }

    /** @test */
    public function el_acudiente_firma_solo_si_el_estudiante_es_menor(): void
    {
        $this->capturar($this->contrato, $this->menor(), 'firma_3')
            ->assertCreated()
            ->assertJsonPath('data.rol', 'acudiente');
    }

    /** @test */
    public function valida_la_firma_y_la_huella_recibidas(): void
    {
        $matricula = $this->matricula();

        $this->capturar($this->contrato, $matricula, 'firma_1', ['firma' => 'data:image/png;base64,AAAA'])
            ->assertUnprocessable()->assertJsonValidationErrors(['firma']);

        $this->capturar($this->contrato, $matricula, 'firma_1', ['huella' => ['codigo' => '%%%', 'formato' => 'X', 'dedo' => 'y']])
            ->assertUnprocessable()->assertJsonValidationErrors(['huella.codigo', 'huella.formato', 'huella.dedo']);

        $this->capturar($this->contrato, $matricula, 'firma_x_no_valida!')
            ->assertUnprocessable()->assertJsonValidationErrors(['clave']);

        $this->actingAs($this->usuario)->postJson(route('documentacion.firmas.store'), [])
            ->assertUnprocessable()->assertJsonValidationErrors(['tipo_documento_id', 'entidad_id', 'clave']);
    }

    /** @test */
    public function solo_se_capturan_firmas_en_documentos_de_matricula(): void
    {
        $otro = DocTipoDocumento::factory()->create(['entidad_type' => null]);

        $this->capturar($otro, $this->matricula(), 'firma_1')
            ->assertUnprocessable()->assertJsonValidationErrors(['tipo_documento_id']);
    }

    /** @test */
    public function sin_version_vigente_a_la_fecha_de_la_matricula_no_se_captura(): void
    {
        $this->plantillaContrato->update(['fecha_inicio' => '2027-01-01']);

        $this->capturar($this->contrato, $this->matricula(), 'firma_1')
            ->assertUnprocessable()->assertJsonValidationErrors(['tipo_documento_id']);
    }

    /** @test */
    public function capturar_deniega_sin_permiso(): void
    {
        $sinPermiso = User::factory()->create();

        $this->capturar($this->contrato, $this->matricula(), 'firma_1', [], $sinPermiso)->assertForbidden();
    }

    // ─── Revocación ───────────────────────────────────────────────────────────

    /** @test */
    public function revoca_una_captura_y_no_deja_revocarla_dos_veces(): void
    {
        $id = $this->capturar($this->contrato, $this->matricula(), 'firma_1')->json('data.id');

        $this->actingAs($this->usuario)
            ->deleteJson(route('documentacion.firmas.destroy', $id))
            ->assertOk()
            ->assertJsonPath('data.revocada_at', fn ($valor) => $valor !== null);

        $this->assertSame(DocFirmaCapturada::find($id)->revocada_por, $this->usuario->id);

        $this->actingAs($this->usuario)
            ->deleteJson(route('documentacion.firmas.destroy', $id))
            ->assertUnprocessable();
    }

    /** @test */
    public function revocar_deniega_sin_permiso(): void
    {
        $id = $this->capturar($this->contrato, $this->matricula(), 'firma_1')->json('data.id');
        $soloCapturar = User::factory()->create();
        $soloCapturar->givePermissionTo('aca_firmaCapturar');

        $this->actingAs($soloCapturar)->deleteJson(route('documentacion.firmas.destroy', $id))->assertForbidden();
    }

    // ─── Estado ───────────────────────────────────────────────────────────────

    /** @test */
    public function el_estado_informa_quien_firma_y_que_falta(): void
    {
        $matricula = $this->matricula();
        $this->capturar($this->contrato, $matricula, 'firma_1', ['huella' => null])->assertCreated();

        $respuesta = $this->actingAs($this->usuario)
            ->getJson(route('documentacion.firmas.estado', ['tipo_documento_id' => $this->contrato->id, 'entidad_id' => $matricula->id]))
            ->assertOk()
            ->assertJsonPath('data.plantilla_id', $this->plantillaContrato->id)
            ->assertJsonCount(3, 'data.firmas');

        $firmas = collect($respuesta->json('data.firmas'))->keyBy('clave');

        $this->assertTrue($firmas['firma_1']['firmado']);
        $this->assertTrue($firmas['firma_1']['captura']['contenido_vigente']);
        $this->assertTrue($firmas['firma_1']['requerida']);
        $this->assertTrue($firmas['firma_2']['firmado'], 'El representante tiene firma registrada.');
        $this->assertNull($firmas['firma_2']['captura']);
        $this->assertFalse($firmas['firma_3']['firmado']);
        $this->assertFalse($firmas['firma_3']['requerida'], 'El estudiante es mayor de edad: no hay acudiente.');
    }

    /** @test */
    public function el_estado_marca_el_contenido_modificado_despues_de_firmar(): void
    {
        $matricula = $this->matricula();
        $this->capturar($this->contrato, $matricula, 'firma_1')->assertCreated();

        DocPlantilla::whereKey($this->plantillaContrato->id)->update(['contenido_html' => '<p>Cláusula alterada {{ firma.firma_1 }}</p>']);

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.firmas.estado', ['tipo_documento_id' => $this->contrato->id, 'entidad_id' => $matricula->id]))
            ->assertOk()
            ->assertJsonPath('data.firmas.0.captura.contenido_vigente', false);
    }

    /** @test */
    public function el_estado_sin_version_vigente_viene_vacio_y_valida_los_datos(): void
    {
        $this->plantillaContrato->update(['fecha_inicio' => '2027-01-01']);

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.firmas.estado', ['tipo_documento_id' => $this->contrato->id, 'entidad_id' => $this->matricula()->id]))
            ->assertOk()
            ->assertJsonPath('data.plantilla_id', null)
            ->assertJsonCount(0, 'data.firmas');

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.firmas.estado'))
            ->assertUnprocessable();
    }

    /** @test */
    public function el_estado_deniega_sin_permiso(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route('documentacion.firmas.estado', ['tipo_documento_id' => $this->contrato->id, 'entidad_id' => $this->matricula()->id]))
            ->assertForbidden();
    }

    // ─── Impresión ────────────────────────────────────────────────────────────

    /** @test */
    public function sin_firmas_capturadas_el_documento_trae_recuadros_para_firmar_a_mano(): void
    {
        $contenido = $this->render($this->contrato, $this->matricula())->assertOk()->json('data.contenido');

        $this->assertStringNotContainsString('{{', $contenido);
        $this->assertSame(1, substr_count($contenido, 'data:image/svg+xml'), 'Solo la firma registrada del representante legal.');
        $this->assertSame(2, substr_count($contenido, 'border-bottom:1px solid #555'), 'Recuadros del contratante y del acudiente.');
    }

    /** @test */
    public function dibuja_la_firma_capturada_y_la_del_funcionario_y_audita_el_descifrado(): void
    {
        $matricula = $this->matricula();
        $this->capturar($this->contrato, $matricula, 'firma_1', ['firma' => $this->trazos(7)])->assertCreated();

        $contenido = $this->render($this->contrato, $matricula)->assertOk()->json('data.contenido');

        preg_match_all('/data:image\/svg\+xml;base64,([A-Za-z0-9+\/=]+)/', $contenido, $imagenes);
        $this->assertCount(2, $imagenes[1], 'La del estudiante y la del representante legal.');

        $svg = base64_decode($imagenes[1][0]);
        $this->assertStringContainsString('<polyline', $svg);
        $this->assertSame(7, count(explode(' ', explode('"', explode('points="', $svg)[1])[0])));

        // Nombre y cargo de quien firma cada espacio.
        $this->assertStringContainsString(e($matricula->estudiante->name), $contenido);
        $this->assertStringContainsString('Estudiante', $contenido);
        $this->assertStringContainsString('Laura Mendoza - Representante legal', $contenido);

        $this->assertSame(2, DocFirmaAcceso::count());
        $this->assertSame($this->usuario->id, DocFirmaAcceso::first()->usuario_id);
        $this->assertEqualsCanonicalizing(
            [DocFirmaCapturada::class, DocFirmante::class],
            DocFirmaAcceso::pluck('origen_type')->all()
        );
    }

    /** @test */
    public function sin_permiso_de_render_las_firmas_salen_en_blanco_y_no_se_descifra(): void
    {
        $matricula = $this->matricula();
        $this->capturar($this->contrato, $matricula, 'firma_1')->assertCreated();
        $soloImprime = User::factory()->create();
        $soloImprime->givePermissionTo(['aca_documentoGenerar']);

        $contenido = $this->render($this->contrato, $matricula, $soloImprime)->assertOk()->json('data.contenido');

        $this->assertStringNotContainsString('data:image/svg+xml', $contenido);
        $this->assertStringContainsString('Laura Mendoza', $contenido, 'El nombre impreso no depende del permiso.');
        $this->assertSame(0, DocFirmaAcceso::count());
    }

    /** @test */
    public function imprime_el_sello_de_la_huella_sin_descifrarla(): void
    {
        $matricula = $this->matricula();
        $this->firmarAutorizacion($matricula);
        $this->capturar($this->contrato, $matricula, 'firma_1', ['huella' => $this->huella()])->assertCreated();
        $codigo = strtoupper(substr(hash('sha256', $this->huella()['codigo']), 0, 10));
        $codigoRepresentante = strtoupper(substr(hash('sha256', $this->huella('REP')['codigo']), 0, 10));

        $contenido = $this->render($this->contrato, $matricula)->assertOk()->json('data.contenido');

        $this->assertStringContainsString('HUELLA DIGITAL', $contenido);
        $this->assertStringContainsString($codigo, $contenido);
        $this->assertStringContainsString($codigoRepresentante, $contenido);
        $this->assertStringContainsString('Indice derecho', $contenido);
        $this->assertStringContainsString('ISO/IEC 19794-2', $contenido);
        $this->assertStringNotContainsString($this->huella()['codigo'], $contenido);
        $this->assertStringNotContainsString('MINUCIAS', $contenido);
    }

    /** @test */
    public function una_firma_revocada_deja_de_aparecer(): void
    {
        $matricula = $this->matricula();
        $id = $this->capturar($this->contrato, $matricula, 'firma_1')->json('data.id');
        $this->actingAs($this->usuario)->deleteJson(route('documentacion.firmas.destroy', $id))->assertOk();

        $contenido = $this->render($this->contrato, $matricula)->assertOk()->json('data.contenido');

        preg_match_all('/data:image\/svg\+xml;base64,/', $contenido, $imagenes);
        $this->assertCount(1, $imagenes[0], 'Solo la del representante legal.');
    }

    /** @test */
    public function avisa_si_el_contenido_cambio_despues_de_la_firma(): void
    {
        $matricula = $this->matricula();
        $this->capturar($this->contrato, $matricula, 'firma_1')->assertCreated();

        $this->assertStringNotContainsString('ATENCIÓN', $this->render($this->contrato, $matricula)->json('data.contenido'));

        DocPlantilla::whereKey($this->plantillaContrato->id)->update([
            'contenido_html' => '<p>Contrato de {{ estudiante.name }} con una cláusula nueva</p>{{ firma.firma_1 }}',
        ]);

        $this->assertStringContainsString(
            'modificado después de ser firmado',
            $this->render($this->contrato, $matricula)->json('data.contenido')
        );
    }

    /** @test */
    public function el_dato_de_quien_firma_sigue_la_regla_del_contratante(): void
    {
        $this->plantillaContrato->update(['contenido_html' => '{{ firma.firma_1.nombre }}|{{ firma.firma_1.documento }}|{{ firma.firma_1.cargo }}|{{ firma.firma_3.nombre }}|{{ firma.firma_3.cargo }}']);
        $menor = $this->menor();

        $contenido = $this->render($this->contrato, $menor)->assertOk()->json('data.contenido');

        $this->assertSame('Marta Gómez|52111222|Acudiente (Madre)|Marta Gómez|Acudiente (Madre)', $contenido);
    }

    /** @test */
    public function el_pdf_se_arma_con_las_firmas_dibujadas(): void
    {
        $matricula = $this->matricula();
        $this->capturar($this->contrato, $matricula, 'firma_1')->assertCreated();

        $respuesta = $this->actingAs($this->usuario)->get(route('documentacion.documentos.pdf', [
            'tipo_documento_id' => $this->contrato->id, 'entidad_id' => $matricula->id,
        ]))->assertOk();

        $this->assertStringStartsWith('%PDF', $respuesta->getContent());
    }

    /** @test */
    public function los_registros_de_acceso_no_se_pueden_editar_ni_eliminar(): void
    {
        $matricula = $this->matricula();
        $this->capturar($this->contrato, $matricula, 'firma_1')->assertCreated();
        $this->render($this->contrato, $matricula);
        $acceso = DocFirmaAcceso::first();

        $this->expectException(LogicException::class);
        $acceso->delete();
    }
}
