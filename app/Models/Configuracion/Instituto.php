<?php

namespace App\Models\Configuracion;

use App\Traits\HasActiveStatus;
use App\Traits\HasSortingScopes;
use App\Traits\RegistraCambios;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Modelo Instituto
 *
 * Datos institucionales que se imprimen en los documentos legales (razón social,
 * NIT, domicilio, licencia de funcionamiento). Solo una fila puede estar activa:
 * al activar una, las demás quedan inactivas.
 *
 * @property int $id
 * @property string $razon_social Razón social registrada
 * @property string $nombre_comercial Nombre con el que se da a conocer
 * @property string $nit NIT sin dígito de verificación
 * @property string|null $digito_verificacion Dígito de verificación del NIT
 * @property int|null $poblacion_id Ciudad del domicilio principal
 * @property string|null $direccion
 * @property string|null $telefono
 * @property string|null $email
 * @property string|null $sitio_web
 * @property string|null $resolucion_numero Resolución de la licencia de funcionamiento
 * @property \Carbon\Carbon|null $resolucion_fecha
 * @property string|null $resolucion_entidad
 * @property string|null $logo_path
 * @property int $status 0=Inactivo, 1=Activo
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * @property-read \App\Models\Configuracion\Poblacion|null $poblacion
 * @property-read string $nit_completo NIT con su dígito de verificación (900123456-7)
 */
class Instituto extends Model
{
    use HasActiveStatus, HasFactory, HasSortingScopes, RegistraCambios, SoftDeletes;

    protected $table = 'institutos';

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected $casts = [
        'status' => 'integer',
        'resolucion_fecha' => 'date',
    ];

    /**
     * Garantiza que solo un instituto quede activo: al guardar uno activo,
     * los demás pasan a inactivos.
     */
    protected static function booted(): void
    {
        static::saved(function (self $instituto) {
            if ($instituto->status !== 1) {
                return;
            }

            static::query()
                ->where('id', '!=', $instituto->id)
                ->where('status', 1)
                ->get()
                ->each(fn (self $otro) => $otro->update(['status' => 0]));
        });
    }

    /**
     * Ciudad del domicilio principal.
     */
    public function poblacion(): BelongsTo
    {
        return $this->belongsTo(Poblacion::class);
    }

    /**
     * Instituto activo: el que alimenta los documentos.
     */
    public function scopeVigente(Builder $query): Builder
    {
        return $query->where('status', 1);
    }

    /**
     * NIT con su dígito de verificación, tal como se imprime (900123456-7).
     */
    public function getNitCompletoAttribute(): string
    {
        return $this->digito_verificacion !== null && $this->digito_verificacion !== ''
            ? $this->nit.'-'.$this->digito_verificacion
            : (string) $this->nit;
    }

    /**
     * Filtros del listado: búsqueda por razón social, nombre comercial o NIT, y estado.
     */
    public function scopeWithFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when(! empty($filters['search']), function (Builder $q) use ($filters) {
                $q->where(function (Builder $w) use ($filters) {
                    $w->where('razon_social', 'like', '%'.$filters['search'].'%')
                        ->orWhere('nombre_comercial', 'like', '%'.$filters['search'].'%')
                        ->orWhere('nit', 'like', '%'.$filters['search'].'%');
                });
            })
            ->when(isset($filters['status']) && $filters['status'] !== '',
                fn (Builder $q) => $q->where('status', (int) $filters['status']));
    }

    /**
     * Campos permitidos para ordenar el listado.
     *
     * @return array<int, string>
     */
    protected function getAllowedSortFields(): array
    {
        return ['razon_social', 'nombre_comercial', 'nit', 'status', 'created_at', 'updated_at'];
    }
}
