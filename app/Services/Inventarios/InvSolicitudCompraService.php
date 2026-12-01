<?php

namespace App\Services\Inventarios;

use App\Models\Inventarios\InvOrdenCompra;
use App\Models\Inventarios\InvOrdenCompraItem;
use App\Models\Inventarios\InvProductoAlterno;
use App\Models\Inventarios\InvSolicitudCompra;
use App\Models\Inventarios\InvSolicitudCompraItem;
use Illuminate\Support\Facades\DB;

/**
 * InvSolicitudCompraService — escritura y decisión de solicitudes de compra.
 *
 * Reemplazo de ítems: al guardar una solicitud se reconstruyen sus renglones;
 * un renglón nuevo de producto alterno registra el producto en la base de datos
 * alterna para que otros solicitantes lo reutilicen.
 *
 * Decisión: cada ítem pendiente se aprueba o rechaza. Los ítems aprobados que
 * son del catálogo de inventario se agrupan por proveedor y generan una orden de
 * compra en borrador por cada proveedor; los de productos alternos solo quedan
 * autorizados (su compra es externa al módulo). Cuando no quedan ítems
 * pendientes la solicitud pasa a "resuelta".
 */
class InvSolicitudCompraService
{
    /**
     * Reemplaza los ítems de una solicitud en borrador.
     *
     * @param  array<int, array<string, mixed>>  $items  Ítems validados por StoreInvSolicitudCompraRequest
     */
    public static function sincronizarItems(InvSolicitudCompra $solicitud, array $items): void
    {
        $solicitud->items()->delete();

        foreach ($items as $item) {
            $alternoId = $item['producto_alterno_id'] ?? null;

            if (isset($item['producto_alterno'])) {
                $alternoId = InvProductoAlterno::create($item['producto_alterno'])->id;
            }

            $solicitud->items()->create([
                'producto_id' => $item['producto_id'] ?? null,
                'producto_alterno_id' => $alternoId,
                'cantidad' => $item['cantidad'],
                'detalle' => $item['detalle'] ?? null,
                'aplicacion' => $item['aplicacion'] ?? null,
                'justificacion' => $item['justificacion'] ?? null,
                'enlace_referencia' => $item['enlace_referencia'] ?? null,
            ]);
        }
    }

    /**
     * Registra la decisión sobre ítems pendientes y genera las órdenes de compra.
     *
     * @param  array<int, array<string, mixed>>  $decisiones  [{item_id, aprobado, cantidad_aprobada?, observacion?, proveedor_id?, precio_costo_unitario?}]
     * @param  int|null  $almacenId  Almacén destino de las órdenes generadas
     * @return array<int, InvOrdenCompra> Órdenes de compra creadas
     *
     * @throws \RuntimeException Si la solicitud no está pendiente o algún ítem ya fue decidido.
     */
    public static function decidir(
        InvSolicitudCompra $solicitud,
        array $decisiones,
        ?int $almacenId,
        int $decisorId
    ): array {
        return DB::transaction(function () use ($solicitud, $decisiones, $almacenId, $decisorId) {
            // Bloquea la solicitud para que dos aprobadores no decidan el mismo ítem a la vez.
            $solicitud = InvSolicitudCompra::lockForUpdate()->findOrFail($solicitud->id);

            if ($solicitud->status !== InvSolicitudCompra::STATUS_PENDIENTE) {
                throw new \RuntimeException('Solo se pueden decidir solicitudes pendientes.');
            }

            $items = $solicitud->items()->get()->keyBy('id');
            $porProveedor = [];

            foreach ($decisiones as $decision) {
                /** @var InvSolicitudCompraItem $item */
                $item = $items[$decision['item_id']];

                if (! $item->estaPendiente()) {
                    throw new \RuntimeException("El ítem #{$item->id} ya fue decidido.");
                }

                $aprobado = (bool) $decision['aprobado'];
                $cantidad = $aprobado ? (int) ($decision['cantidad_aprobada'] ?? $item->cantidad) : null;

                $item->update([
                    'status' => $aprobado ? InvSolicitudCompraItem::STATUS_APROBADO : InvSolicitudCompraItem::STATUS_RECHAZADO,
                    'cantidad_aprobada' => $cantidad,
                    'observacion_decision' => $decision['observacion'] ?? null,
                    'decidido_por' => $decisorId,
                    'decidido_en' => now(),
                ]);

                if ($aprobado && $item->esDeInventario()) {
                    $porProveedor[$decision['proveedor_id']][] = [
                        'item' => $item,
                        'cantidad' => $cantidad,
                        'precio' => (float) ($decision['precio_costo_unitario'] ?? 0),
                    ];
                }
            }

            $ordenes = [];
            foreach ($porProveedor as $proveedorId => $lineas) {
                $ordenes[] = self::crearOrdenCompra($solicitud, (int) $proveedorId, $almacenId, $decisorId, $lineas);
            }

            if (! $solicitud->items()->where('status', InvSolicitudCompraItem::STATUS_PENDIENTE)->exists()) {
                $solicitud->update(['status' => InvSolicitudCompra::STATUS_RESUELTA]);
            }

            return $ordenes;
        });
    }

    /**
     * Crea una orden de compra en borrador para un proveedor y la enlaza a los ítems que la originan.
     *
     * @param  array<int, array{item: InvSolicitudCompraItem, cantidad: int, precio: float}>  $lineas
     */
    private static function crearOrdenCompra(
        InvSolicitudCompra $solicitud,
        int $proveedorId,
        int $almacenId,
        int $responsableId,
        array $lineas
    ): InvOrdenCompra {
        $orden = InvOrdenCompra::create([
            'proveedor_id' => $proveedorId,
            'almacen_id' => $almacenId,
            'responsable_id' => $responsableId,
            'status' => InvOrdenCompra::STATUS_BORRADOR,
            'observaciones' => "Generada desde la solicitud de compra #{$solicitud->id}.",
            'subtotal' => 0,
            'total' => 0,
        ]);

        foreach ($lineas as $linea) {
            InvOrdenCompraItem::create([
                'orden_id' => $orden->id,
                'producto_id' => $linea['item']->producto_id,
                'cantidad_solicitada' => $linea['cantidad'],
                'precio_costo_unitario' => $linea['precio'],
                'subtotal' => round($linea['precio'] * $linea['cantidad'], 2),
                'cantidad_recibida' => 0,
            ]);

            $linea['item']->update(['orden_compra_id' => $orden->id]);
        }

        $orden->recalcularTotales();

        return $orden;
    }
}
