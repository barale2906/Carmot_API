<?php

namespace App\Models\Financiero\Lp;

use App\Traits\HasFilterScopes;
use App\Traits\HasGenericScopes;
use App\Traits\HasRelationScopes;
use App\Traits\HasSortingScopes;
use App\Traits\RegistraCambios;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Modelo LpPrecioProducto
 *
 * Representa el precio de un producto dentro de una lista de precios específica.
 * Este modelo almacena tanto el precio de contado como los detalles de financiación
 * (precio total, matrícula, número de cuotas y valor de cuota calculado).
 * El valor de la cuota se calcula automáticamente al crear o actualizar el registro,
 * redondeando al 100 más cercano.
 *
 * @property int $id Identificador único del precio de producto
 * @property int $lista_precio_id ID de la lista de precios
 * @property int $producto_id ID del producto
 * @property float $precio_contado Precio para pago de contado
 * @property float|null $precio_total Saldo a financiar, ya neto de matrícula (precio_contado = matricula + precio_total)
 * @property float $matricula Valor de la matrícula (obligatorio para cursos y módulos, puede ser 0)
 * @property int|null $numero_cuotas Número de cuotas
 * @property float|null $valor_cuota Valor calculado de cada cuota (redondeado al 100); con cuotas_detalle es el promedio de referencia
 * @property array<int, float>|null $cuotas_detalle Valores individuales de cada cuota (opcional); su suma es igual a precio_total
 * @property string|null $observaciones Observaciones adicionales
 * @property \Carbon\Carbon $created_at Fecha de creación
 * @property \Carbon\Carbon $updated_at Fecha de última actualización
 * @property \Carbon\Carbon|null $deleted_at Fecha de eliminación (soft delete)
 * @property-read \App\Models\Financiero\Lp\LpListaPrecio $listaPrecio Lista de precios a la que pertenece
 * @property-read \App\Models\Financiero\Lp\LpProducto $producto Producto al que pertenece
 */
class LpPrecioProducto extends Model
{
    use HasFactory, HasFilterScopes, HasGenericScopes, HasRelationScopes, HasSortingScopes, RegistraCambios, SoftDeletes;

    /**
     * Nombre de la tabla asociada al modelo.
     *
     * @var string
     */
    protected $table = 'lp_precios_producto';

    /**
     * Los atributos que no son asignables en masa.
     *
     * @var array<int, string>
     */
    protected $guarded = ['id', 'created_at', 'updated_at'];

    /**
     * Los atributos que deben ser convertidos a tipos nativos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'precio_contado' => 'decimal:2',
        'precio_total' => 'decimal:2',
        'matricula' => 'decimal:2',
        'numero_cuotas' => 'integer',
        'valor_cuota' => 'decimal:2',
        'cuotas_detalle' => 'array',
    ];

    /**
     * Relación con LpListaPrecio (muchos a uno).
     * Un precio de producto pertenece a una lista de precios.
     */
    public function listaPrecio(): BelongsTo
    {
        return $this->belongsTo(LpListaPrecio::class, 'lista_precio_id');
    }

    /**
     * Relación con LpProducto (muchos a uno).
     * Un precio de producto pertenece a un producto.
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(LpProducto::class, 'producto_id');
    }

    /**
     * Calcula el valor de la cuota redondeado al 100 más cercano.
     * Este método solo se usa al crear/actualizar, NO al consultar.
     * `precio_total` ya es el saldo a financiar (neto de matrícula, ver
     * precio_contado = matricula + precio_total), por lo que la fórmula es
     * precio_total / numero_cuotas, redondeado al 100.
     *
     * @return float Valor de la cuota calculado y redondeado al 100 más cercano, o 0 si no aplica
     */
    public function calcularValorCuota(): float
    {
        if (! $this->producto || ! $this->producto->esFinanciable() ||
            ! $this->precio_total ||
            ! $this->numero_cuotas || $this->numero_cuotas <= 0) {
            return 0;
        }

        $valorCuota = $this->precio_total / $this->numero_cuotas;

        return round($valorCuota / 100) * 100;
    }

    /**
     * Valor de una cuota específica (numeración 1..N, la cuota 0 es la matrícula).
     * Usa el valor individual de cuotas_detalle si fue cargado; de lo contrario,
     * el valor calculado uniforme (valor_cuota).
     *
     * @param  int  $numeroCuota  Número de cuota entre 1 y numero_cuotas
     */
    public function valorDeCuota(int $numeroCuota): float
    {
        return (float) ($this->cuotas_detalle[$numeroCuota - 1] ?? $this->valor_cuota);
    }

    /**
     * Boot del modelo - calcula automáticamente el valor de la cuota al guardar.
     * Solo se ejecuta al crear o actualizar, no al consultar.
     * Este evento asegura que el valor_cuota siempre esté calculado correctamente
     * cuando se guarda un precio de producto financiable.
     *
     * @return void
     */
    protected static function boot()
    {
        parent::boot();

        static::saving(function ($precioProducto) {
            if (! $precioProducto->relationLoaded('producto')) {
                $precioProducto->load('producto');
            }

            if ($precioProducto->producto && $precioProducto->producto->esFinanciable()) {
                $precioProducto->valor_cuota = $precioProducto->calcularValorCuota();
            } else {
                $precioProducto->valor_cuota = null;
                $precioProducto->cuotas_detalle = null;
            }
        });
    }

    /**
     * Obtiene los campos permitidos para ordenamiento.
     *
     * @return array<string>
     */
    protected function getAllowedSortFields(): array
    {
        return [
            'precio_contado',
            'precio_total',
            'matricula',
            'numero_cuotas',
            'valor_cuota',
            'created_at',
            'updated_at',
        ];
    }

    /**
     * Obtiene las relaciones permitidas para este modelo.
     *
     * @return array<string>
     */
    protected function getAllowedRelations(): array
    {
        return [
            'listaPrecio',
            'producto',
            'producto.tipoProducto',
        ];
    }

    /**
     * Obtiene las relaciones por defecto a cargar.
     *
     * @return array<string>
     */
    protected function getDefaultRelations(): array
    {
        return ['producto', 'listaPrecio'];
    }

    /**
     * Obtiene las relaciones que pueden ser contadas.
     *
     * @return array<string>
     */
    protected function getCountableRelations(): array
    {
        return [];
    }
}
