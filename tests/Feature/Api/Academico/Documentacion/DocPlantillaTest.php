<?php

namespace Tests\Feature\Api\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocPlantilla;
use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Pruebas del CRUD y del flujo de estados de las versiones de plantilla.
 */
class DocPlantillaTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    private DocTipoDocumento $tipo;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permisos = [
            'aca_docPlantillas' => 'ver plantillas',
            'aca_docPlantillaCrear' => 'crear plantillas',
            'aca_docPlantillaEditar' => 'editar plantillas',
            'aca_docPlantillaAprobar' => 'aprobar y activar plantillas',
            'aca_docPlantillaClonar' => 'clonar plantillas',
            'aca_docPlantillaInactivar' => 'inactivar plantillas',
        ];

        foreach ($permisos as $nombre => $descripcion) {
            Permission::create(['name' => $nombre, 'descripcion' => $descripcion]);
        }

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo(array_keys($permisos));

        $this->tipo = DocTipoDocumento::factory()->conformaMatricula()->create();
        $this->tipo->variables()->create(['variable_key' => 'estudiante.name']);
        $this->tipo->variables()->create(['variable_key' => 'monto_letras']);
    }

    /** @test */
    public function crea_una_version_en_proceso_con_consecutivo_automatico(): void
    {
        DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id, 'version' => 4]);

        $response = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.store'), [
                'tipo_documento_id' => $this->tipo->id,
                'nombre' => 'Contrato 2026',
                'contenido_html' => '<p>Yo, {{ estudiante.name }}, me obligo a pagar {{ monto_letras }}.</p>',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.version', 5)
            ->assertJsonPath('data.status', DocPlantilla::STATUS_EN_PROCESO)
            ->assertJsonPath('data.status_text', 'En Proceso');

        $this->assertDatabaseHas('doc_plantillas', [
            'tipo_documento_id' => $this->tipo->id,
            'version' => 5,
            'creado_por' => $this->usuario->id,
        ]);
    }

    /** @test */
    public function rechaza_contenido_con_variables_no_habilitadas(): void
    {
        $response = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.store'), [
                'tipo_documento_id' => $this->tipo->id,
                'nombre' => 'Contrato inválido',
                'contenido_html' => '<p>{{ estudiante.name }} — {{ curso.nombre }}</p>',
            ]);

        $response->assertJsonValidationErrors(['contenido_html']);
    }

    /** @test */
    public function solo_permite_editar_versiones_en_proceso(): void
    {
        $plantilla = DocPlantilla::factory()->aprobada()->create(['tipo_documento_id' => $this->tipo->id]);

        $response = $this->actingAs($this->usuario)
            ->putJson(route('documentacion.plantillas.update', $plantilla), [
                'nombre' => 'Otro nombre',
            ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function aprueba_una_version_en_proceso(): void
    {
        $plantilla = DocPlantilla::factory()->create([
            'tipo_documento_id' => $this->tipo->id,
            'contenido_html' => '<p>{{ estudiante.name }}</p>',
        ]);

        $response = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.aprobar', $plantilla));

        $response->assertOk()
            ->assertJsonPath('data.status', DocPlantilla::STATUS_APROBADA);
    }

    /** @test */
    public function rechaza_aprobar_si_una_variable_dejo_de_estar_habilitada(): void
    {
        $plantilla = DocPlantilla::factory()->create([
            'tipo_documento_id' => $this->tipo->id,
            'contenido_html' => '<p>{{ estudiante.name }} {{ monto_letras }}</p>',
        ]);

        $this->tipo->variables()->where('variable_key', 'monto_letras')->delete();

        $response = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.aprobar', $plantilla));

        $response->assertStatus(422)
            ->assertJsonPath('variables.0', 'monto_letras');
    }

    /** @test */
    public function acepta_condicionales_con_variables_habilitadas(): void
    {
        $this->tipo->variables()->create(['variable_key' => 'es_menor']);

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.store'), [
                'tipo_documento_id' => $this->tipo->id,
                'nombre' => 'Contrato con condicional',
                'contenido_html' => '<p>{{ si es_menor }}Firma el acudiente.{{ /si }}{{ si no es_menor }}Firma {{ estudiante.name }}.{{ /si }}</p>',
            ])
            ->assertCreated();
    }

    /** @test */
    public function rechaza_condicionales_con_variables_no_habilitadas(): void
    {
        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.store'), [
                'tipo_documento_id' => $this->tipo->id,
                'nombre' => 'Contrato con condicional',
                'contenido_html' => '<p>{{ si es_menor }}Firma el acudiente.{{ /si }}</p>',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contenido_html']);
    }

    /** @test */
    public function rechaza_condicionales_sin_cerrar_al_crear_y_al_editar(): void
    {
        $this->tipo->variables()->create(['variable_key' => 'es_menor']);

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.store'), [
                'tipo_documento_id' => $this->tipo->id,
                'nombre' => 'Sin cerrar',
                'contenido_html' => '<p>{{ si es_menor }}Firma el acudiente.</p>',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contenido_html']);

        $plantilla = DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id, 'contenido_html' => '<p>ok</p>']);

        $this->actingAs($this->usuario)
            ->putJson(route('documentacion.plantillas.update', $plantilla), ['contenido_html' => '<p>{{ /si }}</p>'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contenido_html']);

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.clonar', $plantilla), ['contenido_html' => '<p>{{ si es_menor }}x</p>'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contenido_html']);
    }

    /** @test */
    public function rechaza_aprobar_con_condicionales_mal_escritos(): void
    {
        $this->tipo->variables()->create(['variable_key' => 'es_menor']);
        $plantilla = DocPlantilla::factory()->create([
            'tipo_documento_id' => $this->tipo->id,
            'contenido_html' => '<p>{{ si es_menor }}sin cierre</p>',
        ]);

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.aprobar', $plantilla))
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errores']);

        $this->assertSame(DocPlantilla::STATUS_EN_PROCESO, $plantilla->fresh()->status);
    }

    /** @test */
    public function activar_una_version_cierra_la_vigencia_de_la_anterior(): void
    {
        $anterior = DocPlantilla::factory()->activa('2024-01-01')->create([
            'tipo_documento_id' => $this->tipo->id,
        ]);
        $nueva = DocPlantilla::factory()->aprobada()->create(['tipo_documento_id' => $this->tipo->id]);

        $response = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.activar', $nueva), [
                'fecha_inicio' => '2026-01-01',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.status', DocPlantilla::STATUS_ACTIVA)
            ->assertJsonPath('data.fecha_inicio', '2026-01-01')
            ->assertJsonPath('data.fecha_fin', null);

        $this->assertDatabaseHas('doc_plantillas', [
            'id' => $anterior->id,
            'status' => DocPlantilla::STATUS_INACTIVA,
            'fecha_fin' => '2025-12-31',
        ]);
    }

    /** @test */
    public function rechaza_activar_con_fecha_anterior_a_la_version_vigente(): void
    {
        DocPlantilla::factory()->activa('2026-01-01')->create(['tipo_documento_id' => $this->tipo->id]);
        $nueva = DocPlantilla::factory()->aprobada()->create(['tipo_documento_id' => $this->tipo->id]);

        $response = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.activar', $nueva), [
                'fecha_inicio' => '2025-06-01',
            ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function rechaza_activar_una_version_no_aprobada(): void
    {
        $plantilla = DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id]);

        $response = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.activar', $plantilla));

        $response->assertStatus(422);
    }

    /** @test */
    public function inactivar_cierra_la_vigencia_de_la_version_activa(): void
    {
        $plantilla = DocPlantilla::factory()->activa('2024-01-01')->create([
            'tipo_documento_id' => $this->tipo->id,
        ]);

        $response = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.inactivar', $plantilla));

        $response->assertOk()
            ->assertJsonPath('data.status', DocPlantilla::STATUS_INACTIVA)
            ->assertJsonPath('data.fecha_fin', now()->toDateString());
    }

    /** @test */
    public function clona_una_version_en_un_borrador_nuevo(): void
    {
        $plantilla = DocPlantilla::factory()->activa('2024-01-01')->create([
            'tipo_documento_id' => $this->tipo->id,
            'contenido_html' => '<p>{{ estudiante.name }}</p>',
            'version' => 1,
        ]);

        $response = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.clonar', $plantilla), [
                'nombre' => 'Contrato 2027',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.status', DocPlantilla::STATUS_EN_PROCESO)
            ->assertJsonPath('data.version_anterior_id', $plantilla->id)
            ->assertJsonPath('data.contenido_html', '<p>{{ estudiante.name }}</p>');

        $this->assertDatabaseHas('doc_plantillas', [
            'id' => $plantilla->id,
            'status' => DocPlantilla::STATUS_ACTIVA,
        ]);
    }

    /** @test */
    public function crea_y_actualiza_el_titulo_de_la_plantilla(): void
    {
        $response = $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.store'), [
                'tipo_documento_id' => $this->tipo->id,
                'nombre' => 'Hoja versión 3',
                'titulo' => 'Hoja de matrícula',
                'contenido_html' => '<p>{{ estudiante.name }}</p>',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.titulo', 'Hoja de matrícula')
            ->assertJsonPath('data.titulo_impreso', 'Hoja de matrícula');

        $id = $response->json('data.id');

        $this->actingAs($this->usuario)
            ->putJson(route('documentacion.plantillas.update', $id), ['titulo' => 'Hoja de matrícula del estudiante'])
            ->assertOk()
            ->assertJsonPath('data.titulo', 'Hoja de matrícula del estudiante')
            ->assertJsonPath('data.nombre', 'Hoja versión 3');
    }

    /** @test */
    public function sin_titulo_el_titulo_impreso_es_el_nombre_del_tipo(): void
    {
        $plantilla = DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id]);

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.plantillas.show', $plantilla))
            ->assertOk()
            ->assertJsonPath('data.titulo', null)
            ->assertJsonPath('data.titulo_impreso', $this->tipo->nombre);
    }

    /** @test */
    public function rechaza_un_titulo_demasiado_largo(): void
    {
        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.store'), [
                'tipo_documento_id' => $this->tipo->id,
                'nombre' => 'Contrato',
                'titulo' => str_repeat('a', 256),
                'contenido_html' => '<p>x</p>',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('titulo');
    }

    /** @test */
    public function al_clonar_hereda_el_titulo_salvo_que_se_indique_otro(): void
    {
        $plantilla = DocPlantilla::factory()->activa('2024-01-01')->create([
            'tipo_documento_id' => $this->tipo->id,
            'titulo' => 'Contrato de matrícula',
            'version' => 1,
        ]);

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.clonar', $plantilla), ['nombre' => 'Contrato 2027'])
            ->assertCreated()
            ->assertJsonPath('data.titulo', 'Contrato de matrícula');

        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.clonar', $plantilla), [
                'nombre' => 'Contrato 2028',
                'titulo' => 'Contrato de estudios',
            ])
            ->assertCreated()
            ->assertJsonPath('data.titulo', 'Contrato de estudios');
    }

    /** @test */
    public function el_listado_incluye_el_titulo(): void
    {
        DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id, 'titulo' => 'Pagaré']);

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.plantillas.index'))
            ->assertOk()
            ->assertJsonPath('data.0.titulo', 'Pagaré');
    }

    /** @test */
    public function rechaza_crear_el_titulo_sin_permiso(): void
    {
        $sinPermiso = User::factory()->create();

        $this->actingAs($sinPermiso)
            ->putJson(route('documentacion.plantillas.update', DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id])), ['titulo' => 'X'])
            ->assertForbidden();
    }

    /** @test */
    public function no_permite_eliminar_la_version_activa(): void
    {
        $plantilla = DocPlantilla::factory()->activa('2024-01-01')->create([
            'tipo_documento_id' => $this->tipo->id,
        ]);

        $response = $this->actingAs($this->usuario)
            ->deleteJson(route('documentacion.plantillas.destroy', $plantilla));

        $response->assertStatus(422);
        $this->assertDatabaseHas('doc_plantillas', ['id' => $plantilla->id, 'deleted_at' => null]);
    }

    /** @test */
    public function el_listado_omite_el_contenido_y_el_detalle_lo_incluye(): void
    {
        $plantilla = DocPlantilla::factory()->create([
            'tipo_documento_id' => $this->tipo->id,
            'contenido_html' => '<p>Contenido largo</p>',
        ]);

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.plantillas.index'))
            ->assertOk()
            ->assertJsonMissingPath('data.0.contenido_html');

        $this->actingAs($this->usuario)
            ->getJson(route('documentacion.plantillas.show', $plantilla))
            ->assertOk()
            ->assertJsonPath('data.contenido_html', '<p>Contenido largo</p>');
    }

    /** @test */
    public function deniega_la_aprobacion_sin_permiso(): void
    {
        $plantilla = DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id]);
        $sinPermiso = User::factory()->create();

        $this->actingAs($sinPermiso)
            ->postJson(route('documentacion.plantillas.aprobar', $plantilla))
            ->assertForbidden();
    }

    /** @test */
    public function no_permite_eliminar_un_tipo_con_plantillas(): void
    {
        Permission::create(['name' => 'aca_docTipoInactivar', 'descripcion' => 'inactivar tipos']);
        $this->usuario->givePermissionTo('aca_docTipoInactivar');

        DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id]);

        $this->actingAs($this->usuario)
            ->deleteJson(route('documentacion.tipos-documento.destroy', $this->tipo))
            ->assertStatus(422);
    }

    /**
     * @return array<int, string> Nombres de las versiones que devuelve el listado con esos filtros.
     */
    private function buscarVersiones(array $filtros): array
    {
        $respuesta = $this->actingAs($this->usuario)
            ->getJson(route('documentacion.plantillas.index', $filtros))
            ->assertOk();

        return collect($respuesta->json('data'))->pluck('nombre')->sort()->values()->all();
    }

    /** @test */
    public function la_busqueda_encuentra_la_version_por_su_nombre(): void
    {
        DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id, 'nombre' => 'Contrato 2026', 'version' => 1]);
        DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id, 'nombre' => 'Pagaré 2026', 'version' => 2]);

        $this->assertSame(['Contrato 2026'], $this->buscarVersiones(['search' => 'contrato']));
    }

    /** @test */
    public function la_busqueda_encuentra_la_version_por_el_nombre_o_el_codigo_de_su_tipo_de_documento(): void
    {
        $autorizacion = DocTipoDocumento::factory()->create([
            'codigo' => 'AUTORIZACION_TRATAMIENTO_DATOS',
            'nombre' => 'Autorización de tratamiento de datos personales y biométricos',
        ]);
        DocPlantilla::factory()->create(['tipo_documento_id' => $autorizacion->id, 'nombre' => 'Versión inicial', 'version' => 1]);
        DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id, 'nombre' => 'Versión inicial', 'version' => 1]);

        $porNombreDelTipo = $this->actingAs($this->usuario)
            ->getJson(route('documentacion.plantillas.index', ['search' => 'trata']))
            ->assertOk();
        $this->assertCount(1, $porNombreDelTipo->json('data'));
        $this->assertSame($autorizacion->id, $porNombreDelTipo->json('data.0.tipo_documento.id'));

        $porCodigo = $this->actingAs($this->usuario)
            ->getJson(route('documentacion.plantillas.index', ['search' => 'AUTORIZACION_TRATA']))
            ->assertOk();
        $this->assertCount(1, $porCodigo->json('data'));
    }

    /** @test */
    public function la_busqueda_por_numero_de_version_acepta_el_prefijo_v(): void
    {
        // El código del tipo de la prueba es aleatorio y podría contener el dígito buscado
        $tipo = DocTipoDocumento::factory()->create(['codigo' => 'SIN_NUMEROS', 'nombre' => 'Documento sin numeros']);
        DocPlantilla::factory()->create(['tipo_documento_id' => $tipo->id, 'nombre' => 'Uno', 'version' => 1]);
        DocPlantilla::factory()->create(['tipo_documento_id' => $tipo->id, 'nombre' => 'Dos', 'version' => 2]);

        $this->assertSame(['Dos'], $this->buscarVersiones(['search' => 'v2']));
        $this->assertSame(['Dos'], $this->buscarVersiones(['search' => '2']));
    }

    /** @test */
    public function la_busqueda_sin_coincidencias_devuelve_vacio(): void
    {
        DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id, 'nombre' => 'Contrato 2026']);

        $this->assertSame([], $this->buscarVersiones(['search' => 'zzzz']));
    }

    /** @test */
    public function la_busqueda_se_combina_con_los_filtros_de_tipo_y_estado_sin_mezclar_resultados(): void
    {
        $otroTipo = DocTipoDocumento::factory()->create(['nombre' => 'Contrato especial', 'codigo' => 'CONTRATO_ESPECIAL']);
        DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id, 'nombre' => 'Contrato A', 'version' => 1, 'status' => DocPlantilla::STATUS_EN_PROCESO]);
        DocPlantilla::factory()->create(['tipo_documento_id' => $otroTipo->id, 'nombre' => 'Contrato B', 'version' => 1, 'status' => DocPlantilla::STATUS_EN_PROCESO]);
        DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id, 'nombre' => 'Contrato C', 'version' => 2, 'status' => DocPlantilla::STATUS_INACTIVA]);

        $this->assertSame(['Contrato A'], $this->buscarVersiones([
            'search' => 'contrato',
            'tipo_documento_id' => $this->tipo->id,
            'status' => DocPlantilla::STATUS_EN_PROCESO,
        ]));
        $this->assertSame(['Contrato C'], $this->buscarVersiones([
            'search' => 'contrato',
            'tipo_documento_id' => $this->tipo->id,
            'status' => DocPlantilla::STATUS_INACTIVA,
        ]));
    }

    /** @test */
    public function la_papelera_usa_la_misma_busqueda(): void
    {
        $autorizacion = DocTipoDocumento::factory()->create(['nombre' => 'Autorización de tratamiento de datos', 'codigo' => 'AUTORIZACION']);
        $eliminada = DocPlantilla::factory()->create(['tipo_documento_id' => $autorizacion->id, 'nombre' => 'Versión inicial', 'version' => 1]);
        $eliminada->delete();
        DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id, 'nombre' => 'Versión inicial', 'version' => 1])->delete();

        $respuesta = $this->actingAs($this->usuario)
            ->getJson(route('documentacion.plantillas.trashed', ['search' => 'trata']))
            ->assertOk();

        $this->assertSame([$eliminada->id], collect($respuesta->json('data'))->pluck('id')->all());
    }
}
