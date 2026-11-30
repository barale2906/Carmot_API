<?php

namespace App\Models\Academico\Documentacion;

use App\Models\User;
use App\Services\Academico\Documentacion\FirmasCifradoService;
use App\Traits\HasFilterScopes;
use App\Traits\HasSortingScopes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * Modelo DocFirmante — persona del instituto autorizada para firmar documentos.
 *
 * Es el listado aprobado del que se eligen los firmantes al armar una plantilla
 * (representante legal, profesores…). La firma y la huella son opcionales y se guardan
 * cifradas: nunca salen en la API ni en `toArray()`.
 *
 * Flujo: En Proceso → Aprobado → Inactivo. Un firmante aprobado no se modifica: si cambia
 * su cargo o su firma se crea otro que lo reemplaza (`reemplaza_id`), y las plantillas
 * anteriores siguen apuntando al registro con el que se firmaron.
 *
 * @property int $id
 * @property string $nombre
 * @property string $tipo_identificacion
 * @property string $documento
 * @property string $cargo
 * @property int|null $user_id
 * @property string|null $firma_codigo Trazos de la firma, cifrados.
 * @property string|null $huella_codigo Plantilla de minucias, cifrada.
 * @property string|null $huella_hash SHA-256 de la plantilla de huella.
 * @property string|null $huella_formato ISO_19794_2 | ANSI_378
 * @property string|null $huella_dedo
 * @property int $status 0=Inactivo, 1=En Proceso, 2=Aprobado
 * @property int|null $aprobado_por
 * @property \Carbon\Carbon|null $aprobado_at
 * @property int|null $reemplaza_id
 * @property-read bool $tiene_firma
 * @property-read bool $tiene_huella
 * @property-read string|null $huella_codigo_corto Primeros caracteres del hash de la huella, para el sello impreso.
 */
class DocFirmante extends Model
{
    use HasFactory, HasFilterScopes, HasSortingScopes, SoftDeletes;

    public const STATUS_INACTIVO = 0;

    public const STATUS_EN_PROCESO = 1;

    public const STATUS_APROBADO = 2;

    /** Campos que todavía pueden cambiar cuando el firmante ya no está En Proceso. */
    private const CAMPOS_DEL_FLUJO = ['status', 'aprobado_por', 'aprobado_at', 'deleted_at', 'updated_at'];

    protected $table = 'doc_firmantes';

    protected $guarded = ['id'];

    protected $hidden = ['firma_codigo', 'huella_codigo'];

    protected $casts = [
        'status' => 'integer',
        'aprobado_at' => 'datetime',
    ];

    /**
     * Impide modificar los datos de un firmante que ya fue aprobado.
     */
    protected static function booted(): void
    {
        static::updating(function (self $firmante) {
            if ($firmante->getOriginal('status') === self::STATUS_EN_PROCESO) {
                return;
            }

            if (array_diff(array_keys($firmante->getDirty()), self::CAMPOS_DEL_FLUJO) !== []) {
                throw new LogicException('Un firmante aprobado no se modifica: cree uno nuevo que lo reemplace.');
            }
        });
    }

    /**
     * Opciones de estado.
     *
     * @return array<int, string>
     */
    public static function getStatusOptions(): array
    {
        return [
            self::STATUS_INACTIVO => 'Inactivo',
            self::STATUS_EN_PROCESO => 'En Proceso',
            self::STATUS_APROBADO => 'Aprobado',
        ];
    }

    /**
     * Texto del estado.
     */
    public static function getStatusText(?int $status): string
    {
        return self::getStatusOptions()[$status] ?? 'Desconocido';
    }

    /**
     * Usuario del sistema al que corresponde el firmante, si lo es.
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Usuario que aprobó el firmante.
     */
    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    /**
     * Firmante al que sustituye.
     */
    public function reemplaza(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reemplaza_id');
    }

    /**
     * Firmantes aprobados: los únicos que se pueden elegir en una plantilla.
     */
    public function scopeAprobados(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APROBADO);
    }

    /**
     * Filtros del listado: búsqueda por nombre, documento o cargo, y estado.
     *
     * @param  array<string, mixed>  $filters
     */
    public function scopeWithFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when(! empty($filters['search']), function (Builder $q) use ($filters) {
                $q->where(function (Builder $w) use ($filters) {
                    $w->where('nombre', 'like', '%'.$filters['search'].'%')
                        ->orWhere('documento', 'like', '%'.$filters['search'].'%')
                        ->orWhere('cargo', 'like', '%'.$filters['search'].'%');
                });
            })
            ->when(isset($filters['status']) && $filters['status'] !== '',
                fn (Builder $q) => $q->where('status', (int) $filters['status']));
    }

    /**
     * Guarda la firma como trazos cifrados; null la quita.
     *
     * @param  array<string, mixed>|null  $trazos  Firma en el formato de la regla FirmaTrazos.
     */
    public function fijarFirma(?array $trazos): void
    {
        $this->firma_codigo = $trazos === null
            ? null
            : app(FirmasCifradoService::class)->cifrar(json_encode($trazos, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Guarda la huella cifrada con su formato, dedo y resumen; null la quita.
     *
     * @param  array{codigo: string, formato: string, dedo: string}|null  $huella
     */
    public function fijarHuella(?array $huella): void
    {
        $servicio = app(FirmasCifradoService::class);

        $this->huella_codigo = $huella ? $servicio->cifrar($huella['codigo']) : null;
        $this->huella_hash = $huella ? $servicio->resumen($huella['codigo']) : null;
        $this->huella_formato = $huella['formato'] ?? null;
        $this->huella_dedo = $huella['dedo'] ?? null;
    }

    /**
     * Si el firmante tiene firma registrada.
     */
    public function getTieneFirmaAttribute(): bool
    {
        return filled($this->firma_codigo);
    }

    /**
     * Si el firmante tiene huella registrada.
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
