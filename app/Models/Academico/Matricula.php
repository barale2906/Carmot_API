<?php

namespace App\Models\Academico;

use App\Models\Configuracion\Eps;
use App\Models\Configuracion\Poblacion;
use App\Models\Configuracion\Sede;
use App\Models\Crm\Referido;
use App\Models\Financiero\Cartera\Cartera;
use App\Models\Financiero\Descuento\Descuento;
use App\Models\Financiero\Lp\LpPrecioProducto;
use App\Models\Financiero\ReciboPago\ReciboPago;
use App\Models\Traslados\MatriculaTraslado;
use App\Models\User;
use App\Services\Financiero\CarteraGeneradorService;
use App\Services\Financiero\MatriculaDescuentoService;
use App\Traits\HasActiveStatus;
use App\Traits\HasFilterScopes;
use App\Traits\HasRelationScopes;
use App\Traits\HasSortingScopes;
use App\Traits\RegistraCambios;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Modelo Matricula
 *
 * Representa la matrícula de un estudiante en un curso/ciclo, incluyendo
 * todos los datos personales, socioeconómicos y de proceso de inscripción.
 *
 * @property int $id
 * @property int $curso_id
 * @property int $ciclo_id
 * @property int|null $programacion_id Programación elegida al matricular (define la jornada)
 * @property int $estudiante_id
 * @property int $matriculado_por_id
 * @property int $comercial_id
 * @property int|null $referido_id lead del CRM del que proviene
 * @property string $fecha_matricula
 * @property string $fecha_inicio
 * @property float $monto
 * @property float|null $valor_cuota
 * @property int|null $numero_cuotas Número de cuotas, tomado del precio de lista vinculado
 * @property string|null $observaciones
 * @property string|null $tipo_identificacion CC | CE | TI | RC | PA | PT | OT
 * @property string|null $departamento_expedicion
 * @property string|null $ciudad_expedicion
 * @property string|null $fecha_nacimiento
 * @property string|null $genero M | F | N | T | O
 * @property string|null $estado_civil SO | CA | UL | DI | VI | SE
 * @property string|null $grupo_sanguineo A | B | AB | O
 * @property string|null $rh P | N
 * @property string|null $direccion
 * @property int|null $lugar_origen_id
 * @property string|null $celular
 * @property string|null $telefono
 * @property string|null $nivel_educacion PE | PR | SE | ME | SN | TC | TG | PF | ES | MA | DO | OT
 * @property string|null $ocupacion Oficio o profesión (texto libre)
 * @property string|null $situacion_ocupacional EM | EB | ES | DE | IN (catálogo SITUACIONES_OCUPACIONALES)
 * @property string|null $empresa
 * @property int|null $estrato 1-6
 * @property string|null $regimen_salud CO | SU | ES | EX
 * @property int|null $nivel_sisben Clave de NIVELES_SISBEN (1-13)
 * @property bool|null $enfermedad_prioritaria
 * @property bool|null $discapacidad
 * @property string|null $tipo_discapacidad Clave de TIPOS_DISCAPACIDAD (solo si discapacidad = true)
 * @property string|null $enfermedad_detalle Enfermedad de atención prioritaria (solo si enfermedad_prioritaria = true)
 * @property bool|null $conocimiento_curso
 * @property string|null $como_entero_curso
 * @property string|null $talla_overol
 * @property string|null $talla_botas
 * @property string|null $nombre_contacto
 * @property string|null $telefono_contacto
 * @property string|null $correo_contacto
 * @property string|null $acudiente_tipo_identificacion CC | CE | TI | RC | PA | OT (solo estudiantes menores de edad)
 * @property string|null $acudiente_documento
 * @property string|null $acudiente_departamento_expedicion
 * @property string|null $acudiente_ciudad_expedicion
 * @property string|null $acudiente_parentesco Relación del acudiente con el estudiante
 * @property string|null $acudiente_direccion
 * @property-read bool $es_menor Menos de 18 años cumplidos el día de la matrícula
 * @property-read int|null $edad Años cumplidos el día de la matrícula
 * @property-read array<string, string> $contratante Quien firma los contratos: el estudiante o su acudiente
 * @property bool $aprueba_uso_imagen
 * @property string|null $multiculturalidad Identidad cultural: indígena, afrodescendiente, raizal, palenquero, rom, mestizo u otro
 * @property bool $desplazado Población desplazada
 * @property bool $poblacion_frontera Población de frontera
 * @property bool $cabeza_familia Cabeza de familia
 * @property bool $reinsertado Población reinsertada
 * @property string|null $foto
 * @property int $status 0: Inactivo | 1: Activo | 2: Anulado
 * @property int $estado_academico 1 Activo | 2 Aplazado | 3 Desertado | 4 Retirado | 5 Graduado | 6 Reprobado | 7 Pendiente por iniciar
 * @property \Illuminate\Support\Carbon|null $fecha_estado_academico
 * @property bool $desercion_automatica Desertada por el sistema (2 fallas seguidas); vuelve a Activo al registrarle asistencia
 * @property-read \App\Models\Academico\Curso          $curso
 * @property-read \App\Models\Academico\Ciclo          $ciclo
 * @property-read \App\Models\User                     $estudiante
 * @property-read \App\Models\User                     $matriculadoPor
 * @property-read \App\Models\User                     $comercial
 * @property-read \App\Models\Configuracion\Poblacion  $lugarOrigen
 */
class Matricula extends Model
{
    use HasActiveStatus, HasFactory, HasFilterScopes, HasRelationScopes, HasSortingScopes, RegistraCambios, SoftDeletes;

    /**
     * Relaciones que los accessors y el contexto de los documentos leen sin que la ruta
     * de la variable las nombre (`lugar_origen_texto`, datos de la sede del instituto).
     * Se reconstruyen a la fecha de matrícula junto con las que citan las variables.
     */
    public const RELACIONES_DE_ACCESORES = ['lugarOrigen', 'sede', 'estudiante'];

    /** Años cumplidos desde los que una persona puede firmar contratos por sí misma. */
    public const MAYORIA_DE_EDAD = 18;

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $dates = ['deleted_at'];

    // -------------------------------------------------------------------------
    // Catálogos de valores permitidos (usados en validaciones y en el Resource)
    // -------------------------------------------------------------------------

    /** Estado académico del estudiante (independiente del `status` administrativo). */
    public const ESTADO_ACTIVO = 1;

    public const ESTADO_APLAZADO = 2;

    public const ESTADO_DESERTADO = 3;

    public const ESTADO_RETIRADO = 4;

    public const ESTADO_GRADUADO = 5;

    public const ESTADO_REPROBADO = 6;

    public const ESTADO_PENDIENTE_INICIO = 7;

    public const ESTADOS_ACADEMICOS = [
        self::ESTADO_ACTIVO => 'Activo',
        self::ESTADO_APLAZADO => 'Aplazado',
        self::ESTADO_DESERTADO => 'Desertado',
        self::ESTADO_RETIRADO => 'Retirado',
        self::ESTADO_GRADUADO => 'Graduado',
        self::ESTADO_REPROBADO => 'Reprobado',
        self::ESTADO_PENDIENTE_INICIO => 'Pendiente por iniciar',
    ];

    /**
     * Estado con el que nace una matrícula según el inicio de su ciclo: Activo si el curso ya
     * comenzó (o el ciclo no tiene fecha de inicio) y Pendiente por iniciar si aún no.
     * El estado pendiente pasa a Activo solo, cuando llega la fecha de inicio del ciclo.
     */
    public static function estadoInicialPara(?Ciclo $ciclo): int
    {
        return $ciclo?->fecha_inicio && $ciclo->fecha_inicio->gt(today())
            ? self::ESTADO_PENDIENTE_INICIO
            : self::ESTADO_ACTIVO;
    }

    /**
     * Estados que cierran la formación: la matrícula deja de estar vigente (status 0),
     * con lo que libera el cupo del ciclo y permite una nueva matrícula en el curso.
     */
    public const ESTADOS_ACADEMICOS_FINALES = [
        self::ESTADO_DESERTADO,
        self::ESTADO_RETIRADO,
        self::ESTADO_GRADUADO,
        self::ESTADO_REPROBADO,
    ];

    /**
     * Estados con los que se cierra el ciclo cursado (resultado académico). Solo se llega
     * a ellos desde Activo y solo se sale de ellos de vuelta a Activo, para corregir un error.
     */
    public const ESTADOS_ACADEMICOS_CIERRE = [
        self::ESTADO_GRADUADO,
        self::ESTADO_REPROBADO,
    ];

    public const TIPOS_IDENTIFICACION = [
        'CC' => 'Cédula de Ciudadanía',
        'CE' => 'Cédula de Extranjería',
        'TI' => 'Tarjeta de Identidad',
        'RC' => 'Registro Civil',
        'PA' => 'Pasaporte',
        'PT' => 'Permiso por protección temporal',
        'OT' => 'Otro',
    ];

    public const GENEROS = [
        'M' => 'Masculino',
        'F' => 'Femenino',
        'N' => 'No binario',
        'T' => 'Trans',
        'O' => 'Otro',
    ];

    public const ESTADOS_CIVILES = [
        'SO' => 'Soltero',
        'CA' => 'Casado',
        'UL' => 'Unión libre',
        'DI' => 'Divorciado',
        'VI' => 'Viudo',
        'SE' => 'Separado',
    ];

    public const GRUPOS_SANGUINEOS = [
        'A' => 'A',
        'B' => 'B',
        'AB' => 'AB',
        'O' => 'O',
    ];

    public const RHS = [
        'P' => 'Positivo',
        'N' => 'Negativo',
    ];

    public const NIVELES_EDUCACION = [
        'PE' => 'Preescolar',
        'PR' => 'Primaria',
        'SE' => 'Secundaria',
        'ME' => 'Media',
        'SN' => 'Sin estudios',
        'TC' => 'Técnico',
        'TG' => 'Tecnólogo',
        'PF' => 'Profesional',
        'ES' => 'Especialización',
        'MA' => 'Maestría',
        'DO' => 'Doctorado',
        'OT' => 'Otro',
    ];

    public const REGIMENES_SALUD = [
        'CO' => 'Contributivo',
        'SU' => 'Subsidiado',
        'ES' => 'Especial',
        'EX' => 'Excepción',
    ];

    /** Situación ocupacional actual del estudiante (la ocupación como oficio sigue siendo texto libre). */
    public const SITUACIONES_OCUPACIONALES = [
        'EM' => 'Empleado',
        'EB' => 'Estudiante de básica / media',
        'ES' => 'Estudiante superior',
        'DE' => 'Desempleado',
        'IN' => 'Independiente',
    ];

    /** Nivel del Sisbén (versión 2: niveles 1 a 3; versión 3: rangos de puntaje). */
    public const NIVELES_SISBEN = [
        1 => 'Sisbén V2 - Nivel 1',
        2 => 'Sisbén V2 - Nivel 2',
        3 => 'Sisbén V2 - Nivel 3',
        4 => 'Sisbén V3 - Rango de 0% a 9%',
        5 => 'Sisbén V3 - Rango de 10% a 19%',
        6 => 'Sisbén V3 - Rango de 20% a 29%',
        7 => 'Sisbén V3 - Rango de 30% a 39%',
        8 => 'Sisbén V3 - Rango de 40% a 49%',
        9 => 'Sisbén V3 - Rango de 50% a 59%',
        10 => 'Sisbén V3 - Rango de 60% a 69%',
        11 => 'Sisbén V3 - Rango de 70% a 79%',
        12 => 'Sisbén V3 - Rango de 80% a 89%',
        13 => 'Sisbén V3 - Rango de 90% a 100%',
    ];

    public const TIPOS_DISCAPACIDAD = [
        'sordera_profunda' => 'Sordera profunda',
        'hipoacusia_baja_audicion' => 'Hipoacusia a baja audición',
        'baja_vision_diagnostica' => 'Baja visión diagnóstica',
        'ceguera' => 'Ceguera',
        'paralisis_cerebral' => 'Parálisis cerebral',
        'lesion_neuromuscular' => 'Lesión Neuromuscular',
        'deficiencia_cognitiva' => 'Deficiencia cognitiva (retardo en el desarrollo)',
    ];

    /**
     * Los atributos que deben ser convertidos a tipos nativos.
     */
    protected $casts = [
        'status' => 'integer',
        'estado_academico' => 'integer',
        'fecha_estado_academico' => 'date',
        'desercion_automatica' => 'boolean',
        'fecha_matricula' => 'date',
        'fecha_inicio' => 'date',
        'fecha_nacimiento' => 'date',
        'monto' => 'decimal:2',
        'valor_cuota' => 'decimal:2',
        'estrato' => 'integer',
        'nivel_sisben' => 'integer',
        'desplazado' => 'boolean',
        'poblacion_frontera' => 'boolean',
        'cabeza_familia' => 'boolean',
        'reinsertado' => 'boolean',
        'enfermedad_prioritaria' => 'boolean',
        'discapacidad' => 'boolean',
        'conocimiento_curso' => 'boolean',
        'aprueba_uso_imagen' => 'boolean',
    ];

    /**
     * Opciones de estado: extiende el trait para incluir "Anulado".
     */
    public static function getActiveStatusOptions(): array
    {
        return [
            0 => 'Inactivo',
            1 => 'Activo',
            2 => 'Anulado',
        ];
    }

    // -------------------------------------------------------------------------
    // Relaciones
    // -------------------------------------------------------------------------

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function ciclo(): BelongsTo
    {
        return $this->belongsTo(Ciclo::class);
    }

    /**
     * Programación elegida al matricular; de ella sale la jornada que define los descuentos.
     */
    public function programacion(): BelongsTo
    {
        return $this->belongsTo(Programacion::class);
    }

    /**
     * Descuentos activados al matricular, congelados con el tipo y valor de ese momento.
     * El pivote guarda aplicacion, tipo, valor y permite_acumulacion.
     */
    public function descuentosCongelados(): BelongsToMany
    {
        return $this->belongsToMany(Descuento::class, 'matricula_descuento', 'matricula_id', 'descuento_id')
            ->withPivot(['aplicacion', 'tipo', 'valor', 'permite_acumulacion'])
            ->withTimestamps();
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'estudiante_id');
    }

    public function matriculadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matriculado_por_id');
    }

    public function comercial(): BelongsTo
    {
        return $this->belongsTo(User::class, 'comercial_id');
    }

    /**
     * Historial de cambios de estado académico, del más reciente al más antiguo.
     */
    public function historialEstados(): HasMany
    {
        return $this->hasMany(MatriculaEstado::class)->latest('fecha')->latest('id');
    }

    /**
     * Lead del CRM del que proviene la matrícula.
     */
    /**
     * Traslados de la matrícula (cambios de programación, curso o sede), del más reciente al más antiguo.
     */
    public function traslados(): HasMany
    {
        return $this->hasMany(MatriculaTraslado::class)->latest('fecha')->latest('id');
    }

    public function referido(): BelongsTo
    {
        return $this->belongsTo(Referido::class);
    }

    /**
     * EPS a la que pertenece el estudiante al momento de la matrícula.
     */
    public function eps(): BelongsTo
    {
        return $this->belongsTo(Eps::class);
    }

    /**
     * Lugar de origen del estudiante (población del sistema).
     */
    public function lugarOrigen(): BelongsTo
    {
        return $this->belongsTo(Poblacion::class, 'lugar_origen_id');
    }

    /**
     * Recibos de pago asociados a esta matrícula (FK matricula_id).
     * Sirve para validar soportes de pago sin pasar por cartera.
     */
    public function recibosPago(): HasMany
    {
        return $this->hasMany(ReciboPago::class);
    }

    /**
     * Carteras (cuentas por cobrar) generadas para esta matrícula.
     */
    public function carteras(): HasMany
    {
        return $this->hasMany(Cartera::class);
    }

    /**
     * Precio de producto vigente en el momento de la matrícula.
     * Guarda la traza del valor y el plan de cuotas usados al matricular.
     */
    public function lpPrecioProducto(): BelongsTo
    {
        return $this->belongsTo(LpPrecioProducto::class, 'lp_precio_producto_id');
    }

    // -------------------------------------------------------------------------
    // Accessors
    // -------------------------------------------------------------------------

    public function getAnuladaAttribute(): bool
    {
        return $this->status === 2;
    }

    public function getActivaAttribute(): bool
    {
        return $this->status === 1;
    }

    public function getEstadoAcademicoTextoAttribute(): ?string
    {
        return self::ESTADOS_ACADEMICOS[$this->estado_academico] ?? null;
    }

    public function getTipoIdentificacionTextoAttribute(): ?string
    {
        return self::TIPOS_IDENTIFICACION[$this->tipo_identificacion] ?? null;
    }

    public function getGeneroTextoAttribute(): ?string
    {
        return self::GENEROS[$this->genero] ?? null;
    }

    public function getEstadoCivilTextoAttribute(): ?string
    {
        return self::ESTADOS_CIVILES[$this->estado_civil] ?? null;
    }

    public function getNivelEducacionTextoAttribute(): ?string
    {
        return self::NIVELES_EDUCACION[$this->nivel_educacion] ?? null;
    }

    public function getSituacionOcupacionalTextoAttribute(): ?string
    {
        return self::SITUACIONES_OCUPACIONALES[$this->situacion_ocupacional] ?? null;
    }

    public function getNivelSisbenTextoAttribute(): ?string
    {
        return self::NIVELES_SISBEN[$this->nivel_sisben] ?? null;
    }

    public function getRegimenSaludTextoAttribute(): ?string
    {
        return self::REGIMENES_SALUD[$this->regimen_salud] ?? null;
    }

    public function getTipoDiscapacidadTextoAttribute(): ?string
    {
        return self::TIPOS_DISCAPACIDAD[$this->tipo_discapacidad] ?? null;
    }

    public function getRhTextoAttribute(): ?string
    {
        return self::RHS[$this->rh] ?? null;
    }

    /**
     * Código visible de la matrícula (MAT-2026-045), el mismo que muestra la hoja del frontend.
     */
    public function getCodigoAttribute(): string
    {
        $anio = ($this->fecha_matricula ?? now())->format('Y');

        return 'MAT-'.$anio.'-'.str_pad((string) $this->id, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Lugar de expedición del documento: "Departamento, Ciudad".
     */
    public function getExpedicionAttribute(): ?string
    {
        return collect([$this->departamento_expedicion, $this->ciudad_expedicion])->filter()->join(', ') ?: null;
    }

    /**
     * Indica si una persona es menor de edad en una fecha. Sin fecha de nacimiento se
     * trata como mayor: no hay forma de saber lo contrario.
     *
     * @param  mixed  $fechaNacimiento  Fecha de nacimiento (cadena, Carbon o null).
     * @param  mixed  $en  Fecha en que se evalúa la edad.
     */
    public static function esMenorDeEdadEn(mixed $fechaNacimiento, mixed $en): bool
    {
        $edad = self::edadEn($fechaNacimiento, $en);

        return $edad !== null && $edad < self::MAYORIA_DE_EDAD;
    }

    /**
     * Años cumplidos en una fecha, o null si no hay fecha de nacimiento o no es válida.
     */
    public static function edadEn(mixed $fechaNacimiento, mixed $en): ?int
    {
        if (! $fechaNacimiento) {
            return null;
        }

        try {
            $nacimiento = Carbon::parse($fechaNacimiento)->startOfDay();
            $referencia = Carbon::parse($en)->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        return $nacimiento->gt($referencia) ? null : $nacimiento->diffInYears($referencia);
    }

    /**
     * Años cumplidos el día de la matrícula.
     */
    public function getEdadAttribute(): ?int
    {
        return self::edadEn($this->fecha_nacimiento, $this->fecha_matricula);
    }

    /**
     * Si el estudiante es menor de edad el día de la matrícula. Un menor no firma los
     * contratos: los firma su acudiente (ver `contratante`).
     */
    public function getEsMenorAttribute(): bool
    {
        return self::esMenorDeEdadEn($this->fecha_nacimiento, $this->fecha_matricula);
    }

    /**
     * Tipo de identificación del acudiente en texto.
     */
    public function getAcudienteTipoIdentificacionTextoAttribute(): ?string
    {
        return self::TIPOS_IDENTIFICACION[$this->acudiente_tipo_identificacion] ?? null;
    }

    /**
     * Lugar de expedición del documento del acudiente: "Departamento, Ciudad".
     */
    public function getAcudienteExpedicionAttribute(): ?string
    {
        return collect([$this->acudiente_departamento_expedicion, $this->acudiente_ciudad_expedicion])->filter()->join(', ') ?: null;
    }

    /**
     * Quien firma los contratos de la matrícula: el propio estudiante si es mayor de edad
     * el día de la matrícula; si es menor, su acudiente (el contacto de emergencia con
     * sus datos de identificación). Un solo acudiente es suficiente.
     *
     * `aclaracion_menor` lleva el texto de `config/documentacion.php` (`menores.aclaracion`)
     * que explica por qué firma el acudiente; queda vacío para un mayor de edad.
     *
     * @return array{nombre: string, documento: string, tipo_identificacion: string, expedicion: string, direccion: string, telefono: string, correo: string, parentesco: string, rol: string, aclaracion_menor: string}
     */
    public function getContratanteAttribute(): array
    {
        $estudiante = $this->estudiante;
        $nombreEstudiante = (string) $estudiante?->name;

        if (! $this->es_menor) {
            return [
                'nombre' => $nombreEstudiante,
                'documento' => (string) $estudiante?->documento,
                'tipo_identificacion' => (string) $this->tipo_identificacion_texto,
                'expedicion' => (string) $this->expedicion,
                'direccion' => (string) $this->direccion,
                'telefono' => (string) ($this->celular ?: $this->telefono),
                'correo' => (string) $estudiante?->email,
                'parentesco' => '',
                'rol' => 'EL ESTUDIANTE',
                'aclaracion_menor' => '',
            ];
        }

        $acudiente = [
            'nombre' => (string) $this->nombre_contacto,
            'documento' => (string) $this->acudiente_documento,
            'tipo_identificacion' => (string) $this->acudiente_tipo_identificacion_texto,
            'expedicion' => (string) $this->acudiente_expedicion,
            'direccion' => (string) $this->acudiente_direccion,
            'telefono' => (string) $this->telefono_contacto,
            'correo' => (string) $this->correo_contacto,
            'parentesco' => (string) $this->acudiente_parentesco,
            'rol' => 'EL ACUDIENTE, en representación de '.$nombreEstudiante,
        ];

        $acudiente['aclaracion_menor'] = strtr((string) config('documentacion.menores.aclaracion'), [
            ':estudiante' => $nombreEstudiante,
            ':edad' => (string) $this->edad,
            ':acudiente' => $acudiente['nombre'],
            ':tipo_documento' => $acudiente['tipo_identificacion'],
            ':documento' => $acudiente['documento'],
            ':parentesco' => $acudiente['parentesco'],
        ]);

        return $acudiente;
    }

    /**
     * Tipo de sangre completo: "O Positivo".
     */
    public function getTipoSangreAttribute(): ?string
    {
        return trim(($this->grupo_sanguineo ?? '').' '.($this->rh_texto ?? '')) ?: null;
    }

    /**
     * Lugar de origen con su departamento: "Medellín (Antioquia)".
     */
    public function getLugarOrigenTextoAttribute(): ?string
    {
        $lugar = $this->lugarOrigen;

        if (! $lugar) {
            return null;
        }

        return $lugar->nombre.($lugar->provincia ? ' ('.$lugar->provincia.')' : '');
    }

    /**
     * Descuentos congelados al matricular, en una línea por descuento.
     *
     * Muestra el tipo y valor del momento de la matrícula, no los actuales del descuento.
     */
    public function getDescuentosTextoAttribute(): ?string
    {
        $aplicaciones = [
            Descuento::APLICACION_MATRICULA => 'la matrícula',
            Descuento::APLICACION_CUOTA => 'cada cuota',
            Descuento::APLICACION_VALOR_TOTAL => 'el valor total',
        ];

        return $this->descuentosCongelados->map(function (Descuento $descuento) use ($aplicaciones) {
            $valor = $descuento->pivot->tipo === Descuento::TIPO_PORCENTUAL
                ? rtrim(rtrim(number_format((float) $descuento->pivot->valor, 2, ',', '.'), '0'), ',').' %'
                : '$ '.number_format((float) $descuento->pivot->valor, 0, ',', '.');

            return $descuento->nombre.': '.$valor.' sobre '.($aplicaciones[$descuento->pivot->aplicacion] ?? $descuento->pivot->aplicacion);
        })->join('; ') ?: null;
    }

    /**
     * Día del mes en que vencen las mensualidades, calculado del cuadro de cartera vigente.
     *
     * Cambia si la cartera cambia (aplazamiento, acuerdo de pago). Para lo que se
     * firmó al matricular se usa `dia_pago`, que se guarda al generar la cartera.
     *
     * Si el ciclo inicia el 10 de octubre las cuotas vencen el 10 de cada mes y
     * el valor es 10. Reglas para que el día refleje el plan vigente:
     *  - Se ignoran las cuotas anuladas o reestructuradas (En Acuerdo) y la
     *    cuota 0, que es el cargo de matrícula y vence el día en que se matricula.
     *  - Si hay cuotas pendientes solo cuentan ellas: tras un acuerdo de pago o
     *    un aplazamiento del ciclo el día vigente es el del plan nuevo.
     *  - Se prefieren las cuotas 2 en adelante, porque la cuota 1 vence el día
     *    de la matrícula cuando el ciclo ya había iniciado.
     *  - Gana el día más repetido y, en empate, el mayor: así un día 29-31 no se
     *    pierde en los meses cortos, donde la cuota vence antes (30 de abril) o,
     *    en carteras generadas antes de sumar meses sin desbordar, a inicios
     *    del mes siguiente.
     *
     * @return int|null null si la matrícula no tiene mensualidades (contado).
     */
    public function diaPagoVigente(): ?int
    {
        $cuotas = $this->carteras
            ->whereNotIn('status', [Cartera::getStatusKey('Anulada'), Cartera::getStatusKey('En Acuerdo')])
            ->where('numero_cuota', '>=', 1);

        $pendientes = $cuotas->whereIn('status', [Cartera::getStatusKey('Activa'), Cartera::getStatusKey('Abonada')]);
        $vigentes = $pendientes->isNotEmpty() ? $pendientes : $cuotas;
        $desdeSegunda = $vigentes->where('numero_cuota', '>=', 2);
        $mensualidades = $desdeSegunda->isNotEmpty() ? $desdeSegunda : $vigentes;

        if ($mensualidades->isEmpty()) {
            return null;
        }

        $frecuencias = $mensualidades->countBy(fn (Cartera $cuota) => $cuota->fecha_vencimiento->day);
        $maxima = $frecuencias->max();

        return (int) $frecuencias->filter(fn (int $veces) => $veces === $maxima)->keys()->max();
    }

    /**
     * Día de pago de la matrícula.
     *
     * Devuelve el que se guardó al matricular, que no cambia con la cartera. Las
     * matrículas anteriores a que se guardara (o de contado) lo calculan de la cartera.
     */
    public function getDiaPagoAttribute(mixed $valor): ?int
    {
        return $valor !== null ? (int) $valor : $this->diaPagoVigente();
    }

    /**
     * Campos de proceso que cambian con la operación diaria y no hacen parte de los
     * datos que se firman: tienen su propio historial (estados y traslados).
     *
     * @return array<int, string>
     */
    public function camposSinHistorial(): array
    {
        return ['status', 'estado_academico', 'fecha_estado_academico', 'desercion_automatica'];
    }

    // -------------------------------------------------------------------------
    // Scopes
    // -------------------------------------------------------------------------

    public function scopeSearch($query, $search)
    {
        return $query->whereHas('estudiante', function ($q) use ($search) {
            $q->where('primer_nombre', 'like', '%'.$search.'%')
                ->orWhere('segundo_nombre', 'like', '%'.$search.'%')
                ->orWhere('primer_apellido', 'like', '%'.$search.'%')
                ->orWhere('segundo_apellido', 'like', '%'.$search.'%');
        })->orWhereHas('curso', function ($q) use ($search) {
            $q->where('nombre', 'like', '%'.$search.'%');
        });
    }

    public function scopeByCurso($query, $cursoId)
    {
        return $query->where('curso_id', $cursoId);
    }

    public function scopeByCiclo($query, $cicloId)
    {
        return $query->where('ciclo_id', $cicloId);
    }

    public function scopeBySede($query, $sedeId)
    {
        return $query->where('sede_id', $sedeId);
    }

    public function scopeByEstudiante($query, $estudianteId)
    {
        return $query->where('estudiante_id', $estudianteId);
    }

    public function scopeByFechaMatriculaRange($query, $fechaInicio, $fechaFin)
    {
        return $query->whereBetween('fecha_matricula', [$fechaInicio, $fechaFin]);
    }

    public function scopeByMontoRange($query, $montoMin, $montoMax)
    {
        return $query->whereBetween('monto', [$montoMin, $montoMax]);
    }

    public function scopeAnuladas($query)
    {
        return $query->where('status', 2);
    }

    /**
     * Matrículas vigentes (status = 1). Las inactivas (finalizadas/canceladas)
     * y las anuladas no cuentan como vigentes.
     */
    public function scopeVigentes($query)
    {
        return $query->where('status', 1);
    }

    /**
     * Matrículas a las que se les toma asistencia: las vigentes y activas, y las desertadas
     * automáticamente por fallas (siguen en la planilla para poder reactivarse al asistir).
     */
    public function scopeParaAsistencia($query)
    {
        return $query->where(function ($q) {
            $q->where(fn ($activa) => $activa->where('status', 1)->where('estado_academico', self::ESTADO_ACTIVO))
                ->orWhere(fn ($desertada) => $desertada->where('estado_academico', self::ESTADO_DESERTADO)->where('desercion_automatica', true));
        });
    }

    /**
     * Scope compuesto de filtros (sobrescribe el del trait).
     */
    public function scopeWithFilters($query, array $filters)
    {
        return $query
            ->when(isset($filters['search']) && $filters['search'], fn ($q) => $q->search($filters['search']))
            ->when(isset($filters['status']) && $filters['status'] !== null, fn ($q) => $q->byStatus($filters['status']))
            ->when(isset($filters['curso_id']) && $filters['curso_id'], fn ($q) => $q->byCurso($filters['curso_id']))
            ->when(isset($filters['ciclo_id']) && $filters['ciclo_id'], fn ($q) => $q->byCiclo($filters['ciclo_id']))
            ->when(isset($filters['estudiante_id']) && $filters['estudiante_id'], fn ($q) => $q->byEstudiante($filters['estudiante_id']))
            ->when(! empty($filters['sede_id']), fn ($q) => $q->bySede($filters['sede_id']))
            ->when(! empty($filters['estado_academico']), fn ($q) => $q->where('estado_academico', $filters['estado_academico']))
            ->when(
                isset($filters['fecha_matricula_inicio']) && isset($filters['fecha_matricula_fin']),
                fn ($q) => $q->byFechaMatriculaRange($filters['fecha_matricula_inicio'], $filters['fecha_matricula_fin'])
            )
            ->when(
                isset($filters['monto_min']) && isset($filters['monto_max']),
                fn ($q) => $q->byMontoRange($filters['monto_min'], $filters['monto_max'])
            )
            ->when(isset($filters['include_trashed']) && $filters['include_trashed'], fn ($q) => $q->withTrashed())
            ->when(isset($filters['only_trashed']) && $filters['only_trashed'], fn ($q) => $q->onlyTrashed());
    }

    protected function getAllowedSortFields(): array
    {
        return [
            'fecha_matricula',
            'fecha_inicio',
            'fecha_nacimiento',
            'monto',
            'valor_cuota',
            'status',
            'created_at',
            'updated_at',
        ];
    }

    protected function getAllowedRelations(): array
    {
        return [
            'curso',
            'ciclo',
            'programacion',
            'descuentosCongelados',
            'estudiante',
            'matriculadoPor',
            'comercial',
            'lugarOrigen',
            'recibosPago',
            'carteras',
            'lpPrecioProducto',
            'referido',
            'historialEstados',
            'traslados',
        ];
    }

    protected function getDefaultRelations(): array
    {
        return ['curso', 'ciclo', 'estudiante'];
    }

    protected function getCountableRelations(): array
    {
        return [];
    }

    // -------------------------------------------------------------------------
    // Lógica de negocio — contadores de inscritos en ciclo/grupos y vínculo curso/estudiante
    // -------------------------------------------------------------------------

    protected function incrementarInscritos(?int $cicloId = null): void
    {
        $cicloId = $cicloId ?? $this->ciclo_id;

        if (! $cicloId) {
            return;
        }

        $ciclo = Ciclo::with('grupos')->find($cicloId);
        if (! $ciclo) {
            return;
        }

        $ciclo->increment('inscritos');

        foreach ($ciclo->grupos as $grupo) {
            $grupo->increment('inscritos');
        }
    }

    protected function decrementarInscritos(?int $cicloId = null): void
    {
        $cicloId = $cicloId ?? $this->ciclo_id;

        if (! $cicloId) {
            return;
        }

        $ciclo = Ciclo::with('grupos')->find($cicloId);
        if (! $ciclo) {
            return;
        }

        if ($ciclo->inscritos > 0) {
            $ciclo->decrement('inscritos');
        }

        foreach ($ciclo->grupos as $grupo) {
            if ($grupo->inscritos > 0) {
                $grupo->decrement('inscritos');
            }
        }
    }

    protected function attachEstudianteACurso(?int $cursoId = null): void
    {
        $cursoId = $cursoId ?? $this->curso_id;

        if (! $cursoId || ! $this->estudiante_id) {
            return;
        }

        $curso = Curso::find($cursoId);
        if (! $curso) {
            return;
        }

        $curso->estudiantes()->syncWithoutDetaching([$this->estudiante_id]);
    }

    /**
     * Desvincula al estudiante del curso, salvo que conserve otra matrícula
     * activa en ese mismo curso (p. ej. en un ciclo distinto).
     */
    protected function detachEstudianteDeCurso(?int $cursoId = null): void
    {
        $cursoId = $cursoId ?? $this->curso_id;

        if (! $cursoId || ! $this->estudiante_id) {
            return;
        }

        $tieneOtraMatriculaActiva = static::where('estudiante_id', $this->estudiante_id)
            ->where('curso_id', $cursoId)
            ->where('status', 1)
            ->where('id', '!=', $this->id)
            ->exists();

        if ($tieneOtraMatriculaActiva) {
            return;
        }

        $curso = Curso::find($cursoId);
        if (! $curso) {
            return;
        }

        $curso->estudiantes()->detach($this->estudiante_id);
    }

    /**
     * Guarda el día de pago que resulta de la cartera recién generada, para que los
     * documentos firmados al matricular no cambien con aplazamientos o acuerdos de pago.
     */
    public function fijarDiaPago(): void
    {
        $this->unsetRelation('carteras');
        $dia = $this->diaPagoVigente();

        static::whereKey($this->getKey())->update(['dia_pago' => $dia]);
        $this->setAttribute('dia_pago', $dia);
    }

    protected static function boot()
    {
        parent::boot();

        // El detalle solo aplica mientras la condición correspondiente esté marcada.
        static::saving(function ($matricula) {
            if (! $matricula->discapacidad) {
                $matricula->tipo_discapacidad = null;
            }
            if (! $matricula->enfermedad_prioritaria) {
                $matricula->enfermedad_detalle = null;
            }

            // El número de cuotas sale del precio de lista vinculado (variable numero_cuotas del contrato, F08)
            if ($matricula->lp_precio_producto_id && ($matricula->isDirty('lp_precio_producto_id') || $matricula->numero_cuotas === null)) {
                $matricula->numero_cuotas = LpPrecioProducto::whereKey($matricula->lp_precio_producto_id)->value('numero_cuotas');
            }
        });

        static::created(function ($matricula) {
            // El lead del CRM queda matriculado aunque la matrícula nazca inactiva:
            // la conversión comercial ya ocurrió.
            if ($matricula->referido_id) {
                $matricula->referido?->marcarMatriculado($matricula);
            }

            if ($matricula->status === 1) {
                $matricula->incrementarInscritos();
                $matricula->attachEstudianteACurso();

                // Activa y congela los descuentos de matrícula que aplican a sede, curso y jornada.
                $matricula->load('lpPrecioProducto');
                app(MatriculaDescuentoService::class)->congelar($matricula);

                // Genera cargos de cartera cuando la matrícula tiene un precio de lista vinculado.
                // El recibo de pago se genera manualmente en la pantalla de recibos.
                if ($matricula->lp_precio_producto_id) {
                    $matricula->load('lpPrecioProducto', 'ciclo');
                    app(CarteraGeneradorService::class)->generarParaMatricula($matricula);
                    $matricula->fijarDiaPago();
                }
            }
        });

        static::updated(function ($matricula) {
            $statusAnterior = $matricula->getOriginal('status');
            $statusNuevo = $matricula->status;
            $cicloAnterior = $matricula->getOriginal('ciclo_id');
            $cicloNuevo = $matricula->ciclo_id;
            $cursoAnterior = $matricula->getOriginal('curso_id');
            $cursoNuevo = $matricula->curso_id;

            if ($cicloAnterior !== $cicloNuevo) {
                if ($statusAnterior === 1 && $cicloAnterior) {
                    $matricula->decrementarInscritos($cicloAnterior);
                }
                if ($statusNuevo === 1 && $cicloNuevo) {
                    $matricula->incrementarInscritos($cicloNuevo);
                }
            } else {
                if ($statusAnterior === 1 && $statusNuevo !== 1) {
                    $matricula->decrementarInscritos();
                }
                if ($statusAnterior !== 1 && $statusNuevo === 1) {
                    $matricula->incrementarInscritos();
                }
            }

            if ($cursoAnterior !== $cursoNuevo) {
                if ($statusAnterior === 1 && $cursoAnterior) {
                    $matricula->detachEstudianteDeCurso($cursoAnterior);
                }
                if ($statusNuevo === 1 && $cursoNuevo) {
                    $matricula->attachEstudianteACurso($cursoNuevo);
                }
            } else {
                if ($statusAnterior === 1 && $statusNuevo !== 1) {
                    $matricula->detachEstudianteDeCurso();
                }
                if ($statusAnterior !== 1 && $statusNuevo === 1) {
                    $matricula->attachEstudianteACurso();
                }
            }
        });

        static::deleted(function ($matricula) {
            if ($matricula->status === 1) {
                $matricula->decrementarInscritos();
                $matricula->detachEstudianteDeCurso();
            }
        });

        static::restored(function ($matricula) {
            if ($matricula->status === 1) {
                $matricula->incrementarInscritos();
                $matricula->attachEstudianteACurso();
            }
        });
    }
}
