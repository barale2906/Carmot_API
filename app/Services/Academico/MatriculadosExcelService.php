<?php

namespace App\Services\Academico;

use App\Models\Academico\Matricula;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * MatriculadosExcelService
 *
 * Genera el informe de matriculados que se entrega a los entes de control. Llena la plantilla
 * oficial (`resources/plantillas/PlantillaMatriculados.xls`) sin alterarla: hoja MATRICULADOS desde
 * la fila 3, una fila por matrícula, con las listas desplegables, los formatos y las hojas de
 * catálogo ocultas tal como las entrega el ente.
 *
 * Los catálogos (jornada, sexo, estrato, municipios, etc.) se leen de las hojas ocultas de la propia
 * plantilla: si el ente publica una versión nueva basta con reemplazar el archivo. Cada celda de lista
 * lleva el texto completo del catálogo ("1) DIURNA"), que es lo que valida la plantilla.
 *
 * La matrícula captura cada dato con el catálogo de la plantilla (situación ocupacional, nivel Sisbén,
 * marcas de multiculturalidad, etc.). Lo que el sistema no tiene —o que no equivale a ningún valor del
 * catálogo, como el tipo de identificación «Otro»— queda en blanco o en «sin información», nunca inventado.
 */
class MatriculadosExcelService
{
    private const PLANTILLA = 'plantillas/PlantillaMatriculados.xls';

    private const HOJA = 'MATRICULADOS';

    private const FILA_INICIAL = 3;

    /** Última fila con formato y validaciones en la plantilla; más allá solo se cargan las filas que se escriben. */
    private const ULTIMA_FILA_PLANTILLA = 5000;

    private const MARCA = 'X';

    private const COLUMNAS_FECHA = ['B', 'J'];

    private const FORMATO_FECHA = 'dd/mm/yyyy';

    /** Hoja de catálogo => llave interna. */
    private const HOJAS_CATALOGO = [
        'JORNADA' => 'jornada',
        'TIPOIDENTIFICACION' => 'tipo_identificacion',
        'GENERO' => 'sexo',
        'ESTADO CIVIL' => 'estado_civil',
        'ESTRATO' => 'estrato',
        'SISBEN' => 'salud',
        'NIVEL_DE_FORMACION' => 'nivel_formacion',
        'OCUPACION' => 'ocupacion',
        'DISCAPACIDAD' => 'discapacidad',
        'MUNICIPIOS' => 'municipio',
    ];

    private const SIN_INFORMACION = 99;

    private const MUNICIPIO_EXTERIOR = '00000';

    private const MUNICIPIO_SIN_INFORMACION = '00999';

    private const DISCAPACIDAD_NO_APLICA = 9;

    private const ESTADO_CIVIL_SIN_INFORMACION = 7;

    /** Jornada de la programación (0 mañana, 1 tarde, 2 noche, 3-4 fin de semana) => código del catálogo. */
    private const JORNADAS = [0 => 1, 1 => 1, 2 => 2, 3 => 3, 4 => 3];

    private const TIPOS_IDENTIFICACION = ['CC' => 1, 'TI' => 2, 'RC' => 3, 'CE' => 4, 'PA' => 5, 'PT' => 7];

    private const SEXOS = ['M' => 1, 'F' => 2, 'N' => 3, 'T' => 4];

    private const ESTADOS_CIVILES = ['SO' => 1, 'CA' => 2, 'UL' => 3, 'SE' => 4, 'VI' => 5, 'DI' => 6];

    private const NIVELES_FORMACION = [
        'PE' => 1, 'PR' => 2, 'SE' => 3, 'ME' => 4, 'SN' => 7, 'TC' => 8, 'TG' => 5, 'PF' => 5, 'ES' => 6, 'MA' => 6, 'DO' => 6,
    ];

    /** Clave de `Matricula::TIPOS_DISCAPACIDAD` => código del catálogo. */
    private const DISCAPACIDADES = [
        'sordera_profunda' => 1,
        'hipoacusia_baja_audicion' => 2,
        'baja_vision_diagnostica' => 3,
        'ceguera' => 4,
        'paralisis_cerebral' => 5,
        'lesion_neuromuscular' => 6,
        'deficiencia_cognitiva' => 7,
    ];

    /** Situación ocupacional de la matrícula => código del catálogo. */
    private const OCUPACIONES = ['EM' => 1, 'EB' => 2, 'ES' => 3, 'DE' => 4, 'IN' => 5];

    /** Marcas de multiculturalidad guardadas como casilla en la matrícula => columna de la plantilla. */
    private const MARCAS = [
        'desplazado' => 'S',
        'poblacion_frontera' => 'T',
        'cabeza_familia' => 'U',
        'reinsertado' => 'V',
    ];

    /** Identidad cultural registrada en la matrícula => columna de multiculturalidad de la plantilla. */
    private const MULTICULTURALIDAD = [
        'indigena' => 'Q',
        'afrodescendiente' => 'R',
        'raizal' => 'R',
        'palenquero' => 'R',
        'rom' => 'W',
    ];

    /** Palabras que no distinguen a una EPS al compararla con el catálogo ("EPS Sura" = "Sura"). */
    private const PALABRAS_EPS_IGNORADAS = ['eps', 'ips', 'ars', 'sa', 'sas', 's', 'a', 'e', 'p'];

    /** @var array<string, array<int|string, string>> catálogo => [código => texto completo de la lista] */
    private array $catalogos = [];

    /** @var array<string, string> departamento|municipio normalizado => código DANE */
    private array $codigosDane = [];

    /**
     * @param  array<string, mixed>  $filtros  Filtros de `Matricula::withFilters` (ciclo, curso, sede, fechas, estado académico)
     */
    public function generar(array $filtros): Spreadsheet
    {
        $matriculas = Matricula::withFilters($filtros)
            ->where('status', '!=', 2)
            ->with(['estudiante', 'programacion', 'lugarOrigen', 'eps'])
            ->orderBy('fecha_matricula')
            ->orderBy('id')
            ->get();

        $spreadsheet = $this->cargarPlantilla();
        $this->leerCatalogos($spreadsheet);
        $hoja = $spreadsheet->getSheetByName(self::HOJA);

        $fila = self::FILA_INICIAL;
        foreach ($matriculas as $indice => $matricula) {
            foreach ($this->fila($matricula, $indice + 1) as $columna => $valor) {
                $this->escribir($hoja, "{$columna}{$fila}", $columna, $valor);
            }
            $fila++;
        }

        if ($matriculas->isNotEmpty()) {
            $ultima = $fila - 1;
            foreach (self::COLUMNAS_FECHA as $columna) {
                $hoja->getStyle("{$columna}".self::FILA_INICIAL.":{$columna}{$ultima}")
                    ->getNumberFormat()->setFormatCode(self::FORMATO_FECHA);
            }
        }

        return $spreadsheet;
    }

    /**
     * Fila del informe: letra de columna => valor (null si no aplica).
     *
     * @return array<string, mixed>
     */
    private function fila(Matricula $matricula, int $consecutivo): array
    {
        $estudiante = $matricula->estudiante;
        $fila = [
            'A' => $consecutivo,
            'B' => $matricula->fecha_matricula,
            'C' => $this->etiqueta('jornada', self::JORNADAS[$matricula->programacion?->jornada] ?? null),
            'D' => $this->etiqueta('tipo_identificacion', self::TIPOS_IDENTIFICACION[$matricula->tipo_identificacion] ?? null),
            'E' => $estudiante?->documento ? Str::limit(trim($estudiante->documento), 20, '') : null,
            'F' => $this->nombre($estudiante?->nombres),
            'G' => $this->nombre($estudiante?->apellidos),
            'H' => $this->etiqueta('sexo', self::SEXOS[$matricula->genero] ?? null),
            'I' => $this->etiqueta('estado_civil', self::ESTADOS_CIVILES[$matricula->estado_civil] ?? self::ESTADO_CIVIL_SIN_INFORMACION),
            'J' => $matricula->fecha_nacimiento,
            'K' => $this->etiqueta('municipio', $this->codigoMunicipio($matricula)),
            'L' => $this->etiqueta('estrato', $matricula->estrato ?: self::SIN_INFORMACION),
            'M' => $this->etiqueta('salud', $this->codigoSalud($matricula)),
            'N' => $this->etiqueta('nivel_formacion', self::NIVELES_FORMACION[$matricula->nivel_educacion] ?? self::SIN_INFORMACION),
            'O' => $this->etiqueta('ocupacion', self::OCUPACIONES[$matricula->situacion_ocupacional] ?? null),
            'P' => $this->etiqueta('discapacidad', $this->codigoDiscapacidad($matricula)),
        ];

        $marcas = [self::MULTICULTURALIDAD[$this->normalizar((string) $matricula->multiculturalidad)] ?? null];
        foreach (self::MARCAS as $atributo => $columna) {
            $marcas[] = $matricula->{$atributo} ? $columna : null;
        }
        foreach (array_filter($marcas) as $columna) {
            $fila[$columna] = self::MARCA;
        }

        return $fila;
    }

    /**
     * Escribe una celda con el tipo que la plantilla espera: número (consecutivo), fecha de Excel o texto
     * (los documentos y códigos se conservan como texto para no perder ceros ni pasar a notación científica).
     */
    private function escribir(Worksheet $hoja, string $coordenada, string $columna, mixed $valor): void
    {
        if ($valor === null) {
            return;
        }

        $celda = $hoja->getCell($coordenada);
        match (true) {
            $columna === 'A' => $celda->setValueExplicit($valor, DataType::TYPE_NUMERIC),
            in_array($columna, self::COLUMNAS_FECHA, true) => $celda->setValueExplicit(Date::PHPToExcel($valor), DataType::TYPE_NUMERIC),
            default => $celda->setValueExplicit((string) $valor, DataType::TYPE_STRING),
        };
    }

    /**
     * Nombres y apellidos como pide la plantilla: mayúscula, sin tildes ni caracteres especiales, máximo 50.
     */
    private function nombre(?string $texto): ?string
    {
        if (! $texto) {
            return null;
        }

        $limpio = strtr(Str::upper($texto), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
        $limpio = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-ZÑ ]/u', '', $limpio)));

        return $limpio === '' ? null : Str::limit($limpio, 50, '');
    }

    /**
     * Código DANE del lugar de origen: se cruza por departamento y municipio con el catálogo de la
     * plantilla. Fuera de Colombia es 00000 y sin dato (o sin coincidencia) es 00999.
     */
    private function codigoMunicipio(Matricula $matricula): string
    {
        $poblacion = $matricula->lugarOrigen;
        if (! $poblacion) {
            return self::MUNICIPIO_SIN_INFORMACION;
        }

        if ($this->normalizar($poblacion->pais) !== 'colombia') {
            return self::MUNICIPIO_EXTERIOR;
        }

        return $this->codigosDane[$this->normalizar((string) $poblacion->provincia).'|'.$this->normalizar($poblacion->nombre)]
            ?? self::MUNICIPIO_SIN_INFORMACION;
    }

    /**
     * La columna "Régimen de salud" de la plantilla se diligencia con el nivel del Sisbén o con la EPS.
     * Va el Sisbén si la matrícula lo tiene; si no, se busca su EPS en el catálogo; si tampoco está, es "sin información".
     */
    private function codigoSalud(Matricula $matricula): int
    {
        if ($matricula->nivel_sisben) {
            return $matricula->nivel_sisben;
        }

        $buscada = $this->normalizar((string) $matricula->eps?->nombre, self::PALABRAS_EPS_IGNORADAS);
        if (strlen($buscada) < 3) {
            return self::SIN_INFORMACION;
        }

        $coincidencia = null;
        foreach ($this->catalogos['salud'] as $codigo => $texto) {
            $candidata = $this->normalizar(Str::after($texto, ') '), self::PALABRAS_EPS_IGNORADAS);
            if ($candidata === $buscada) {
                return $codigo;
            }
            if ($coincidencia === null && str_contains($candidata, $buscada)) {
                $coincidencia = $codigo;
            }
        }

        return $coincidencia ?? self::SIN_INFORMACION;
    }

    private function codigoDiscapacidad(Matricula $matricula): ?int
    {
        return $matricula->discapacidad
            ? (self::DISCAPACIDADES[$matricula->tipo_discapacidad] ?? null)
            : self::DISCAPACIDAD_NO_APLICA;
    }

    /**
     * Texto completo de un catálogo ("1) DIURNA") para el código dado; null si no existe.
     */
    private function etiqueta(string $catalogo, int|string|null $codigo): ?string
    {
        return $codigo === null ? null : ($this->catalogos[$catalogo][$codigo] ?? null);
    }

    /**
     * Minúsculas, sin tildes ni signos; las palabras indicadas se descartan antes de unir el texto.
     *
     * @param  array<int, string>  $descartar
     */
    private function normalizar(string $texto, array $descartar = []): string
    {
        $palabras = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($texto)), -1, PREG_SPLIT_NO_EMPTY);

        return implode('', array_diff($palabras, $descartar));
    }

    /**
     * Carga la plantilla leyendo de la hoja principal solo las filas que ya traen formato (memoria acotada).
     */
    private function cargarPlantilla(): Spreadsheet
    {
        $lector = IOFactory::createReader('Xls');
        $lector->setReadFilter(new class(self::HOJA, self::ULTIMA_FILA_PLANTILLA) implements IReadFilter
        {
            public function __construct(private string $hoja, private int $ultimaFila) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $worksheetName !== $this->hoja || $row <= $this->ultimaFila;
            }
        });

        return $lector->load(resource_path(self::PLANTILLA));
    }

    /**
     * Lee las hojas de catálogo ("CÓDIGO) DESCRIPCIÓN") y arma el índice de códigos DANE por departamento y municipio.
     */
    private function leerCatalogos(Spreadsheet $spreadsheet): void
    {
        foreach (self::HOJAS_CATALOGO as $nombreHoja => $llave) {
            $this->catalogos[$llave] = [];
            foreach ($spreadsheet->getSheetByName($nombreHoja)->toArray(null, true, false, false) as $indice => $celdas) {
                $texto = trim((string) $celdas[0]);
                if ($indice === 0 || ! str_contains($texto, ') ')) {
                    continue;
                }
                $codigo = Str::before($texto, ') ');
                $this->catalogos[$llave][$llave === 'municipio' ? $codigo : (int) $codigo] = $texto;
            }
        }

        $this->codigosDane = [];
        foreach ($this->catalogos['municipio'] as $codigo => $texto) {
            [$departamento, $municipio] = array_pad(explode(' - ', Str::after($texto, ') '), 2), 2, '');
            $this->codigosDane[$this->normalizar($departamento).'|'.$this->normalizar($municipio)] = (string) $codigo;
        }
    }
}
