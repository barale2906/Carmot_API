<?php

namespace App\Services;

use App\Models\Academico\Matricula;
use App\Models\RegistroCambio;
use App\Traits\RegistraCambios;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Servicio DatosALaFechaService
 *
 * Devuelve un registro tal como estaba en una fecha pasada, leyendo el historial de
 * cambios (`registro_cambios`). Con él un documento de matrícula muestra lo registrado
 * el día de la matrícula aunque después se haya corregido la dirección del estudiante,
 * renombrado el curso, cambiado el precio de lista o trasladado la matrícula.
 *
 * Regla: si un campo cambió después de la fecha de corte, vale el `valor_anterior` del
 * **primer** cambio posterior; si no cambió, vale el valor actual. Las relaciones se
 * vuelven a cargar con la misma regla. Un registro sin historial (anterior al despliegue
 * del historial) se devuelve con sus datos actuales.
 */
class DatosALaFechaService
{
    /**
     * Instante hasta el cual los datos de una matrícula cuentan como «lo registrado
     * al matricular»: el fin del día de la matrícula o el momento en que se creó el
     * registro, lo que ocurra después. Así, matricular con fecha retroactiva no
     * deja sin efecto las correcciones de digitación hechas al crearla.
     *
     * @return Carbon|null null si la entidad no es una matrícula.
     */
    public function corteDe(?Model $entidad): ?Carbon
    {
        if (! $entidad instanceof Matricula || ! $entidad->fecha_matricula) {
            return null;
        }

        $finDelDia = Carbon::parse($entidad->fecha_matricula)->endOfDay();

        // created_at se guarda sin fracciones de segundo: se incluye todo el segundo de la creación.
        $creada = $entidad->created_at?->copy()->endOfSecond();

        return $creada && $creada->gt($finDelDia) ? $creada : $finDelDia;
    }

    /**
     * Devuelve una copia del registro con sus datos a la fecha de corte.
     *
     * No modifica el registro original ni escribe en la base de datos.
     *
     * @param  Model  $registro  Registro a reconstruir.
     * @param  Carbon  $corte  Instante hasta el cual valen los datos.
     * @param  array<int, string>  $rutas  Rutas con punto que el documento va a leer
     *                                     (`curso.nombre`, `sede.poblacion.nombre`); de ellas
     *                                     se deduce qué relaciones reconstruir también.
     */
    public function rebobinar(Model $registro, Carbon $corte, array $rutas = []): Model
    {
        $copia = $registro->newInstance([], true);
        $copia->setRawAttributes($this->atributosAl($registro, $corte), true);

        foreach ($this->arbol($copia, $rutas) as $relacion => $subrutas) {
            $copia->load($relacion);
            $relacionado = $copia->getRelation($relacion);

            $copia->setRelation($relacion, match (true) {
                $relacionado instanceof Collection => $relacionado->map(fn (Model $m) => $this->rebobinar($m, $corte, $subrutas)),
                $relacionado instanceof Model => $this->rebobinar($relacionado, $corte, $subrutas),
                default => null,
            });
        }

        return $copia;
    }

    /**
     * Atributos crudos del registro a la fecha de corte.
     *
     * @return array<string, mixed>
     */
    private function atributosAl(Model $registro, Carbon $corte): array
    {
        $atributos = $registro->getAttributes();

        if (! in_array(RegistraCambios::class, class_uses_recursive($registro), true)) {
            return $atributos;
        }

        $posteriores = RegistroCambio::query()
            ->where('auditable_type', $registro->getMorphClass())
            ->where('auditable_id', $registro->getKey())
            ->where('created_at', '>', $corte)
            ->orderBy('id')
            ->get(['campo', 'valor_anterior']);

        // Solo cuenta el primer cambio posterior al corte de cada campo.
        foreach ($posteriores->unique('campo') as $cambio) {
            $atributos[$cambio->campo] = $cambio->valor_anterior;
        }

        return $atributos;
    }

    /**
     * Agrupa las rutas con punto por su primera relación.
     *
     * `['curso.nombre', 'sede.poblacion.nombre', 'monto']` con modelo Matricula da
     * `['curso' => [], 'sede' => ['poblacion.nombre']]`. Los segmentos que no son
     * relaciones (atributos y accessors) se descartan.
     *
     * @param  array<int, string>  $rutas
     * @return array<string, array<int, string>>
     */
    private function arbol(Model $modelo, array $rutas): array
    {
        $arbol = [];

        foreach (array_unique($rutas) as $ruta) {
            [$primero, $resto] = array_pad(explode('.', $ruta, 2), 2, null);

            if (! $this->esRelacion($modelo, $primero)) {
                continue;
            }

            $arbol[$primero] ??= [];

            if ($resto !== null) {
                $arbol[$primero][] = $resto;
            }
        }

        return $arbol;
    }

    /**
     * Indica si el nombre es una relación Eloquent del modelo (método con tipo de
     * retorno de relación). No ejecuta el método para decidirlo.
     */
    private function esRelacion(Model $modelo, string $nombre): bool
    {
        if (! method_exists($modelo, $nombre)) {
            return false;
        }

        $tipo = (new ReflectionMethod($modelo, $nombre))->getReturnType();

        return $tipo instanceof ReflectionNamedType && is_a($tipo->getName(), Relation::class, true);
    }
}
