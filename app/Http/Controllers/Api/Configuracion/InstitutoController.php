<?php

namespace App\Http\Controllers\Api\Configuracion;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Configuracion\StoreInstitutoRequest;
use App\Http\Requests\Api\Configuracion\UpdateInstitutoRequest;
use App\Http\Resources\Api\Configuracion\InstitutoResource;
use App\Models\Configuracion\Instituto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controlador de los datos institucionales.
 *
 * Administra el CRUD del instituto (razón social, NIT, domicilio, licencia) que se
 * imprime en los documentos legales. Solo un instituto está activo a la vez. No hay
 * eliminación permanente: sus datos respaldan documentos legales ya emitidos.
 */
class InstitutoController extends Controller
{
    /**
     * Registra los middlewares de autenticación y permisos del módulo.
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum');
        $this->middleware('permission:co_institutos')->only(['index', 'show', 'vigente', 'filters']);
        $this->middleware('permission:co_institutosCrear')->only(['store']);
        $this->middleware('permission:co_institutosEditar')->only(['update']);
        $this->middleware('permission:co_institutosInactivar')->only(['destroy', 'restore', 'trashed']);
    }

    /**
     * Muestra una lista paginada de institutos con filtros y ordenamiento.
     */
    public function index(Request $request): JsonResponse
    {
        $institutos = Instituto::with('poblacion')
            ->withFilters($request->only(['search', 'status']))
            ->withSorting($request->get('sort_by'), $request->get('sort_direction'))
            ->paginate($request->get('per_page', 15));

        return $this->paginada($institutos);
    }

    /**
     * Devuelve el instituto activo, el que alimenta los documentos.
     */
    public function vigente(): JsonResponse
    {
        $instituto = Instituto::vigente()->with('poblacion')->latest('id')->first();

        return response()->json([
            'data' => $instituto ? new InstitutoResource($instituto) : null,
        ]);
    }

    /**
     * Almacena un nuevo instituto. Si queda activo, desactiva el anterior.
     */
    public function store(StoreInstitutoRequest $request): JsonResponse
    {
        $instituto = Instituto::create($request->validated() + ['status' => 1]);

        return response()->json([
            'message' => 'Instituto creado exitosamente.',
            'data' => new InstitutoResource($instituto->load('poblacion')),
        ], 201);
    }

    /**
     * Muestra el instituto especificado.
     */
    public function show(Instituto $instituto): JsonResponse
    {
        return response()->json([
            'data' => new InstitutoResource($instituto->load('poblacion')),
        ]);
    }

    /**
     * Actualiza el instituto especificado. Si queda activo, desactiva el anterior.
     */
    public function update(UpdateInstitutoRequest $request, Instituto $instituto): JsonResponse
    {
        $instituto->update($request->validated());

        return response()->json([
            'message' => 'Instituto actualizado exitosamente.',
            'data' => new InstitutoResource($instituto->load('poblacion')),
        ]);
    }

    /**
     * Elimina el instituto (soft delete). No permite eliminar el único instituto activo,
     * porque los documentos quedarían sin datos institucionales.
     */
    public function destroy(Instituto $instituto): JsonResponse
    {
        if ($instituto->status === 1) {
            return response()->json([
                'message' => 'No se puede eliminar el instituto activo. Active otro primero.',
            ], 422);
        }

        $instituto->delete();

        return response()->json([
            'message' => 'Instituto eliminado exitosamente.',
        ]);
    }

    /**
     * Restaura un instituto eliminado (queda inactivo).
     */
    public function restore(int $id): JsonResponse
    {
        $instituto = Instituto::onlyTrashed()->findOrFail($id);
        $instituto->restore();

        return response()->json([
            'message' => 'Instituto restaurado exitosamente.',
            'data' => new InstitutoResource($instituto),
        ]);
    }

    /**
     * Lista los institutos eliminados (soft delete).
     */
    public function trashed(Request $request): JsonResponse
    {
        $institutos = Instituto::onlyTrashed()
            ->withFilters($request->only(['search', 'status']))
            ->withSorting($request->get('sort_by'), $request->get('sort_direction'))
            ->paginate($request->get('per_page', 15));

        return $this->paginada($institutos);
    }

    /**
     * Devuelve las opciones de filtros disponibles.
     */
    public function filters(): JsonResponse
    {
        return response()->json([
            'data' => [
                'status' => Instituto::getActiveStatusOptions(),
            ],
        ]);
    }

    /**
     * Arma la respuesta paginada con el envoltorio data/meta del módulo.
     */
    private function paginada($institutos): JsonResponse
    {
        return response()->json([
            'data' => InstitutoResource::collection($institutos),
            'meta' => [
                'current_page' => $institutos->currentPage(),
                'last_page' => $institutos->lastPage(),
                'per_page' => $institutos->perPage(),
                'total' => $institutos->total(),
                'from' => $institutos->firstItem(),
                'to' => $institutos->lastItem(),
            ],
        ]);
    }
}
