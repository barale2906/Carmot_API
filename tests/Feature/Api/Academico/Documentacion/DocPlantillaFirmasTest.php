<?php

namespace Tests\Feature\Api\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocFirmante;
use App\Models\Academico\Documentacion\DocPlantilla;
use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Espacios de firma de una versión de plantilla: quién firma cada documento.
 */
class DocPlantillaFirmasTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    private DocTipoDocumento $tipo;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permisos = ['aca_docPlantillas', 'aca_docPlantillaCrear', 'aca_docPlantillaEditar', 'aca_docPlantillaAprobar', 'aca_docPlantillaClonar'];

        foreach ($permisos as $permiso) {
            Permission::create(['name' => $permiso, 'descripcion' => $permiso]);
        }

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo($permisos);

        $this->tipo = DocTipoDocumento::factory()->conformaMatricula()->create();
    }

    private function plantilla(array $extra = []): DocPlantilla
    {
        return DocPlantilla::factory()->create(array_merge(['tipo_documento_id' => $this->tipo->id], $extra));
    }

    /** @return array<int, array<string, mixed>> */
    private function espacios(DocFirmante $representante): array
    {
        return [
            ['clave' => 'firma_1', 'etiqueta' => 'Contratante', 'rol' => 'contratante', 'con_huella' => true],
            ['clave' => 'firma_2', 'etiqueta' => 'Representante legal', 'rol' => 'funcionario', 'firmante_id' => $representante->id],
        ];
    }

    private function sincronizar(DocPlantilla $plantilla, array $firmas)
    {
        return $this->actingAs($this->usuario)
            ->putJson(route('documentacion.plantillas.firmas.sync', $plantilla), ['firmas' => $firmas]);
    }

    /** @test */
    public function define_quien_firma_con_un_firmante_aprobado(): void
    {
        $plantilla = $this->plantilla();
        $representante = DocFirmante::factory()->aprobado()->create(['cargo' => 'Representante legal']);

        $this->sincronizar($plantilla, $this->espacios($representante))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.clave', 'firma_1')
            ->assertJsonPath('data.0.con_huella', true)
            ->assertJsonPath('data.0.firmante', null)
            ->assertJsonPath('data.1.firmante.cargo', 'Representante legal');

        $this->assertDatabaseHas('doc_plantilla_firmas', [
            'plantilla_id' => $plantilla->id, 'clave' => 'firma_2', 'rol' => 'funcionario', 'firmante_id' => $representante->id,
        ]);
    }

    /** @test */
    public function la_respuesta_no_trae_la_firma_ni_la_huella_del_firmante(): void
    {
        $representante = new DocFirmante(['nombre' => 'Laura', 'tipo_identificacion' => 'CC', 'documento' => '1', 'cargo' => 'Rep', 'status' => DocFirmante::STATUS_APROBADO]);
        $representante->fijarFirma(['ancho' => 10, 'alto' => 10, 'trazos' => [[['x' => 1, 'y' => 1]]]]);
        $representante->save();

        $json = $this->sincronizar($this->plantilla(), $this->espacios($representante))->assertOk()->getContent();

        $this->assertStringNotContainsString('firma_codigo', $json);
        $this->assertStringContainsString('"tiene_firma":true', $json);
    }

    /** @test */
    public function reemplaza_la_lista_completa_y_acepta_vaciarla(): void
    {
        $plantilla = $this->plantilla();
        $representante = DocFirmante::factory()->aprobado()->create();

        $this->sincronizar($plantilla, $this->espacios($representante))->assertOk();
        $this->sincronizar($plantilla, [['clave' => 'solo', 'etiqueta' => 'Estudiante', 'rol' => 'estudiante']])
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $this->assertSame(1, $plantilla->firmas()->count());

        $this->sincronizar($plantilla, [])->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(0, $plantilla->firmas()->count());
    }

    /** @test */
    public function no_deja_elegir_un_firmante_que_no_esta_aprobado(): void
    {
        $plantilla = $this->plantilla();

        foreach ([DocFirmante::factory()->create(), DocFirmante::factory()->inactivo()->create()] as $firmante) {
            $this->sincronizar($plantilla, [['clave' => 'firma_1', 'etiqueta' => 'Rep', 'rol' => 'funcionario', 'firmante_id' => $firmante->id]])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['firmas.0.firmante_id']);
        }
    }

    /** @test */
    public function un_espacio_de_funcionario_exige_firmante_y_los_demas_no_lo_llevan(): void
    {
        $plantilla = $this->plantilla();
        $representante = DocFirmante::factory()->aprobado()->create();

        $this->sincronizar($plantilla, [['clave' => 'firma_1', 'etiqueta' => 'Rep', 'rol' => 'funcionario']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['firmas.0.firmante_id']);

        $this->sincronizar($plantilla, [['clave' => 'firma_1', 'etiqueta' => 'Estudiante', 'rol' => 'estudiante', 'firmante_id' => $representante->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['firmas.0.firmante_id']);
    }

    /** @test */
    public function valida_claves_roles_y_etiquetas(): void
    {
        $this->sincronizar($this->plantilla(), [
            ['clave' => 'Firma 1', 'etiqueta' => '', 'rol' => 'jefe'],
            ['clave' => 'firma_2', 'etiqueta' => 'A', 'rol' => 'estudiante'],
            ['clave' => 'firma_2', 'etiqueta' => 'B', 'rol' => 'acudiente'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['firmas.0.clave', 'firmas.0.etiqueta', 'firmas.0.rol', 'firmas.1.clave', 'firmas.2.clave']);
    }

    /** @test */
    public function exige_enviar_la_lista(): void
    {
        $this->actingAs($this->usuario)
            ->putJson(route('documentacion.plantillas.firmas.sync', $this->plantilla()), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['firmas']);
    }

    /** @test */
    public function solo_se_configuran_las_firmas_de_versiones_en_proceso(): void
    {
        $aprobada = $this->plantilla(['status' => DocPlantilla::STATUS_APROBADA]);

        $this->sincronizar($aprobada, [['clave' => 'firma_1', 'etiqueta' => 'Estudiante', 'rol' => 'estudiante']])
            ->assertUnprocessable();

        $this->assertSame(0, $aprobada->firmas()->count());
    }

    /** @test */
    public function sincronizar_deniega_sin_permiso(): void
    {
        $soloVer = User::factory()->create();
        $soloVer->givePermissionTo('aca_docPlantillas');

        $this->actingAs($soloVer)
            ->putJson(route('documentacion.plantillas.firmas.sync', $this->plantilla()), ['firmas' => []])
            ->assertForbidden();
    }

    /** @test */
    public function lista_los_espacios_y_los_trae_con_la_plantilla(): void
    {
        $plantilla = $this->plantilla();
        $representante = DocFirmante::factory()->aprobado()->create();
        $this->sincronizar($plantilla, $this->espacios($representante))->assertOk();

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.plantillas.firmas', $plantilla))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.plantillas.show', $plantilla))
            ->assertOk()
            ->assertJsonCount(2, 'data.firmas')
            ->assertJsonPath('data.firmas.1.firmante_id', $representante->id);
    }

    /** @test */
    public function clonar_copia_los_espacios_de_firma(): void
    {
        $plantilla = $this->plantilla();
        $representante = DocFirmante::factory()->aprobado()->create();
        $this->sincronizar($plantilla, $this->espacios($representante))->assertOk();

        $respuesta = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.clonar', $plantilla), ['nombre' => 'Versión 2'])
            ->assertCreated()
            ->assertJsonCount(2, 'data.firmas');

        $nueva = DocPlantilla::find($respuesta->json('data.id'));
        $this->assertSame(['firma_1', 'firma_2'], $nueva->firmas->pluck('clave')->all());
        $this->assertSame($representante->id, $nueva->firmas->last()->firmante_id);
    }

    /** @test */
    public function el_cambio_de_representante_legal_se_hace_clonando_y_eligiendo_al_nuevo(): void
    {
        $actual = DocFirmante::factory()->aprobado()->create(['nombre' => 'Laura Actual']);
        $plantilla = $this->plantilla(['contenido_html' => '<p>ok</p>']);
        $this->sincronizar($plantilla, $this->espacios($actual))->assertOk();

        // Se reemplaza al representante: el anterior queda inactivo.
        $nuevo = DocFirmante::factory()->aprobado()->create(['nombre' => 'Pedro Nuevo']);
        $actual->update(['status' => DocFirmante::STATUS_INACTIVO]);

        $clon = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.clonar', $plantilla), ['nombre' => 'Versión 2'])
            ->assertCreated();
        $clonId = $clon->json('data.id');

        // La versión nueva todavía apunta al representante anterior: no se puede aprobar así.
        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.aprobar', $clonId))
            ->assertUnprocessable()
            ->assertJsonPath('firmas.0', 'Representante legal');

        $this->actingAs($this->usuario)
            ->putJson(route('documentacion.plantillas.firmas.sync', $clonId), ['firmas' => $this->espacios($nuevo)])
            ->assertOk();

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.aprobar', $clonId))
            ->assertOk();

        // La versión original sigue mostrando al representante de su época.
        $this->assertSame($actual->id, $plantilla->firmas()->where('clave', 'firma_2')->value('firmante_id'));
    }
}
