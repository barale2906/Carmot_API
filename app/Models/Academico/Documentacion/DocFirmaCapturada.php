<?php

namespace App\Models\Academico\Documentacion;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo DocFirmaCapturada — firma y huella de un espacio de un documento de matrícula.
 *
 * La firma son los trazos y la huella la plantilla de minucias, ambas cifradas: no se guardan
 * imágenes. `hash_contenido` es el SHA-256 del contenido firmado; si al reimprimir ya no
 * coincide, el documento sale marcado como modificado tras la firma. Volver a capturar un
 * espacio revoca la captura anterior (`revocada_at`), que se conserva como historial.
 *
 * @property int $id
 * @property string $entidad_type
 * @property int $entidad_id
 * @property int $tipo_documento_id
 * @property int $plantilla_id
 * @property string $clave_firma
 * @property string $rol estudiante | acudiente
 * @property string|null $firma_codigo
 * @property string|null $huella_codigo
 * @property string|null $huella_hash
 * @property string|null $huella_formato
 * @property string|null $huella_dedo
 * @property string $hash_contenido
 * @property int|null $consentimiento_id
 * @property string|null $dispositivo_firma
 * @property string|null $dispositivo_huella
 * @property string|null $ip
 * @property int|null $capturado_por
 * @property \Carbon\Carbon|null $revocada_at
 * @property int|null $revocada_por
 * @property \Carbon\Carbon $created_at
 * @property-read bool $tiene_firma
 * @property-read bool $tiene_huella
 * @property-read string|null $huella_codigo_corto
 */
class DocFirmaCapturada extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'doc_firmas_capturadas';

    protected $guarded = ['id'];

    protected $hidden = ['firma_codigo', 'huella_codigo'];

    protected $casts = [
        'tipo_documento_id' => 'integer',
        'plantilla_id' => 'integer',
        'consentimiento_id' => 'integer',
        'capturado_por' => 'integer',
        'revocada_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    /**
     * Versión de plantilla que se firmó.
     */
    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(DocPlantilla::class, 'plantilla_id');
    }

    /**
     * Tipo de documento firmado.
     */
    public function tipoDocumento(): BelongsTo
    {
        return $this->belongsTo(DocTipoDocumento::class, 'tipo_documento_id');
    }

    /**
     * Usuario que capturó la firma.
     */
    public function capturador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'capturado_por');
    }

    /**
     * Autorización de tratamiento de datos biométricos con la que se capturó la huella.
     */
    public function consentimiento(): BelongsTo
    {
        return $this->belongsTo(self::class, 'consentimiento_id');
    }

    /**
     * Capturas vigentes: las que no fueron revocadas.
     */
    public function scopeActivas(Builder $query): Builder
    {
        return $query->whereNull('revocada_at');
    }

    /**
     * Si la captura trae la firma.
     */
    public function getTieneFirmaAttribute(): bool
    {
        return filled($this->firma_codigo);
    }

    /**
     * Si la captura trae la huella.
     */
    public function getTieneHuellaAttribute(): bool
    {
        return filled($this->huella_codigo);
    }

    /**
     * Código corto de la huella (primeros 10 caracteres del hash, en mayúsculas), para el sello.
     */
    public function getHuellaCodigoCortoAttribute(): ?string
    {
        return $this->huella_hash ? strtoupper(substr($this->huella_hash, 0, 10)) : null;
    }
}
