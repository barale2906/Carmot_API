<?php

namespace App\Models\Configuracion;

use App\Traits\HasActiveStatus;
use App\Traits\HasAreaFilterScopes;
use App\Traits\HasRelationScopes;
use App\Traits\HasSortingScopes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Area extends Model
{
    use HasActiveStatus, HasAreaFilterScopes, HasFactory, HasRelationScopes, HasSortingScopes, SoftDeletes;

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    /**
     * Relación con Sede (muchos a muchos).
     * Un área puede tener múltiples sedes.
     */
    public function sedes(): BelongsToMany
    {
        return $this->belongsToMany(Sede::class, 'area_sede');
    }

    /**
     * Relación con Horario (uno a muchos).
     * Un área puede tener múltiples horarios.
     */
    public function horarios(): HasMany
    {
        return $this->hasMany(Horario::class);
    }

    /**
     * Obtiene las relaciones permitidas para este modelo.
     * Sobrescribe el método del trait HasRelationScopes.
     */
    protected function getAllowedRelations(): array
    {
        return [
            'sedes',
            'sedes.poblacion',
            'horarios',
        ];
    }

    /**
     * Obtiene las relaciones por defecto a cargar.
     * Sobrescribe el método del trait HasRelationScopes.
     */
    protected function getDefaultRelations(): array
    {
        return [
            'sedes',
        ];
    }

    /**
     * Obtiene las relaciones que pueden ser contadas.
     * Sobrescribe el método del trait HasRelationScopes.
     */
    protected function getCountableRelations(): array
    {
        return [
            'sedes',
            'horarios',
        ];
    }

    /**
     * Obtiene los campos permitidos para ordenamiento.
     * Sobrescribe el método del trait HasSortingScopes.
     */
    protected function getAllowedSortFields(): array
    {
        return [
            'nombre',
            'status',
            'created_at',
            'updated_at',
        ];
    }
}
