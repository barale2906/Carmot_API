<?php

namespace App\Traits;

use App\Models\RegistroCambio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Auth;

/**
 * Trait RegistraCambios
 *
 * Deja una fila en `registro_cambios` por cada campo que cambia al actualizar el
 * modelo, con el valor anterior, el nuevo, quién lo cambió y cuándo. Con ese historial
 * `DatosALaFechaService` reconstruye cómo era el registro en una fecha pasada.
 *
 * Por defecto audita todos los campos salvo los de sistema (`updated_at`, `deleted_at`,
 * contraseñas y tokens). Un modelo ajusta lo que audita sobrescribiendo
 * `camposConHistorial()` (lista permitida) o `camposSinHistorial()` (lista excluida).
 *
 * Solo registra los cambios hechos con eventos de Eloquent: las actualizaciones masivas
 * por consulta (`Modelo::where()->update()`) no pasan por aquí.
 */
trait RegistraCambios
{
    /**
     * Razón del próximo cambio (p. ej. «corrección de digitación»). Se guarda en el
     * historial junto con los campos que cambien en esa actualización.
     */
    public ?string $motivoCambio = null;

    /**
     * Campos que nunca se auditan.
     *
     * @var array<int, string>
     */
    private static array $camposDeSistema = [
        'created_at', 'updated_at', 'deleted_at', 'password', 'remember_token',
    ];

    /**
     * Engancha el registro de cambios al evento `updated` del modelo.
     */
    public static function bootRegistraCambios(): void
    {
        static::updated(fn (Model $modelo) => $modelo->registrarCambios());
    }

    /**
     * Cambios registrados de este registro, del más reciente al más antiguo.
     */
    public function historialCambios(): MorphMany
    {
        return $this->morphMany(RegistroCambio::class, 'auditable')->orderByDesc('id');
    }

    /**
     * Lista permitida de campos a auditar; null = todos los que no estén excluidos.
     *
     * @return array<int, string>|null
     */
    public function camposConHistorial(): ?array
    {
        return null;
    }

    /**
     * Campos que no se auditan además de los de sistema.
     *
     * @return array<int, string>
     */
    public function camposSinHistorial(): array
    {
        return [];
    }

    /**
     * Escribe una fila por cada campo auditado que cambió en la última actualización.
     */
    protected function registrarCambios(): void
    {
        $permitidos = $this->camposConHistorial();
        $excluidos = array_merge(self::$camposDeSistema, $this->camposSinHistorial());
        $ahora = now();
        $filas = [];

        foreach ($this->getChanges() as $campo => $valorNuevo) {
            if (in_array($campo, $excluidos, true) || ($permitidos !== null && ! in_array($campo, $permitidos, true))) {
                continue;
            }

            $anterior = $this->comoTexto($this->getRawOriginal($campo));
            $nuevo = $this->comoTexto($valorNuevo);

            if ($anterior === $nuevo) {
                continue;
            }

            $filas[] = [
                'auditable_type' => $this->getMorphClass(),
                'auditable_id' => $this->getKey(),
                'campo' => $campo,
                'valor_anterior' => $anterior,
                'valor_nuevo' => $nuevo,
                'usuario_id' => Auth::id(),
                'motivo' => $this->motivoCambio,
                'created_at' => $ahora->format('Y-m-d H:i:s.u'),
            ];
        }

        if ($filas !== []) {
            RegistroCambio::insert($filas);
        }

        $this->motivoCambio = null;
    }

    /**
     * Convierte un valor crudo de atributo a texto para guardarlo en el historial.
     */
    private function comoTexto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        if (is_bool($valor)) {
            return $valor ? '1' : '0';
        }

        return (string) $valor;
    }
}
