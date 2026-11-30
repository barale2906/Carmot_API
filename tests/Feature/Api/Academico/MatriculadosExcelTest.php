<?php

namespace Tests\Feature\Api\Academico;

use App\Models\Academico\Ciclo;
use App\Models\Academico\Matricula;
use App\Models\Academico\Programacion;
use App\Models\Configuracion\Eps;
use App\Models\Configuracion\Poblacion;
use App\Models\Configuracion\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Informe de matriculados para los entes de control: la plantilla oficial (.xls) llena con una fila
 * por matrícula, con los códigos de sus catálogos (jornada, sexo, municipio DANE, etc.).
 */
class MatriculadosExcelTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    /** @var array<int, Spreadsheet> Libros abiertos en la prueba; se liberan al terminar (cada plantilla pesa ~90 MB). */
    private array $libros = [];

    protected function tearDown(): void
    {
        foreach ($this->libros as $libro) {
            $libro->disconnectWorksheets();
        }
        $this->libros = [];
        gc_collect_cycles();

        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::create(['name' => 'aca_matriculas', 'descripcion' => 'ver matriculas']);

        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo('aca_matriculas');
    }

    /** Descarga el informe y lo abre como Excel. */
    private function descargar(array $filtros = []): Spreadsheet
    {
        $respuesta = $this->actingAs($this->usuario)
            ->get(route('matriculas.reporte-matriculados', $filtros));

        $respuesta->assertOk();
        $this->assertStringContainsString('matriculados-'.now()->format('Y-m-d').'.xls', $respuesta->headers->get('content-disposition'));

        $ruta = tempnam(sys_get_temp_dir(), 'matriculados').'.xls';
        file_put_contents($ruta, $respuesta->streamedContent());

        try {
            return $this->libros[] = IOFactory::load($ruta);
        } finally {
            unlink($ruta);
        }
    }

    private function hoja(Spreadsheet $libro): Worksheet
    {
        return $libro->getSheetByName('MATRICULADOS');
    }

    private function matricula(array $atributos = []): Matricula
    {
        return Matricula::factory()->create(array_merge([
            'status' => 1,
            'estudiante_id' => User::factory()->create()->id,
            'fecha_matricula' => '2026-03-10',
        ], $atributos));
    }

    /** @test */
    public function llena_la_plantilla_oficial_con_los_codigos_de_sus_catalogos(): void
    {
        $estudiante = User::factory()->create([
            'primer_nombre' => 'José',
            'segundo_nombre' => 'Ángel',
            'primer_apellido' => 'Muñoz',
            'segundo_apellido' => "O'Brien",
            'documento' => '0012345678',
        ]);
        $programacion = Programacion::factory()->create(['jornada' => 2]);
        $poblacion = Poblacion::factory()->create(['pais' => 'Colombia', 'provincia' => 'Antioquia', 'nombre' => 'Medellín']);
        $eps = Eps::factory()->create(['nombre' => 'EPS Sura']);

        $this->matricula([
            'estudiante_id' => $estudiante->id,
            'programacion_id' => $programacion->id,
            'fecha_matricula' => '2026-03-10',
            'tipo_identificacion' => 'CE',
            'genero' => 'F',
            'estado_civil' => 'UL',
            'fecha_nacimiento' => '1990-05-15',
            'lugar_origen_id' => $poblacion->id,
            'estrato' => 3,
            'eps_id' => $eps->id,
            'nivel_educacion' => 'TC',
            'ocupacion' => 'Técnico electricista',
            'situacion_ocupacional' => 'ES',
            'discapacidad' => true,
            'tipo_discapacidad' => 'ceguera',
            'multiculturalidad' => 'Indígena',
            'desplazado' => true,
            'cabeza_familia' => true,
        ]);

        $libro = $this->descargar();
        $hoja = $this->hoja($libro);

        $this->assertSame('CONSECUTIVO', $hoja->getCell('A2')->getValue());
        $this->assertSame(1, (int) $hoja->getCell('A3')->getValue());
        $this->assertSame('10/03/2026', $hoja->getCell('B3')->getFormattedValue());
        $this->assertSame('2) NOCTURNA', $hoja->getCell('C3')->getValue());
        $this->assertSame('4) CEDULA DE EXTRANJERÍA', $hoja->getCell('D3')->getValue());
        $this->assertSame('0012345678', $hoja->getCell('E3')->getValue());
        $this->assertSame('JOSE ANGEL', $hoja->getCell('F3')->getValue());
        $this->assertSame('MUÑOZ OBRIEN', $hoja->getCell('G3')->getValue());
        $this->assertSame('2) FEMENINO', $hoja->getCell('H3')->getValue());
        $this->assertSame('3) UNIÓN LIBRE', $hoja->getCell('I3')->getValue());
        $this->assertSame('15/05/1990', $hoja->getCell('J3')->getFormattedValue());
        $this->assertSame('05001) ANTIOQUIA - MEDELLIN', $hoja->getCell('K3')->getValue());
        $this->assertSame('3) 3', $hoja->getCell('L3')->getValue());
        $this->assertSame('21) EPS Sura', $hoja->getCell('M3')->getValue());
        $this->assertSame('8) TÉCNICO LABORAL', $hoja->getCell('N3')->getValue());
        $this->assertSame('3) ESTUDIANTE SUPERIOR', $hoja->getCell('O3')->getValue());
        $this->assertSame('4) CEGUERA', $hoja->getCell('P3')->getValue());
        $this->assertSame('X', $hoja->getCell('Q3')->getValue());
        $this->assertSame('X', $hoja->getCell('S3')->getValue());
        $this->assertSame('X', $hoja->getCell('U3')->getValue());
        foreach (['R', 'T', 'V', 'W'] as $columna) {
            $this->assertNull($hoja->getCell("{$columna}3")->getValue(), "La columna {$columna} debe quedar en blanco.");
        }
    }

    /** @test */
    public function conserva_las_hojas_de_catalogo_ocultas_y_las_listas_de_la_plantilla(): void
    {
        $this->matricula();

        $libro = $this->descargar();

        $this->assertCount(11, $libro->getAllSheets());
        foreach (['JORNADA', 'TIPOIDENTIFICACION', 'GENERO', 'ESTADO CIVIL', 'ESTRATO', 'SISBEN', 'NIVEL_DE_FORMACION', 'OCUPACION', 'DISCAPACIDAD', 'MUNICIPIOS'] as $catalogo) {
            $this->assertSame('hidden', $libro->getSheetByName($catalogo)->getSheetState(), "La hoja {$catalogo} debe seguir oculta.");
        }
        $this->assertGreaterThanOrEqual(15, count($this->hoja($libro)->getDataValidationCollection()));
    }

    /** @test */
    public function reporta_el_nivel_sisben_antes_que_la_eps(): void
    {
        $this->matricula([
            'nivel_sisben' => 2,
            'eps_id' => Eps::factory()->create(['nombre' => 'EPS Sura'])->id,
            'fecha_matricula' => '2026-03-01',
        ]);
        $this->matricula([
            'nivel_sisben' => 13,
            'eps_id' => null,
            'fecha_matricula' => '2026-03-02',
        ]);

        $hoja = $this->hoja($this->descargar());

        $this->assertSame('2) SISBEN V2 - Nivel 2', $hoja->getCell('M3')->getValue());
        $this->assertSame('13) SISBEN V3 - Rango de 90% a 100%', $hoja->getCell('M4')->getValue());
    }

    /** @test */
    public function reporta_los_valores_ampliados_de_los_catalogos(): void
    {
        $this->matricula([
            'tipo_identificacion' => 'PT',
            'genero' => 'N',
            'nivel_educacion' => 'PE',
            'discapacidad' => true,
            'tipo_discapacidad' => 'paralisis_cerebral',
            'situacion_ocupacional' => 'DE',
            'fecha_matricula' => '2026-03-01',
        ]);
        $this->matricula([
            'tipo_identificacion' => 'OT',
            'genero' => 'T',
            'nivel_educacion' => 'ME',
            'situacion_ocupacional' => 'EB',
            'fecha_matricula' => '2026-03-02',
        ]);
        $this->matricula(['genero' => 'O', 'nivel_educacion' => 'SN', 'situacion_ocupacional' => 'EM', 'fecha_matricula' => '2026-03-03']);

        $hoja = $this->hoja($this->descargar());

        $this->assertSame('7) PERMISO POR PROTECCION TEMPORAL', $hoja->getCell('D3')->getValue());
        $this->assertSame('3) NO BINARIO', $hoja->getCell('H3')->getValue());
        $this->assertSame('1) PREESCOLAR', $hoja->getCell('N3')->getValue());
        $this->assertSame('5) PARÁLISIS CEREBRAL', $hoja->getCell('P3')->getValue());
        $this->assertSame('4) DESEMPLEADO', $hoja->getCell('O3')->getValue());

        $this->assertNull($hoja->getCell('D4')->getValue(), 'Tipo "Otro" no existe en la plantilla.');
        $this->assertSame('4) TRANS', $hoja->getCell('H4')->getValue());
        $this->assertSame('4) MEDIA', $hoja->getCell('N4')->getValue());
        $this->assertSame('2) ESTUDIANTE. BÁSICA / MEDIA', $hoja->getCell('O4')->getValue());

        $this->assertNull($hoja->getCell('H5')->getValue(), 'Género "Otro" es ambiguo y no se reporta.');
        $this->assertSame('7) SIN ESTUDIOS', $hoja->getCell('N5')->getValue());
        $this->assertSame('1) EMPLEADO', $hoja->getCell('O5')->getValue());
    }

    /** @test */
    public function usa_sin_informacion_cuando_el_sistema_no_tiene_el_dato(): void
    {
        $this->matricula([
            'programacion_id' => null,
            'tipo_identificacion' => null,
            'genero' => null,
            'estado_civil' => null,
            'lugar_origen_id' => null,
            'estrato' => null,
            'eps_id' => null,
            'nivel_educacion' => null,
            'ocupacion' => 'Electricista',
            'discapacidad' => false,
            'multiculturalidad' => null,
        ]);

        $hoja = $this->hoja($this->descargar());

        $this->assertNull($hoja->getCell('C3')->getValue());
        $this->assertNull($hoja->getCell('D3')->getValue());
        $this->assertNull($hoja->getCell('H3')->getValue());
        $this->assertSame('7) SIN INFORMACIÓN', $hoja->getCell('I3')->getValue());
        $this->assertSame('00999) OTRO - SIN INFORMACIÓN', $hoja->getCell('K3')->getValue());
        $this->assertSame('99) SIN INFORMACIÓN', $hoja->getCell('L3')->getValue());
        $this->assertSame('99) SIN INFORMACION', $hoja->getCell('M3')->getValue());
        $this->assertSame('99) SIN INFORMACIÓN', $hoja->getCell('N3')->getValue());
        $this->assertNull($hoja->getCell('O3')->getValue(), 'Una ocupación que no es del catálogo no se inventa.');
        $this->assertSame('9) NO APLICA', $hoja->getCell('P3')->getValue());
    }

    /** @test */
    public function reporta_otra_poblacion_como_exterior_o_sin_informacion_segun_el_pais(): void
    {
        $exterior = Poblacion::factory()->create(['pais' => 'Venezuela', 'provincia' => 'Zulia', 'nombre' => 'Maracaibo']);
        $sinCodigo = Poblacion::factory()->create(['pais' => 'Colombia', 'provincia' => 'Antioquia', 'nombre' => 'Lugar Inventado']);

        $this->matricula(['lugar_origen_id' => $exterior->id, 'fecha_matricula' => '2026-03-01']);
        $this->matricula(['lugar_origen_id' => $sinCodigo->id, 'fecha_matricula' => '2026-03-02']);

        $hoja = $this->hoja($this->descargar());

        $this->assertSame('00000) OTRO - EXTERIOR', $hoja->getCell('K3')->getValue());
        $this->assertSame('00999) OTRO - SIN INFORMACIÓN', $hoja->getCell('K4')->getValue());
    }

    /** @test */
    public function agrupa_las_jornadas_de_la_programacion_en_las_tres_de_la_plantilla(): void
    {
        foreach ([0 => '1) DIURNA', 1 => '1) DIURNA', 2 => '2) NOCTURNA', 3 => '3) FIN DE SEMANA', 4 => '3) FIN DE SEMANA'] as $jornada => $esperada) {
            $this->matricula([
                'programacion_id' => Programacion::factory()->create(['jornada' => $jornada])->id,
                'fecha_matricula' => '2026-03-0'.($jornada + 1),
            ]);
        }

        $hoja = $this->hoja($this->descargar());

        foreach ([0 => '1) DIURNA', 1 => '1) DIURNA', 2 => '2) NOCTURNA', 3 => '3) FIN DE SEMANA', 4 => '3) FIN DE SEMANA'] as $indice => $esperada) {
            $this->assertSame($esperada, $hoja->getCell('C'.(3 + $indice))->getValue());
        }
    }

    /** @test */
    public function marca_con_x_la_multiculturalidad_que_corresponde(): void
    {
        $this->matricula(['multiculturalidad' => 'Afrodescendiente', 'fecha_matricula' => '2026-03-01']);
        $this->matricula(['multiculturalidad' => 'Raizal', 'fecha_matricula' => '2026-03-02']);
        $this->matricula(['multiculturalidad' => 'Rom', 'fecha_matricula' => '2026-03-03']);
        $this->matricula(['multiculturalidad' => 'Mestizo', 'fecha_matricula' => '2026-03-04']);

        $hoja = $this->hoja($this->descargar());

        $this->assertSame('X', $hoja->getCell('R3')->getValue());
        $this->assertSame('X', $hoja->getCell('R4')->getValue());
        $this->assertSame('X', $hoja->getCell('W5')->getValue());
        foreach (['Q', 'R', 'S', 'T', 'U', 'V', 'W'] as $columna) {
            $this->assertNull($hoja->getCell("{$columna}6")->getValue(), 'Mestizo no es una marca de la plantilla.');
        }
    }

    /** @test */
    public function numera_en_orden_de_matricula_y_no_incluye_las_anuladas(): void
    {
        $tarde = $this->matricula(['fecha_matricula' => '2026-05-20']);
        $this->matricula(['fecha_matricula' => '2026-01-05']);
        $this->matricula(['fecha_matricula' => '2026-02-01', 'status' => 2]);
        $this->matricula(['fecha_matricula' => '2026-02-01', 'status' => 0]);

        $hoja = $this->hoja($this->descargar());

        $this->assertSame('05/01/2026', $hoja->getCell('B3')->getFormattedValue());
        $this->assertSame('01/02/2026', $hoja->getCell('B4')->getFormattedValue());
        $this->assertSame('20/05/2026', $hoja->getCell('B5')->getFormattedValue());
        $this->assertSame([1, 2, 3], [(int) $hoja->getCell('A3')->getValue(), (int) $hoja->getCell('A4')->getValue(), (int) $hoja->getCell('A5')->getValue()]);
        $this->assertNull($hoja->getCell('A6')->getValue());
        $this->assertSame($tarde->estudiante->documento, $hoja->getCell('E5')->getValue());
    }

    /** @test */
    public function filtra_por_sede_ciclo_y_rango_de_fechas_de_matricula(): void
    {
        $sede = Sede::factory()->create();
        $ciclo = Ciclo::factory()->create();
        $objetivo = $this->matricula(['sede_id' => $sede->id, 'ciclo_id' => $ciclo->id, 'fecha_matricula' => '2026-03-15']);
        $this->matricula(['sede_id' => $sede->id, 'ciclo_id' => $ciclo->id, 'fecha_matricula' => '2026-08-15']);
        $this->matricula(['sede_id' => Sede::factory()->create()->id, 'ciclo_id' => $ciclo->id, 'fecha_matricula' => '2026-03-15']);
        $this->matricula(['sede_id' => $sede->id, 'ciclo_id' => Ciclo::factory()->create()->id, 'fecha_matricula' => '2026-03-15']);

        $hoja = $this->hoja($this->descargar([
            'sede_id' => $sede->id,
            'ciclo_id' => $ciclo->id,
            'fecha_matricula_inicio' => '2026-03-01',
            'fecha_matricula_fin' => '2026-03-31',
        ]));

        $this->assertSame($objetivo->estudiante->documento, $hoja->getCell('E3')->getValue());
        $this->assertNull($hoja->getCell('A4')->getValue());
    }

    /** @test */
    public function sin_matriculas_entrega_la_plantilla_vacia(): void
    {
        $hoja = $this->hoja($this->descargar());

        $this->assertSame('NÚMERO DE IDENTIFICACIÓN', $hoja->getCell('E2')->getValue());
        $this->assertNull($hoja->getCell('A3')->getValue());
    }

    /** @test */
    public function valida_los_filtros(): void
    {
        $this->actingAs($this->usuario)
            ->getJson(route('matriculas.reporte-matriculados', [
                'sede_id' => 999999,
                'estado_academico' => 99,
                'fecha_matricula_inicio' => '2026-05-01',
                'fecha_matricula_fin' => '2026-04-01',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sede_id', 'estado_academico', 'fecha_matricula_fin']);
    }

    /** @test */
    public function exige_el_rango_de_fechas_completo(): void
    {
        $this->actingAs($this->usuario)
            ->getJson(route('matriculas.reporte-matriculados', ['fecha_matricula_inicio' => '2026-05-01']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_matricula_fin']);
    }

    /** @test */
    public function niega_la_descarga_sin_el_permiso_de_matriculas(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route('matriculas.reporte-matriculados'))
            ->assertForbidden();
    }

    /** @test */
    public function exige_autenticacion(): void
    {
        $this->getJson(route('matriculas.reporte-matriculados'))->assertUnauthorized();
    }
}
