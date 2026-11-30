<?php

namespace Tests\Feature\Api\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocPlantilla;
use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Los marcadores de firma, huella y foto de una plantilla se validan contra sus espacios de firma.
 */
class DocPlantillaMarcadoresTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    private DocTipoDocumento $tipo;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permisos = ['aca_docPlantillas', 'aca_docPlantillaCrear', 'aca_docPlantillaEditar', 'aca_docPlantillaAprobar'];

        foreach ($permisos as $permiso) {
            Permission::create(['name' => $permiso, 'descripcion' => $permiso]);
        }

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo($permisos);

        $this->tipo = DocTipoDocumento::factory()->conformaMatricula()->create();
        $this->tipo->variables()->create(['variable_key' => 'estudiante.name']);
    }

    private function plantilla(string $contenido, array $espacios = [['clave' => 'firma_1', 'etiqueta' => 'Estudiante', 'rol' => 'estudiante']]): DocPlantilla
    {
        $plantilla = DocPlantilla::factory()->create(['tipo_documento_id' => $this->tipo->id, 'contenido_html' => $contenido]);

        foreach ($espacios as $espacio) {
            $plantilla->firmas()->create($espacio);
        }

        return $plantilla;
    }

    private function aprobar(DocPlantilla $plantilla)
    {
        return $this->actingAs($this->usuario)->postJson(route('documentacion.plantillas.aprobar', $plantilla));
    }

    /** @test */
    public function los_marcadores_de_firma_no_cuentan_como_variables_no_habilitadas(): void
    {
        $this->actingAs($this->usuario)
            ->postJson(route('documentacion.plantillas.store'), [
                'tipo_documento_id' => $this->tipo->id,
                'nombre' => 'Con firmas',
                'contenido_html' => '<p>{{ estudiante.name }} {{ firma.firma_1 }} {{ huella.firma_1 }} {{ firma.firma_1.nombre }} {{ foto.estudiante }}</p>',
            ])
            ->assertCreated();
    }

    /** @test */
    public function aprueba_una_plantilla_con_marcadores_validos(): void
    {
        $plantilla = $this->plantilla('<p>{{ firma.firma_1 }} {{ huella.firma_1 }} {{ firma.firma_1.nombre }} {{ firma.firma_1.documento }} {{ firma.firma_1.cargo }} {{ firma.firma_1.tipo_identificacion }} {{ foto.estudiante }}</p>');

        $this->aprobar($plantilla)->assertOk();
    }

    /** @test */
    public function rechaza_aprobar_con_un_espacio_de_firma_que_no_existe(): void
    {
        $plantilla = $this->plantilla('<p>{{ firma.firma_9 }}</p>');

        $this->aprobar($plantilla)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errores'])
            ->assertJsonPath('errores.0', fn ($error) => str_contains($error, 'firma_9'));

        $this->assertSame(DocPlantilla::STATUS_EN_PROCESO, $plantilla->fresh()->status);
    }

    /** @test */
    public function rechaza_aprobar_con_datos_o_fotos_que_no_se_pueden_imprimir(): void
    {
        foreach (['{{ firma.firma_1.edad }}', '{{ huella.firma_1.nombre }}', '{{ foto.otra }}', '{{ foto.estudiante.nombre }}'] as $marcador) {
            $this->aprobar($this->plantilla("<p>{$marcador}</p>"))
                ->assertUnprocessable()
                ->assertJsonStructure(['errores']);
        }
    }

    /** @test */
    public function quitar_un_espacio_que_el_contenido_usa_impide_aprobar(): void
    {
        $plantilla = $this->plantilla('<p>{{ firma.firma_1 }}</p>');
        $this->tipo->variables()->count();

        $this->actingAs($this->usuario)
            ->putJson(route('documentacion.plantillas.firmas.sync', $plantilla), ['firmas' => []])
            ->assertOk();

        $this->aprobar($plantilla)->assertUnprocessable();
    }
}
