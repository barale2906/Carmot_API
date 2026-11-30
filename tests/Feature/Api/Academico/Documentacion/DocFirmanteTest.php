<?php

namespace Tests\Feature\Api\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocFirmante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Pruebas del listado de firmantes aprobados del instituto y de su firma y huella cifradas.
 */
class DocFirmanteTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permisos = ['aca_docFirmantes', 'aca_docFirmanteCrear', 'aca_docFirmanteEditar', 'aca_docFirmanteAprobar', 'aca_docFirmanteInactivar'];

        foreach ($permisos as $permiso) {
            Permission::create(['name' => $permiso, 'descripcion' => $permiso]);
        }

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo($permisos);
    }

    /** @return array<string, mixed> */
    private function payload(array $extra = []): array
    {
        return array_merge([
            'nombre' => 'Laura Mendoza Ruiz',
            'tipo_identificacion' => 'CC',
            'documento' => '52998877',
            'cargo' => 'Representante legal',
        ], $extra);
    }

    /** @return array<string, mixed> */
    private function firma(): array
    {
        return ['ancho' => 600, 'alto' => 200, 'trazos' => [[['x' => 10, 'y' => 20, 'p' => 0.5], ['x' => 90, 'y' => 60, 'p' => 0.8]]]];
    }

    /** @return array<string, string> */
    private function huella(): array
    {
        return ['codigo' => base64_encode('MINUCIAS-SECRETAS-ISO-19794-2'), 'formato' => 'ISO_19794_2', 'dedo' => 'indice_derecho'];
    }

    // ─── Registro ─────────────────────────────────────────────────────────────

    /** @test */
    public function registra_un_firmante_en_proceso_sin_firma_ni_huella(): void
    {
        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.store'), $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.nombre', 'Laura Mendoza Ruiz')
            ->assertJsonPath('data.status', DocFirmante::STATUS_EN_PROCESO)
            ->assertJsonPath('data.status_text', 'En Proceso')
            ->assertJsonPath('data.tipo_identificacion_texto', 'Cédula de Ciudadanía')
            ->assertJsonPath('data.tiene_firma', false)
            ->assertJsonPath('data.tiene_huella', false);
    }

    /** @test */
    public function guarda_la_firma_y_la_huella_cifradas_y_nunca_las_devuelve(): void
    {
        $respuesta = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.store'), $this->payload(['firma' => $this->firma(), 'huella' => $this->huella()]))
            ->assertCreated()
            ->assertJsonPath('data.tiene_firma', true)
            ->assertJsonPath('data.tiene_huella', true)
            ->assertJsonPath('data.huella_formato', 'ISO_19794_2')
            ->assertJsonPath('data.huella_dedo', 'indice_derecho');

        $json = $respuesta->getContent();
        $this->assertStringNotContainsString('firma_codigo', $json);
        $this->assertStringNotContainsString('huella_codigo"', $json);
        $this->assertStringNotContainsString('MINUCIAS', $json);
        $this->assertStringNotContainsString(base64_encode('MINUCIAS-SECRETAS-ISO-19794-2'), $json);

        $fila = DB::table('doc_firmantes')->first();

        foreach (['firma_codigo', 'huella_codigo'] as $columna) {
            $this->assertNotEmpty($fila->{$columna});
            $this->assertStringStartsWith('1:', $fila->{$columna}, 'Cifrado con la llave 1.');
        }

        $this->assertStringNotContainsString('MINUCIAS', $fila->huella_codigo);
        $this->assertStringNotContainsString(base64_encode('MINUCIAS-SECRETAS-ISO-19794-2'), $fila->huella_codigo);
        $this->assertStringNotContainsString('trazos', $fila->firma_codigo);
        $this->assertStringNotContainsString('"x":10', $fila->firma_codigo);
        $this->assertSame(hash('sha256', $this->huella()['codigo']), $fila->huella_hash);
        $this->assertSame(strtoupper(substr($fila->huella_hash, 0, 10)), $respuesta->json('data.huella_codigo_corto'));
    }

    /** @test */
    public function valida_los_datos_del_firmante(): void
    {
        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.store'), ['tipo_identificacion' => 'XX', 'user_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre', 'tipo_identificacion', 'documento', 'cargo', 'user_id']);
    }

    /** @test */
    public function rechaza_una_firma_que_no_son_trazos_y_una_huella_mal_formada(): void
    {
        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.store'), $this->payload([
                'firma' => 'data:image/png;base64,AAAA',
                'huella' => ['codigo' => '%%%no-base64%%%', 'formato' => 'PROPIETARIO', 'dedo' => 'rodilla'],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['firma', 'huella.codigo', 'huella.formato', 'huella.dedo']);
    }

    /** @test */
    public function la_huella_exige_todos_sus_datos(): void
    {
        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.store'), $this->payload(['huella' => ['codigo' => base64_encode('x')]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['huella.formato', 'huella.dedo']);
    }

    /** @test */
    public function rechaza_una_huella_demasiado_grande(): void
    {
        config(['firmas.maximo_bytes_huella' => 10]);

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.store'), $this->payload(['huella' => ['codigo' => base64_encode(str_repeat('a', 50))] + $this->huella()]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['huella.codigo']);
    }

    /** @test */
    public function el_registro_deniega_sin_permiso(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('documentacion.firmantes.store'), $this->payload())
            ->assertForbidden();
    }

    // ─── Consulta ─────────────────────────────────────────────────────────────

    /** @test */
    public function lista_con_filtros_de_busqueda_y_estado(): void
    {
        DocFirmante::factory()->aprobado()->create(['nombre' => 'Ana Torres', 'cargo' => 'Docente']);
        DocFirmante::factory()->create(['nombre' => 'Luis Páez', 'cargo' => 'Representante legal']);

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.firmantes.index', ['search' => 'docente']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Ana Torres')
            ->assertJsonStructure(['meta' => ['current_page', 'last_page', 'per_page', 'total']]);

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.firmantes.index', ['status' => DocFirmante::STATUS_APROBADO]))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    /** @test */
    public function muestra_un_firmante_y_las_opciones_de_filtros(): void
    {
        $firmante = DocFirmante::factory()->create();

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.firmantes.show', $firmante))
            ->assertOk()
            ->assertJsonPath('data.id', $firmante->id);

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.firmantes.filters'))
            ->assertOk()
            ->assertJsonStructure(['data' => ['status', 'roles', 'formatos_huella', 'dedos']]);
    }

    /** @test */
    public function la_consulta_deniega_sin_permiso(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route('documentacion.firmantes.index'))
            ->assertForbidden();
    }

    // ─── Edición ──────────────────────────────────────────────────────────────

    /** @test */
    public function modifica_un_firmante_en_proceso_conservando_lo_que_no_se_envia(): void
    {
        $firmante = new DocFirmante($this->payload());
        $firmante->fijarFirma($this->firma());
        $firmante->save();
        $firmaAntes = DB::table('doc_firmantes')->value('firma_codigo');

        $this->actingAs($this->usuario)
            ->putJson(route('documentacion.firmantes.update', $firmante), ['cargo' => 'Directora', 'huella' => $this->huella()])
            ->assertOk()
            ->assertJsonPath('data.cargo', 'Directora')
            ->assertJsonPath('data.tiene_firma', true)
            ->assertJsonPath('data.tiene_huella', true);

        $this->assertSame($firmaAntes, DB::table('doc_firmantes')->value('firma_codigo'), 'La firma no se tocó.');
    }

    /** @test */
    public function enviar_la_firma_o_la_huella_en_nulo_las_quita(): void
    {
        $firmante = new DocFirmante($this->payload());
        $firmante->fijarFirma($this->firma());
        $firmante->fijarHuella($this->huella());
        $firmante->save();

        $this->actingAs($this->usuario)
            ->putJson(route('documentacion.firmantes.update', $firmante), ['firma' => null, 'huella' => null])
            ->assertOk()
            ->assertJsonPath('data.tiene_firma', false)
            ->assertJsonPath('data.tiene_huella', false);

        $this->assertDatabaseHas('doc_firmantes', ['id' => $firmante->id, 'firma_codigo' => null, 'huella_codigo' => null, 'huella_hash' => null]);
    }

    /** @test */
    public function un_firmante_aprobado_no_se_modifica(): void
    {
        $firmante = DocFirmante::factory()->aprobado()->create();

        $this->actingAs($this->usuario)
            ->putJson(route('documentacion.firmantes.update', $firmante), ['cargo' => 'Otro cargo'])
            ->assertUnprocessable();

        $this->assertNotSame('Otro cargo', $firmante->fresh()->cargo);
    }

    /** @test */
    public function el_modelo_impide_modificar_un_firmante_aprobado_aunque_no_pase_por_la_api(): void
    {
        $firmante = DocFirmante::factory()->aprobado()->create(['cargo' => 'Representante legal']);

        $this->expectException(LogicException::class);
        $firmante->update(['cargo' => 'Otro cargo']);
    }

    /** @test */
    public function la_edicion_deniega_sin_permiso(): void
    {
        $firmante = DocFirmante::factory()->create();
        $soloVer = User::factory()->create();
        $soloVer->givePermissionTo('aca_docFirmantes');

        $this->actingAs($soloVer)
            ->putJson(route('documentacion.firmantes.update', $firmante), ['cargo' => 'X'])
            ->assertForbidden();
    }

    // ─── Aprobación y reemplazo ───────────────────────────────────────────────

    /** @test */
    public function aprueba_un_firmante_en_proceso(): void
    {
        $firmante = DocFirmante::factory()->create();

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.aprobar', $firmante))
            ->assertOk()
            ->assertJsonPath('data.status', DocFirmante::STATUS_APROBADO)
            ->assertJsonPath('data.aprobado_por', $this->usuario->id);

        $this->assertNotNull($firmante->fresh()->aprobado_at);
    }

    /** @test */
    public function no_aprueba_dos_veces_ni_sin_permiso(): void
    {
        $aprobado = DocFirmante::factory()->aprobado()->create();
        $enProceso = DocFirmante::factory()->create();
        $sinPermiso = User::factory()->create();
        $sinPermiso->givePermissionTo('aca_docFirmantes');

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.aprobar', $aprobado))
            ->assertUnprocessable();

        $this->actingAs($sinPermiso)
            ->postJson(route('documentacion.firmantes.aprobar', $enProceso))
            ->assertForbidden();
    }

    /** @test */
    public function el_reemplazo_copia_los_datos_y_al_aprobarlo_inactiva_al_anterior(): void
    {
        $original = new DocFirmante($this->payload() + ['status' => DocFirmante::STATUS_APROBADO]);
        $original->fijarFirma($this->firma());
        $original->save();

        $respuesta = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.reemplazar', $original))
            ->assertCreated()
            ->assertJsonPath('data.status', DocFirmante::STATUS_EN_PROCESO)
            ->assertJsonPath('data.reemplaza_id', $original->id)
            ->assertJsonPath('data.cargo', 'Representante legal')
            ->assertJsonPath('data.tiene_firma', true);

        $nuevoId = $respuesta->json('data.id');
        $this->assertNotSame($original->id, $nuevoId);
        $this->assertSame($original->firma_codigo, DocFirmante::find($nuevoId)->firma_codigo, 'Conserva la firma cifrada.');

        $this->actingAs($this->usuario)
            ->putJson(route('documentacion.firmantes.update', $nuevoId), ['cargo' => 'Directora general'])
            ->assertOk();
        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.aprobar', $nuevoId))
            ->assertOk();

        $this->assertSame(DocFirmante::STATUS_INACTIVO, $original->fresh()->status);
        $this->assertSame('Representante legal', $original->fresh()->cargo, 'El anterior conserva su cargo de entonces.');
        $this->assertSame(DocFirmante::STATUS_APROBADO, DocFirmante::find($nuevoId)->status);
    }

    /** @test */
    public function solo_se_reemplaza_un_firmante_aprobado(): void
    {
        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.reemplazar', DocFirmante::factory()->create()))
            ->assertUnprocessable();
    }

    // ─── Inactivar y eliminar ─────────────────────────────────────────────────

    /** @test */
    public function inactiva_un_firmante_aprobado(): void
    {
        $firmante = DocFirmante::factory()->aprobado()->create();

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.inactivar', $firmante))
            ->assertOk()
            ->assertJsonPath('data.status', DocFirmante::STATUS_INACTIVO);

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.inactivar', $firmante))
            ->assertUnprocessable();
    }

    /** @test */
    public function solo_se_elimina_un_firmante_en_proceso_y_se_puede_restaurar(): void
    {
        $enProceso = DocFirmante::factory()->create();
        $aprobado = DocFirmante::factory()->aprobado()->create();

        $this->actingAs($this->usuario)
            ->deleteJson(route('documentacion.firmantes.destroy', $aprobado))
            ->assertUnprocessable();
        $this->assertNotSoftDeleted('doc_firmantes', ['id' => $aprobado->id]);

        $this->actingAs($this->usuario)
            ->deleteJson(route('documentacion.firmantes.destroy', $enProceso))
            ->assertOk();
        $this->assertSoftDeleted('doc_firmantes', ['id' => $enProceso->id]);

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.firmantes.trashed'))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.firmantes.restore', $enProceso->id))
            ->assertOk();
        $this->assertNotSoftDeleted('doc_firmantes', ['id' => $enProceso->id]);
    }

    /** @test */
    public function inactivar_y_eliminar_deniegan_sin_permiso(): void
    {
        $firmante = DocFirmante::factory()->aprobado()->create();
        $sinPermiso = User::factory()->create();
        $sinPermiso->givePermissionTo('aca_docFirmantes');

        $this->actingAs($sinPermiso)->postJson(route('documentacion.firmantes.inactivar', $firmante))->assertForbidden();
        $this->actingAs($sinPermiso)->deleteJson(route('documentacion.firmantes.destroy', $firmante))->assertForbidden();
    }
}
