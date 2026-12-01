<?php

namespace App\Http\Controllers\Api\Inventarios;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Inventarios\DecidirInvSolicitudCompraRequest;
use App\Http\Requests\Api\Inventarios\StoreInvSolicitudCompraRequest;
use App\Http\Requests\Api\Inventarios\UpdateInvSolicitudCompraRequest;
use App\Http\Resources\Api\Inventarios\InvOrdenCompraResource;
use App\Http\Resources\Api\Inventarios\InvSolicitudCompraResource;
use App\Models\Inventarios\InvProductoAlterno;
use App\Models\Inventarios\InvSolicitudCompra;
use App\Services\Inventarios\InvSolicitudCompraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Controlador de solicitudes de compra (formato de solicitud de insumos).
 *
 * Ciclo de vida: borrador → pendiente → resuelta | cancelada.
 * Quien solicita arma, radica y cancela su solicitud; quien aprueba decide ítem
 * por ítem. Los ítems aprobados del catálogo de inventario generan las órdenes
 * de compra (InvSolicitudCompraService). Los borradores solo los ve su autor.
 */
class InvSolicitudCompraController extends Controller
{
    private const RELACIONES_DETALLE = [
        'sede', 'curso', 'solicitante',
        'items.producto', 'items.productoAlterno', 'items.decisor',
    ];

    /**
     * Registra los middlewares de autenticación y permisos del módulo.
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum');
        $this->middleware('permission:inv_solicitudes')->only(['index', 'show', 'filters']);
        $this->middleware('permission:inv_solicitudesCrear')->only(['store', 'update', 'enviar', 'cancelar']);
        $this->middleware('permission:'.InvSolicitudCompra::PERMISO_APROBAR)->only(['decidir']);
    }

    /**
     * Lista paginada de solicitudes visibles para el usuario, con filtros.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['status', 'sede_id', 'curso_id', 'solicitante_id', 'fecha_desde', 'fecha_hasta']);

        $solicitudes = InvSolicitudCompra::visiblesPara($request->user())
            ->withFilters($filters)
            ->with(['sede', 'curso', 'solicitante'])
            ->withCount('items')
            ->latest()
            ->paginate($request->get('per_page', 15));

        return response()->json([
            'data' => InvSolicitudCompraResource::collection($solicitudes),
            'meta' => [
                'current_page' => $solicitudes->currentPage(),
                'last_page' => $solicitudes->lastPage(),
                'per_page' => $solicitudes->perPage(),
                'total' => $solicitudes->total(),
                'from' => $solicitudes->firstItem(),
                'to' => $solicitudes->lastItem(),
            ],
        ]);
    }

    /**
     * Opciones fijas para los formularios: clasificaciones y estados.
     */
    public function filters(): JsonResponse
    {
        return response()->json([
            'data' => [
                'grupos' => InvProductoAlterno::GRUPOS,
                'estados' => [
                    InvSolicitudCompra::STATUS_BORRADOR,
                    InvSolicitudCompra::STATUS_PENDIENTE,
                    InvSolicitudCompra::STATUS_RESUELTA,
                    InvSolicitudCompra::STATUS_CANCELADA,
                ],
            ],
        ]);
    }

    /**
     * Crea una solicitud en borrador a nombre del usuario autenticado.
     */
    public function store(StoreInvSolicitudCompraRequest $request): JsonResponse
    {
        $solicitud = DB::transaction(function () use ($request) {
            $solicitud = InvSolicitudCompra::create([
                ...$request->safe()->only(['sede_id', 'curso_id', 'observaciones']),
                'fecha_solicitud' => $request->input('fecha_solicitud', now()->toDateString()),
                'solicitante_id' => $request->user()->id,
                'status' => InvSolicitudCompra::STATUS_BORRADOR,
            ]);

            InvSolicitudCompraService::sincronizarItems($solicitud, $request->validated('items'));

            return $solicitud->load(self::RELACIONES_DETALLE);
        });

        return response()->json([
            'message' => 'Solicitud de compra creada exitosamente.',
            'data' => new InvSolicitudCompraResource($solicitud),
        ], 201);
    }

    /**
     * Muestra el detalle de una solicitud con sus ítems y las decisiones tomadas.
     */
    public function show(Request $request, InvSolicitudCompra $solicitudCompra): JsonResponse
    {
        if (! $solicitudCompra->esVisiblePara($request->user())) {
            return response()->json(['message' => 'No tiene acceso a esta solicitud.'], 403);
        }

        return response()->json([
            'data' => new InvSolicitudCompraResource($solicitudCompra->load(self::RELACIONES_DETALLE)),
        ]);
    }

    /**
     * Actualiza una solicitud en borrador (solo su autor). Si se envían ítems,
     * reemplazan a los actuales.
     */
    public function update(UpdateInvSolicitudCompraRequest $request, InvSolicitudCompra $solicitudCompra): JsonResponse
    {
        if (! $solicitudCompra->esDe($request->user())) {
            return response()->json(['message' => 'Solo quien registró la solicitud puede modificarla.'], 403);
        }

        if (! $solicitudCompra->esEditable()) {
            return response()->json(['message' => 'Solo se pueden editar solicitudes en borrador.'], 422);
        }

        $solicitud = DB::transaction(function () use ($request, $solicitudCompra) {
            $solicitudCompra->update($request->safe()->only(['sede_id', 'curso_id', 'fecha_solicitud', 'observaciones']));

            if ($request->has('items')) {
                InvSolicitudCompraService::sincronizarItems($solicitudCompra, $request->validated('items'));
            }

            return $solicitudCompra->load(self::RELACIONES_DETALLE);
        });

        return response()->json([
            'message' => 'Solicitud de compra actualizada exitosamente.',
            'data' => new InvSolicitudCompraResource($solicitud),
        ]);
    }

    /**
     * Radica la solicitud para su revisión (borrador → pendiente). Ya no se puede editar.
     */
    public function enviar(Request $request, InvSolicitudCompra $solicitudCompra): JsonResponse
    {
        if (! $solicitudCompra->esDe($request->user())) {
            return response()->json(['message' => 'Solo quien registró la solicitud puede enviarla.'], 403);
        }

        if (! $solicitudCompra->esEditable()) {
            return response()->json(['message' => 'Solo se pueden enviar solicitudes en borrador.'], 422);
        }

        if (! $solicitudCompra->items()->exists()) {
            return response()->json(['message' => 'No se puede enviar una solicitud sin elementos.'], 422);
        }

        $solicitudCompra->update(['status' => InvSolicitudCompra::STATUS_PENDIENTE]);

        return response()->json([
            'message' => 'Solicitud enviada para revisión.',
            'data' => new InvSolicitudCompraResource($solicitudCompra->load(self::RELACIONES_DETALLE)),
        ]);
    }

    /**
     * Cancela la solicitud (solo su autor) mientras no tenga ítems decididos.
     */
    public function cancelar(Request $request, InvSolicitudCompra $solicitudCompra): JsonResponse
    {
        if (! $solicitudCompra->esDe($request->user())) {
            return response()->json(['message' => 'Solo quien registró la solicitud puede cancelarla.'], 403);
        }

        if (! $solicitudCompra->esCancelable()) {
            return response()->json([
                'message' => 'Solo se pueden cancelar solicitudes en borrador o pendientes sin elementos decididos.',
            ], 422);
        }

        $solicitudCompra->update(['status' => InvSolicitudCompra::STATUS_CANCELADA]);

        return response()->json([
            'message' => 'Solicitud de compra cancelada.',
            'data' => new InvSolicitudCompraResource($solicitudCompra),
        ]);
    }

    /**
     * Aprueba o rechaza ítems pendientes. Los aprobados del catálogo de inventario
     * generan una orden de compra en borrador por proveedor; la respuesta las incluye.
     */
    public function decidir(DecidirInvSolicitudCompraRequest $request, InvSolicitudCompra $solicitudCompra): JsonResponse
    {
        try {
            $ordenes = InvSolicitudCompraService::decidir(
                $solicitudCompra,
                $request->validated('decisiones'),
                $request->validated('almacen_id'),
                $request->user()->id
            );
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Decisión registrada exitosamente.',
            'data' => new InvSolicitudCompraResource($solicitudCompra->refresh()->load(self::RELACIONES_DETALLE)),
            'ordenes_compra' => InvOrdenCompraResource::collection(collect($ordenes)->each(fn ($orden) => $orden->load(['proveedor', 'almacen', 'items.producto']))),
        ]);
    }
}
