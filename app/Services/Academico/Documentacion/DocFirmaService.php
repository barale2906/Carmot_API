<?php

namespace App\Services\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocFirmaCapturada;
use App\Models\Academico\Documentacion\DocPlantillaFirma;
use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\Academico\Matricula;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Servicio DocFirmaService
 *
 * Captura, revoca y consulta las firmas y huellas de los documentos de matrícula.
 *
 * Reglas:
 *  - Quien firma cada espacio lo define la plantilla; aquí solo se capturan los de rol
 *    estudiante, acudiente o contratante. Los de funcionario salen del listado de firmantes.
 *  - `contratante` es el estudiante si es mayor de edad y su acudiente si es menor, y así
 *    queda registrado en la captura.
 *  - Volver a capturar un espacio revoca la captura anterior, que queda como historial.
 *  - La huella es un dato biométrico: solo se acepta si el contratante ya firmó la
 *    autorización de tratamiento de datos vigente a la fecha de la matrícula.
 *  - Cada captura guarda el SHA-256 del contenido firmado para detectar cambios posteriores.
 *  - Firma y huella se cifran con `FirmasCifradoService`; nunca se guardan imágenes.
 */
class DocFirmaService
{
    /**
     * @param  DocGeneracionService  $generacion  Resolución de la plantilla vigente y huella del contenido.
     * @param  FirmasCifradoService  $cifrado  Cifrado de firmas y huellas.
     * @param  DocMarcadoresService  $marcadores  Capturas vigentes de un documento.
     */
    public function __construct(
        private DocGeneracionService $generacion,
        private FirmasCifradoService $cifrado,
        private DocMarcadoresService $marcadores
    ) {}

    /**
     * Captura la firma y/o la huella de un espacio de un documento de matrícula.
     *
     * @param  array<string, mixed>|null  $firma  Trazos de la firma (regla FirmaTrazos).
     * @param  array{codigo: string, formato: string, dedo: string}|null  $huella  Plantilla de huella.
     * @param  array{dispositivo_firma?: string|null, dispositivo_huella?: string|null, ip?: string|null}  $trazabilidad
     *
     * @throws ValidationException Si el espacio no existe o no se puede capturar.
     */
    public function capturar(
        DocTipoDocumento $tipoDocumento,
        Matricula $matricula,
        string $clave,
        ?array $firma,
        ?array $huella,
        ?User $usuario,
        array $trazabilidad = []
    ): DocFirmaCapturada {
        $plantilla = $this->generacion->resolverVigencia($tipoDocumento, $matricula)['plantilla'];

        if (! $plantilla) {
            $this->rechazar('tipo_documento_id', 'No hay una versión vigente de este documento para la fecha de la matrícula.');
        }

        $espacio = $plantilla->firmas()->where('clave', $clave)->first();

        if (! $espacio) {
            $this->rechazar('clave', 'El documento no tiene un espacio de firma con esa clave.');
        }

        if ($espacio->rol === DocPlantillaFirma::ROL_FUNCIONARIO) {
            $this->rechazar('clave', 'La firma de un funcionario se define en la plantilla, no se captura al matricular.');
        }

        if ($firma === null && $huella === null) {
            $this->rechazar('firma', 'Envíe la firma, la huella o ambas.');
        }

        if ($huella !== null && ! $espacio->con_huella) {
            $this->rechazar('huella', 'Este espacio de firma no lleva huella.');
        }

        if ($espacio->rol === DocPlantillaFirma::ROL_ACUDIENTE && ! $matricula->es_menor) {
            $this->rechazar('clave', 'El estudiante es mayor de edad el día de la matrícula: no tiene acudiente que firme.');
        }

        $rol = $this->rolEfectivo($espacio, $matricula);
        $consentimiento = null;

        if ($huella !== null && $tipoDocumento->codigo !== DocTipoDocumento::CODIGO_AUTORIZACION_DATOS) {
            $consentimiento = $this->consentimientoVigente($matricula);

            if (! $consentimiento) {
                $this->rechazar('huella', 'Falta la autorización de tratamiento de datos personales y biométricos firmada: sin ella no se puede capturar la huella.');
            }
        }

        $hash = $this->generacion->hashDelContenido($plantilla, $matricula);

        return DB::transaction(function () use ($tipoDocumento, $plantilla, $matricula, $espacio, $rol, $firma, $huella, $consentimiento, $usuario, $trazabilidad, $hash) {
            DocFirmaCapturada::activas()
                ->where('entidad_type', $matricula->getMorphClass())
                ->where('entidad_id', $matricula->getKey())
                ->where('tipo_documento_id', $tipoDocumento->id)
                ->where('clave_firma', $espacio->clave)
                ->update(['revocada_at' => now(), 'revocada_por' => $usuario?->id]);

            return DocFirmaCapturada::create([
                'entidad_type' => $matricula->getMorphClass(),
                'entidad_id' => $matricula->getKey(),
                'tipo_documento_id' => $tipoDocumento->id,
                'plantilla_id' => $plantilla->id,
                'clave_firma' => $espacio->clave,
                'rol' => $rol,
                'firma_codigo' => $firma === null ? null : $this->cifrado->cifrar(json_encode($firma, JSON_UNESCAPED_UNICODE)),
                'huella_codigo' => $huella === null ? null : $this->cifrado->cifrar($huella['codigo']),
                'huella_hash' => $huella === null ? null : $this->cifrado->resumen($huella['codigo']),
                'huella_formato' => $huella['formato'] ?? null,
                'huella_dedo' => $huella['dedo'] ?? null,
                'hash_contenido' => $hash,
                'consentimiento_id' => $consentimiento?->id,
                'dispositivo_firma' => $trazabilidad['dispositivo_firma'] ?? null,
                'dispositivo_huella' => $trazabilidad['dispositivo_huella'] ?? null,
                'ip' => $trazabilidad['ip'] ?? null,
                'capturado_por' => $usuario?->id,
            ]);
        });
    }

    /**
     * Revoca una captura: deja de aparecer en el documento y el espacio queda por firmar.
     * La fila se conserva como historial.
     *
     * @throws ValidationException Si ya estaba revocada.
     */
    public function revocar(DocFirmaCapturada $captura, ?User $usuario): DocFirmaCapturada
    {
        if ($captura->revocada_at) {
            $this->rechazar('firma', 'La firma ya estaba revocada.');
        }

        $captura->update(['revocada_at' => now(), 'revocada_por' => $usuario?->id]);

        return $captura;
    }

    /**
     * Estado de las firmas de un documento de una matrícula: por cada espacio, quién firma,
     * si está firmado y si el contenido sigue siendo el que se firmó.
     *
     * @return array{plantilla_id: int|null, version: int|null, hash_actual: string|null, firmas: array<int, array<string, mixed>>}
     */
    public function estado(DocTipoDocumento $tipoDocumento, Matricula $matricula): array
    {
        $plantilla = $this->generacion->resolverVigencia($tipoDocumento, $matricula)['plantilla'];

        if (! $plantilla) {
            return ['plantilla_id' => null, 'version' => null, 'hash_actual' => null, 'firmas' => []];
        }

        $capturas = $this->marcadores->capturasActivas($plantilla, $matricula);
        $hashActual = $capturas->isEmpty() ? null : $this->generacion->hashDelContenido($plantilla, $matricula);

        $firmas = $plantilla->firmas()->with('firmante')->get()->map(function (DocPlantillaFirma $espacio) use ($capturas, $hashActual, $matricula) {
            $captura = $espacio->rol === DocPlantillaFirma::ROL_FUNCIONARIO ? null : $capturas->get($espacio->clave);

            return [
                'clave' => $espacio->clave,
                'etiqueta' => $espacio->etiqueta,
                'rol' => $espacio->rol,
                'con_huella' => $espacio->con_huella,
                'requerida' => $espacio->rol !== DocPlantillaFirma::ROL_ACUDIENTE || $matricula->es_menor,
                'firmado' => $espacio->rol === DocPlantillaFirma::ROL_FUNCIONARIO ? (bool) $espacio->firmante?->tiene_firma : $captura !== null,
                'captura' => $captura ? [
                    'id' => $captura->id,
                    'rol' => $captura->rol,
                    'con_firma' => $captura->tiene_firma,
                    'con_huella' => $captura->tiene_huella,
                    'capturado_at' => $captura->created_at->toDateTimeString(),
                    'capturado_por' => $captura->capturado_por,
                    'contenido_vigente' => hash_equals($captura->hash_contenido, (string) $hashActual),
                ] : null,
            ];
        })->all();

        return [
            'plantilla_id' => $plantilla->id,
            'version' => $plantilla->version,
            'hash_actual' => $hashActual,
            'firmas' => $firmas,
        ];
    }

    /**
     * Rol con que se registra la captura. En `contratante` firma el estudiante si es mayor de
     * edad el día de la matrícula y su acudiente si es menor.
     */
    private function rolEfectivo(DocPlantillaFirma $espacio, Matricula $matricula): string
    {
        if ($espacio->rol === DocPlantillaFirma::ROL_CONTRATANTE) {
            return $matricula->es_menor ? DocPlantillaFirma::ROL_ACUDIENTE : DocPlantillaFirma::ROL_ESTUDIANTE;
        }

        return $espacio->rol;
    }

    /**
     * Autorización de tratamiento de datos firmada por el contratante de la matrícula, de la
     * versión vigente a la fecha de la matrícula. Null si no existe la plantilla o no está firmada.
     */
    private function consentimientoVigente(Matricula $matricula): ?DocFirmaCapturada
    {
        $tipo = DocTipoDocumento::where('codigo', DocTipoDocumento::CODIGO_AUTORIZACION_DATOS)->first();
        $plantilla = $tipo ? $this->generacion->resolverVigencia($tipo, $matricula)['plantilla'] : null;

        if (! $plantilla) {
            return null;
        }

        return DocFirmaCapturada::activas()
            ->where('entidad_type', $matricula->getMorphClass())
            ->where('entidad_id', $matricula->getKey())
            ->where('tipo_documento_id', $tipo->id)
            ->where('plantilla_id', $plantilla->id)
            ->where('rol', $matricula->es_menor ? DocPlantillaFirma::ROL_ACUDIENTE : DocPlantillaFirma::ROL_ESTUDIANTE)
            ->whereNotNull('firma_codigo')
            ->latest('id')
            ->first();
    }

    /**
     * Rechaza la operación con un error de validación sobre un campo.
     *
     * @throws ValidationException
     */
    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => [$mensaje]]);
    }
}
