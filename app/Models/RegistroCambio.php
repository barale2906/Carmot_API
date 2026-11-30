<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Modelo RegistroCambio
 *
 * Una fila por cada campo que cambió en un registro auditado. Es un historial de
 * solo-agregar: una fila existente no se edita ni se elimina, porque es la evidencia
 * de cómo era un dato en una fecha.
 *
 * @property int $id
 * @property string $auditable_type Clase del registro que cambió
 * @property int $auditable_id Id del registro que cambió
 * @property string $campo Atributo modificado
 * @property string|null $valor_anterior
 * @property string|null $valor_nuevo
 * @property int|null $usuario_id Quién lo cambió; nulo si fue el sistema
 * @property string|null $motivo
 * @property \Carbon\Carbon $created_at
 * @property-read \App\Models\User|null $usuario
 */
class RegistroCambio extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'registro_cambios';

    protected $guarded = ['id'];

    /** Con microsegundos, para ordenar bien los cambios que ocurren en el mismo segundo. */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $casts = [
        'created_at' => 'datetime',
    ];

    /**
     * Bloquea la edición y el borrado de las filas: el historial es de solo-agregar.
     */
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('El historial de cambios no se puede modificar.'));
        static::deleting(fn () => throw new LogicException('El historial de cambios no se puede eliminar.'));
    }

    /**
     * Registro que cambió.
     */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Usuario que hizo el cambio.
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
