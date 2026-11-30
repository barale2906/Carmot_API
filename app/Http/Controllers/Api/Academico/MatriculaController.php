<?php

namespace App\Http\Controllers\Api\Academico;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Academico\CambiarEstadoAcademicoRequest;
use App\Http\Requests\Api\Academico\PrecalcularDescuentoMatriculaRequest;
use App\Http\Requests\Api\Academico\ReporteMatriculadosRequest;
use App\Http\Requests\Api\Academico\StoreMatriculaRequest;
use App\Http\Requests\Api\Academico\UpdateMatriculaRequest;
use App\Http\Requests\Api\Academico\ValidarMatriculaRequest;
use App\Http\Resources\Api\Academico\EvaluacionCierreResource;
use App\Http\Resources\Api\Academico\MatriculaEstadoResource;
use App\Http\Resources\Api\Academico\MatriculaPrecargaResource;
use App\Http\Resources\Api\Academico\MatriculaResource;
use App\Http\Resources\Api\Academico\RegistroCambioResource;
use App\Models\Academico\Ciclo;
use App\Models\Academico\Curso;
use App\Models\Academico\Matricula;
use App\Models\Configuracion\Poblacion;
use App\Models\User;
use App\Services\Academico\EvaluacionCierreService;
use App\Services\Academico\MatriculadosExcelService;
use App\Services\Academico\MatriculaEstadoService;
use App\Services\ArchivoService;
use App\Services\Financiero\MatriculaDescuentoService;
use App\Traits\HasActiveStatus;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MatriculaController extends Controller
{
    use HasActiveStatus;

    /** Campos permitidos en store/update (excluye los gestionados automáticamente). */
    private const FILLABLE_FIELDS = [
        'sede_id', 'curso_id', 'ciclo_id', 'programacion_id', 'estudiante_id', 'matriculado_por_id', 'comercial_id',
        'fecha_matricula', 'fecha_inicio', 'monto', 'valor_cuota', 'observaciones', 'lp_precio_producto_id',
        'tipo_identificacion', 'departamento_expedicion', 'ciudad_expedicion',
        'fecha_nacimiento', 'genero', 'estado_civil', 'grupo_sanguineo', 'rh',
        'direccion', 'lugar_origen_id', 'celular', 'telefono',
        'nivel_educacion', 'ocupacion', 'situacion_ocupacional', 'empresa', 'estrato', 'regimen_salud', 'nivel_sisben',
        'enfermedad_prioritaria', 'enfermedad_detalle', 'discapacidad', 'tipo_discapacidad',
        'conocimiento_curso', 'como_entero_curso',
        'talla_overol', 'talla_botas',
        'nombre_contacto', 'telefono_contacto', 'correo_contacto',
        'acudiente_tipo_identificacion', 'acudiente_documento', 'acudiente_departamento_expedicion',
        'acudiente_ciudad_expedicion', 'acudiente_parentesco', 'acudiente_direccion',
        'aprueba_uso_imagen', 'multiculturalidad', 'desplazado', 'poblacion_frontera', 'cabeza_familia', 'reinsertado', 'foto',
        'status',
    ];

    public function __construct()
    {
        $this->middleware('permission:aca_matriculas')->only(['index', 'show', 'filters', 'statistics', 'precargaEstudiante', 'reporteMatriculados', 'historialEstados', 'historialCambios', 'evaluacionCierre']);
        $this->middleware('permission:aca_matriculaEstado')->only(['cambiarEstadoAcademico']);
        $this->middleware('permission:aca_matriculaCrear|aca_matriculaEditar')->only(['precalcularDescuentos', 'validar']);
        $this->middleware('permission:aca_matriculaCrear')->only(['store']);
        $this->middleware('permission:aca_matriculaEditar')->only(['update']);
        $this->middleware('permission:aca_matriculaInactivar')->only(['destroy', 'restore', 'forceDelete', 'trashed']);
    }

    /**
     * Muestra una lista paginada de matrículas con filtros opcionales.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only([
            'search', 'status', 'estado_academico', 'curso_id', 'ciclo_id', 'estudiante_id',
            'fecha_matricula_inicio', 'fecha_matricula_fin',
            'monto_min', 'monto_max', 'include_trashed', 'only_trashed',
        ]);

        $relations = $request->has('with')
            ? explode(',', $request->with)
            : ['curso', 'ciclo', 'estudiante'];

        $matriculas = Matricula::withFilters($filters)
            ->withRelationsAndCounts($relations, false)
            ->withSorting($request->get('sort_by'), $request->get('sort_direction'))
            ->paginate($request->get('per_page', 15));

        return response()->json([
            'data' => MatriculaResource::collection($matriculas),
            'meta' => [
                'current_page' => $matriculas->currentPage(),
                'last_page' => $matriculas->lastPage(),
                'per_page' => $matriculas->perPage(),
                'total' => $matriculas->total(),
                'from' => $matriculas->firstItem(),
                'to' => $matriculas->lastItem(),
            ],
        ]);
    }

    /**
     * Almacena una nueva matrícula.
     *
     * Si llega `referido_id` (conversión desde el CRM), el lead pasa a Matriculado
     * y queda una entrada en su bitácora de seguimientos.
     */
    public function store(StoreMatriculaRequest $request): JsonResponse
    {
        // referido_id solo se asigna al crear: vincula la matrícula con el lead convertido.
        $data = $request->only([...self::FILLABLE_FIELDS, 'referido_id']);
        $data['status'] = $data['status'] ?? 1;
        $data['estado_academico'] = Matricula::estadoInicialPara(Ciclo::find($data['ciclo_id'] ?? null));

        if ($request->hasFile('foto')) {
            $data['foto'] = $this->guardarFoto($request->file('foto'));
        } else {
            unset($data['foto']);
        }

        $matricula = Matricula::create($data);
        // refresh: toma estado_academico y demás valores por defecto de la BD (B16)
        $matricula->refresh()->load(['curso', 'ciclo', 'estudiante', 'matriculadoPor', 'comercial', 'lugarOrigen', 'descuentosCongelados']);

        return response()->json([
            'message' => 'Matrícula creada exitosamente.',
            'data' => new MatriculaResource($matricula),
        ], 201);
    }

    /**
     * Muestra la matrícula especificada.
     */
    public function show(Request $request, Matricula $matricula): JsonResponse
    {
        $relations = $request->has('with')
            ? explode(',', $request->with)
            : ['curso', 'ciclo', 'estudiante', 'matriculadoPor', 'comercial', 'lugarOrigen'];

        $matricula->load($relations);

        return response()->json([
            'data' => new MatriculaResource($matricula),
        ]);
    }

    /**
     * Actualiza los datos de la matrícula especificada. La sede, el curso, el ciclo y la
     * programación no se cambian aquí: eso se hace con un traslado (módulo de traslados).
     */
    public function update(UpdateMatriculaRequest $request, Matricula $matricula): JsonResponse
    {
        $data = $request->only(self::FILLABLE_FIELDS);

        if ($request->hasFile('foto')) {
            $this->eliminarFoto($matricula->foto);
            $data['foto'] = $this->guardarFoto($request->file('foto'));
        } else {
            unset($data['foto']);
        }

        // El motivo (p. ej. «corrección de digitación») queda en el historial junto a lo que cambió.
        $matricula->motivoCambio = $request->input('motivo_cambio');
        $matricula->update($data);

        $matricula->load(['curso', 'ciclo', 'estudiante', 'matriculadoPor', 'comercial', 'lugarOrigen', 'descuentosCongelados']);

        return response()->json([
            'message' => 'Matrícula actualizada exitosamente.',
            'data' => new MatriculaResource($matricula),
        ]);
    }

    /**
     * Vista previa de los descuentos que se activan al matricular.
     *
     * Según sede, curso, programación (jornada) y precio de lista devuelve el total del curso,
     * los descuentos de matrícula que aplican con su detalle y los de pronto pago aplicables
     * después. No crea ni modifica nada: el front la consulta al cambiar curso, ciclo o programación.
     */
    public function precalcularDescuentos(PrecalcularDescuentoMatriculaRequest $request, MatriculaDescuentoService $descuentos): JsonResponse
    {
        return response()->json([
            'data' => $descuentos->previsualizar(
                $request->integer('sede_id'),
                $request->integer('curso_id'),
                $request->filled('programacion_id') ? $request->integer('programacion_id') : null,
                $request->filled('lp_precio_producto_id') ? $request->integer('lp_precio_producto_id') : null,
                $request->filled('fecha_matricula') ? Carbon::parse($request->input('fecha_matricula')) : null,
            ),
        ]);
    }

    /**
     * Valida los datos de la matrícula (y del estudiante nuevo, si aplica) sin crear nada.
     * El asistente la llama antes de crear al estudiante para no dejar registros huérfanos
     * cuando la matrícula tiene errores. Responde 422 con los errores o 200 si todo es válido.
     */
    public function validar(ValidarMatriculaRequest $request): JsonResponse
    {
        return response()->json(['message' => 'Los datos son válidos.']);
    }

    /**
     * Elimina la matrícula (soft delete).
     */
    public function destroy(Matricula $matricula): JsonResponse
    {
        $matricula->delete();

        return response()->json([
            'message' => 'Matrícula eliminada exitosamente.',
        ]);
    }

    /**
     * Restaura una matrícula eliminada.
     */
    public function restore(int $id): JsonResponse
    {
        $matricula = Matricula::onlyTrashed()->findOrFail($id);
        $matricula->restore();
        $matricula->load(['curso', 'ciclo', 'estudiante', 'matriculadoPor', 'comercial', 'lugarOrigen']);

        return response()->json([
            'message' => 'Matrícula restaurada exitosamente.',
            'data' => new MatriculaResource($matricula),
        ]);
    }

    /**
     * Elimina permanentemente una matrícula.
     */
    public function forceDelete(int $id): JsonResponse
    {
        $matricula = Matricula::onlyTrashed()->findOrFail($id);
        $this->eliminarFoto($matricula->foto);
        $matricula->forceDelete();

        return response()->json([
            'message' => 'Matrícula eliminada permanentemente.',
        ]);
    }

    /**
     * Obtiene solo las matrículas eliminadas.
     */
    public function trashed(Request $request): JsonResponse
    {
        $filters = $request->only([
            'search', 'status', 'estado_academico', 'curso_id', 'ciclo_id', 'estudiante_id',
            'fecha_matricula_inicio', 'fecha_matricula_fin', 'monto_min', 'monto_max',
        ]);
        $filters['only_trashed'] = true;

        $relations = $request->has('with')
            ? explode(',', $request->with)
            : ['curso', 'ciclo', 'estudiante'];

        $matriculas = Matricula::withFilters($filters)
            ->withRelationsAndCounts($relations, false)
            ->withSorting($request->get('sort_by'), $request->get('sort_direction'))
            ->paginate($request->get('per_page', 15));

        return response()->json([
            'data' => MatriculaResource::collection($matriculas),
            'meta' => [
                'current_page' => $matriculas->currentPage(),
                'last_page' => $matriculas->lastPage(),
                'per_page' => $matriculas->perPage(),
                'total' => $matriculas->total(),
                'from' => $matriculas->firstItem(),
                'to' => $matriculas->lastItem(),
            ],
        ]);
    }

    /**
     * Descarga el informe de matriculados para los entes de control: la plantilla oficial (.xls) con una
     * fila por matrícula. Las anuladas no se reportan. Admite los filtros sede, curso, ciclo, estado
     * académico y rango de fecha de matrícula.
     *
     * La plantilla pide datos que el sistema guarda de otra forma: lo que no se puede traducir a sus
     * catálogos (ocupación en texto libre, municipio sin coincidencia con el DANE, etc.) sale en blanco
     * o como "sin información"; ver MatriculadosExcelService.
     */
    public function reporteMatriculados(ReporteMatriculadosRequest $request, MatriculadosExcelService $informe): StreamedResponse
    {
        $spreadsheet = $informe->generar($request->filtros());
        $nombre = 'matriculados-'.now()->format('Y-m-d').'.xls';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xls($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $nombre, ['Content-Type' => 'application/vnd.ms-excel']);
    }

    /**
     * Obtiene los catálogos de filtros y opciones de enumerados para el frontend.
     */
    public function filters(): JsonResponse
    {
        return response()->json([
            'data' => [
                'status_options' => self::getActiveStatusOptions(),
                'estados_academicos' => Matricula::ESTADOS_ACADEMICOS,
                'tipos_identificacion' => Matricula::TIPOS_IDENTIFICACION,
                'generos' => Matricula::GENEROS,
                'estados_civiles' => Matricula::ESTADOS_CIVILES,
                'grupos_sanguineos' => Matricula::GRUPOS_SANGUINEOS,
                'rhs' => Matricula::RHS,
                'niveles_educacion' => Matricula::NIVELES_EDUCACION,
                'regimenes_salud' => Matricula::REGIMENES_SALUD,
                'niveles_sisben' => Matricula::NIVELES_SISBEN,
                'situaciones_ocupacionales' => Matricula::SITUACIONES_OCUPACIONALES,
                'tipos_discapacidad' => Matricula::TIPOS_DISCAPACIDAD,
                'cursos' => Curso::select('id', 'nombre')->get(),
                'ciclos' => Ciclo::select('id', 'nombre')->get(),
                'estudiantes' => User::select('id', 'primer_nombre', 'segundo_nombre', 'primer_apellido', 'segundo_apellido', 'email')->get(),
                'poblaciones' => Poblacion::where('status', 1)->select('id', 'pais', 'provincia', 'nombre')->get(),
            ],
        ]);
    }

    /**
     * Devuelve los datos personales de la matrícula más reciente del estudiante
     * para precargar el formulario de una nueva inscripción.
     *
     * Solo expone campos personales, socioeconómicos y de contacto.
     * Los datos de pago, curso, ciclo y estado son omitidos porque corresponden
     * al nuevo proceso de matrícula que se está iniciando.
     *
     * Distingue dos motivos de "no encontrado" para que el flujo de creación
     * en el frontend pueda reaccionar de forma distinta:
     * - El estudiante no existe: debe corregir la selección antes de continuar.
     * - El estudiante existe pero no tiene matrículas previas: puede continuar
     *   con el formulario de inscripción en blanco.
     */
    public function precargaEstudiante(int $estudianteId): JsonResponse
    {
        if (! User::where('id', $estudianteId)->exists()) {
            return response()->json([
                'message' => 'El estudiante no existe.',
            ], 404);
        }

        $matricula = Matricula::where('estudiante_id', $estudianteId)
            ->latest()
            ->with('lugarOrigen')
            ->first();

        if (! $matricula) {
            return response()->json([
                'message' => 'El estudiante no tiene matrículas previas registradas.',
            ], 404);
        }

        return response()->json([
            'data' => new MatriculaPrecargaResource($matricula),
        ]);
    }

    /**
     * Obtiene estadísticas de matrículas. `totales.total` cuenta las no eliminadas y
     * `por_status` las separa en activas, inactivas y anuladas (N22: `totales` ya no
     * repite un "activas" que contaba todas las no eliminadas).
     */
    public function statistics(): JsonResponse
    {
        $stats = [
            'totales' => [
                'total' => Matricula::count(),
                'eliminadas' => Matricula::onlyTrashed()->count(),
            ],
            'por_status' => [
                'activas' => Matricula::where('status', 1)->count(),
                'inactivas' => Matricula::where('status', 0)->count(),
                'anuladas' => Matricula::where('status', 2)->count(),
            ],
            'por_estado_academico' => collect(Matricula::ESTADOS_ACADEMICOS)
                ->map(fn ($texto, $estado) => Matricula::where('status', '!=', 2)->where('estado_academico', $estado)->count()),
            'por_curso' => Matricula::with('curso')
                ->selectRaw('curso_id, COUNT(*) as total')
                ->groupBy('curso_id')
                ->get()
                ->map(fn ($item) => [
                    'curso' => $item->curso->nombre ?? 'Sin curso',
                    'total' => $item->total,
                ]),
            'por_ciclo' => Matricula::with('ciclo')
                ->selectRaw('ciclo_id, COUNT(*) as total')
                ->groupBy('ciclo_id')
                ->get()
                ->map(fn ($item) => [
                    'ciclo' => $item->ciclo->nombre ?? 'Sin ciclo',
                    'total' => $item->total,
                ]),
            'monto_total' => Matricula::sum('monto'),
            'monto_promedio' => Matricula::avg('monto'),
            'monto_minimo' => Matricula::min('monto'),
            'monto_maximo' => Matricula::max('monto'),
        ];

        return response()->json([
            'data' => $stats,
        ]);
    }

    // -------------------------------------------------------------------------
    // Helpers privados
    // -------------------------------------------------------------------------

    /**
     * Guarda la foto del estudiante en el disco público y devuelve su ruta relativa.
     */
    private function guardarFoto(UploadedFile $foto): string
    {
        return app(ArchivoService::class)->guardar($foto, 'public', ArchivoService::CARPETA_FOTOS_MATRICULA);
    }

    /**
     * Elimina la foto física del disco público si existe.
     */
    private function eliminarFoto(?string $ruta): void
    {
        if ($ruta && Storage::disk('public')->exists($ruta)) {
            Storage::disk('public')->delete($ruta);
        }
    }

    /**
     * Cambia el estado académico de la matrícula (aplazado, desertado, retirado, graduado…).
     *
     * Los estados finales (desertado, retirado, graduado, reprobado) dejan la matrícula
     * inactiva y liberan el cupo del ciclo; volver a Activo o Aplazado la reactiva. Cada
     * cambio queda en el historial con fecha, motivo y usuario. Solo lo hace quien tiene
     * asignada la sede de la matrícula (N21).
     */
    public function cambiarEstadoAcademico(CambiarEstadoAcademicoRequest $request, Matricula $matricula, MatriculaEstadoService $servicio): JsonResponse
    {
        abort_unless($request->user()->tieneAccesoSede((int) $matricula->sede_id), 403, 'No tiene asignada la sede de esta matrícula.');

        $servicio->cambiar(
            $matricula,
            (int) $request->estado_academico,
            $request->fecha,
            $request->motivo,
            $request->user()->id
        );

        $matricula->refresh()->load(['curso', 'ciclo', 'estudiante']);

        return response()->json([
            'message' => "Estado académico actualizado a {$matricula->estado_academico_texto}.",
            'data' => new MatriculaResource($matricula),
        ]);
    }

    /**
     * Evaluación de cierre de la matrícula: ciclo terminado, nota final de cada módulo
     * frente a la nota aprobatoria, cumplimiento de asistencia y saldo pendiente. Es lo
     * que se exige para graduar.
     */
    public function evaluacionCierre(Matricula $matricula, EvaluacionCierreService $evaluacion): JsonResponse
    {
        return response()->json([
            'data' => new EvaluacionCierreResource($evaluacion->evaluar($matricula)),
        ]);
    }

    /**
     * Historial de cambios de estado académico de la matrícula.
     */
    public function historialEstados(Matricula $matricula): JsonResponse
    {
        return response()->json([
            'data' => MatriculaEstadoResource::collection($matricula->historialEstados()->with('usuario')->get()),
        ]);
    }

    /**
     * Historial de cambios por campo de la matrícula: qué dato cambió, de qué valor a cuál,
     * quién lo hizo, cuándo y por qué. Los documentos de matrícula no muestran estos
     * cambios: muestran lo registrado el día de la matrícula. Acepta `campo` para filtrar.
     */
    public function historialCambios(Request $request, Matricula $matricula): JsonResponse
    {
        $cambios = $matricula->historialCambios()
            ->when($request->filled('campo'), fn ($q) => $q->where('campo', $request->input('campo')))
            ->with('usuario')
            ->paginate($request->get('per_page', 30));

        return response()->json([
            'data' => RegistroCambioResource::collection($cambios),
            'meta' => [
                'current_page' => $cambios->currentPage(),
                'last_page' => $cambios->lastPage(),
                'per_page' => $cambios->perPage(),
                'total' => $cambios->total(),
                'from' => $cambios->firstItem(),
                'to' => $cambios->lastItem(),
            ],
        ]);
    }
}
