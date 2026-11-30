<?php

namespace App\Services\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocFirmaAcceso;
use App\Models\Academico\Documentacion\DocFirmaCapturada;
use App\Models\Academico\Documentacion\DocFirmante;
use App\Models\Academico\Documentacion\DocPlantilla;
use App\Models\Academico\Documentacion\DocPlantillaFirma;
use App\Models\Academico\Matricula;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Servicio DocMarcadoresService
 *
 * Imprime los marcadores gráficos de una plantilla, que se arman en el servidor y no pasan
 * por el escape de texto de las variables:
 *
 *  - `{{ firma.firma_1 }}`      la firma del espacio (dibujada desde sus trazos) o, si no hay,
 *                               un recuadro en blanco para firmar a mano.
 *  - `{{ huella.firma_1 }}`     el sello de la huella: código corto, dedo, formato y fecha. Una
 *                               plantilla de minucias no se puede redibujar como imagen, así que
 *                               se imprime este sello (o el recuadro vacío si no hay huella).
 *  - `{{ firma.firma_1.nombre }}`, `.documento`, `.tipo_identificacion`, `.cargo`
 *                               datos de quien firma el espacio.
 *  - `{{ foto.estudiante }}`    la foto de la matrícula.
 *
 * Quien firma cada espacio lo define la plantilla (`DocPlantillaFirma`): un funcionario
 * aprobado, o el estudiante / acudiente / contratante de la matrícula, cuya firma se capturó
 * con tableta. Las firmas se descifran solo si el usuario tiene el permiso `aca_firmaRender`,
 * y cada descifrado queda en `doc_firma_accesos`.
 */
class DocMarcadoresService
{
    /** Permiso que habilita dibujar las firmas descifradas. */
    public const PERMISO_RENDER = 'aca_firmaRender';

    /** Marcadores de foto permitidos. */
    public const FOTOS = ['estudiante'];

    /** Nombre con que se imprime cada formato de plantilla de huella. */
    private const FORMATOS_DE_HUELLA = [
        'ISO_19794_2' => 'ISO/IEC 19794-2',
        'ANSI_378' => 'ANSI INCITS 378',
    ];

    /** Datos de quien firma que se pueden imprimir. */
    private const DATOS_DEL_FIRMANTE = ['nombre', 'documento', 'tipo_identificacion', 'cargo'];

    /** Ancho en píxeles con que se imprime una firma. */
    private const ANCHO_FIRMA = 220;

    /** Reconoce `{{ firma.x }}`, `{{ huella.x }}`, `{{ firma.x.nombre }}` y `{{ foto.estudiante }}`. */
    private const PATRON = '/\{\{\s*(firma|huella|foto)\.([a-z][a-z0-9_]*)(?:\.([a-z_]+))?\s*\}\}/';

    /**
     * @param  FirmasCifradoService  $cifrado  Descifrado de firmas.
     */
    public function __construct(private FirmasCifradoService $cifrado) {}

    /**
     * Marcadores gráficos usados en un contenido.
     *
     * @return array<int, array{tipo: string, clave: string, dato: string|null, marcador: string}>
     */
    public function marcadoresUsados(string $contenidoHtml): array
    {
        preg_match_all(self::PATRON, $contenidoHtml, $coincidencias, PREG_SET_ORDER);

        return array_map(fn (array $c) => [
            'tipo' => $c[1],
            'clave' => $c[2],
            'dato' => $c[3] ?? null,
            'marcador' => $c[0],
        ], $coincidencias);
    }

    /**
     * Errores de los marcadores gráficos de una plantilla: espacios de firma que no existen
     * en la versión, datos que no se pueden imprimir y fotos no disponibles.
     *
     * @return array<int, string>
     */
    public function erroresDeMarcadores(string $contenidoHtml, DocPlantilla $plantilla): array
    {
        $claves = $plantilla->firmas()->pluck('clave')->all();
        $errores = [];

        foreach ($this->marcadoresUsados($contenidoHtml) as $m) {
            if ($m['tipo'] === 'foto') {
                if (! in_array($m['clave'], self::FOTOS, true) || $m['dato'] !== null) {
                    $errores[] = "El marcador \"{$m['marcador']}\" no existe. Use {{ foto.estudiante }}.";
                }

                continue;
            }

            if (! in_array($m['clave'], $claves, true)) {
                $errores[] = "El marcador \"{$m['marcador']}\" usa un espacio de firma que esta versión no define.";
            } elseif ($m['dato'] !== null && ($m['tipo'] === 'huella' || ! in_array($m['dato'], self::DATOS_DEL_FIRMANTE, true))) {
                $errores[] = "El marcador \"{$m['marcador']}\" no es válido. Datos disponibles: ".implode(', ', self::DATOS_DEL_FIRMANTE).'.';
            }
        }

        return array_values(array_unique($errores));
    }

    /**
     * Sustituye los marcadores gráficos del contenido.
     *
     * @param  string  $contenidoHtml  Contenido con las variables ya resueltas.
     * @param  Model|null  $entidad  Matrícula del documento (con sus datos a la fecha de matrícula).
     * @param  User|null  $usuario  Quien imprime: sin permiso de render las firmas salen en blanco.
     */
    public function renderizar(string $contenidoHtml, DocPlantilla $plantilla, ?Model $entidad, ?User $usuario): string
    {
        if (! preg_match(self::PATRON, $contenidoHtml)) {
            return $contenidoHtml;
        }

        $espacios = $plantilla->firmas()->with('firmante')->get()->keyBy('clave');
        $capturas = $this->capturasActivas($plantilla, $entidad);
        $puedeVerFirmas = (bool) $usuario?->can(self::PERMISO_RENDER);

        return preg_replace_callback(self::PATRON, function (array $c) use ($espacios, $capturas, $entidad, $puedeVerFirmas, $usuario) {
            [$marcador, $tipo, $clave, $dato] = array_pad($c, 4, null);

            if ($tipo === 'foto') {
                return $this->foto($clave, $entidad);
            }

            $espacio = $espacios->get($clave);

            if (! $espacio) {
                return $marcador;
            }

            $captura = $espacio->rol === DocPlantillaFirma::ROL_FUNCIONARIO ? null : $capturas->get($clave);

            if ($dato !== null) {
                return e($this->datoDelFirmante($espacio, $dato, $entidad));
            }

            return $tipo === 'firma'
                ? $this->firma($espacio, $captura, $puedeVerFirmas, $usuario)
                : $this->sello($espacio, $captura);
        }, $contenidoHtml);
    }

    /**
     * Capturas vigentes del documento por espacio de firma.
     *
     * @return \Illuminate\Support\Collection<string, DocFirmaCapturada>
     */
    public function capturasActivas(DocPlantilla $plantilla, ?Model $entidad)
    {
        if (! $entidad) {
            return collect();
        }

        return DocFirmaCapturada::activas()
            ->where('entidad_type', $entidad->getMorphClass())
            ->where('entidad_id', $entidad->getKey())
            ->where('tipo_documento_id', $plantilla->tipo_documento_id)
            ->orderBy('id')
            ->get()
            ->keyBy('clave_firma');
    }

    /**
     * Datos impresos de quien firma un espacio.
     *
     * Un funcionario se imprime con los datos de su registro aprobado; el estudiante, el
     * acudiente y el contratante con los de la matrícula.
     */
    private function datoDelFirmante(DocPlantillaFirma $espacio, string $dato, ?Model $entidad): string
    {
        if ($espacio->rol === DocPlantillaFirma::ROL_FUNCIONARIO) {
            $firmante = $espacio->firmante;

            return match ($dato) {
                'nombre' => (string) $firmante?->nombre,
                'documento' => (string) $firmante?->documento,
                'tipo_identificacion' => (string) (Matricula::TIPOS_IDENTIFICACION[$firmante?->tipo_identificacion] ?? ''),
                'cargo' => (string) $firmante?->cargo,
                default => '',
            };
        }

        if (! $entidad instanceof Matricula) {
            return '';
        }

        $firmante = match ($espacio->rol) {
            DocPlantillaFirma::ROL_ESTUDIANTE => $this->datosDelEstudiante($entidad),
            DocPlantillaFirma::ROL_ACUDIENTE => $this->datosDelAcudiente($entidad),
            default => $entidad->es_menor ? $this->datosDelAcudiente($entidad) : $this->datosDelEstudiante($entidad),
        };

        return (string) ($firmante[$dato] ?? '');
    }

    /**
     * Datos del estudiante como firmante.
     *
     * @return array<string, string>
     */
    private function datosDelEstudiante(Matricula $matricula): array
    {
        return [
            'nombre' => (string) $matricula->estudiante?->name,
            'documento' => (string) $matricula->estudiante?->documento,
            'tipo_identificacion' => (string) $matricula->tipo_identificacion_texto,
            'cargo' => 'Estudiante',
        ];
    }

    /**
     * Datos del acudiente como firmante.
     *
     * @return array<string, string>
     */
    private function datosDelAcudiente(Matricula $matricula): array
    {
        return [
            'nombre' => (string) $matricula->nombre_contacto,
            'documento' => (string) $matricula->acudiente_documento,
            'tipo_identificacion' => (string) $matricula->acudiente_tipo_identificacion_texto,
            'cargo' => $matricula->acudiente_parentesco ? 'Acudiente ('.$matricula->acudiente_parentesco.')' : 'Acudiente',
        ];
    }

    /**
     * Firma de un espacio: dibujada desde sus trazos, o el recuadro en blanco para firmar a mano.
     */
    private function firma(DocPlantillaFirma $espacio, ?DocFirmaCapturada $captura, bool $puedeVer, ?User $usuario): string
    {
        $origen = $espacio->rol === DocPlantillaFirma::ROL_FUNCIONARIO ? $espacio->firmante : $captura;

        if (! $puedeVer || ! $origen || ! filled($origen->firma_codigo)) {
            return $this->recuadroDeFirma();
        }

        $trazos = json_decode($this->cifrado->descifrar($origen->firma_codigo), true);
        $this->auditar($origen, $usuario);

        return $this->imagenDeFirma($trazos);
    }

    /**
     * Sello de la huella de un espacio, o el recuadro vacío si no hay huella.
     *
     * Muestra el código corto del hash de la plantilla, el dedo, el formato y la fecha de
     * captura. No descifra nada: el sello no expone la plantilla biométrica.
     */
    private function sello(DocPlantillaFirma $espacio, ?DocFirmaCapturada $captura): string
    {
        $origen = $espacio->rol === DocPlantillaFirma::ROL_FUNCIONARIO ? $espacio->firmante : $captura;

        if (! $origen || ! $origen->huella_hash) {
            return '<span style="display:inline-block;width:72px;height:94px;border:1px solid #999;"></span>';
        }

        $fecha = $origen instanceof DocFirmaCapturada ? $origen->created_at->format('d/m/Y') : $origen->aprobado_at?->format('d/m/Y');

        return '<span style="display:inline-block;width:110px;border:1px solid #333;padding:3px;font-size:8px;line-height:1.3;text-align:center;">'
            .'HUELLA DIGITAL<br><strong style="font-size:10px;">'.e(strtoupper(substr($origen->huella_hash, 0, 10))).'</strong><br>'
            .e(ucfirst(str_replace('_', ' ', (string) $origen->huella_dedo))).'<br>'
            .e(self::FORMATOS_DE_HUELLA[$origen->huella_formato] ?? (string) $origen->huella_formato).($fecha ? '<br>'.e($fecha) : '')
            .'</span>';
    }

    /**
     * Recuadro en blanco con la línea de firma, para firmar a mano.
     */
    private function recuadroDeFirma(): string
    {
        return '<span style="display:inline-block;width:'.self::ANCHO_FIRMA.'px;height:60px;border-bottom:1px solid #555;"></span>';
    }

    /**
     * Imagen de la firma: un SVG vectorial dibujado con los trazos, embebido como data URI.
     * dompdf lo dibuja como vector, así que no pierde calidad al imprimir.
     *
     * @param  array<string, mixed>  $firma  Firma en el formato de la regla FirmaTrazos.
     */
    private function imagenDeFirma(array $firma): string
    {
        $ancho = (int) $firma['ancho'];
        $alto = (int) $firma['alto'];
        $trazado = '';

        foreach ($firma['trazos'] as $trazo) {
            if (count($trazo) === 1) {
                $trazado .= '<circle cx="'.round($trazo[0]['x'], 1).'" cy="'.round($trazo[0]['y'], 1).'" r="1.5" fill="#000"/>';

                continue;
            }

            $puntos = implode(' ', array_map(fn (array $p) => round($p['x'], 1).','.round($p['y'], 1), $trazo));
            $trazado .= '<polyline points="'.$puntos.'" fill="none" stroke="#000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>';
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$ancho.'" height="'.$alto.'" viewBox="0 0 '.$ancho.' '.$alto.'">'.$trazado.'</svg>';
        $altoImpreso = (int) round($alto * self::ANCHO_FIRMA / $ancho);

        return '<img src="data:image/svg+xml;base64,'.base64_encode($svg).'" alt="Firma" width="'.self::ANCHO_FIRMA.'" height="'.$altoImpreso
            .'" style="width:'.self::ANCHO_FIRMA.'px;height:'.$altoImpreso.'px;">';
    }

    /**
     * Foto de la matrícula embebida, porque dompdf no carga imágenes remotas.
     */
    private function foto(string $clave, ?Model $entidad): string
    {
        $vacia = '<span style="display:inline-block;width:72px;height:94px;border:1px solid #ccc;"></span>';

        if ($clave !== 'estudiante' || ! $entidad instanceof Matricula || ! $entidad->foto) {
            return $vacia;
        }

        $disco = Storage::disk('public');

        if (! $disco->exists($entidad->foto)) {
            return $vacia;
        }

        $mime = $disco->mimeType($entidad->foto) ?: 'image/jpeg';

        return '<img src="data:'.$mime.';base64,'.base64_encode($disco->get($entidad->foto)).'" alt="Foto" width="72" height="94" style="width:72px;height:94px;">';
    }

    /**
     * Deja constancia de que se descifró una firma.
     */
    private function auditar(Model $origen, ?User $usuario): void
    {
        DocFirmaAcceso::create([
            'origen_type' => $origen instanceof DocFirmante ? DocFirmante::class : DocFirmaCapturada::class,
            'origen_id' => $origen->getKey(),
            'usuario_id' => $usuario?->id,
            'accion' => 'render',
            'ip' => request()?->ip(),
        ]);
    }
}
