<?php

namespace App\Models\Inventarios;

use App\Models\Academico\Curso;
use App\Models\Configuracion\Sede;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo InvSolicitudCompra — cabecera del formato de solicitud de insumos.
 *
 * Un instructor o auxiliar pide elementos de compra no periódica o insumos de
 * clase; quien aprueba decide ítem por ítem. Los ítems aprobados que son del
 * catálogo de inventario generan la orden de compra respectiva
 * (InvSolicitudCompraService).
 *
 * Flujo: borrador → pendiente → resuelta | cancelada
 *  - borrador:  el solicitante aún edita la solicitud.
 *  - pendiente: radicada; espera la decisión sobre cada ítem.
 *  - resuelta:  todos los ítems fueron aprobados o rechazados.
 *
 * @property int $id
 * @property int $sede_id
 * @property int|null $curso_id Programa para el que se piden los elementos
 * @property int $solicitante_id Instructor que firma la solicitud
 * @property \Illuminate\Support\Carbon $fecha_solicitud
 * @property string $status
 * @property string|null $observaciones
 */
class InvSolicitudCompra extends Model
{
    use HasFactory;

    public const STATUS_BORRADOR = 'borrador';

    public const STATUS_PENDIENTE = 'pendiente';

    public const STATUS_RESUELTA = 'resuelta';

    public const STATUS_CANCELADA = 'cancelada';

    /**
     * Permiso que habilita decidir solicitudes y verlas todas.
     */
    public const PERMISO_APROBAR = 'inv_solicitudesAprobar';

    protected $table = 'inv_solicitudes_compra';

    protected $guarded = ['id'];

    protected $casts = [
        'sede_id' => 'integer',
        'curso_id' => 'integer',
        'solicitante_id' => 'integer',
        'fecha_solicitud' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Sede desde la que se solicitan los elementos.
     */
    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'sede_id');
    }

    /**
     * Programa (curso) para el que se piden los elementos.
     */
    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class, 'curso_id');
    }

    /**
     * Instructor que realiza la solicitud.
     */
    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitante_id');
    }

    /**
     * Ítems (renglones) de la solicitud.
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvSolicitudCompraItem::class, 'solicitud_id');
    }

    /**
     * Indica si el usuario es quien registró la solicitud.
     */
    public function esDe(User $user): bool
    {
        return $this->solicitante_id === $user->id;
    }

    /**
     * Indica si el usuario puede ver la solicitud: su autor siempre; quien
     * aprueba, todas las que ya fueron radicadas (los borradores son privados).
     */
    public function esVisiblePara(User $user): bool
    {
        return $this->esDe($user)
            || ($user->can(self::PERMISO_APROBAR) && $this->status !== self::STATUS_BORRADOR);
    }

    /**
     * Indica si la solicitud puede editarse (solo en borrador).
     */
    public function esEditable(): bool
    {
        return $this->status === self::STATUS_BORRADOR;
    }

    /**
     * Indica si la solicitud puede cancelarse: en borrador, o pendiente sin
     * ningún ítem decidido (una decisión ya pudo generar una orden de compra).
     */
    public function esCancelable(): bool
    {
        return $this->status === self::STATUS_BORRADOR
            || ($this->status === self::STATUS_PENDIENTE
                && ! $this->items()->where('status', '!=', InvSolicitudCompraItem::STATUS_PENDIENTE)->exists());
    }

    /**
     * Scope: solicitudes que el usuario puede ver (ver esVisiblePara).
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeVisiblesPara($query, User $user)
    {
        return $query->where(function ($q) use ($user) {
            $q->where('solicitante_id', $user->id);

            if ($user->can(self::PERMISO_APROBAR)) {
                $q->orWhere('status', '!=', self::STATUS_BORRADOR);
            }
        });
    }

    /**
     * Aplica filtros dinámicos.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeWithFilters($query, array $filters)
    {
        return $query
            ->when(
                isset($filters['status']) && $filters['status'] !== '',
                fn ($q) => $q->where('status', $filters['status'])
            )
            ->when(
                isset($filters['sede_id']) && $filters['sede_id'] !== '',
                fn ($q) => $q->where('sede_id', (int) $filters['sede_id'])
            )
            ->when(
                isset($filters['curso_id']) && $filters['curso_id'] !== '',
                fn ($q) => $q->where('curso_id', (int) $filters['curso_id'])
            )
            ->when(
                isset($filters['solicitante_id']) && $filters['solicitante_id'] !== '',
                fn ($q) => $q->where('solicitante_id', (int) $filters['solicitante_id'])
            )
            ->when(
                isset($filters['fecha_desde']) && $filters['fecha_desde'] !== '',
                fn ($q) => $q->whereDate('fecha_solicitud', '>=', $filters['fecha_desde'])
            )
            ->when(
                isset($filters['fecha_hasta']) && $filters['fecha_hasta'] !== '',
                fn ($q) => $q->whereDate('fecha_solicitud', '<=', $filters['fecha_hasta'])
            );
    }
}
