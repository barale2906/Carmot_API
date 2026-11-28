<?php

namespace App\Http\Controllers\Api\Financiero\Cartera;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Financiero\Cartera\StoreAcuerdoPagoRequest;
use App\Http\Resources\Api\Financiero\Cartera\CarteraResource;
use App\Models\Academico\Matricula;
use App\Models\Financiero\Cartera\Cartera;
use App\Models\Financiero\Cartera\ProrrogaPago;
use App\Models\Financiero\ReciboPago\ReciboPago;
use App\Services\Financiero\AcuerdoPagoService;
use App\Services\Financiero\CarteraDescuentoService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controlador CarteraController
 *
 * Gestiona la consulta y acciones sobre las cuentas por cobrar (carteras).
 * La cartera es inmutable: no existe endpoint update, destroy ni restore.
 * Solo se permiten acciones controladas: anular y acuerdoPago.
 */
class CarteraController extends Controller
{
    public function __construct(
        private readonly AcuerdoPagoService $acuerdoPagoService,
        private readonly CarteraDescuentoService $descuentoService,
    ) {
        $this->middleware('auth:sanctum');
        $this->middleware('permission:fin_carteras')->only(['index', 'show', 'deudasEstudiante', 'detalleMatricula', 'reportes']);
        $this->middleware('permission:fin_carteraAnular')->only(['anular']);
        $this->middleware('permission:fin_carteraAcuerdo')->only(['acuerdoPago']);
    }

    /**
     * Lista paginada de carteras agrupadas por matrícula y estudiante.
     * Cada elemento del resultado representa una matrícula con sus cuotas anidadas y las
     * transferencias del estudiante pendientes de aprobación (`transferencias_pendientes`,
     * `valor_transferencias_pendientes`): un pago en revisión que aún no abona la cartera.
     * Con `con_transferencia_pendiente=1` solo se listan las matrículas de estudiantes que
     * tienen alguna transferencia por validar. El `meta` incluye `total_transferencias_pendientes`
     * (suma de las transferencias por validar de los estudiantes filtrados) y `total_cartera_neta`
     * (`total_saldo_filtrado` menos esas transferencias). `prorrogas_pago` cuenta las veces que se
     * acordó con el estudiante un plazo nuevo de pago (total, vigentes, cumplidas e incumplidas).
     * Las cuotas de cada matrícula se listan primero las que se deben, luego las pagadas y al final las
     * anuladas o en acuerdo (`solo_pendientes=1` deja únicamente las que se deben).
     * Los totales (`total_valor`, `total_abono`, `total_descuento`, `total_saldo` y los del `meta`) solo suman
     * las cuotas que se cobran: las anuladas y las reestructuradas en un acuerdo se listan pero no suman.
     */
    public function index(Request $request): JsonResponse
    {
        // Closure reutilizado en whereHas (filtrar qué matriculas incluir)
        // y en with (cargar solo las carteras que cumplan la condición).
        $filtrarCarteras = function ($q) use ($request) {
            if ($request->filled('status')) {
                $q->byStatus($request->integer('status'));
            }
            if ($request->filled('fecha_desde') && $request->filled('fecha_hasta')) {
                $q->byFechaVencimientoRange($request->input('fecha_desde'), $request->input('fecha_hasta'));
            }
            if ($request->boolean('solo_pendientes')) {
                $q->pendientes();
            }
            if ($request->boolean('solo_vencidas')) {
                $q->vencidas();
            }
            if ($request->filled('concepto')) {
                $q->byConcepto($request->input('concepto'));
            }
        };

        // Query de Cartera para calcular totales globales según los mismos filtros.
        // Las columnas matricula_id / estudiante_id / sede_id existen directamente en carteras.
        // ciclo_id y curso_id se resuelven vía whereHas('matricula').
        $agregado = Cartera::query();
        if ($request->filled('matricula_id')) {
            $agregado->byMatricula($request->integer('matricula_id'));
        }
        if ($request->filled('estudiante_id')) {
            $agregado->byEstudiante($request->integer('estudiante_id'));
        }
        if ($request->filled('sede_id')) {
            $agregado->bySede($request->integer('sede_id'));
        }
        if ($request->filled('ciclo_id')) {
            $agregado->byCiclo($request->integer('ciclo_id'));
        }
        if ($request->filled('curso_id')) {
            $agregado->byCurso($request->integer('curso_id'));
        }
        $filtrarCarteras($agregado);
        if ($request->boolean('con_transferencia_pendiente')) {
            $agregado->whereIn('estudiante_id', ReciboPago::pendientesAprobacion()->select('estudiante_id'));
        }

        // Los totales solo incluyen lo que se cobra: las cuotas anuladas o reestructuradas no suman.
        $totalSaldoFiltrado = (float) (clone $agregado)->vigentes()->sum('saldo');
        $totalValorFiltrado = (float) (clone $agregado)->vigentes()->sum('valor');
        // Transferencias por validar de los estudiantes incluidos en los filtros: aún no abonan la cartera.
        $totalTransferenciasPendientes = round((float) ReciboPago::pendientesAprobacion()
            ->whereIn('estudiante_id', (clone $agregado)->select('estudiante_id'))
            ->sum('valor_total'), 2);

        $query = Matricula::query()
            ->whereHas('carteras', $filtrarCarteras)
            ->with([
                'carteras' => function ($q) use ($filtrarCarteras) {
                    $filtrarCarteras($q);
                    $q->ordenadoPorCobro();
                },
                'curso',
                'estudiante',
                'sede',
            ]);

        if ($request->boolean('con_transferencia_pendiente')) {
            $query->whereIn('estudiante_id', ReciboPago::pendientesAprobacion()->select('estudiante_id'));
        }
        if ($request->filled('matricula_id')) {
            $query->where('id', $request->integer('matricula_id'));
        }
        if ($request->filled('estudiante_id')) {
            $query->where('estudiante_id', $request->integer('estudiante_id'));
        }
        if ($request->filled('sede_id')) {
            $query->where('sede_id', $request->integer('sede_id'));
        }
        if ($request->filled('ciclo_id')) {
            $query->where('ciclo_id', $request->integer('ciclo_id'));
        }
        if ($request->filled('curso_id')) {
            $query->where('curso_id', $request->integer('curso_id'));
        }

        $matriculas = $query
            ->orderBy('estudiante_id')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 15));

        $transferencias = ReciboPago::transferenciasPendientesPorEstudiante(
            $matriculas->getCollection()->pluck('estudiante_id')->filter()->unique()->values()->all()
        );

        $prorrogas = ProrrogaPago::resumenPorEstudiante(
            $matriculas->getCollection()->pluck('estudiante_id')->filter()->unique()->values()->all()
        );

        $data = $matriculas->getCollection()->map(fn (Matricula $matricula) => [
            'matricula_id' => $matricula->id,
            'matricula' => [
                'id' => $matricula->id,
                'curso' => $matricula->curso?->nombre,
                'fecha_matricula' => $matricula->fecha_matricula?->toDateString(),
            ],
            'estudiante' => [
                'id' => $matricula->estudiante?->id,
                'nombre' => $matricula->estudiante?->nombre_completo ?? $matricula->estudiante?->name,
            ],
            'sede' => [
                'id' => $matricula->sede?->id,
                'nombre' => $matricula->sede?->nombre,
            ],
            // Se listan todas las cuotas, pero los totales solo suman las que se cobran (sin anuladas ni en acuerdo)
            'total_valor' => (float) $this->vigentes($matricula)->sum('valor'),
            'total_saldo' => (float) $this->vigentes($matricula)->sum('saldo'),
            'total_abono' => (float) $this->vigentes($matricula)->sum('abono'),
            // Valor total = abonado + descuento + saldo: sin esta columna no cuadraba (F16)
            'total_descuento' => (float) $this->vigentes($matricula)->sum('descuento'),
            'carteras' => CarteraResource::collection($matricula->carteras),
            'transferencias_pendientes' => $transferencias->get($matricula->estudiante_id)['cantidad'] ?? 0,
            'valor_transferencias_pendientes' => (float) ($transferencias->get($matricula->estudiante_id)['valor'] ?? 0),
            'prorrogas_pago' => $prorrogas->get($matricula->estudiante_id) ?? ['total' => 0, 'vigentes' => 0, 'cumplidas' => 0, 'incumplidas' => 0],
        ]);

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $matriculas->currentPage(),
                'last_page' => $matriculas->lastPage(),
                'per_page' => $matriculas->perPage(),
                'total' => $matriculas->total(),
                'from' => $matriculas->firstItem(),
                'to' => $matriculas->lastItem(),
                'total_saldo_filtrado' => $totalSaldoFiltrado,
                'total_valor_filtrado' => $totalValorFiltrado,
                'total_transferencias_pendientes' => $totalTransferenciasPendientes,
                'total_cartera_neta' => round($totalSaldoFiltrado - $totalTransferenciasPendientes, 2),
            ],
        ]);
    }

    /**
     * Cuotas de la matrícula que cuentan en los totales: sin las anuladas ni las reestructuradas en un acuerdo.
     *
     * @return \Illuminate\Support\Collection<int, Cartera>
     */
    private function vigentes(Matricula $matricula)
    {
        return $matricula->carteras->whereNotIn('status', Cartera::estadosSinCobro());
    }

    /**
     * Muestra el detalle de una cartera específica.
     */
    public function show(Cartera $cartera): JsonResponse
    {
        $cartera->load(['matricula.curso', 'sede', 'estudiante']);

        return response()->json([
            'data' => new CarteraResource($cartera),
        ]);
    }

    /**
     * Devuelve las deudas del estudiante agrupadas por matrícula.
     * Equivale al método obligaciones() de tailpoli/RecibosPagoCrear.
     *
     * Parámetros: estudiante_id (requerido)
     */
    public function deudasEstudiante(Request $request): JsonResponse
    {
        $request->validate([
            'estudiante_id' => 'required|integer|exists:users,id',
        ]);

        $deudas = Cartera::query()
            ->byEstudiante($request->integer('estudiante_id'))
            ->pendientes()
            ->with(['matricula.curso'])
            ->get()
            ->groupBy('matricula_id')
            ->map(function ($carteras, $matriculaId) {
                $primera = $carteras->first();

                return [
                    'matricula_id' => $matriculaId,
                    'curso' => $primera->matricula?->curso?->nombre,
                    'total_saldo' => $carteras->sum('saldo'),
                    'total_valor' => $carteras->sum('valor'),
                    'carteras_count' => $carteras->count(),
                ];
            })
            ->values();

        return response()->json(['data' => $deudas]);
    }

    /**
     * Devuelve el detalle de deudas de una matrícula específica.
     * Equivale al método matrielegida() de tailpoli/RecibosPagoCrear.
     * Incluye cálculo de descuento disponible por pronto pago.
     *
     * Parámetros: matricula_id (requerido), fecha_referencia (opcional, default: hoy)
     */
    public function detalleMatricula(Request $request): JsonResponse
    {
        $request->validate([
            'matricula_id' => 'required|integer|exists:matriculas,id',
            'fecha_referencia' => 'nullable|date',
        ]);

        $matricula = Matricula::findOrFail($request->integer('matricula_id'));
        $fecha = $request->filled('fecha_referencia')
            ? Carbon::parse($request->input('fecha_referencia'))
            : Carbon::today();

        $vencidas = $matricula->carteras()->vencidas($fecha)->orderBy('fecha_vencimiento')->get();
        $proximas = $matricula->carteras()->proximas($fecha)->orderBy('fecha_vencimiento')->get();
        $totalSaldo = $matricula->carteras()->pendientes()->sum('saldo');

        $descuento = $this->descuentoService->calcular(
            $matricula,
            $totalSaldo,
            $fecha
        );

        return response()->json([
            'data' => [
                'vencidas' => CarteraResource::collection($vencidas),
                'proximas' => CarteraResource::collection($proximas),
                'siguiente_cuota' => $proximas->first() ? new CarteraResource($proximas->first()) : null,
                'total_saldo' => $totalSaldo,
                'descuento_disponible' => $descuento,
            ],
        ]);
    }

    /**
     * Anula una cartera (estado → Anulada).
     * Solo aplicable a carteras Activas o Abonadas que aún no tienen pagos registrados.
     */
    public function anular(Cartera $cartera): JsonResponse
    {
        $statusAnulada = Cartera::getStatusKey('Anulada');
        $statusCerrada = Cartera::getStatusKey('Cerrada');

        if ($cartera->status === $statusAnulada) {
            return response()->json(['message' => 'La cartera ya está anulada.'], 422);
        }
        if ($cartera->status === $statusCerrada) {
            return response()->json(['message' => 'No se puede anular una cartera cerrada.'], 422);
        }

        $cartera->anular();

        return response()->json([
            'message' => 'Cartera anulada exitosamente.',
            'data' => new CarteraResource($cartera->fresh()),
        ]);
    }

    /**
     * Registra un acuerdo de pago para una matrícula con cuotas vencidas.
     * Marca las carteras pendientes como "En Acuerdo" y genera nuevas con
     * las condiciones reestructuradas.
     */
    public function acuerdoPago(StoreAcuerdoPagoRequest $request): JsonResponse
    {
        $matricula = Matricula::findOrFail($request->integer('matricula_id'));

        $resultado = $this->acuerdoPagoService->procesarAcuerdo(
            matricula: $matricula,
            montoInicial: (float) $request->monto_inicial,
            numeroCuotas: (int) $request->numero_cuotas,
            valorCuota: (float) $request->valor_cuota,
            observaciones: $request->input('observaciones', ''),
        );

        return response()->json([
            'message' => 'Acuerdo de pago registrado exitosamente.',
            'data' => [
                'carteras_acuerdo' => CarteraResource::collection($resultado['carteras_acuerdo']),
                'total_reestructurado' => $resultado['total_reestructurado'],
            ],
        ], 201);
    }

    /**
     * Genera reportes de cartera para facturación diaria y seguimiento de mora.
     *
     * Parámetros: sede_id, fecha_desde, fecha_hasta, status
     *
     * `prorrogas_pago` cuenta los plazos nuevos de pago acordados (sin los cancelados) con la misma
     * sede y, si se envía el rango, con fecha de acuerdo dentro de él; con desglose por estado.
     */
    public function reportes(Request $request): JsonResponse
    {
        $query = Cartera::query();

        if ($request->filled('sede_id')) {
            $query->bySede($request->integer('sede_id'));
        }
        if ($request->filled('fecha_desde') && $request->filled('fecha_hasta')) {
            $query->byFechaVencimientoRange($request->input('fecha_desde'), $request->input('fecha_hasta'));
        }
        if ($request->filled('status')) {
            $query->byStatus($request->integer('status'));
        }

        $prorrogas = ProrrogaPago::query()
            ->when($request->filled('sede_id'), fn ($q) => $q->where('sede_id', $request->integer('sede_id')))
            ->when($request->filled('fecha_desde') && $request->filled('fecha_hasta'), fn ($q) => $q->whereBetween('fecha_acuerdo', [$request->input('fecha_desde'), $request->input('fecha_hasta')]))
            ->selectRaw('estado, count(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');

        $prorrogas = [
            'total' => (int) $prorrogas->sum(),
            'vigentes' => (int) ($prorrogas[ProrrogaPago::VIGENTE] ?? 0),
            'cumplidas' => (int) ($prorrogas[ProrrogaPago::CUMPLIDO] ?? 0),
            'incumplidas' => (int) ($prorrogas[ProrrogaPago::INCUMPLIDO] ?? 0),
        ];

        // Los totales solo incluyen lo que se cobra: las cuotas anuladas o reestructuradas no suman.
        $vigentes = (clone $query)->vigentes();

        $resumen = [
            'total_valor' => (clone $vigentes)->sum('valor'),
            'total_saldo' => (clone $vigentes)->sum('saldo'),
            'total_abono' => (clone $vigentes)->sum('abono'),
            'total_descuento' => (clone $vigentes)->sum('descuento'),
            'por_status' => (clone $query)->selectRaw('status, count(*) as total, sum(saldo) as total_saldo')
                ->groupBy('status')
                ->get()
                ->map(fn ($r) => [
                    'status' => $r->status,
                    'status_text' => Cartera::getStatusText($r->status),
                    'total' => $r->total,
                    // El saldo de una cuota anulada o en acuerdo no se cobra
                    'total_saldo' => in_array($r->status, Cartera::estadosSinCobro(), true) ? 0 : $r->total_saldo,
                ]),
            'prorrogas_pago' => $prorrogas,
        ];

        return response()->json(['data' => $resumen]);
    }
}
