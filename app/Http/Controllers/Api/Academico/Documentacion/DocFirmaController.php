<?php

namespace App\Http\Controllers\Api\Academico\Documentacion;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Academico\Documentacion\CapturarDocFirmaRequest;
use App\Http\Resources\Api\Academico\Documentacion\DocFirmaCapturadaResource;
use App\Models\Academico\Documentacion\DocFirmaCapturada;
use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\Academico\Matricula;
use App\Services\Academico\Documentacion\DocFirmaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controlador de la captura de firmas y huellas de los documentos de matrícula.
 *
 * La tableta de firma y el lector de huellas entregan códigos (trazos y plantilla de
 * minucias), que se guardan cifrados. La API nunca los devuelve: solo informa si el espacio
 * está firmado, cuándo y quién lo capturó. El contenido se descifra únicamente al imprimir el
 * documento, para quien tenga el permiso `aca_firmaRender`.
 */
class DocFirmaController extends Controller
{
    /**
     * Registra los middlewares de permisos del módulo.
     *
     * @param  DocFirmaService  $firmas  Captura, revocación y estado de las firmas.
     */
    public function __construct(private DocFirmaService $firmas)
    {
        $this->middleware('permission:aca_documentos')->only(['estado']);
        $this->middleware('permission:aca_firmaCapturar')->only(['store']);
        $this->middleware('permission:aca_firmaRevocar')->only(['destroy']);
    }

    /**
     * Estado de las firmas de un documento de una matrícula (`tipo_documento_id`, `entidad_id`).
     *
     * Por cada espacio de firma de la versión vigente a la fecha de la matrícula informa quién
     * firma, si está firmado y, en los capturados, si el contenido sigue siendo el que se firmó
     * (`contenido_vigente`). Un espacio `acudiente` no es requerido si el estudiante es mayor de edad.
     */
    public function estado(Request $request): JsonResponse
    {
        $request->validate([
            'tipo_documento_id' => 'required|integer|exists:doc_tipos_documento,id',
            'entidad_id' => 'required|integer|exists:matriculas,id',
        ]);

        return response()->json([
            'data' => $this->firmas->estado(
                DocTipoDocumento::findOrFail($request->integer('tipo_documento_id')),
                Matricula::findOrFail($request->integer('entidad_id'))
            ),
        ]);
    }

    /**
     * Captura la firma y/o la huella de un espacio de un documento de matrícula.
     *
     * Volver a capturar el mismo espacio revoca la captura anterior. La huella exige que el
     * contratante ya haya firmado la autorización de tratamiento de datos.
     */
    public function store(CapturarDocFirmaRequest $request): JsonResponse
    {
        $captura = $this->firmas->capturar(
            DocTipoDocumento::findOrFail($request->integer('tipo_documento_id')),
            Matricula::findOrFail($request->integer('entidad_id')),
            $request->string('clave')->toString(),
            $request->input('firma'),
            $request->input('huella'),
            $request->user(),
            [
                'dispositivo_firma' => $request->input('dispositivo_firma'),
                'dispositivo_huella' => $request->input('dispositivo_huella'),
                'ip' => $request->ip(),
            ]
        );

        return response()->json([
            'message' => 'Firma capturada exitosamente.',
            'data' => new DocFirmaCapturadaResource($captura),
        ], 201);
    }

    /**
     * Revoca una captura: el espacio vuelve a quedar por firmar. La fila se conserva como historial.
     */
    public function destroy(Request $request, DocFirmaCapturada $firma): JsonResponse
    {
        return response()->json([
            'message' => 'Firma revocada exitosamente.',
            'data' => new DocFirmaCapturadaResource($this->firmas->revocar($firma, $request->user())),
        ]);
    }
}
