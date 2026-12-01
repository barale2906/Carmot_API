<?php

namespace App\Models\Inventarios;

use App\Traits\HasActiveStatus;
use App\Traits\HasSortingScopes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Modelo InvProductoAlterno — base de datos de productos que no pertenecen al
 * catálogo de inventario porque se compran de forma ocasional.
 *
 * Se alimenta cuando un solicitante registra manualmente un elemento en una
 * solicitud de compra y guarda dónde se puede buscar y comprar. No tiene stock
 * ni genera órdenes de compra: su aprobación solo autoriza la compra externa.
 *
 * @property int $id
 * @property string $nombre
 * @property string|null $descripcion
 * @property string $grupo repuesto|herramienta|insumo|consumible
 * @property float|null $precio_estimado
 * @property array<int, array{lugar: string, url: string|null}>|null $fuentes_compra
 * @property int $status
 */
class InvProductoAlterno extends Model
{
    use HasActiveStatus;
    use HasFactory;
    use HasSortingScopes;
    use SoftDeletes;

    public const GRUPO_REPUESTO = 'repuesto';

    public const GRUPO_HERRAMIENTA = 'herramienta';

    public const GRUPO_INSUMO = 'insumo';

    public const GRUPO_CONSUMIBLE = 'consumible';

    /**
     * Clasificaciones que usa el formato de solicitud de insumos.
     *
     * @var array<int, string>
     */
    public const GRUPOS = [
        self::GRUPO_REPUESTO,
        self::GRUPO_HERRAMIENTA,
        self::GRUPO_INSUMO,
        self::GRUPO_CONSUMIBLE,
    ];

    protected $table = 'inv_productos_alternos';

    protected $guarded = ['id'];

    protected $casts = [
        'precio_estimado' => 'decimal:2',
        'fuentes_compra' => 'array',
        'status' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Búsqueda por nombre o descripción.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeSearch($query, string $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('nombre', 'like', '%'.$search.'%')
                ->orWhere('descripcion', 'like', '%'.$search.'%');
        });
    }

    /**
     * Aplica filtros dinámicos: search, status y grupo.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeWithFilters($query, array $filters)
    {
        return $query
            ->when(
                isset($filters['search']) && $filters['search'] !== '',
                fn ($q) => $q->search($filters['search'])
            )
            ->when(
                isset($filters['status']) && $filters['status'] !== '',
                fn ($q) => $q->where('status', (int) $filters['status'])
            )
            ->when(
                isset($filters['grupo']) && $filters['grupo'] !== '',
                fn ($q) => $q->where('grupo', $filters['grupo'])
            );
    }

    /**
     * Campos permitidos para ordenamiento dinámico.
     *
     * @return array<string>
     */
    protected function getAllowedSortFields(): array
    {
        return ['nombre', 'grupo', 'precio_estimado', 'status', 'created_at', 'updated_at'];
    }
}
