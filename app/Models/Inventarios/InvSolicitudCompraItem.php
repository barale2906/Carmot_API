<?php

namespace App\Models\Inventarios;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo InvSolicitudCompraItem — renglón de una solicitud de compra.
 *
 * Apunta a un producto del catálogo de inventario (producto_id) o a un
 * producto alterno (producto_alterno_id), nunca a ambos. Cada ítem se aprueba o
 * rechaza por separado; al aprobar uno de inventario se enlaza la orden de
 * compra que lo origina (orden_compra_id).
 *
 * @property int $id
 * @property int $solicitud_id
 * @property int|null $producto_id
 * @property int|null $producto_alterno_id
 * @property int $cantidad
 * @property string|null $detalle
 * @property string|null $aplicacion
 * @property string|null $justificacion
 * @property string|null $enlace_referencia
 * @property string $status
 * @property int|null $cantidad_aprobada
 * @property string|null $observacion_decision
 * @property int|null $decidido_por
 * @property \Illuminate\Support\Carbon|null $decidido_en
 * @property int|null $orden_compra_id
 */
class InvSolicitudCompraItem extends Model
{
    use HasFactory;

    public const STATUS_PENDIENTE = 'pendiente';

    public const STATUS_APROBADO = 'aprobado';

    public const STATUS_RECHAZADO = 'rechazado';

    protected $table = 'inv_solicitud_compra_items';

    protected $guarded = ['id'];

    protected $casts = [
        'solicitud_id' => 'integer',
        'producto_id' => 'integer',
        'producto_alterno_id' => 'integer',
        'cantidad' => 'integer',
        'cantidad_aprobada' => 'integer',
        'decidido_por' => 'integer',
        'decidido_en' => 'datetime',
        'orden_compra_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Solicitud a la que pertenece el ítem.
     */
    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(InvSolicitudCompra::class, 'solicitud_id');
    }

    /**
     * Producto del catálogo de inventario (null si es un producto alterno).
     * Incluye eliminados: la solicitud conserva lo que se pidió aunque el producto se retire.
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(InvProducto::class, 'producto_id')->withTrashed();
    }

    /**
     * Producto alterno (null si es un producto del catálogo de inventario).
     * Incluye eliminados: la solicitud conserva lo que se pidió aunque el producto se retire.
     */
    public function productoAlterno(): BelongsTo
    {
        return $this->belongsTo(InvProductoAlterno::class, 'producto_alterno_id')->withTrashed();
    }

    /**
     * Usuario que aprobó o rechazó el ítem.
     */
    public function decisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decidido_por');
    }

    /**
     * Orden de compra generada al aprobar el ítem (solo productos de inventario).
     */
    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(InvOrdenCompra::class, 'orden_compra_id');
    }

    /**
     * Indica si el ítem es un producto del catálogo de inventario.
     */
    public function esDeInventario(): bool
    {
        return $this->producto_id !== null;
    }

    /**
     * Indica si el ítem aún espera decisión.
     */
    public function estaPendiente(): bool
    {
        return $this->status === self::STATUS_PENDIENTE;
    }
}
