<?php

namespace App\Services\Academico\Documentacion;

use App\Models\Configuracion\Instituto;
use App\Services\DatosALaFechaService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Servicio DatosInstitutoService
 *
 * Datos institucionales de un documento. Salen del instituto activo (tabla `institutos`);
 * si aún no hay ninguno, de INSTITUTO_* en el .env (config documentacion.instituto).
 * La dirección y el teléfono llevan los de la **sede** del registro (matrícula, cartera…)
 * cuando los tiene (decisión del 2026-10-14); los del instituto quedan en
 * `direccion_principal` y como respaldo.
 */
class DatosInstitutoService
{
    public function __construct(private DatosALaFechaService $datosALaFecha) {}

    /**
     * Datos del instituto para el contexto de un documento.
     *
     * @param  Model|null  $entidad  Registro del documento; se usa su relación `sede` si la tiene.
     * @param  Carbon|null  $corte  Fecha de corte de los documentos de matrícula: el instituto es el que
     *                              estaba activo ese día, con los datos que tenía entonces. Null = el de hoy.
     * @return array<string, string|null>
     */
    public function paraEntidad(?Model $entidad, ?Carbon $corte = null): array
    {
        $respaldo = config('documentacion.instituto', []);
        $instituto = $corte ? $this->institutoAl($corte) : $this->vigente();
        $sede = $entidad && method_exists($entidad, 'sede') ? $entidad->sede : null;

        $direccionPrincipal = $instituto?->direccion ?: ($respaldo['direccion'] ?? '');
        $telefonoPrincipal = $instituto?->telefono ?: ($respaldo['telefono'] ?? '');

        return [
            'nombre' => (string) ($instituto?->nombre_comercial ?: ($respaldo['nombre'] ?? '')),
            'razon_social' => (string) ($instituto?->razon_social ?: ($respaldo['nombre'] ?? '')),
            'nit' => (string) ($instituto?->nit_completo ?: ($respaldo['nit'] ?? '')),
            'dv' => (string) $instituto?->digito_verificacion,
            'ciudad' => (string) $instituto?->poblacion?->nombre,
            'direccion' => (string) ($sede?->direccion ?: $direccionPrincipal),
            'direccion_principal' => (string) $direccionPrincipal,
            'telefono' => (string) ($sede?->telefono ?: $telefonoPrincipal),
            'email' => (string) $instituto?->email,
            'sitio_web' => (string) $instituto?->sitio_web,
            'resolucion_numero' => (string) $instituto?->resolucion_numero,
            'resolucion_fecha' => $instituto?->resolucion_fecha?->toDateString(),
            'resolucion_entidad' => (string) $instituto?->resolucion_entidad,
            'sede' => $sede?->nombre,
        ];
    }

    /**
     * Instituto activo hoy.
     */
    private function vigente(): ?Instituto
    {
        return Instituto::vigente()->with('poblacion')->latest('id')->first();
    }

    /**
     * Instituto que estaba activo en la fecha de corte, con los datos que tenía entonces.
     * Si ninguno existía todavía (matrículas anteriores a la tabla), usa el activo hoy.
     */
    private function institutoAl(Carbon $corte): ?Instituto
    {
        return Instituto::withTrashed()
            ->where('created_at', '<=', $corte)
            ->get()
            ->map(fn (Instituto $instituto) => $this->datosALaFecha->rebobinar($instituto, $corte, ['poblacion']))
            ->where('status', 1)
            ->sortByDesc('id')
            ->first() ?? $this->vigente();
    }
}
