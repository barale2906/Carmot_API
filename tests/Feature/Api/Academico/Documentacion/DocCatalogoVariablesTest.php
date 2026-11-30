<?php

namespace Tests\Feature\Api\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\Academico\Matricula;
use App\Models\Financiero\Descuento\Descuento;
use App\Services\Academico\Documentacion\DocVariableResolverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Pruebas del catálogo de variables de la matrícula: que cubra todo lo que se captura
 * al matricular y que cada número se pueda elegir también en letras.
 */
class DocCatalogoVariablesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Columnas de `matriculas` que no son un dato imprimible en un documento: llaves
     * internas, estado del sistema y archivos. Cualquier otra columna debe tener variable.
     */
    private const COLUMNAS_SIN_VARIABLE = [
        'id', 'sede_id', 'curso_id', 'ciclo_id', 'programacion_id', 'estudiante_id',
        'matriculado_por_id', 'comercial_id', 'referido_id', 'lugar_origen_id', 'eps_id',
        'lp_precio_producto_id', 'status', 'estado_academico', 'fecha_estado_academico',
        'desercion_automatica', 'foto', 'created_at', 'updated_at', 'deleted_at',
    ];

    private DocVariableResolverService $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = app(DocVariableResolverService::class);
    }

    /**
     * Claves del catálogo de matrícula.
     *
     * @return array<int, string>
     */
    private function claves(): array
    {
        return $this->resolver->clavesValidas(Matricula::class);
    }

    /** @test */
    public function cada_columna_de_la_matricula_tiene_su_variable_o_esta_excluida_a_proposito(): void
    {
        $origenes = collect($this->resolver->definiciones(Matricula::class))
            ->map(fn (array $definicion, string $clave) => $definicion['origen'] ?? $clave)
            ->all();

        $sinVariable = [];

        foreach (Schema::getColumnListing('matriculas') as $columna) {
            if (in_array($columna, self::COLUMNAS_SIN_VARIABLE, true)) {
                continue;
            }

            // Una columna con catálogo de textos (género, régimen…) se imprime con su `_texto`.
            $cubierta = array_intersect([$columna, $columna.'_texto'], $origenes) !== [];

            if (! $cubierta) {
                $sinVariable[] = $columna;
            }
        }

        $this->assertSame([], $sinVariable, 'Columnas de matriculas sin variable en config/documentacion.php.');
    }

    /** @test */
    public function todo_numero_ofrece_su_valor_en_letras_y_toda_fecha_su_version_en_texto(): void
    {
        $claves = $this->claves();

        foreach (['monto', 'valor_cuota', 'numero_cuotas', 'dia_pago', 'estrato', 'curso.duracion', 'precio_lista.contado'] as $numerica) {
            $this->assertContains($numerica.'_letras', $claves, "Falta {$numerica}_letras");
        }

        foreach (['fecha_matricula', 'fecha_inicio', 'fecha_nacimiento', 'ciclo.fecha_fin'] as $fecha) {
            $this->assertContains($fecha.'_larga', $claves, "Falta {$fecha}_larga");
        }

        $this->assertNotContains('nombre_contacto_letras', $claves);
        $this->assertNotContains('monto_letras_letras', $claves);
    }

    /** @test */
    public function resuelve_el_numero_y_su_valor_en_letras(): void
    {
        $matricula = Matricula::factory()->create([
            'monto' => 1250000,
            'valor_cuota' => 250000,
            'numero_cuotas' => 5,
            'estrato' => 3,
            'fecha_matricula' => '2026-01-15',
        ]);

        $valores = $this->resolver->resolver(
            ['monto', 'monto_letras', 'numero_cuotas', 'numero_cuotas_letras', 'estrato', 'estrato_letras', 'fecha_matricula_larga'],
            $matricula
        );

        $this->assertSame('$ 1.250.000', $valores['monto']);
        $this->assertSame('UN MILLÓN DOSCIENTOS CINCUENTA MIL PESOS M/CTE', $valores['monto_letras']);
        $this->assertSame('5', $valores['numero_cuotas']);
        $this->assertSame('CINCO', $valores['numero_cuotas_letras']);
        $this->assertSame('3', $valores['estrato']);
        $this->assertSame('TRES', $valores['estrato_letras']);
        $this->assertSame('15 de enero de 2026', $valores['fecha_matricula_larga']);
    }

    /** @test */
    public function resuelve_los_datos_completos_del_formulario_de_matricula(): void
    {
        $matricula = Matricula::factory()->create([
            'tipo_identificacion' => 'CC',
            'departamento_expedicion' => 'Antioquia',
            'ciudad_expedicion' => 'Medellín',
            'genero' => 'F',
            'estado_civil' => 'UL',
            'grupo_sanguineo' => 'O',
            'rh' => 'P',
            'nivel_educacion' => 'TC',
            'regimen_salud' => 'CO',
            'enfermedad_prioritaria' => true,
            'enfermedad_detalle' => 'Asma',
            'discapacidad' => false,
            'aprueba_uso_imagen' => true,
            'talla_overol' => 'M',
            'nombre_contacto' => 'Ana Gómez',
            'telefono_contacto' => '3001112233',
        ]);

        $valores = $this->resolver->resolver([
            'tipo_identificacion', 'tipo_identificacion_texto', 'expedicion', 'genero_texto', 'estado_civil_texto',
            'tipo_sangre', 'nivel_educacion_texto', 'regimen_salud_texto', 'enfermedad_prioritaria', 'enfermedad_detalle',
            'discapacidad', 'aprueba_uso_imagen', 'talla_overol', 'nombre_contacto', 'telefono_contacto',
            'estudiante.nombres', 'estudiante.apellidos', 'codigo_matricula',
        ], $matricula);

        $this->assertSame('CC', $valores['tipo_identificacion']);
        $this->assertSame('Cédula de Ciudadanía', $valores['tipo_identificacion_texto']);
        $this->assertSame('Antioquia, Medellín', $valores['expedicion']);
        $this->assertSame('Femenino', $valores['genero_texto']);
        $this->assertSame('Unión libre', $valores['estado_civil_texto']);
        $this->assertSame('O Positivo', $valores['tipo_sangre']);
        $this->assertSame('Técnico', $valores['nivel_educacion_texto']);
        $this->assertSame('Contributivo', $valores['regimen_salud_texto']);
        $this->assertSame('Sí', $valores['enfermedad_prioritaria']);
        $this->assertSame('Asma', $valores['enfermedad_detalle']);
        $this->assertSame('No', $valores['discapacidad']);
        $this->assertSame('Sí', $valores['aprueba_uso_imagen']);
        $this->assertSame('M', $valores['talla_overol']);
        $this->assertSame('Ana Gómez', $valores['nombre_contacto']);
        $this->assertSame('3001112233', $valores['telefono_contacto']);
        $this->assertSame($matricula->estudiante->nombres, $valores['estudiante.nombres']);
        $this->assertSame($matricula->estudiante->apellidos, $valores['estudiante.apellidos']);
        $this->assertSame($matricula->codigo, $valores['codigo_matricula']);
    }

    /** @test */
    public function resuelve_curso_ciclo_sede_y_precio_de_lista(): void
    {
        $matricula = Matricula::factory()->create(['fecha_matricula' => '2026-01-15']);
        $matricula->load(['curso', 'ciclo', 'sede']);

        $valores = $this->resolver->resolver(
            ['curso.nombre', 'curso.tipo_text', 'curso.duracion', 'curso.duracion_letras', 'ciclo.nombre', 'sede.nombre', 'sede.email', 'precio_lista.contado'],
            $matricula
        );

        $this->assertSame($matricula->curso->nombre, $valores['curso.nombre']);
        $this->assertSame($matricula->curso->tipo_text, $valores['curso.tipo_text']);
        $this->assertNotSame('', $valores['curso.duracion_letras']);
        $this->assertSame($matricula->ciclo->nombre, $valores['ciclo.nombre']);
        $this->assertSame($matricula->sede->email, $valores['sede.email']);
        // Sin precio de lista vinculado el valor queda vacío en vez de fallar.
        $this->assertSame('', $valores['precio_lista.contado']);
    }

    /** @test */
    public function describe_los_descuentos_congelados_al_matricular(): void
    {
        $matricula = Matricula::factory()->create();
        $porcentual = Descuento::factory()->create(['nombre' => 'Pronto pago']);
        $fijo = Descuento::factory()->create(['nombre' => 'Convenio']);

        $matricula->descuentosCongelados()->attach($porcentual->id, [
            'aplicacion' => Descuento::APLICACION_MATRICULA,
            'tipo' => Descuento::TIPO_PORCENTUAL,
            'valor' => 10,
            'permite_acumulacion' => false,
        ]);
        $matricula->descuentosCongelados()->attach($fijo->id, [
            'aplicacion' => Descuento::APLICACION_CUOTA,
            'tipo' => Descuento::TIPO_VALOR_FIJO,
            'valor' => 50000,
            'permite_acumulacion' => false,
        ]);

        $texto = $matricula->fresh()->descuentos_texto;

        $this->assertStringContainsString('Pronto pago: 10 % sobre la matrícula', $texto);
        $this->assertStringContainsString('Convenio: $ 50.000 sobre cada cuota', $texto);
    }

    /** @test */
    public function sin_descuentos_la_variable_queda_vacia(): void
    {
        $matricula = Matricula::factory()->create();

        $this->assertSame('', $this->resolver->resolver(['descuentos_texto'], $matricula)['descuentos_texto']);
    }

    /** @test */
    public function las_variables_de_los_condicionales_deben_estar_habilitadas(): void
    {
        $tipo = DocTipoDocumento::factory()->conformaMatricula()->create();
        $tipo->variables()->create(['variable_key' => 'es_menor']);

        $this->assertSame([], $this->resolver->variablesNoHabilitadas('{{ si es_menor }}x{{ /si }}', $tipo));
        $this->assertSame(['monto'], $this->resolver->variablesNoHabilitadas('{{ si no monto }}x{{ /si }}', $tipo));
        $this->assertSame(['monto'], $this->resolver->variablesNoHabilitadas('{{ si monto }}{{ monto }}{{ /si }}', $tipo));
    }

    /** @test */
    public function resuelve_el_contratante_y_la_edad_de_un_menor(): void
    {
        $matricula = Matricula::factory()->create([
            'fecha_nacimiento' => '2010-03-04', 'fecha_matricula' => '2026-06-10', 'status' => 0,
            'nombre_contacto' => 'Marta Gómez', 'acudiente_documento' => '52111222', 'acudiente_parentesco' => 'Madre',
        ]);

        $valores = $this->resolver->resolver(
            ['es_menor', 'edad', 'edad_letras', 'contratante.nombre', 'contratante.documento', 'contratante.rol'],
            $matricula
        );

        $this->assertSame('Sí', $valores['es_menor']);
        $this->assertSame('16', $valores['edad']);
        $this->assertSame('DIECISÉIS', $valores['edad_letras']);
        $this->assertSame('Marta Gómez', $valores['contratante.nombre']);
        $this->assertSame('52111222', $valores['contratante.documento']);
        $this->assertStringStartsWith('EL ACUDIENTE, en representación de ', $valores['contratante.rol']);
    }
}
