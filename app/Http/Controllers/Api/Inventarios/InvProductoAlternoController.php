<?php

namespace App\Http\Controllers\Api\Inventarios;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Inventarios\StoreInvProductoAlternoRequest;
use App\Http\Requests\Api\Inventarios\UpdateInvProductoAlternoRequest;
use App\Http\Resources\Api\Inventarios\InvProductoAlternoResource;
use App\Models\Inventarios\InvProductoAlterno;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controlador de la base de datos de productos alternos: elementos de compra
 * ocasional que no pertenecen al catálogo de inventario. También se alimenta
 * desde las solicitudes de compra cuando se registra un elemento nuevo.
 */
class InvProductoAlternoController extends Controller
{
    /**
     * Registra los middlewares de autenticación y permisos del módulo.
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum');
        $this->middleware('permission:inv_productosAlternos')->only(['index', 'show', 'activos']);
        $this->middleware('permission:inv_productosAlternosCrear')->only(['store']);
        $this->middleware('permission:inv_productosAlternosEditar')->only(['update']);
        $this->middleware('permission:inv_productosAlternosInactivar')->only(['destroy', 'restore', 'forceDelete', 'trashed']);
    }

    /**
     * Lista paginada de productos alternos con filtros y ordenamiento.
     */
    public function index(Request $request): JsonResponse
    {
        $productos = InvProductoAlterno::withFilters($request->only(['search', 'status', 'grupo']))
            ->withSorting($request->get('sort_by'), $request->get('sort_direction'))
            ->paginate($request->get('per_page', 15));

        return $this->paginado($productos);
    }

    /**
     * Lista los productos alternos activos sin paginación (para selectores).
     */
    public function activos(Request $request): JsonResponse
    {
        $productos = InvProductoAlterno::where('status', 1)
            ->withFilters($request->only(['search', 'grupo']))
            ->orderBy('nombre')
            ->get();

        return response()->json([
            'data' => InvProductoAlternoResource::collection($productos),
            'meta' => [
                'total' => $productos->count(),
                'scope' => 'activos',
                'descripcion' => 'Productos alternos activos y sin eliminación lógica.',
            ],
        ]);
    }

    /**
     * Almacena un nuevo producto alterno.
     */
    public function store(StoreInvProductoAlternoRequest $request): JsonResponse
    {
        // refresh() carga el status por defecto de la BD cuando la petición no lo envía.
        $producto = InvProductoAlterno::create($request->validated())->refresh();

        return response()->json([
            'message' => 'Producto alterno creado exitosamente.',
            'data' => new InvProductoAlternoResource($producto),
        ], 201);
    }

    /**
     * Muestra el producto alterno especificado.
     */
    public function show(InvProductoAlterno $productoAlterno): JsonResponse
    {
        return response()->json([
            'data' => new InvProductoAlternoResource($productoAlterno),
        ]);
    }

    /**
     * Actualiza el producto alterno especificado.
     */
    public function update(UpdateInvProductoAlternoRequest $request, InvProductoAlterno $productoAlterno): JsonResponse
    {
        $productoAlterno->update($request->validated());

        return response()->json([
            'message' => 'Producto alterno actualizado exitosamente.',
            'data' => new InvProductoAlternoResource($productoAlterno),
        ]);
    }

    /**
     * Elimina el producto alterno (soft delete).
     */
    public function destroy(InvProductoAlterno $productoAlterno): JsonResponse
    {
        $productoAlterno->delete();

        return response()->json([
            'message' => 'Producto alterno eliminado exitosamente.',
        ]);
    }

    /**
     * Restaura un producto alterno eliminado (soft delete).
     */
    public function restore(int $id): JsonResponse
    {
        $producto = InvProductoAlterno::onlyTrashed()->findOrFail($id);
        $producto->restore();

        return response()->json([
            'message' => 'Producto alterno restaurado exitosamente.',
            'data' => new InvProductoAlternoResource($producto),
        ]);
    }

    /**
     * Elimina permanentemente un producto alterno.
     */
    public function forceDelete(int $id): JsonResponse
    {
        InvProductoAlterno::onlyTrashed()->findOrFail($id)->forceDelete();

        return response()->json([
            'message' => 'Producto alterno eliminado permanentemente.',
        ]);
    }

    /**
     * Obtiene solo los productos alternos eliminados (soft delete).
     */
    public function trashed(Request $request): JsonResponse
    {
        $productos = InvProductoAlterno::onlyTrashed()
            ->withFilters($request->only(['search', 'status', 'grupo']))
            ->withSorting($request->get('sort_by'), $request->get('sort_direction'))
            ->paginate($request->get('per_page', 15));

        return $this->paginado($productos);
    }

    /**
     * Arma la respuesta paginada estándar (data + meta).
     */
    private function paginado(LengthAwarePaginator $productos): JsonResponse
    {
        return response()->json([
            'data' => InvProductoAlternoResource::collection($productos),
            'meta' => [
                'current_page' => $productos->currentPage(),
                'last_page' => $productos->lastPage(),
                'per_page' => $productos->perPage(),
                'total' => $productos->total(),
                'from' => $productos->firstItem(),
                'to' => $productos->lastItem(),
            ],
        ]);
    }
}
