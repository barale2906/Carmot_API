<?php

namespace App\Services\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocDocumento;
use App\Models\Academico\Documentacion\DocPlantilla;
use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\Academico\Matricula;
use App\Models\User;
use App\Services\DatosALaFechaService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Servicio DocGeneracionService
 *
 * Arma el contenido de un documento en el momento en que se pide, resolviendo la
 * plantilla aplicable, las variables y los bloques contra los datos actuales del
 * registro. Nada del contenido se almacena.
 *
 * Para los documentos que conforman la matrícula la plantilla aplicable es la que
 * estaba vigente en la fecha de esa matrícula, así que reimprimir un contrato
 * devuelve siempre las condiciones bajo las que se firmó, aunque hoy rija otra
 * versión. Para los demás se usa la plantilla vigente hoy.
 */
class DocGeneracionService
{
    /**
     * @param  DocPlantillaVersionResolverService  $versiones  Resolución de la versión aplicable.
     * @param  DocVariableResolverService  $variables  Resolución y sustitución de variables.
     * @param  DocBloqueRenderService  $bloques  Impresión de los bloques de consulta.
     * @param  DatosALaFechaService  $datosALaFecha  Reconstrucción de los datos al día de la matrícula.
     * @param  DocMarcadoresService  $marcadores  Impresión de firmas, huellas y foto.
     */
    public function __construct(
        private DocPlantillaVersionResolverService $versiones,
        private DocVariableResolverService $variables,
        private DocBloqueRenderService $bloques,
        private DatosALaFechaService $datosALaFecha,
        private DocMarcadoresService $marcadores
    ) {}

    /**
     * Carga el registro asociado a un tipo de documento.
     */
    public function resolverEntidad(DocTipoDocumento $tipoDocumento, ?int $entidadId): ?Model
    {
        if (! $tipoDocumento->entidad_type || ! $entidadId) {
            return null;
        }

        return $tipoDocumento->entidad_type::find($entidadId);
    }

    /**
     * Determina la versión de plantilla aplicable y la fecha con que se resolvió.
     *
     * @return array{plantilla: DocPlantilla|null, fecha_referencia: Carbon|null}
     */
    public function resolverVigencia(DocTipoDocumento $tipoDocumento, ?Model $entidad): array
    {
        $fechaReferencia = $this->versiones->fechaReferencia($tipoDocumento, $entidad);

        return [
            'plantilla' => $this->versiones->resolver($tipoDocumento, $fechaReferencia),
            'fecha_referencia' => $fechaReferencia,
        ];
    }

    /**
     * Arma el contenido del documento con los datos del registro.
     *
     * En los documentos que conforman la matrícula las variables se resuelven con los
     * datos tal como estaban el día de la matrícula (ver `DatosALaFechaService`), así
     * que una corrección posterior de la dirección, un traslado o el cambio de nombre
     * del curso no alteran lo que se firmó. Los bloques de consulta (recibos, estado de
     * cuenta) sí leen el estado actual.
     *
     * Orden: variables y condicionales, luego firmas, huellas y foto, y al final los bloques
     * (los marcadores de bloque no son claves del catálogo y los pasos anteriores los dejan
     * intactos). Si el documento ya tiene firmas capturadas y su contenido cambió desde
     * entonces, se antepone un aviso.
     *
     * @return string HTML del documento, listo para mostrar o convertir a PDF.
     */
    public function renderizar(DocPlantilla $plantilla, ?Model $entidad, ?User $usuario): string
    {
        [$contenido, $datos] = $this->contenidoConVariables($plantilla, $entidad, $usuario);

        $contenido = $this->marcadores->renderizar($contenido, $plantilla, $datos, $usuario);
        $contenido = $this->bloques->renderizar($contenido, $plantilla, $entidad);

        return $this->avisoDeCambios($plantilla, $entidad).$contenido;
    }

    /**
     * Huella SHA-256 del contenido que se firma.
     *
     * Se calcula sobre el texto con las variables ya resueltas, sin lo que cambia en cada
     * impresión (fecha del documento de tipos que no son de matrícula, usuario que imprime)
     * y sin los bloques de consulta ni las firmas. Al capturar una firma se guarda este
     * código; al reimprimir se recalcula y, si ya no coincide, el documento se marca.
     */
    public function hashDelContenido(DocPlantilla $plantilla, ?Model $entidad): string
    {
        [$contenido] = $this->contenidoConVariables($plantilla, $entidad, null, true);

        return hash('sha256', $contenido);
    }

    /**
     * Sustituye variables y condicionales de la plantilla.
     *
     * @param  bool  $paraHash  Deja en blanco lo propio de cada impresión (fecha y usuario).
     * @return array{0: string, 1: Model|null} El contenido y la entidad con sus datos a la fecha.
     */
    private function contenidoConVariables(DocPlantilla $plantilla, ?Model $entidad, ?User $usuario, bool $paraHash = false): array
    {
        $plantilla->loadMissing('tipoDocumento');

        $claves = $plantilla->tipoDocumento->clavesHabilitadas();
        $corte = $plantilla->tipoDocumento->conforma_matricula ? $this->datosALaFecha->corteDe($entidad) : null;
        $datos = $corte
            ? $this->datosALaFecha->rebobinar($entidad, $corte, $this->rutasDeLasVariables($claves, $entidad))
            : $entidad;

        $valores = $this->variables->resolver(
            $claves,
            $datos,
            $this->contexto($plantilla, $usuario, $datos, $corte, $paraHash)
        );

        return [$this->variables->renderizar($plantilla->contenido_html, $valores), $datos];
    }

    /**
     * Aviso que se antepone al documento cuando su contenido cambió después de firmarse.
     */
    private function avisoDeCambios(DocPlantilla $plantilla, ?Model $entidad): string
    {
        $capturas = $this->marcadores->capturasActivas($plantilla, $entidad);

        if ($capturas->isEmpty()) {
            return '';
        }

        $actual = $this->hashDelContenido($plantilla, $entidad);

        if ($capturas->every(fn ($captura) => hash_equals($captura->hash_contenido, $actual))) {
            return '';
        }

        return '<div style="border:2px solid #b00020;color:#b00020;padding:6px;margin-bottom:10px;font-weight:bold;text-align:center;">'
            .'ATENCIÓN: el contenido de este documento fue modificado después de ser firmado.</div>';
    }

    /**
     * Rutas que leen las variables de la entidad, más las relaciones que sus accessors
     * consultan por dentro: de ellas depende qué relaciones se reconstruyen a la fecha.
     *
     * @param  array<int, string>  $claves  Claves habilitadas del tipo de documento.
     * @return array<int, string>
     */
    private function rutasDeLasVariables(array $claves, Model $entidad): array
    {
        $definiciones = $this->variables->definiciones(get_class($entidad));
        $rutas = [];

        foreach ($claves as $clave) {
            if (isset($definiciones[$clave])) {
                $rutas[] = $definiciones[$clave]['origen'] ?? $clave;
            }
        }

        return array_merge($rutas, $entidad instanceof Matricula ? Matricula::RELACIONES_DE_ACCESORES : []);
    }

    /**
     * Registra en la bitácora que se imprimió un documento.
     *
     * Guarda solo el rastro de la impresión, no su contenido: quién la hizo,
     * cuándo, de qué tipo, para qué registro y con qué versión de plantilla.
     */
    public function registrarEmision(
        DocTipoDocumento $tipoDocumento,
        DocPlantilla $plantilla,
        ?Model $entidad,
        ?Carbon $fechaReferencia,
        ?User $usuario
    ): DocDocumento {
        return DocDocumento::create([
            'tipo_documento_id' => $tipoDocumento->id,
            'plantilla_id' => $plantilla->id,
            'entidad_type' => $entidad ? get_class($entidad) : null,
            'entidad_id' => $entidad?->getKey(),
            'origen' => DocDocumento::ORIGEN_GENERADO,
            'fecha_referencia' => $fechaReferencia,
            'generado_por' => $usuario?->id,
        ]);
    }

    /**
     * Genera de una vez todos los documentos que conforman una matrícula.
     *
     * Se usa al terminar de registrar la matrícula, antes de pasar a los recibos de
     * pago. Toma los tipos activos asociados a matrícula que la conforman, arma
     * cada uno con la plantilla vigente a la fecha de la matrícula y deja su rastro
     * en la bitácora. Los tipos sin una versión vigente para esa fecha no se
     * generan: se devuelven aparte para que se puedan advertir.
     *
     * @return array{
     *     documentos: array<int, array<string, mixed>>,
     *     sin_plantilla: array<int, array{tipo_documento_id: int, codigo: string, nombre: string}>
     * }
     */
    public function generarDocumentosMatricula(Matricula $matricula, ?User $usuario): array
    {
        $tipos = DocTipoDocumento::active()
            ->where('entidad_type', Matricula::class)
            ->where('conforma_matricula', true)
            ->orderByRaw('codigo = ? desc', [DocTipoDocumento::CODIGO_HOJA_MATRICULA])
            ->orderBy('nombre')
            ->get();

        $documentos = [];
        $sinPlantilla = [];

        foreach ($tipos as $tipoDocumento) {
            $vigencia = $this->resolverVigencia($tipoDocumento, $matricula);

            if (! $vigencia['plantilla']) {
                $sinPlantilla[] = [
                    'tipo_documento_id' => $tipoDocumento->id,
                    'codigo' => $tipoDocumento->codigo,
                    'nombre' => $tipoDocumento->nombre,
                ];

                continue;
            }

            $contenido = $this->renderizar($vigencia['plantilla'], $matricula, $usuario);
            $emision = $this->registrarEmision(
                $tipoDocumento,
                $vigencia['plantilla'],
                $matricula,
                $vigencia['fecha_referencia'],
                $usuario
            );

            $documentos[] = [
                'emision_id' => $emision->id,
                'tipo_documento_id' => $tipoDocumento->id,
                'codigo' => $tipoDocumento->codigo,
                'tipo_documento' => $tipoDocumento->nombre,
                'titulo' => $vigencia['plantilla']->tituloImpreso(),
                'plantilla_id' => $vigencia['plantilla']->id,
                'version' => $vigencia['plantilla']->version,
                'fecha_referencia' => $vigencia['fecha_referencia']?->toDateString(),
                'contenido' => $contenido,
            ];
        }

        return [
            'documentos' => $documentos,
            'sin_plantilla' => $sinPlantilla,
        ];
    }

    /**
     * Construye el contexto de las variables globales del documento.
     *
     * Los datos del instituto llevan la dirección y el teléfono de la sede del registro.
     * Con fecha de corte (documentos de matrícula) el instituto y la fecha del documento
     * son los del día de la matrícula; sin ella, los de hoy.
     *
     * @param  bool  $paraHash  Deja en blanco la fecha y el usuario, que cambian en cada impresión.
     * @return array<string, mixed>
     */
    private function contexto(DocPlantilla $plantilla, ?User $usuario, ?Model $entidad = null, ?Carbon $corte = null, bool $paraHash = false): array
    {
        $fecha = $paraHash ? '' : ($corte ?? Carbon::today())->toDateString();

        return [
            'documento' => [
                'fecha' => $fecha,
                'fecha_larga' => $fecha,
                'tipo' => $plantilla->tituloImpreso(),
            ],
            'usuario' => [
                'nombre' => $paraHash ? '' : $usuario?->name,
            ],
            'instituto' => app(DatosInstitutoService::class)->paraEntidad($entidad, $corte),
        ];
    }
}
