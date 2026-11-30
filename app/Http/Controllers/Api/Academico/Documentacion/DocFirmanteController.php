<?php

namespace App\Http\Controllers\Api\Academico\Documentacion;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Academico\Documentacion\StoreDocFirmanteRequest;
use App\Http\Requests\Api\Academico\Documentacion\UpdateDocFirmanteRequest;
use App\Http\Resources\Api\Academico\Documentacion\DocFirmanteResource;
use App\Models\Academico\Documentacion\DocFirmante;
use App\Models\Academico\Documentacion\DocPlantillaFirma;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Controlador del listado de firmantes aprobados del instituto.
 *
 * Son las personas (representante legal, profesores…) cuyo nombre, documento, cargo y firma
 * se imprimen en los documentos. Al armar una plantilla solo se puede elegir uno aprobado.
 * Flujo En Proceso → Aprobado → Inactivo; un firmante aprobado no se modifica: se crea uno
 * nuevo que lo reemplaza. La firma y la huella se guardan cifradas y la API nunca las devuelve.
 */
class DocFirmanteController extends Controller
{
    /**
     * Registra los middlewares de permisos del módulo.
     */
    public function __construct()
    {
        $this->middleware('permission:aca_docFirmantes')->only(['index', 'show', 'filters']);
        $this->middleware('permission:aca_docFirmanteCrear')->only(['store', 'reemplazar']);
        $this->middleware('permission:aca_docFirmanteEditar')->only(['update']);
        $this->middleware('permission:aca_docFirmanteAprobar')->only(['aprobar']);
        $this->middleware('permission:aca_docFirmanteInactivar')->only(['inactivar', 'destroy', 'restore', 'trashed']);
    }

    /**
     * Lista paginada de firmantes con filtros opcionales (search, status).
     */
    public function index(Request $request): JsonResponse
    {
        $firmantes = DocFirmante::withFilters($request->only(['search', 'status']))
            ->withSorting($request->get('sort_by'), $request->get('sort_direction'))
            ->paginate($request->get('per_page', 15));

        return $this->paginada($firmantes);
    }

    /**
     * Registra un firmante En Proceso. La firma y la huella son opcionales y se guardan cifradas.
     */
    public function store(StoreDocFirmanteRequest $request): JsonResponse
    {
        $firmante = new DocFirmante($request->safe()->only(['nombre', 'tipo_identificacion', 'documento', 'cargo', 'user_id']));
        $firmante->status = DocFirmante::STATUS_EN_PROCESO;
        $this->guardarFirmaYHuella($firmante, $request);
        $firmante->save();

        return response()->json([
            'message' => 'Firmante registrado exitosamente.',
            'data' => new DocFirmanteResource($firmante),
        ], 201);
    }

    /**
     * Muestra un firmante.
     */
    public function show(DocFirmante $firmante): JsonResponse
    {
        return response()->json(['data' => new DocFirmanteResource($firmante)]);
    }

    /**
     * Modifica un firmante En Proceso. Uno aprobado no se modifica: se reemplaza.
     */
    public function update(UpdateDocFirmanteRequest $request, DocFirmante $firmante): JsonResponse
    {
        if ($firmante->status !== DocFirmante::STATUS_EN_PROCESO) {
            return response()->json([
                'message' => 'Solo se pueden modificar firmantes en estado "En Proceso". Para cambiar uno aprobado cree un reemplazo.',
            ], 422);
        }

        $firmante->fill($request->safe()->only(['nombre', 'tipo_identificacion', 'documento', 'cargo', 'user_id']));
        $this->guardarFirmaYHuella($firmante, $request);
        $firmante->save();

        return response()->json([
            'message' => 'Firmante actualizado exitosamente.',
            'data' => new DocFirmanteResource($firmante),
        ]);
    }

    /**
     * Aprueba un firmante En Proceso. Desde entonces se puede elegir en las plantillas y ya no
     * se modifica. Si reemplaza a otro, ese pasa a Inactivo (las plantillas viejas lo conservan).
     */
    public function aprobar(Request $request, DocFirmante $firmante): JsonResponse
    {
        if ($firmante->status !== DocFirmante::STATUS_EN_PROCESO) {
            return response()->json(['message' => 'Solo se pueden aprobar firmantes en estado "En Proceso".'], 422);
        }

        DB::transaction(function () use ($request, $firmante) {
            $firmante->update([
                'status' => DocFirmante::STATUS_APROBADO,
                'aprobado_por' => $request->user()?->id,
                'aprobado_at' => now(),
            ]);

            if ($firmante->reemplaza_id) {
                DocFirmante::whereKey($firmante->reemplaza_id)
                    ->where('status', DocFirmante::STATUS_APROBADO)
                    ->update(['status' => DocFirmante::STATUS_INACTIVO]);
            }
        });

        return response()->json([
            'message' => 'Firmante aprobado exitosamente.',
            'data' => new DocFirmanteResource($firmante->fresh()),
        ]);
    }

    /**
     * Inactiva un firmante aprobado: deja de poder elegirse en plantillas nuevas, pero las
     * ya firmadas con él siguen mostrándolo.
     */
    public function inactivar(DocFirmante $firmante): JsonResponse
    {
        if ($firmante->status !== DocFirmante::STATUS_APROBADO) {
            return response()->json(['message' => 'Solo se pueden inactivar firmantes aprobados.'], 422);
        }

        $firmante->update(['status' => DocFirmante::STATUS_INACTIVO]);

        return response()->json([
            'message' => 'Firmante inactivado exitosamente.',
            'data' => new DocFirmanteResource($firmante->fresh()),
        ]);
    }

    /**
     * Crea un firmante En Proceso que reemplaza a uno aprobado, con sus mismos datos (y la
     * firma y huella cifradas) para corregir lo que cambió: el cargo, la firma, etc.
     */
    public function reemplazar(DocFirmante $firmante): JsonResponse
    {
        if ($firmante->status !== DocFirmante::STATUS_APROBADO) {
            return response()->json(['message' => 'Solo se puede reemplazar un firmante aprobado.'], 422);
        }

        $nuevo = $firmante->replicate([
            'status', 'aprobado_por', 'aprobado_at', 'reemplaza_id', 'created_at', 'updated_at',
        ]);
        $nuevo->firma_codigo = $firmante->firma_codigo;
        $nuevo->huella_codigo = $firmante->huella_codigo;
        $nuevo->status = DocFirmante::STATUS_EN_PROCESO;
        $nuevo->reemplaza_id = $firmante->id;
        $nuevo->save();

        return response()->json([
            'message' => 'Reemplazo creado. Modifíquelo y apruébelo para que sustituya al firmante actual.',
            'data' => new DocFirmanteResource($nuevo),
        ], 201);
    }

    /**
     * Elimina (soft delete) un firmante En Proceso. Los aprobados e inactivos no se eliminan:
     * respaldan documentos ya firmados.
     */
    public function destroy(DocFirmante $firmante): JsonResponse
    {
        if ($firmante->status !== DocFirmante::STATUS_EN_PROCESO) {
            return response()->json([
                'message' => 'Solo se pueden eliminar firmantes en estado "En Proceso". Los aprobados se inactivan.',
            ], 422);
        }

        $firmante->delete();

        return response()->json(['message' => 'Firmante eliminado exitosamente.']);
    }

    /**
     * Restaura un firmante eliminado.
     */
    public function restore(int $id): JsonResponse
    {
        $firmante = DocFirmante::onlyTrashed()->findOrFail($id);
        $firmante->restore();

        return response()->json([
            'message' => 'Firmante restaurado exitosamente.',
            'data' => new DocFirmanteResource($firmante),
        ]);
    }

    /**
     * Lista los firmantes eliminados.
     */
    public function trashed(Request $request): JsonResponse
    {
        $firmantes = DocFirmante::onlyTrashed()
            ->withFilters($request->only(['search', 'status']))
            ->withSorting($request->get('sort_by'), $request->get('sort_direction'))
            ->paginate($request->get('per_page', 15));

        return $this->paginada($firmantes);
    }

    /**
     * Opciones de filtros: estados de un firmante y roles de un espacio de firma.
     */
    public function filters(): JsonResponse
    {
        return response()->json([
            'data' => [
                'status' => DocFirmante::getStatusOptions(),
                'roles' => DocPlantillaFirma::ROLES,
                'formatos_huella' => config('firmas.formatos_huella'),
                'dedos' => config('firmas.dedos'),
            ],
        ]);
    }

    /**
     * Guarda en el firmante la firma y la huella que llegaron en la petición.
     *
     * Solo toca lo que se envió: un campo ausente se conserva y uno enviado en nulo se quita.
     */
    private function guardarFirmaYHuella(DocFirmante $firmante, Request $request): void
    {
        if ($request->has('firma')) {
            $firmante->fijarFirma($request->input('firma'));
        }

        if ($request->has('huella')) {
            $firmante->fijarHuella($request->input('huella'));
        }
    }

    /**
     * Arma la respuesta paginada con el envoltorio data/meta del módulo.
     */
    private function paginada($firmantes): JsonResponse
    {
        return response()->json([
            'data' => DocFirmanteResource::collection($firmantes),
            'meta' => [
                'current_page' => $firmantes->currentPage(),
                'last_page' => $firmantes->lastPage(),
                'per_page' => $firmantes->perPage(),
                'total' => $firmantes->total(),
                'from' => $firmantes->firstItem(),
                'to' => $firmantes->lastItem(),
            ],
        ]);
    }
}
