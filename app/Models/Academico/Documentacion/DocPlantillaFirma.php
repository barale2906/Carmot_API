<?php

namespace App\Models\Academico\Documentacion;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo DocPlantillaFirma — espacio de firma de una versión de plantilla.
 *
 * Define quién firma el documento. El rol `funcionario` apunta a un firmante aprobado del
 * instituto; `estudiante`, `acudiente` y `contratante` se capturan al matricular
 * (`contratante` es el estudiante si es mayor de edad y su acudiente si es menor).
 *
 * @property int $id
 * @property int $plantilla_id
 * @property string $clave firma_1, firma_2… (se usa en {{ firma.firma_1 }}).
 * @property string $etiqueta
 * @property string $rol estudiante | acudiente | contratante | funcionario
 * @property int|null $firmante_id
 * @property bool $con_huella
 * @property int $orden
 * @property-read DocPlantilla $plantilla
 * @property-read DocFirmante|null $firmante
 */
class DocPlantillaFirma extends Model
{
    public const ROL_ESTUDIANTE = 'estudiante';

    public const ROL_ACUDIENTE = 'acudiente';

    public const ROL_CONTRATANTE = 'contratante';

    public const ROL_FUNCIONARIO = 'funcionario';

    public const ROLES = [
        self::ROL_ESTUDIANTE,
        self::ROL_ACUDIENTE,
        self::ROL_CONTRATANTE,
        self::ROL_FUNCIONARIO,
    ];

    protected $table = 'doc_plantilla_firmas';

    protected $guarded = ['id'];

    protected $casts = [
        'plantilla_id' => 'integer',
        'firmante_id' => 'integer',
        'con_huella' => 'boolean',
        'orden' => 'integer',
    ];

    /**
     * Versión de plantilla a la que pertenece el espacio.
     */
    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(DocPlantilla::class, 'plantilla_id');
    }

    /**
     * Firmante aprobado asignado (solo en espacios de rol funcionario).
     */
    public function firmante(): BelongsTo
    {
        return $this->belongsTo(DocFirmante::class, 'firmante_id');
    }
}
