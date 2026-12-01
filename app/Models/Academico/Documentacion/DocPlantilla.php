<?php

namespace App\Models\Academico\Documentacion;

use App\Models\User;
use App\Traits\Academico\HasPlantillaDocumentoStatus;
use App\Traits\HasFilterScopes;
use App\Traits\HasSortingScopes;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Modelo DocPlantilla — versión del contenido de un tipo de documento.
 *
 * Cada fila es una versión completa e independiente: al publicar un contenido
 * nuevo se crea otra versión y se cierra la vigencia de la anterior, de modo
 * que el histórico queda intacto. Así, un contrato firmado bajo la versión de
 * 2024 se sigue resolviendo contra esa versión aunque hoy esté vigente otra.
 *
 * Flujo de estados: En Proceso → Aprobada → Activa, con Inactiva alcanzable
 * desde cualquier estado. Solo las versiones que llegaron a estar activas
 * (Activa o Inactiva con fecha_inicio) pueden generar documentos.
 *
 * @property int $id
 * @property int $tipo_documento_id
 * @property string $nombre Etiqueta interna de la versión (no se imprime).
 * @property string|null $titulo Título impreso del documento; si es nulo se usa el nombre del tipo.
 * @property int $version Número de versión dentro del tipo.
 * @property string $contenido_html Contenido con los marcadores {{variable}}.
 * @property int $status 0=Inactiva, 1=En Proceso, 2=Aprobada, 3=Activa.
 * @property \Carbon\Carbon|null $fecha_inicio
 * @property \Carbon\Carbon|null $fecha_fin
 * @property int|null $version_anterior_id
 * @property int|null $creado_por
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * @property-read DocTipoDocumento $tipoDocumento
 * @property-read DocPlantilla|null $versionAnterior
 * @property-read User|null $creador
 * @property-read \Illuminate\Database\Eloquent\Collection<int, DocPlantillaBloque> $bloques
 * @property-read \Illuminate\Database\Eloquent\Collection<int, DocPlantillaFirma> $firmas
 */
class DocPlantilla extends Model
{
    use HasFactory;
    use HasFilterScopes;
    use HasPlantillaDocumentoStatus;
    use HasSortingScopes;
    use SoftDeletes;

    public const STATUS_INACTIVA = 0;

    public const STATUS_EN_PROCESO = 1;

    public const STATUS_APROBADA = 2;

    public const STATUS_ACTIVA = 3;

    protected $table = 'doc_plantillas';

    protected $guarded = ['id'];

    protected $casts = [
        'tipo_documento_id' => 'integer',
        'version' => 'integer',
        'status' => 'integer',
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
        'version_anterior_id' => 'integer',
        'creado_por' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Tipo de documento al que pertenece la versión.
     */
    public function tipoDocumento(): BelongsTo
    {
        return $this->belongsTo(DocTipoDocumento::class, 'tipo_documento_id');
    }

    /**
     * Título que se imprime en el documento.
     *
     * Lo define la plantilla, no el nombre de la versión: una hoja de matrícula se
     * titula igual en la versión 1 que en la 100. Si la plantilla no lo define se
     * usa el nombre del tipo de documento.
     */
    public function tituloImpreso(): string
    {
        return $this->titulo ?: (string) $this->tipoDocumento?->nombre;
    }

    /**
     * Versión de la que se clonó esta plantilla.
     */
    public function versionAnterior(): BelongsTo
    {
        return $this->belongsTo(self::class, 'version_anterior_id');
    }

    /**
     * Configuración de impresión de los bloques de esta versión.
     */
    public function bloques(): HasMany
    {
        return $this->hasMany(DocPlantillaBloque::class, 'plantilla_id');
    }

    /**
     * Espacios de firma de esta versión: quién firma el documento.
     */
    public function firmas(): HasMany
    {
        return $this->hasMany(DocPlantillaFirma::class, 'plantilla_id')->orderBy('orden')->orderBy('id');
    }

    /**
     * Usuario que creó la versión.
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /**
     * Búsqueda del listado de versiones: por el nombre de la versión, por el nombre o el código
     * de su tipo de documento y por el número de versión ("2" o "v2").
     *
     * Reemplaza el scope genérico de HasFilterScopes, que solo mira la columna `nombre` y dejaba
     * sin encontrar una versión llamada «Versión inicial» al buscar por su tipo de documento.
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        $texto = trim($search);
        $numeroVersion = preg_match('/^v?\s*(\d+)$/i', $texto, $coincidencia) ? (int) $coincidencia[1] : null;

        return $query->where(function (Builder $q) use ($texto, $numeroVersion) {
            $q->where('nombre', 'like', '%'.$texto.'%')
                ->orWhereHas('tipoDocumento', function (Builder $tipo) use ($texto) {
                    $tipo->where('nombre', 'like', '%'.$texto.'%')
                        ->orWhere('codigo', 'like', '%'.$texto.'%');
                })
                ->when($numeroVersion !== null, fn (Builder $v) => $v->orWhere('version', $numeroVersion));
        });
    }

    /**
     * Scope de las versiones publicables como origen de un documento.
     *
     * Solo las versiones que alcanzaron el estado Activa participan: las que
     * siguen activas y las que ya fueron cerradas conservando su ventana de
     * vigencia histórica.
     */
    public function scopePublicadas(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_ACTIVA, self::STATUS_INACTIVA])
            ->whereNotNull('fecha_inicio');
    }

    /**
     * Scope de las versiones cuya vigencia contiene la fecha indicada.
     */
    public function scopeVigentesEn(Builder $query, Carbon $fecha): Builder
    {
        return $query->publicadas()
            ->whereDate('fecha_inicio', '<=', $fecha)
            ->where(function (Builder $q) use ($fecha) {
                $q->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', $fecha);
            });
    }

    /**
     * Calcula el siguiente número de versión de un tipo de documento.
     */
    public static function siguienteVersion(int $tipoDocumentoId): int
    {
        return (int) static::withTrashed()
            ->where('tipo_documento_id', $tipoDocumentoId)
            ->max('version') + 1;
    }

    /**
     * Campos permitidos para ordenamiento dinámico.
     *
     * @return array<int, string>
     */
    protected function getAllowedSortFields(): array
    {
        return ['nombre', 'version', 'status', 'fecha_inicio', 'fecha_fin', 'created_at', 'updated_at'];
    }
}
