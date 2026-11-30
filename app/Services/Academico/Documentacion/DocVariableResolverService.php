<?php

namespace App\Services\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocTipoDocumento;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Servicio DocVariableResolverService
 *
 * Resuelve las variables del catálogo (`config/documentacion.php`) contra una
 * entidad concreta y sustituye los marcadores `{{variable}}` del contenido de
 * una plantilla por sus valores ya formateados.
 *
 * El contenido de la plantilla se trata siempre como dato, nunca como plantilla
 * Blade: la sustitución es textual y cada valor se escapa con `e()`, de modo que
 * ni el contenido ni los datos del estudiante puedan inyectar HTML o PHP.
 */
class DocVariableResolverService
{
    /** Expresión que reconoce los marcadores de variable en el contenido. */
    private const PATRON_VARIABLE = '/\{\{\s*([A-Za-z0-9_.]+)\s*\}\}/';

    /** Apertura de un condicional: `{{ si es_menor }}` o `{{ si no es_menor }}`. */
    private const PATRON_APERTURA = '/\{\{\s*si\s+(no\s+)?([A-Za-z0-9_.]+)\s*\}\}/';

    /** Condicional completo cuyo contenido no contiene otro: se resuelven de adentro hacia afuera. */
    private const PATRON_CONDICIONAL = '/\{\{\s*si\s+(no\s+)?([A-Za-z0-9_.]+)\s*\}\}((?:(?!\{\{\s*si[\s}]).)*?)\{\{\s*\/si\s*\}\}/s';

    /** Cualquier marcador que parezca de condicional, bien o mal escrito. */
    private const PATRON_MARCADOR_CONDICIONAL = '/\{\{\s*(?:si(?:\s[^}]*)?|\/si\s*)\}\}/';

    /** Valores (ya formateados) que un condicional trata como falsos. */
    private const VALORES_FALSOS = ['', 'no', '0', 'false'];

    /** Claves de los marcadores gráficos (firma, huella, foto): se validan contra los espacios de firma de la plantilla. */
    private const PATRON_MARCADOR_GRAFICO = '/^(firma|huella|foto)\./';

    /** Prefijo que distingue los marcadores de bloque de las variables. */
    public const PREFIJO_BLOQUE = 'bloque.';

    /**
     * Variante escrita que se deriva de cada tipo numérico o de fecha.
     * Las variantes mismas no generan otra: solo aplican a los tipos de origen.
     */
    private const VARIANTES_ESCRITAS = [
        'integer' => ['sufijo' => '_letras', 'etiqueta' => ' (en letras)', 'type' => 'integer_letras'],
        'decimal' => ['sufijo' => '_letras', 'etiqueta' => ' (en letras)', 'type' => 'decimal_letras'],
        'money' => ['sufijo' => '_letras', 'etiqueta' => ' (en letras)', 'type' => 'money_letras'],
        'date' => ['sufijo' => '_larga', 'etiqueta' => ' (en texto)', 'type' => 'date_larga'],
    ];

    /** Nombres de los meses para el formato de fecha en texto. */
    private const MESES = [
        1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
        5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
        9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
    ];

    /**
     * @param  NumeroALetrasService  $numeroALetras  Conversor de valores a letras.
     */
    public function __construct(private NumeroALetrasService $numeroALetras) {}

    /**
     * Catálogo de variables disponibles para un tipo de entidad.
     *
     * Incluye las variables propias de la entidad y las globales, que aplican
     * a cualquier documento.
     *
     * @param  string|null  $entidadType  Clase Eloquent de la entidad, o null.
     * @return array<int, array{clave: string, label: string, type: string, grupo: string}>
     */
    public function catalogo(?string $entidadType): array
    {
        $catalogo = [];

        if ($entidadType) {
            foreach ($this->definiciones($entidadType) as $clave => $definicion) {
                $catalogo[] = [
                    'clave' => $clave,
                    'label' => $definicion['label'],
                    'type' => $definicion['type'],
                    'grupo' => 'entidad',
                ];
            }
        }

        foreach ($this->globales() as $clave => $definicion) {
            $catalogo[] = [
                'clave' => $clave,
                'label' => $definicion['label'],
                'type' => $definicion['type'],
                'grupo' => 'global',
            ];
        }

        return $catalogo;
    }

    /**
     * Definiciones de las variables de una entidad: las del catálogo más sus derivadas.
     *
     * Toda variable numérica o de fecha ofrece, sin registrarla a mano, su versión
     * escrita: `monto` → `monto_letras`, `estrato` → `estrato_letras`,
     * `fecha_inicio` → `fecha_inicio_larga`. Así el redactor elige en cada documento
     * el número o su valor en letras. Una variante declarada explícitamente en el
     * catálogo prevalece sobre la derivada.
     *
     * @param  string  $entidadType  Clase Eloquent de la entidad.
     * @return array<string, array{label: string, type: string, origen?: string}>
     */
    public function definiciones(string $entidadType): array
    {
        return $this->conDerivadas(config("documentacion.variables.{$entidadType}", []));
    }

    /**
     * Definiciones de las variables globales (documento, usuario, instituto), con sus
     * variantes escritas derivadas igual que las de una entidad.
     *
     * @return array<string, array{label: string, type: string, origen?: string}>
     */
    public function globales(): array
    {
        return $this->conDerivadas(config('documentacion.variables_globales', []));
    }

    /**
     * Agrega a un catálogo las variantes escritas (`_letras`, `_larga`) de sus
     * variables numéricas y de fecha. Lo declarado explícitamente prevalece.
     *
     * @param  array<string, array{label: string, type: string, origen?: string}>  $base
     * @return array<string, array{label: string, type: string, origen?: string}>
     */
    private function conDerivadas(array $base): array
    {
        $derivadas = [];

        foreach ($base as $clave => $definicion) {
            $derivada = self::VARIANTES_ESCRITAS[$definicion['type']] ?? null;

            if (! $derivada) {
                continue;
            }

            $derivadas[$clave.$derivada['sufijo']] = [
                'label' => $definicion['label'].$derivada['etiqueta'],
                'type' => $derivada['type'],
                'origen' => $definicion['origen'] ?? $clave,
            ];
        }

        return $base + $derivadas;
    }

    /**
     * Claves válidas del catálogo para un tipo de entidad.
     *
     * @return array<int, string>
     */
    public function clavesValidas(?string $entidadType): array
    {
        return array_column($this->catalogo($entidadType), 'clave');
    }

    /**
     * Resuelve y formatea los valores de las variables indicadas.
     *
     * Las variables globales se resuelven desde el contexto de generación y la
     * configuración del instituto; las demás se leen de la entidad siguiendo la
     * ruta de la clave (soporta relaciones y accessors con notación de punto).
     *
     * @param  array<int, string>  $claves  Claves del catálogo a resolver.
     * @param  Model|null  $entidad  Entidad origen de los datos.
     * @param  array<string, mixed>  $contexto  Contexto de generación (documento, usuario).
     * @return array<string, string> Valores formateados indexados por clave.
     */
    public function resolver(array $claves, ?Model $entidad, array $contexto = []): array
    {
        $entidadType = $entidad ? get_class($entidad) : null;
        $globales = $this->globales();
        $porEntidad = $entidadType ? $this->definiciones($entidadType) : [];
        $contexto = array_replace_recursive(
            ['instituto' => config('documentacion.instituto', [])],
            $contexto
        );

        $valores = [];

        foreach ($claves as $clave) {
            if (isset($globales[$clave])) {
                $valores[$clave] = $this->formatear(
                    Arr::get($contexto, $globales[$clave]['origen'] ?? $clave),
                    $globales[$clave]['type']
                );

                continue;
            }

            if (isset($porEntidad[$clave]) && $entidad) {
                $valores[$clave] = $this->formatear(
                    data_get($entidad, $porEntidad[$clave]['origen'] ?? $clave),
                    $porEntidad[$clave]['type']
                );
            }
        }

        return $valores;
    }

    /**
     * Sustituye los marcadores `{{variable}}` del contenido por sus valores.
     *
     * Antes resuelve los condicionales `{{ si variable }}…{{ /si }}`: el texto interior
     * solo se conserva si la variable tiene valor (y no es «No» ni 0); con
     * `{{ si no variable }}` ocurre lo contrario. Los hay anidados.
     *
     * Cada valor se escapa antes de insertarse. Los marcadores sin valor
     * resuelto se dejan intactos, para que un error de digitación sea visible
     * en el documento en vez de desaparecer silenciosamente.
     *
     * @param  string  $contenidoHtml  Contenido de la plantilla.
     * @param  array<string, string>  $valores  Valores ya formateados.
     */
    public function renderizar(string $contenidoHtml, array $valores): string
    {
        return preg_replace_callback(
            self::PATRON_VARIABLE,
            fn (array $coincidencia) => array_key_exists($coincidencia[1], $valores)
                ? e($valores[$coincidencia[1]])
                : $coincidencia[0],
            $this->resolverCondicionales($contenidoHtml, $valores)
        );
    }

    /**
     * Resuelve los condicionales del contenido, de los más internos a los más externos.
     *
     * @param  array<string, string>  $valores  Valores ya formateados.
     */
    private function resolverCondicionales(string $contenido, array $valores): string
    {
        do {
            $anterior = $contenido;

            $contenido = preg_replace_callback(
                self::PATRON_CONDICIONAL,
                function (array $c) use ($valores) {
                    $verdadero = ! in_array(mb_strtolower(trim($valores[$c[2]] ?? '')), self::VALORES_FALSOS, true);

                    return ($c[1] === '' ? $verdadero : ! $verdadero) ? $c[3] : '';
                },
                $contenido
            );
        } while ($contenido !== $anterior);

        return $contenido;
    }

    /**
     * Claves de variable que los condicionales del contenido usan para decidir.
     *
     * @return array<int, string>
     */
    public function clavesCondicionales(string $contenidoHtml): array
    {
        preg_match_all(self::PATRON_APERTURA, $contenidoHtml, $coincidencias);

        return array_values(array_unique($coincidencias[2]));
    }

    /**
     * Errores de estructura de los condicionales: marcadores mal escritos, `{{ si }}` sin
     * su `{{ /si }}` o al revés. Lista vacía si el contenido está bien formado.
     *
     * @return array<int, string>
     */
    public function erroresDeCondicionales(string $contenidoHtml): array
    {
        $errores = [];

        preg_match_all(self::PATRON_MARCADOR_CONDICIONAL, $contenidoHtml, $marcadores);

        foreach ($marcadores[0] as $marcador) {
            if (! preg_match(self::PATRON_APERTURA, $marcador) && ! preg_match('/^\{\{\s*\/si\s*\}\}$/', $marcador)) {
                $errores[] = "El condicional \"{$marcador}\" está mal escrito. Use {{ si variable }}…{{ /si }} o {{ si no variable }}…{{ /si }}.";
            }
        }

        // Si tras quitar todos los condicionales completos quedan marcadores, faltó abrir o cerrar alguno.
        $sobrante = $contenidoHtml;
        do {
            $anterior = $sobrante;
            $sobrante = preg_replace(self::PATRON_CONDICIONAL, '', $sobrante);
        } while ($sobrante !== $anterior);

        if (preg_match('/\{\{\s*(?:si\s|\/si)/', $sobrante) && $errores === []) {
            $errores[] = 'Hay un condicional {{ si }} sin su {{ /si }}, o un {{ /si }} sin su {{ si }}.';
        }

        return $errores;
    }

    /**
     * Claves de variable usadas dentro de un contenido.
     *
     * @return array<int, string>
     */
    public function clavesUsadas(string $contenidoHtml): array
    {
        preg_match_all(self::PATRON_VARIABLE, $contenidoHtml, $coincidencias);

        return array_values(array_unique($coincidencias[1]));
    }

    /**
     * Variables usadas en un contenido que no están habilitadas para el tipo.
     *
     * Garantiza que una plantilla solo pueda insertar las variables que se
     * eligieron para ese tipo de documento, también las que usan sus condicionales. Los
     * marcadores de bloque y los gráficos (firma, huella, foto) se validan aparte. Los marcadores de bloque se excluyen:
     * se validan contra el catálogo de bloques, no contra el de variables.
     *
     * @return array<int, string>
     */
    public function variablesNoHabilitadas(string $contenidoHtml, DocTipoDocumento $tipoDocumento): array
    {
        $usadas = array_filter(
            array_merge($this->clavesUsadas($contenidoHtml), $this->clavesCondicionales($contenidoHtml)),
            fn (string $clave) => ! str_starts_with($clave, self::PREFIJO_BLOQUE) && ! preg_match(self::PATRON_MARCADOR_GRAFICO, $clave)
        );

        return array_values(array_diff(array_unique($usadas), $tipoDocumento->clavesHabilitadas()));
    }

    /**
     * Aplica el formato correspondiente al tipo de la variable.
     *
     * Lo usan también las celdas de los bloques, para que una columna de dinero o
     * de fecha se vea igual que la variable equivalente.
     */
    public function formatear(mixed $valor, string $tipo): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        return match ($tipo) {
            'integer' => (string) (int) $valor,
            'integer_letras' => $this->numeroALetras->enteroALetras((int) $valor),
            'decimal' => $this->numero((float) $valor),
            'money' => '$ '.$this->numero((float) $valor),
            'decimal_letras' => $this->numeroALetras->decimalALetras((float) $valor),
            'money_letras' => $this->numeroALetras->convertir((float) $valor),
            'date' => Carbon::parse($valor)->format('d/m/Y'),
            'date_larga' => $this->fechaLarga(Carbon::parse($valor)),
            'datetime' => Carbon::parse($valor)->format('d/m/Y H:i'),
            'boolean' => $valor ? 'Sí' : 'No',
            default => (string) $valor,
        };
    }

    /**
     * Formatea un número con separador de miles, omitiendo los decimales en cero.
     */
    private function numero(float $valor): string
    {
        return fmod($valor, 1.0) === 0.0
            ? number_format($valor, 0, ',', '.')
            : number_format($valor, 2, ',', '.');
    }

    /**
     * Formatea una fecha en texto largo (24 de septiembre de 2026).
     */
    private function fechaLarga(Carbon $fecha): string
    {
        return $fecha->day.' de '.self::MESES[$fecha->month].' de '.$fecha->year;
    }
}
