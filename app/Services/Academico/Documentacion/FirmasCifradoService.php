<?php

namespace App\Services\Academico\Documentacion;

use RuntimeException;

/**
 * Servicio FirmasCifradoService
 *
 * Cifra y descifra los códigos de firma (trazos) y de huella (plantilla de minucias)
 * con AES-256-GCM y la llave propia de `config/firmas.php`, independiente de APP_KEY.
 *
 * El valor guardado es `{llave_id}:{base64(iv · tag · texto cifrado)}`: lleva dentro el
 * id de la llave con que se cifró, así cada columna conserva el suyo y se pueden rotar
 * las llaves sin perder lo ya guardado. El id viaja además como dato asociado
 * autenticado (AAD), de modo que alterarlo invalida el valor.
 */
class FirmasCifradoService
{
    private const CIFRADO = 'aes-256-gcm';

    private const LONGITUD_IV = 12;

    private const LONGITUD_TAG = 16;

    /**
     * Cifra un texto con la llave vigente.
     *
     * @return string Valor listo para guardar (`llave_id:base64`).
     *
     * @throws RuntimeException Si la llave no está configurada o es inválida.
     */
    public function cifrar(string $texto): string
    {
        $llaveId = (string) config('firmas.llave_actual');
        $iv = random_bytes(self::LONGITUD_IV);
        $tag = '';

        $cifrado = openssl_encrypt($texto, self::CIFRADO, $this->llave($llaveId), OPENSSL_RAW_DATA, $iv, $tag, $llaveId, self::LONGITUD_TAG);

        if ($cifrado === false) {
            throw new RuntimeException('No se pudo cifrar la firma o la huella.');
        }

        return $llaveId.':'.base64_encode($iv.$tag.$cifrado);
    }

    /**
     * Descifra un valor guardado con `cifrar()`, con la llave que él mismo indica.
     *
     * @throws RuntimeException Si la llave no existe o el valor fue alterado.
     */
    public function descifrar(string $valor): string
    {
        [$llaveId, $codigo] = array_pad(explode(':', $valor, 2), 2, '');
        $binario = base64_decode($codigo, true);

        if ($llaveId === '' || $binario === false || strlen($binario) <= self::LONGITUD_IV + self::LONGITUD_TAG) {
            throw new RuntimeException('El valor cifrado de la firma o la huella está dañado.');
        }

        $iv = substr($binario, 0, self::LONGITUD_IV);
        $tag = substr($binario, self::LONGITUD_IV, self::LONGITUD_TAG);
        $cifrado = substr($binario, self::LONGITUD_IV + self::LONGITUD_TAG);

        $texto = openssl_decrypt($cifrado, self::CIFRADO, $this->llave($llaveId), OPENSSL_RAW_DATA, $iv, $tag, $llaveId);

        if ($texto === false) {
            throw new RuntimeException('No se pudo descifrar la firma o la huella: la llave no coincide o el dato fue alterado.');
        }

        return $texto;
    }

    /**
     * Resumen SHA-256 de un valor. Es irreversible: sirve para identificar una huella
     * (código corto del sello impreso) sin necesidad de descifrarla.
     */
    public function resumen(string $texto): string
    {
        return hash('sha256', $texto);
    }

    /**
     * Llave binaria de 32 bytes para el id indicado.
     *
     * @throws RuntimeException
     */
    private function llave(string $llaveId): string
    {
        $configurada = config("firmas.llaves.$llaveId");

        if (! $configurada) {
            throw new RuntimeException("No hay llave de firmas configurada para el id \"$llaveId\". Defina FIRMAS_KEY en el .env (php artisan firmas:llave).");
        }

        $binaria = str_starts_with($configurada, 'base64:') ? base64_decode(substr($configurada, 7), true) : $configurada;

        if ($binaria === false || strlen($binaria) !== 32) {
            throw new RuntimeException("La llave de firmas \"$llaveId\" debe tener 32 bytes (use php artisan firmas:llave).");
        }

        return $binaria;
    }
}
