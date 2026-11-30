<?php

namespace App\Models\Academico\Documentacion;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Modelo DocFirmaAcceso — registro de auditoría de cada vez que se descifra una firma.
 *
 * Solo se agregan filas: es la evidencia de quién vio una firma y cuándo.
 *
 * @property int $id
 * @property string $origen_type DocFirmaCapturada o DocFirmante
 * @property int $origen_id
 * @property int|null $usuario_id
 * @property string $accion
 * @property string|null $ip
 * @property \Carbon\Carbon $created_at
 */
class DocFirmaAcceso extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'doc_firma_accesos';

    protected $guarded = ['id'];

    protected $casts = ['created_at' => 'datetime'];

    /**
     * Bloquea la edición y el borrado: la auditoría es de solo-agregar.
     */
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('El registro de accesos no se puede modificar.'));
        static::deleting(fn () => throw new LogicException('El registro de accesos no se puede eliminar.'));
    }

    /**
     * Usuario que accedió.
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
